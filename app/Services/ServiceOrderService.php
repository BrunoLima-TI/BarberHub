<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Regras centrais do Caixa/Atendimentos. Reutilizável por controllers web e
 * futura API. Sempre opera dentro de um TenantContext ativo.
 */
class ServiceOrderService
{
    private const MAX_SERVICES = 10;

    private const MAX_TOTAL_DURATION_MINUTES = 1440;

    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly CommissionService $commissions,
    ) {}

    /**
     * Conclui um agendamento e registra o atendimento financeiro de forma
     * atômica e idempotente (um atendimento por agendamento).
     *
     * @param  array<int, mixed>  $payments
     */
    public function concludeFromAppointment(Appointment $appointment, array $payments, ?string $notes = null): ServiceOrder
    {
        return DB::transaction(function () use ($appointment, $payments, $notes): ServiceOrder {
            $this->company();
            $wasCompleted = $appointment->status === AppointmentStatus::Completed;

            $lockedAppointment = $this->appointments->complete($appointment);

            $existing = ServiceOrder::query()
                ->where('appointment_id', $lockedAppointment->getKey())
                ->first();

            if ($existing !== null) {
                if ($existing->status === ServiceOrderStatus::Cancelled) {
                    throw ValidationException::withMessages([
                        'status' => 'O atendimento deste agendamento foi estornado e não pode ser concluído novamente.',
                    ]);
                }

                return $existing->load('items');
            }

            if ($wasCompleted) {
                throw ValidationException::withMessages([
                    'status' => 'Agendamento já concluído sem atendimento registrado.',
                ]);
            }

            $service = Service::query()->findOrFail($lockedAppointment->service_id);
            $notes = $this->validateNotes($notes);
            $validatedPayments = $this->validatePayments($payments, (string) $lockedAppointment->price);

            $order = new ServiceOrder;
            $order->fill([
                'appointment_id' => $lockedAppointment->getKey(),
                'barber_id' => $lockedAppointment->barber_id,
                'customer_id' => $lockedAppointment->customer_id,
                'service_id' => $lockedAppointment->service_id,
                'service_name' => $service->name,
                'notes' => $notes,
            ]);
            $order->forceFill([
                'price' => $lockedAppointment->price,
                'duration_minutes' => $lockedAppointment->duration_minutes,
                'status' => ServiceOrderStatus::Paid,
            ]);
            $order->save();

            $this->createItem(
                $order,
                $service,
                (string) $lockedAppointment->price,
                (int) $lockedAppointment->duration_minutes,
            );
            $this->createPayments($order, $validatedPayments);
            $order->load('items');
            $this->commissions->generateForOrder($order);

            return $order->refresh()->load('items');
        });
    }

    /**
     * Atendimento avulso sem agendamento (entidade própria, 1..N serviços).
     *
     * @param  array<string, mixed>  $data
     */
    public function createWalkIn(array $data): ServiceOrder
    {
        $idempotencyKey = isset($data['idempotency_key']) && is_string($data['idempotency_key'])
            ? trim($data['idempotency_key'])
            : null;
        if ($idempotencyKey === '') {
            $idempotencyKey = null;
        }

        $this->company();

        $idempotencyHash = $idempotencyKey !== null ? $this->buildIdempotencyHash($data, $idempotencyKey) : null;

        if ($idempotencyKey !== null) {
            $existing = ServiceOrder::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $this->resolveIdempotentOrder($existing, $idempotencyHash, $data);
            }
        }

        try {
            return DB::transaction(function () use ($data, $idempotencyKey, $idempotencyHash): ServiceOrder {
                $this->company();

                if ($idempotencyKey !== null) {
                    $existing = ServiceOrder::query()->where('idempotency_key', $idempotencyKey)->first();
                    if ($existing !== null) {
                        return $this->resolveIdempotentOrder($existing, $idempotencyHash, $data);
                    }
                }

                $barber = Barber::query()->findOrFail($data['barber_id']);
                $customer = null;

                if (! empty($data['customer_id'])) {
                    $customer = Customer::query()->findOrFail($data['customer_id']);
                }

                $errors = [];
                if (! $barber->is_active) {
                    $errors['barber_id'] = 'O barbeiro selecionado está inativo.';
                }
                if ($customer !== null && ! $customer->is_active) {
                    $errors['customer_id'] = 'O cliente selecionado está inativo.';
                }

                $services = $this->resolveServices($data, $errors);

                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }

                $items = [];
                $totalCents = 0;
                $totalDuration = 0;

                if (count($services) > self::MAX_SERVICES) {
                    throw ValidationException::withMessages([
                        'services' => 'Selecione no máximo '.self::MAX_SERVICES.' serviços por atendimento.',
                    ]);
                }

                foreach ($services as $entry) {
                    $service = $entry['service'];
                    $cents = $this->toCents((string) $service->price);
                    $totalCents += $cents;
                    $totalDuration += (int) $service->duration_minutes;
                    $items[] = [
                        'service' => $service,
                        'price' => (string) $service->price,
                        'duration' => (int) $service->duration_minutes,
                    ];
                }

                if ($totalDuration > self::MAX_TOTAL_DURATION_MINUTES) {
                    throw ValidationException::withMessages([
                        'services' => 'A duração total do atendimento não pode exceder '.self::MAX_TOTAL_DURATION_MINUTES.' minutos.',
                    ]);
                }

                if ($totalCents <= 0) {
                    throw ValidationException::withMessages([
                        'services' => 'O valor total do atendimento deve ser maior que zero.',
                    ]);
                }

                if ($totalCents > 9999999999) {
                    throw ValidationException::withMessages([
                        'services' => 'O valor total do atendimento excede o limite permitido.',
                    ]);
                }

                $totalPrice = $this->formatCents($totalCents);
                $notes = $this->validateNotes($data['notes'] ?? null);
                $validatedPayments = $this->validatePayments($data['payments'] ?? [], $totalPrice);

                $firstService = $items[0]['service'];

                $order = new ServiceOrder;
                $order->fill([
                    'barber_id' => $barber->getKey(),
                    'customer_id' => $customer?->getKey(),
                    'service_id' => $firstService->getKey(),
                    'service_name' => $firstService->name,
                    'notes' => $notes,
                ]);
                $order->forceFill([
                    'price' => $totalPrice,
                    'duration_minutes' => $totalDuration,
                    'status' => ServiceOrderStatus::Paid,
                    'idempotency_key' => $idempotencyKey,
                    'idempotency_hash' => $idempotencyHash,
                ]);
                $order->save();

                foreach ($items as $item) {
                    $this->createItem(
                        $order,
                        $item['service'],
                        $item['price'],
                        $item['duration'],
                    );
                }

                $this->createPayments($order, $validatedPayments);
                $order->load('items');
                $this->commissions->generateForOrder($order);

                return $order->refresh()->load('items');
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($idempotencyKey !== null) {
                $existing = ServiceOrder::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing !== null) {
                    return $this->resolveIdempotentOrder($existing, $idempotencyHash, $data);
                }
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function buildIdempotencyHash(array $data, string $idempotencyKey): string
    {
        $usingList = isset($data['services']) && is_array($data['services']) && $data['services'] !== [];
        $rawServices = $usingList
            ? array_values($data['services'])
            : (isset($data['service_id']) && $data['service_id'] !== null ? [$data['service_id']] : []);

        $serviceIds = [];
        foreach ($rawServices as $entry) {
            $id = is_array($entry) ? ($entry['service_id'] ?? null) : $entry;
            $serviceIds[] = is_numeric($id) ? (int) $id : 0;
        }
        sort($serviceIds);

        $rawPayments = isset($data['payments']) && is_array($data['payments']) ? $data['payments'] : [];
        $payments = [];
        foreach ($rawPayments as $payment) {
            if (! is_array($payment)) {
                continue;
            }

            $method = $payment['method'] ?? '';
            $amount = $payment['amount'] ?? '';
            $method = is_string($method) ? $method : '';
            $amount = is_string($amount) || is_int($amount) || is_float($amount) ? (string) $amount : '';
            $payments[] = [$method, $amount];
        }
        usort($payments, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $payload = [
            'key' => $idempotencyKey,
            'actor' => isset($data['idempotency_actor_id']) ? (int) $data['idempotency_actor_id'] : null,
            'barber_id' => (int) ($data['barber_id'] ?? 0),
            'customer_id' => ! empty($data['customer_id']) ? (int) $data['customer_id'] : null,
            'services' => $serviceIds,
            'payments' => $payments,
            'notes' => isset($data['notes']) && is_string($data['notes']) ? $data['notes'] : null,
        ];

        return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveIdempotentOrder(ServiceOrder $existing, string $hash, array $data): ServiceOrder
    {
        if ($existing->status === ServiceOrderStatus::Cancelled) {
            throw ValidationException::withMessages([
                'status' => 'O atendimento já foi estornado e não pode ser reutilizado.',
            ]);
        }

        if ($existing->idempotency_hash === null) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Esta chave de idempotência já foi utilizada e não pode ser reutilizada.',
            ]);
        }

        if (! hash_equals($existing->idempotency_hash, $hash)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Esta chave de idempotência já foi utilizada com dados diferentes.',
            ]);
        }

        return $existing->load('items');
    }

    /**
     * Estorna/cancela um atendimento preservando o histórico financeiro.
     */
    public function cancel(ServiceOrder $serviceOrder, ?string $reason = null): ServiceOrder
    {
        return DB::transaction(function () use ($serviceOrder, $reason): ServiceOrder {
            $this->company();

            $locked = ServiceOrder::query()
                ->whereKey($serviceOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === ServiceOrderStatus::Cancelled) {
                $this->commissions->cancelForOrder($locked, $locked->cancellation_reason);

                return $locked;
            }

            if ($locked->status !== ServiceOrderStatus::Paid) {
                throw ValidationException::withMessages([
                    'status' => 'Somente atendimentos pagos podem ser estornados.',
                ]);
            }

            $reason = $reason !== null ? trim($reason) : null;
            if ($reason === null || $reason === '') {
                throw ValidationException::withMessages([
                    'reason' => 'Informe o motivo do estorno.',
                ]);
            }
            if (mb_strlen($reason) > 500) {
                throw ValidationException::withMessages([
                    'reason' => 'O motivo do estorno deve ter no máximo 500 caracteres.',
                ]);
            }

            $locked->forceFill([
                'status' => ServiceOrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
            $locked->save();

            $this->commissions->cancelForOrder($locked, $reason);

            return $locked->refresh();
        });
    }

    private function company(): Company
    {
        $company = app(TenantContext::class)->company();

        if ($company === null) {
            throw new LogicException('Contexto de empresa ativo é obrigatório para operações de Caixa.');
        }

        return $company;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $errors
     * @return array<int, array{service: Service}>
     */
    private function resolveServices(array $data, array &$errors = []): array
    {
        $usingList = isset($data['services']) && is_array($data['services']) && $data['services'] !== [];
        $raw = $usingList
            ? array_values($data['services'])
            : (isset($data['service_id']) && $data['service_id'] !== null ? [$data['service_id']] : []);

        if ($raw === []) {
            $errors[$usingList ? 'services' : 'service_id'] = 'Selecione ao menos um serviço.';

            return [];
        }

        $resolved = [];
        $seen = [];

        foreach ($raw as $index => $entry) {
            $id = is_array($entry) ? ($entry['service_id'] ?? null) : $entry;
            $field = $usingList ? "services.{$index}" : 'service_id';

            if ($id === null || ! is_numeric($id)) {
                $errors[$field] = 'Serviço inválido.';

                continue;
            }

            $service = Service::query()->find((int) $id);

            if ($service === null) {
                $errors[$field] = 'Serviço não encontrado na empresa ativa.';

                continue;
            }

            if (isset($seen[$service->getKey()])) {
                $errors[$field] = 'Serviço duplicado no atendimento.';

                continue;
            }

            if (! $service->is_active) {
                $errors[$field] = 'O serviço selecionado está inativo.';

                continue;
            }

            $seen[$service->getKey()] = true;
            $resolved[] = ['service' => $service];
        }

        return $resolved;
    }

    private function createItem(ServiceOrder $order, Service $service, string $price, int $duration): void
    {
        $item = new ServiceOrderItem;
        $item->fill([
            'service_order_id' => $order->getKey(),
            'service_id' => $service->getKey(),
        ]);
        $item->forceFill([
            'service_name' => $service->name,
            'price' => $price,
            'duration_minutes' => $duration,
        ]);
        $item->save();
    }

    private function validateNotes(?string $notes): ?string
    {
        if ($notes === null) {
            return null;
        }

        if (mb_strlen($notes) > 2000) {
            throw ValidationException::withMessages([
                'notes' => 'As observações devem ter no máximo 2000 caracteres.',
            ]);
        }

        return $notes;
    }

    /**
     * @param  array<int, mixed>  $payments
     * @return array<int, array{method: PaymentMethod, amount: string}>
     */
    private function validatePayments(array $payments, string $expectedAmount): array
    {
        if ($payments === []) {
            throw ValidationException::withMessages([
                'payments' => 'Informe ao menos uma forma de pagamento.',
            ]);
        }

        if (count($payments) > 4) {
            throw ValidationException::withMessages([
                'payments' => 'Informe no máximo 4 formas de pagamento.',
            ]);
        }

        $errors = [];
        $normalized = [];
        $seenMethods = [];
        $sumCents = 0;

        foreach (array_values($payments) as $index => $payment) {
            if (! is_array($payment)) {
                $errors["payments.{$index}"] = 'Pagamento inválido.';

                continue;
            }

            $methodRaw = $payment['method'] ?? null;
            $method = $methodRaw instanceof PaymentMethod
                ? $methodRaw
                : PaymentMethod::tryFrom(is_string($methodRaw) ? $methodRaw : '');

            if ($method === null) {
                $errors["payments.{$index}.method"] = 'Forma de pagamento inválida.';

                continue;
            }

            if (isset($seenMethods[$method->value])) {
                $errors["payments.{$index}.method"] = 'Forma de pagamento duplicada.';

                continue;
            }
            $seenMethods[$method->value] = true;

            $amountRaw = $payment['amount'] ?? null;
            if (! is_string($amountRaw) && ! is_int($amountRaw) && ! is_float($amountRaw)) {
                $errors["payments.{$index}.amount"] = 'Valor inválido.';

                continue;
            }

            $amount = trim((string) $amountRaw);
            if (preg_match('/^\d+(\.\d{1,2})?$/', $amount) !== 1) {
                $errors["payments.{$index}.amount"] = 'Valor inválido (use até 2 casas decimais).';

                continue;
            }

            $cents = $this->toCents($amount);
            if ($cents <= 0) {
                $errors["payments.{$index}.amount"] = 'O valor deve ser maior que zero.';

                continue;
            }

            $sumCents += $cents;
            $normalized[] = ['method' => $method, 'amount' => $amount];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($sumCents !== $this->toCents($expectedAmount)) {
            throw ValidationException::withMessages([
                'payments' => 'A soma dos pagamentos deve ser igual ao valor total do atendimento.',
            ]);
        }

        return $normalized;
    }

    /**
     * @param  array<int, array{method: PaymentMethod, amount: string}>  $payments
     */
    private function createPayments(ServiceOrder $order, array $payments): void
    {
        foreach ($payments as $payment) {
            $record = new Payment;
            $record->fill([
                'service_order_id' => $order->getKey(),
                'method' => $payment['method'],
                'amount' => $payment['amount'],
            ]);
            $record->forceFill(['paid_at' => now()]);
            $record->save();
        }
    }

    private function toCents(string $amount): int
    {
        $parts = explode('.', $amount, 2);
        $whole = ltrim($parts[0], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = isset($parts[1]) ? str_pad(substr($parts[1], 0, 2), 2, '0') : '00';

        if (strlen($whole) > 10) {
            return PHP_INT_MAX;
        }

        return ((int) $whole) * 100 + (int) $fraction;
    }

    private function formatCents(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
