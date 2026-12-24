<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\CompanyRole;
use App\Enums\ServiceOrderStatus;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, TenantContext $context): View
    {
        $company = $context->company();

        abort_if($company === null, 403);

        $role = $request->user()->roleIn($company);
        $timezone = $company->timezone ?: (string) config('app.timezone');
        $nowLocal = now($timezone)->format('Y-m-d H:i:s');

        $canViewFinancials = $role?->canManageOperations() ?? false;
        $isBarber = $role === CompanyRole::Barber;
        $ownBarber = $isBarber ? $request->user()->barberIn($company) : null;
        abort_if($isBarber && ($ownBarber === null || ! $ownBarber->is_active), 403);
        $ownBarberId = $ownBarber?->getKey();

        $upcomingQuery = Appointment::query()
            ->where('status', AppointmentStatus::Scheduled)
            ->where('starts_at', '>=', $nowLocal);

        if ($isBarber) {
            if ($ownBarberId === null) {
                $upcomingQuery->whereRaw('1 = 0');
            } else {
                $upcomingQuery->where('barber_id', $ownBarberId);
            }
        }

        $upcomingCount = (clone $upcomingQuery)->count();
        $upcomingAppointments = (clone $upcomingQuery)
            ->with(['customer', 'barber', 'service'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(5)
            ->get();

        $showFinancials = $canViewFinancials || ($isBarber && $ownBarberId !== null);
        $todayReceived = '0.00';
        $todayOrdersCount = 0;
        $todayServiceValue = '0.00';
        $paymentBreakdown = collect();

        if ($showFinancials) {
            $startUtc = now($timezone)->startOfDay()->utc();
            $endUtc = now($timezone)->endOfDay()->utc();

            $paidOrdersQuery = ServiceOrder::query()
                ->where('status', ServiceOrderStatus::Paid)
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->when($isBarber, fn ($query) => $query->where('barber_id', $ownBarberId));

            $todayOrdersCount = (clone $paidOrdersQuery)->count();
            $todayServiceValue = number_format((float) (clone $paidOrdersQuery)->sum('price'), 2, '.', '');

            $paymentsQuery = Payment::query()
                ->whereBetween('paid_at', [$startUtc, $endUtc])
                ->whereHas('serviceOrder', function ($query) use ($isBarber, $ownBarberId): void {
                    $query->where('status', ServiceOrderStatus::Paid)
                        ->when($isBarber, fn ($query) => $query->where('barber_id', $ownBarberId));
                });

            $todayReceived = number_format((float) (clone $paymentsQuery)->sum('amount'), 2, '.', '');
            $paymentBreakdown = (clone $paymentsQuery)
                ->selectRaw('method, SUM(amount) as total')
                ->groupBy('method')
                ->pluck('total', 'method');
        }

        return view('dashboard', [
            'company' => $company,
            'role' => $role,
            'membersCount' => $company->memberships()->count(),
            'upcomingCount' => $upcomingCount,
            'upcomingAppointments' => $upcomingAppointments,
            'canViewFinancials' => $canViewFinancials,
            'showFinancials' => $showFinancials,
            'isBarberScope' => $isBarber,
            'todayReceived' => $todayReceived,
            'todayOrdersCount' => $todayOrdersCount,
            'todayServiceValue' => $todayServiceValue,
            'paymentBreakdown' => $paymentBreakdown,
        ]);
    }
}
