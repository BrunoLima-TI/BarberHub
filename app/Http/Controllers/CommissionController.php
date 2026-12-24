<?php

namespace App\Http\Controllers;

use App\Enums\CommissionStatus;
use App\Enums\CompanyRole;
use App\Models\Barber;
use App\Models\Commission;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CommissionController extends Controller
{
    public function index(Request $request, TenantContext $context): View
    {
        Gate::authorize('viewAny', Commission::class);

        $company = $context->company();
        abort_if($company === null, 403);

        $timezone = $company->timezone ?: (string) config('app.timezone');
        $activeRole = $request->attributes->get('active_role');
        $isBarber = $activeRole === CompanyRole::Barber;
        $ownBarber = $isBarber ? $request->user()->barberIn($company) : null;
        abort_if($isBarber && ($ownBarber === null || ! $ownBarber->is_active), 403);

        $dateFrom = $this->stringQuery($request, 'date_from');
        if (! $this->isValidDateFilter($dateFrom)) {
            $dateFrom = '';
        }

        $dateTo = $this->stringQuery($request, 'date_to');
        if (! $this->isValidDateFilter($dateTo)) {
            $dateTo = '';
        }

        $barberId = $isBarber ? $ownBarber?->getKey() : $this->positiveIntQuery($request, 'barber_id');
        $serviceId = $this->positiveIntQuery($request, 'service_id');
        $status = $this->stringQuery($request, 'status');
        if (! in_array($status, array_column(CommissionStatus::cases(), 'value'), true)) {
            $status = '';
        }

        $sortOptions = [
            'created_desc' => ['created_at', 'desc'],
            'created_asc' => ['created_at', 'asc'],
            'amount_desc' => ['amount', 'desc'],
            'amount_asc' => ['amount', 'asc'],
        ];
        $requestedSort = $this->stringQuery($request, 'sort');
        $sort = array_key_exists($requestedSort, $sortOptions) ? $requestedSort : 'created_desc';
        [$sortColumn, $sortDirection] = $sortOptions[$sort];

        $baseQuery = Commission::query()
            ->when($dateFrom !== '', function ($query) use ($dateFrom, $timezone): void {
                $start = Carbon::createFromFormat('!Y-m-d', $dateFrom, $timezone)->startOfDay()->utc();
                $query->where('created_at', '>=', $start);
            })
            ->when($dateTo !== '', function ($query) use ($dateTo, $timezone): void {
                $end = Carbon::createFromFormat('!Y-m-d', $dateTo, $timezone)->endOfDay()->utc();
                $query->where('created_at', '<=', $end);
            })
            ->when($barberId !== null, fn ($query) => $query->where('barber_id', $barberId))
            ->when($serviceId !== null, fn ($query) => $query->where('service_id', $serviceId));

        $pendingTotal = number_format((float) (clone $baseQuery)->where('status', CommissionStatus::Pending)->sum('amount'), 2, '.', '');
        $cancelledTotal = number_format((float) (clone $baseQuery)->where('status', CommissionStatus::Cancelled)->sum('amount'), 2, '.', '');
        $pendingCount = (clone $baseQuery)->where('status', CommissionStatus::Pending)->count();

        $serviceBreakdown = (clone $baseQuery)
            ->where('status', CommissionStatus::Pending)
            ->selectRaw('service_id, service_name, SUM(amount) as total, COUNT(*) as qty')
            ->groupBy('service_id', 'service_name')
            ->orderByDesc('total')
            ->get();

        $commissions = (clone $baseQuery)
            ->with(['barber', 'service', 'serviceOrder'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderBy($sortColumn, $sortDirection)
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->withQueryString();

        return view('commissions.index', [
            'commissions' => $commissions,
            'barbers' => $isBarber ? collect([$ownBarber]) : Barber::query()->orderBy('name')->get(),
            'statuses' => CommissionStatus::cases(),
            'isBarber' => $isBarber,
            'timezone' => $timezone,
            'pendingTotal' => $pendingTotal,
            'cancelledTotal' => $cancelledTotal,
            'pendingCount' => $pendingCount,
            'serviceBreakdown' => $serviceBreakdown,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'barber_id' => $barberId,
                'service_id' => $serviceId,
                'status' => $status,
                'sort' => $sort,
            ],
        ]);
    }

    public function show(Commission $commission): View
    {
        Gate::authorize('view', $commission);

        $commission->load(['barber', 'service', 'serviceOrder', 'serviceOrderItem', 'rule']);
        $timezone = $commission->company?->timezone ?: (string) config('app.timezone');

        return view('commissions.show', [
            'commission' => $commission,
            'timezone' => $timezone,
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
}
