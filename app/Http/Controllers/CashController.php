<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\CompanyRole;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CashController extends Controller
{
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
        $ownBarberId = $ownBarber?->getKey();

        $startUtc = now($timezone)->startOfDay()->utc();
        $endUtc = now($timezone)->endOfDay()->utc();

        $paidOrdersQuery = ServiceOrder::query()
            ->where('status', ServiceOrderStatus::Paid)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->when($isBarber, fn ($query) => $query->where('barber_id', $ownBarberId));

        $ordersCount = (clone $paidOrdersQuery)->count();
        $serviceValue = number_format((float) (clone $paidOrdersQuery)->sum('price'), 2, '.', '');

        $paymentsQuery = Payment::query()
            ->whereBetween('paid_at', [$startUtc, $endUtc])
            ->whereHas('serviceOrder', function ($query) use ($isBarber, $ownBarberId): void {
                $query->where('status', ServiceOrderStatus::Paid)
                    ->when($isBarber, fn ($query) => $query->where('barber_id', $ownBarberId));
            });

        $receivedTotal = number_format((float) (clone $paymentsQuery)->sum('amount'), 2, '.', '');
        $byMethod = (clone $paymentsQuery)
            ->selectRaw('method, SUM(amount) as total')
            ->groupBy('method')
            ->pluck('total', 'method');

        $pendingAppointmentsCount = Appointment::query()
            ->where('status', AppointmentStatus::Scheduled)
            ->where('starts_at', '>=', now($timezone)->format('Y-m-d H:i:s'))
            ->when($isBarber, fn ($query) => $query->where('barber_id', $ownBarberId))
            ->count();

        $recentOrders = ServiceOrder::query()
            ->with(['barber', 'customer', 'payments', 'items'])
            ->when($isBarber, fn ($query) => $query->where('barber_id', $ownBarberId))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        return view('cash.index', [
            'company' => $company,
            'timezone' => $timezone,
            'isBarber' => $isBarber,
            'receivedTotal' => $receivedTotal,
            'ordersCount' => $ordersCount,
            'serviceValue' => $serviceValue,
            'byMethod' => $byMethod,
            'paymentMethods' => PaymentMethod::cases(),
            'pendingAppointmentsCount' => $pendingAppointmentsCount,
            'recentOrders' => $recentOrders,
        ]);
    }
}
