<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Service;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;

/**
 * Regras centrais da Agenda. Reutilizável por controllers web e, futuramente,
 * pela API/chatbot — sempre dentro de um TenantContext ativo (company_id).
 *
 * Política de tempo: starts_at/ends_at são horário local (wall-clock) da empresa
 * (`companies.timezone`) armazenados em timestamp sem timezone; validações de
 * "futuro" usam o relógio convertido para o timezone da empresa. created_at,
 * updated_at e cancelled_at são UTC (timestamps do Laravel) e convertidos na exibição.
 */
class AppointmentService
{
    /**
     * @param  array{barber_id: int|string, customer_id: int|string, service_id: int|string, starts_at: string, notes?: string|null}  $data
     */
    public function create(array $data): Appointment
    {
        return DB::transaction(function () use ($data): Appointment {
            $company = $this->company();

            $barber = Barber::query()->findOrFail($data['barber_id']);
            $customer = Customer::query()->findOrFail($data['customer_id']);
            $service = Service::query()->findOrFail($data['service_id']);

            $this->ensureAllActive([
                [$barber, 'barber_id', 'barbeiro'],
                [$customer, 'customer_id', 'cliente'],
                [$service, 'service_id', 'serviço'],
            ]);

            $startsAt = $this->parseStartsAt((string) $data['starts_at'], $company);
            $this->ensureFuture($startsAt, $company);
            $notes = $this->validateNotes($data['notes'] ?? null);

            $duration = (int) $service->duration_minutes;
            $endsAt = $startsAt->copy()->addMinutes($duration);

            $this->lockBarbers([$barber->getKey()]);
            $this->ensureNoConflict($barber->getKey(), $startsAt, $endsAt);

            $appointment = new Appointment;
            $appointment->fill([
                'barber_id' => $barber->getKey(),
                'customer_id' => $customer->getKey(),
                'service_id' => $service->getKey(),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'notes' => $notes,
            ]);
            $appointment->forceFill([
                'price' => $service->price,
                'duration_minutes' => $duration,
                'status' => AppointmentStatus::Scheduled,
            ]);
            $appointment->save();

            return $appointment;
        });
    }

    /**
     * Atualização completa (PUT) ou parcial (PATCH): chaves ausentes preservam o valor atual.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Appointment $appointment, array $data): Appointment
    {
        return DB::transaction(function () use ($appointment, $data): Appointment {
            $company = $this->company();

            $locked = $this->lockAppointment($appointment);
            $this->ensureScheduled($locked, 'Somente agendamentos ativos podem ser editados.');

            $barberId = $data['barber_id'] ?? $locked->barber_id;
            $customerId = $data['customer_id'] ?? $locked->customer_id;
            $serviceId = $data['service_id'] ?? $locked->service_id;

            $barber = Barber::query()->findOrFail($barberId);
            $customer = Customer::query()->findOrFail($customerId);
            $service = Service::query()->findOrFail($serviceId);

            $activeChecks = [];
            if ((int) $barberId !== (int) $locked->barber_id) {
                $activeChecks[] = [$barber, 'barber_id', 'barbeiro'];
            }
            if ((int) $customerId !== (int) $locked->customer_id) {
                $activeChecks[] = [$customer, 'customer_id', 'cliente'];
            }
            if ((int) $serviceId !== (int) $locked->service_id) {
                $activeChecks[] = [$service, 'service_id', 'serviço'];
            }
            $this->ensureAllActive($activeChecks);

            $originalStarts = $locked->starts_at->format('Y-m-d H:i:s');
            $startsAt = array_key_exists('starts_at', $data)
                ? $this->parseStartsAt((string) $data['starts_at'], $company)
                : $locked->starts_at->copy();

            if ($startsAt->format('Y-m-d H:i:s') !== $originalStarts) {
                $this->ensureFuture($startsAt, $company);
            }

            $notes = array_key_exists('notes', $data)
                ? $this->validateNotes($data['notes'])
                : $locked->notes;

            $serviceChanged = (int) $serviceId !== (int) $locked->service_id;
            $duration = $serviceChanged ? (int) $service->duration_minutes : $locked->duration_minutes;
            $price = $serviceChanged ? $service->price : $locked->price;
            $endsAt = $startsAt->copy()->addMinutes($duration);

            $this->lockBarbers([$locked->barber_id, $barber->getKey()]);
            $this->ensureNoConflict($barber->getKey(), $startsAt, $endsAt, $locked->getKey());

            $locked->fill([
                'barber_id' => $barber->getKey(),
                'customer_id' => $customer->getKey(),
                'service_id' => $service->getKey(),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'notes' => $notes,
            ]);
            $locked->forceFill([
                'price' => $price,
                'duration_minutes' => $duration,
            ]);
            $locked->save();

            return $locked->refresh();
        });
    }

    public function reschedule(Appointment $appointment, string $startsAt): Appointment
    {
        return DB::transaction(function () use ($appointment, $startsAt): Appointment {
            $company = $this->company();

            $locked = $this->lockAppointment($appointment);
            $this->ensureScheduled($locked, 'Somente agendamentos ativos podem ser reagendados.');

            $starts = $this->parseStartsAt($startsAt, $company);
            $this->ensureFuture($starts, $company);
            $ends = $starts->copy()->addMinutes($locked->duration_minutes);

            $this->lockBarbers([$locked->barber_id]);
            $this->ensureNoConflict($locked->barber_id, $starts, $ends, $locked->getKey());

            $locked->fill([
                'starts_at' => $starts,
                'ends_at' => $ends,
            ]);
            $locked->save();

            return $locked->refresh();
        });
    }

    public function complete(Appointment $appointment): Appointment
    {
        return DB::transaction(function () use ($appointment): Appointment {
            $locked = $this->lockAppointment($appointment);

            if ($locked->status === AppointmentStatus::Completed) {
                return $locked;
            }

            if ($locked->status !== AppointmentStatus::Scheduled) {
                throw ValidationException::withMessages([
                    'status' => 'Somente agendamentos ativos podem ser concluídos.',
                ]);
            }

            $locked->forceFill(['status' => AppointmentStatus::Completed])->save();

            return $locked->refresh();
        });
    }

    public function cancel(Appointment $appointment, ?string $reason = null): Appointment
    {
        return DB::transaction(function () use ($appointment, $reason): Appointment {
            $locked = $this->lockAppointment($appointment);

            if ($locked->status === AppointmentStatus::Cancelled) {
                return $locked;
            }

            if ($locked->status !== AppointmentStatus::Scheduled) {
                throw ValidationException::withMessages([
                    'status' => 'Somente agendamentos ativos podem ser cancelados.',
                ]);
            }

            $reason = $this->validateReason($reason);

            $locked->forceFill([
                'status' => AppointmentStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
            $locked->save();

            return $locked->refresh();
        });
    }

    private function company(): Company
    {
        $company = app(TenantContext::class)->company();

        if ($company === null) {
            throw new LogicException('Contexto de empresa ativo é obrigatório para operações de Agenda.');
        }

        return $company;
    }

    private function timezone(Company $company): string
    {
        return $company->timezone ?: (string) config('app.timezone');
    }

    private function parseStartsAt(string $value, Company $company): Carbon
    {
        $timezone = $this->timezone($company);
        $value = trim($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) === 1) {
            $format = 'Y-m-d\TH:i';
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/', $value) === 1) {
            $format = 'Y-m-d\TH:i:s';
        } else {
            throw ValidationException::withMessages([
                'starts_at' => 'Informe a data e hora no formato local AAAA-MM-DDTHH:mm, sem fuso horário.',
            ]);
        }

        try {
            $parsed = Carbon::createFromFormat('!'.$format, $value, $timezone);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'starts_at' => 'Informe uma data e hora válidas.',
            ]);
        }

        if (! $parsed instanceof Carbon || $parsed->format($format) !== $value) {
            throw ValidationException::withMessages([
                'starts_at' => 'Informe uma data e hora válidas.',
            ]);
        }

        return $parsed->setTimezone($timezone);
    }

    private function ensureFuture(Carbon $startsAt, Company $company): void
    {
        if ($startsAt->lessThanOrEqualTo(Carbon::now($this->timezone($company)))) {
            throw ValidationException::withMessages([
                'starts_at' => 'O agendamento deve ser para uma data e hora futuras.',
            ]);
        }
    }

    private function validateNotes(mixed $notes): ?string
    {
        if ($notes === null) {
            return null;
        }

        if (! is_string($notes)) {
            throw ValidationException::withMessages([
                'notes' => 'As observações devem ser um texto.',
            ]);
        }

        if (mb_strlen($notes) > 2000) {
            throw ValidationException::withMessages([
                'notes' => 'As observações devem ter no máximo 2000 caracteres.',
            ]);
        }

        return $notes;
    }

    private function validateReason(?string $reason): ?string
    {
        if ($reason !== null && mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'O motivo do cancelamento deve ter no máximo 500 caracteres.',
            ]);
        }

        return $reason;
    }

    private function lockAppointment(Appointment $appointment): Appointment
    {
        return Appointment::query()
            ->whereKey($appointment->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function ensureScheduled(Appointment $appointment, string $message): void
    {
        if ($appointment->status !== AppointmentStatus::Scheduled) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    /**
     * @param  array<int, array{0: Barber|Customer|Service, 1: string, 2: string}>  $resources
     */
    private function ensureAllActive(array $resources): void
    {
        $errors = [];

        foreach ($resources as [$record, $field, $label]) {
            if (! $record->is_active) {
                $errors[$field] = "O {$label} selecionado está inativo.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<int, int|string>  $barberIds
     */
    private function lockBarbers(array $barberIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $barberIds)));
        sort($ids);

        Barber::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function ensureNoConflict(int $barberId, Carbon $startsAt, Carbon $endsAt, ?int $ignoreId = null): void
    {
        $conflict = Appointment::query()
            ->where('barber_id', $barberId)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages([
                'starts_at' => 'Este barbeiro já possui um agendamento nesse horário.',
            ]);
        }
    }
}
