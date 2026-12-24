<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\CompanyRole;
use App\Http\Requests\RescheduleAppointmentRequest;
use App\Http\Requests\StoreAppointmentRequest;
use App\Http\Requests\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Customer;
use App\Models\Service;
use App\Services\AppointmentService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    public function __construct(private readonly AppointmentService $appointments) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Appointment::class);

        $date = $this->stringQuery($request, 'date');
        if (! $this->isValidDateFilter($date)) {
            $date = '';
        }

        $company = app(TenantContext::class)->company();
        $activeRole = $request->attributes->get('active_role');
        $isBarber = $activeRole === CompanyRole::Barber;
        $ownBarber = $isBarber && $company !== null ? $request->user()->barberIn($company) : null;
        abort_if($isBarber && ($ownBarber === null || ! $ownBarber->is_active), 403);

        $barberId = $isBarber
            ? $ownBarber?->getKey()
            : $this->positiveIntQuery($request, 'barber_id');
        $customerId = $this->positiveIntQuery($request, 'customer_id');
        $status = $this->stringQuery($request, 'status');
        $validStatuses = array_map(fn (AppointmentStatus $case) => $case->value, AppointmentStatus::cases());
        if (! in_array($status, $validStatuses, true)) {
            $status = '';
        }

        $appointments = Appointment::query()
            ->with(['barber', 'customer', 'service'])
            ->when($date !== '', fn ($query) => $query->whereDate('starts_at', $date))
            ->when($barberId !== null, fn ($query) => $query->where('barber_id', $barberId))
            ->when($customerId !== null, fn ($query) => $query->where('customer_id', $customerId))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        return view('appointments.index', [
            'appointments' => $appointments,
            'barbers' => $isBarber ? collect([$ownBarber]) : Barber::query()->orderBy('name')->get(),
            'customers' => Customer::query()->orderBy('name')->get(),
            'statuses' => AppointmentStatus::cases(),
            'canManage' => $activeRole?->canManageOperations() ?? false,
            'isBarber' => $isBarber,
            'filters' => [
                'date' => $date,
                'barber_id' => $barberId,
                'customer_id' => $customerId,
                'status' => $status,
            ],
        ]);
    }

    private function stringQuery(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : '';
    }

    private function positiveIntQuery(Request $request, string $key): ?int
    {
        $value = $request->query($key);

        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || ! ctype_digit($value)) {
            return null;
        }

        $intValue = (int) $value;

        return $intValue > 0 ? $intValue : null;
    }

    private function isValidDateFilter(string $date): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches) !== 1) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }

    public function create(): View
    {
        Gate::authorize('create', Appointment::class);

        return view('appointments.create', [
            'barbers' => Barber::query()->where('is_active', true)->orderBy('name')->get(),
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(),
            'services' => Service::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(StoreAppointmentRequest $request): RedirectResponse
    {
        /** @var array{barber_id: int|string, customer_id: int|string, service_id: int|string, starts_at: string, notes?: string|null} $data */
        $data = $request->validated();

        $appointment = $this->appointments->create($data);

        return redirect()
            ->route('appointments.show', $appointment)
            ->with('status', 'Agendamento criado com sucesso.');
    }

    public function show(Appointment $appointment): View
    {
        Gate::authorize('view', $appointment);

        $appointment->load(['barber', 'customer', 'service']);

        return view('appointments.show', ['appointment' => $appointment]);
    }

    public function edit(Appointment $appointment): View
    {
        Gate::authorize('update', $appointment);
        abort_unless($appointment->status === AppointmentStatus::Scheduled, 403);

        return view('appointments.edit', [
            'appointment' => $appointment,
            'barbers' => Barber::query()->orderBy('name')->get(),
            'customers' => Customer::query()->orderBy('name')->get(),
            'services' => Service::query()->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validated();

        if ($request->isMethod('put') && ! array_key_exists('notes', $data)) {
            $data['notes'] = null;
        }

        $this->appointments->update($appointment, $data);

        return redirect()
            ->route('appointments.show', $appointment)
            ->with('status', 'Agendamento atualizado com sucesso.');
    }

    public function reschedule(RescheduleAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->appointments->reschedule($appointment, (string) $request->validated('starts_at'));

        return redirect()
            ->route('appointments.show', $appointment)
            ->with('status', 'Agendamento reagendado com sucesso.');
    }

    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        Gate::authorize('update', $appointment);

        $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'reason.max' => 'O motivo do cancelamento deve ter no máximo 500 caracteres.',
        ]);

        $wasCancelled = $appointment->status === AppointmentStatus::Cancelled;

        $this->appointments->cancel($appointment, $request->string('reason')->toString() ?: null);

        return redirect()
            ->route('appointments.show', $appointment)
            ->with(
                'status',
                $wasCancelled ? 'Agendamento já estava cancelado.' : 'Agendamento cancelado com sucesso.',
            );
    }
}
