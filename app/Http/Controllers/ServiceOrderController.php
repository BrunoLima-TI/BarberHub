<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\CompanyRole;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Http\Requests\CancelServiceOrderRequest;
use App\Http\Requests\ConcludeAppointmentRequest;
use App\Http\Requests\StoreServiceOrderRequest;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Services\ServiceOrderService;
use App\Support\SearchPattern;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ServiceOrderController extends Controller
{
    public function __construct(private readonly ServiceOrderService $serviceOrders) {}

    public function index(Request $request, TenantContext $context): View
    {
        Gate::authorize('viewAny', ServiceOrder::class);

        $company = $context->company();
        abort_if($company === null, 403);

        $timezone = $company->timezone ?: (string) config('app.timezone');
        $activeRole = $request->attributes->get('active_role');
        $isBarber = $activeRole === CompanyRole::Barber;
        $ownBarber = $isBarber ? $request->user()->barberIn($company) : null;
        abort_if($isBarber && $ownBarber === null, 403);

        $dateFrom = $this->stringQuery($request, 'date_from');
        if (! $this->isValidDateFilter($dateFrom)) {
            $dateFrom = '';
        }

        $dateTo = $this->stringQuery($request, 'date_to');
        if (! $this->isValidDateFilter($dateTo)) {
            $dateTo = '';
        }

        $barberId = $isBarber
            ? ($ownBarber?->getKey())
            : $this->positiveIntQuery($request, 'barber_id');
        $customerId = $this->positiveIntQuery($request, 'customer_id');

        $methodFilter = $this->stringQuery($request, 'method');
        $validMethods = array_column(PaymentMethod::cases(), 'value');
        if (! in_array($methodFilter, $validMethods, true)) {
            $methodFilter = '';
        }

        $statusFilter = $this->stringQuery($request, 'status');
        $validStatuses = array_column(ServiceOrderStatus::cases(), 'value');
        if (! in_array($statusFilter, $validStatuses, true)) {
            $statusFilter = '';
        }

        $search = mb_substr($this->stringQuery($request, 'search'), 0, 100);

        $sortOptions = [
            'created_desc' => ['created_at', 'desc'],
            'created_asc' => ['created_at', 'asc'],
            'price_desc' => ['price', 'desc'],
            'price_asc' => ['price', 'asc'],
        ];
        $requestedSort = $this->stringQuery($request, 'sort');
        $sort = array_key_exists($requestedSort, $sortOptions) ? $requestedSort : 'created_desc';
        [$sortColumn, $sortDirection] = $sortOptions[$sort];

        $orders = ServiceOrder::query()
            ->with(['barber', 'customer', 'payments', 'items'])
            ->when($dateFrom !== '', function ($query) use ($dateFrom, $timezone): void {
                $start = Carbon::createFromFormat('!Y-m-d', $dateFrom, $timezone)->startOfDay()->utc();
                $query->where('created_at', '>=', $start);
            })
            ->when($dateTo !== '', function ($query) use ($dateTo, $timezone): void {
                $end = Carbon::createFromFormat('!Y-m-d', $dateTo, $timezone)->endOfDay()->utc();
                $query->where('created_at', '<=', $end);
            })
            ->when($barberId !== null, fn ($query) => $query->where('barber_id', $barberId))
            ->when($customerId !== null, fn ($query) => $query->where('customer_id', $customerId))
            ->when($methodFilter !== '', fn ($query) => $query->whereHas('payments', fn ($query) => $query->where('method', $methodFilter)))
            ->when($statusFilter !== '', fn ($query) => $query->where('status', $statusFilter))
            ->when($search !== '', function ($query) use ($search): void {
                $like = SearchPattern::contains($search);

                $query->where(function ($query) use ($like): void {
                    $query->where('service_name', 'ilike', $like)
                        ->orWhereHas('customer', fn ($query) => $query->where('name', 'ilike', $like))
                        ->orWhereHas('barber', fn ($query) => $query->where('name', 'ilike', $like));
                });
            })
            ->orderBy($sortColumn, $sortDirection)
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->withQueryString();

        return view('cash.orders.index', [
            'orders' => $orders,
            'barbers' => $isBarber ? collect([$ownBarber]) : Barber::query()->orderBy('name')->get(),
            'customers' => Customer::query()->orderBy('name')->get(),
            'paymentMethods' => PaymentMethod::cases(),
            'statuses' => ServiceOrderStatus::cases(),
            'timezone' => $timezone,
            'isBarber' => $isBarber,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'barber_id' => $barberId,
                'customer_id' => $customerId,
                'method' => $methodFilter,
                'status' => $statusFilter,
                'search' => $search,
                'sort' => $sort,
            ],
        ]);
    }

    public function create(Request $request, TenantContext $context): View|RedirectResponse
    {
        Gate::authorize('create', ServiceOrder::class);

        $company = $context->company();
        abort_if($company === null, 403);

        $activeRole = $request->attributes->get('active_role');
        $isBarber = $activeRole === CompanyRole::Barber;
        $ownBarber = $isBarber ? $request->user()->barberIn($company) : null;
        abort_if($isBarber && $ownBarber === null, 403);

        $appointmentId = $this->positiveIntQuery($request, 'appointment_id');

        if ($appointmentId !== null) {
            $appointment = Appointment::query()
                ->with(['barber', 'customer', 'service'])
                ->findOrFail($appointmentId);

            Gate::authorize('conclude', $appointment);

            if ($appointment->status !== AppointmentStatus::Scheduled) {
                return redirect()
                    ->route('appointments.show', $appointment)
                    ->with('status', 'Este agendamento não está disponível para conclusão.');
            }

            return view('cash.orders.create', [
                'appointment' => $appointment,
                'paymentMethods' => PaymentMethod::cases(),
                'isBarber' => $isBarber,
                'ownBarber' => $ownBarber,
                'availableAppointments' => collect(),
            ]);
        }

        $timezone = $company->timezone ?: (string) config('app.timezone');
        $availableAppointments = Appointment::query()
            ->with(['customer', 'barber', 'service'])
            ->where('status', AppointmentStatus::Scheduled)
            ->where('starts_at', '>=', now($timezone)->format('Y-m-d H:i:s'))
            ->when($isBarber, fn ($query) => $query->where('barber_id', $ownBarber?->getKey()))
            ->orderBy('starts_at')
            ->limit(30)
            ->get();

        $barbers = $isBarber
            ? collect()
            : Barber::query()->where('is_active', true)->orderBy('name')->get();
        $hasInactiveBarbers = ! $isBarber
            && $barbers->isEmpty()
            && Barber::query()->where('is_active', false)->exists();

        return view('cash.orders.create', [
            'appointment' => null,
            'paymentMethods' => PaymentMethod::cases(),
            'barbers' => $barbers,
            'hasInactiveBarbers' => $hasInactiveBarbers,
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(),
            'services' => Service::query()->where('is_active', true)->orderBy('name')->get(),
            'availableAppointments' => $availableAppointments,
            'isBarber' => $isBarber,
            'ownBarber' => $ownBarber,
        ]);
    }

    public function store(StoreServiceOrderRequest $request, TenantContext $context): RedirectResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validated();

        $activeRole = $request->attributes->get('active_role');

        if ($activeRole === CompanyRole::Barber) {
            $company = $context->company();
            abort_if($company === null, 403);

            $barber = $request->user()->barberIn($company);
            abort_if($barber === null || ! $barber->is_active, 403);

            if (! empty($data['barber_id']) && (int) $data['barber_id'] !== $barber->getKey()) {
                throw ValidationException::withMessages([
                    'barber_id' => 'Você só pode registrar atendimentos para si mesmo.',
                ]);
            }

            $data['barber_id'] = $barber->getKey();
        }

        $data['idempotency_actor_id'] = $request->user()->getKey();

        $this->serviceOrders->createWalkIn($data);

        return redirect()
            ->route('cash.orders.create')
            ->with('status', 'Atendimento registrado com sucesso!');
    }

    public function conclude(ConcludeAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        /** @var array<int, mixed> $payments */
        $payments = $request->validated('payments');

        $this->serviceOrders->concludeFromAppointment(
            $appointment,
            $payments,
            $request->validated('notes'),
        );

        return redirect()
            ->route('cash.orders.create')
            ->with('status', 'Atendimento concluído e registrado com sucesso!');
    }

    public function show(ServiceOrder $serviceOrder): View
    {
        Gate::authorize('view', $serviceOrder);

        $serviceOrder->load(['barber', 'customer', 'service', 'payments', 'items', 'appointment']);

        return view('cash.orders.show', [
            'order' => $serviceOrder,
            'timezone' => $serviceOrder->company?->timezone ?: (string) config('app.timezone'),
        ]);
    }

    public function cancel(CancelServiceOrderRequest $request, ServiceOrder $serviceOrder): RedirectResponse
    {
        Gate::authorize('cancel', $serviceOrder);

        $wasCancelled = $serviceOrder->status === ServiceOrderStatus::Cancelled;

        $this->serviceOrders->cancel($serviceOrder, (string) $request->validated('reason'));

        return redirect()
            ->route('cash.orders.show', $serviceOrder)
            ->with(
                'status',
                $wasCancelled ? 'Atendimento já estava estornado.' : 'Estorno registrado com sucesso.',
            );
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
}
