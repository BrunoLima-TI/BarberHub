<?php

namespace App\Services;

use App\Enums\CommissionStatus;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Models\Barber;
use App\Models\Commission;
use App\Models\Company;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

class ReportService
{
    /**
     * @var array<string, string>
     */
    public const PERIODS = [
        'today' => 'Hoje',
        '7d' => 'Últimos 7 dias',
        '30d' => 'Últimos 30 dias',
        'this_month' => 'Este mês',
        'last_month' => 'Mês anterior',
        'custom' => 'Personalizado',
    ];

    /**
     * @var array<string, string>
     */
    public const GROUPS = [
        'day' => 'Por dia',
        'week' => 'Por semana',
        'month' => 'Por mês',
    ];

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function resolveFilters(array $query, Company $company, ?Barber $forcedBarber = null): array
    {
        $timezone = $company->timezone ?: (string) config('app.timezone');
        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            $timezone = (string) config('app.timezone');
        }
        $period = $this->stringValue($query['period'] ?? null);

        if (! array_key_exists($period, self::PERIODS)) {
            $period = '30d';
        }

        $error = null;
        $fromRaw = '';
        $toRaw = '';
        $today = now($timezone)->startOfDay();

        if ($period === 'custom') {
            $fromRaw = $this->stringValue($query['date_from'] ?? null);
            $toRaw = $this->stringValue($query['date_to'] ?? null);

            if (! $this->isValidDate($fromRaw) || ! $this->isValidDate($toRaw)) {
                $error = 'Período personalizado inválido. Informe datas válidas no formato AAAA-MM-DD.';
                $period = '30d';
            } else {
                $from = Carbon::createFromFormat('!Y-m-d', $fromRaw, $timezone)->startOfDay();
                $to = Carbon::createFromFormat('!Y-m-d', $toRaw, $timezone)->startOfDay();

                if ($from->gt($to)) {
                    $error = 'A data inicial deve ser anterior ou igual à data final.';
                    $period = '30d';
                } elseif ((int) $from->diffInDays($to) + 1 > 366) {
                    $error = 'O período personalizado pode ter no máximo 366 dias.';
                    $period = '30d';
                }
            }
        }

        if ($period === 'custom' && $error === null) {
            $start = Carbon::createFromFormat('!Y-m-d', $fromRaw, $timezone)->startOfDay();
            $end = Carbon::createFromFormat('!Y-m-d', $toRaw, $timezone)->endOfDay();
        } else {
            [$start, $end] = match ($period) {
                'today' => [$today->copy(), $today->copy()->endOfDay()],
                '7d' => [$today->copy()->subDays(6), $today->copy()->endOfDay()],
                'this_month' => [$today->copy()->startOfMonth(), $today->copy()->endOfDay()],
                'last_month' => [
                    $today->copy()->subMonthNoOverflow()->startOfMonth(),
                    $today->copy()->subMonthNoOverflow()->startOfMonth()->endOfMonth(),
                ],
                default => [$today->copy()->subDays(29), $today->copy()->endOfDay()],
            };
        }

        $group = $this->stringValue($query['group'] ?? null);
        if (! array_key_exists($group, self::GROUPS)) {
            $group = 'day';
        }

        $barberId = null;

        if ($forcedBarber !== null) {
            $barberId = (int) $forcedBarber->getKey();
        } else {
            $requestedBarberId = $this->positiveInt($query['barber_id'] ?? null);
            if ($requestedBarberId !== null && Barber::query()
                ->where('company_id', $company->getKey())
                ->whereKey($requestedBarberId)
                ->exists()) {
                $barberId = $requestedBarberId;
            }
        }

        $days = (int) $start->diffInDays($end->copy()->startOfDay()) + 1;
        $previousEnd = $start->copy()->subDay()->endOfDay();
        $previousStart = $previousEnd->copy()->subDays($days - 1)->startOfDay();

        return [
            'period' => $period,
            'group' => $group,
            'date_from' => $start->toDateString(),
            'date_to' => $end->toDateString(),
            'period_label' => self::PERIODS[$period],
            'group_label' => self::GROUPS[$group],
            'timezone' => $timezone,
            'start_local' => $start,
            'end_local' => $end,
            'start_utc' => $start->copy()->utc(),
            'end_utc' => $end->copy()->utc(),
            'previous_start_local' => $previousStart,
            'previous_end_local' => $previousEnd,
            'previous_start_utc' => $previousStart->copy()->utc(),
            'previous_end_utc' => $previousEnd->copy()->utc(),
            'barber_id' => $barberId,
            'error' => $error,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(Company $company, array $filters): array
    {
        $barberId = $filters['barber_id'];
        $start = $filters['start_utc'];
        $end = $filters['end_utc'];

        $current = $this->orderTotals($company, $start, $end, $barberId);
        $previous = $this->orderTotals($company, $filters['previous_start_utc'], $filters['previous_end_utc'], $barberId);
        $payments = $this->paymentBreakdown($company, $start, $end, $barberId, $current['revenue']);
        $commissionsTotal = $this->commissionTotal($company, $start, $end, $barberId);

        return [
            'summary' => [
                'revenue' => $current['revenue'],
                'orders_count' => $current['orders_count'],
                'ticket_average' => $current['ticket_average'],
                'received_total' => $payments['total'],
                'commissions_total' => $commissionsTotal,
            ],
            'comparison' => [
                'revenue' => [
                    'current' => $current['revenue'],
                    'previous' => $previous['revenue'],
                    'change' => $this->percentChange($current['revenue'], $previous['revenue']),
                ],
                'orders_count' => [
                    'current' => $current['orders_count'],
                    'previous' => $previous['orders_count'],
                    'change' => $this->percentChange((float) $current['orders_count'], (float) $previous['orders_count']),
                ],
                'ticket_average' => [
                    'current' => $current['ticket_average'],
                    'previous' => $previous['ticket_average'],
                    'change' => $this->percentChange($current['ticket_average'], $previous['ticket_average']),
                ],
            ],
            'payments' => $payments,
            'series' => $this->revenueSeries($company, $filters),
            'services' => $this->serviceBreakdown($company, $start, $end, $barberId, $current['revenue']),
            'barbers' => $this->barberPerformance($company, $start, $end, $barberId, $current['revenue']),
        ];
    }

    /**
     * @return array{revenue: string, orders_count: int, ticket_average: string}
     */
    private function orderTotals(Company $company, Carbon $start, Carbon $end, ?int $barberId): array
    {
        $row = ServiceOrder::query()
            ->where('service_orders.company_id', $company->getKey())
            ->where('status', ServiceOrderStatus::Paid)
            ->whereBetween('created_at', [$start, $end])
            ->when($barberId !== null, fn (Builder $query) => $query->where('barber_id', $barberId))
            ->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(price), 0) as revenue')
            ->first();

        $ordersCount = (int) ($row?->orders_count ?? 0);
        $revenue = $this->money($row?->revenue ?? 0);

        return [
            'revenue' => $revenue,
            'orders_count' => $ordersCount,
            'ticket_average' => $ordersCount > 0 ? $this->money((float) $revenue / $ordersCount) : '0.00',
        ];
    }

    private function paymentBreakdown(Company $company, Carbon $start, Carbon $end, ?int $barberId, string $revenue): array
    {
        $query = Payment::query()
            ->join('service_orders as so', function (JoinClause $join): void {
                $join->on('so.id', '=', 'payments.service_order_id')
                    ->on('so.company_id', '=', 'payments.company_id');
            })
            ->where('payments.company_id', $company->getKey())
            ->where('so.company_id', $company->getKey())
            ->where('so.status', ServiceOrderStatus::Paid->value)
            ->whereBetween('so.created_at', [$start, $end])
            ->when($barberId !== null, fn (Builder $query) => $query->where('so.barber_id', $barberId));

        $rows = (clone $query)
            ->selectRaw('payments.method, SUM(payments.amount) as total')
            ->groupBy('payments.method')
            ->pluck('total', 'method');

        $total = $this->money((clone $query)->sum('payments.amount'));
        $byMethod = [];
        $cardTotal = 0.0;

        foreach (PaymentMethod::cases() as $method) {
            $methodTotal = $this->money($rows[$method->value] ?? 0);
            $byMethod[$method->value] = [
                'method' => $method->value,
                'label' => $method->label(),
                'total' => $methodTotal,
                'share' => $this->share((float) $methodTotal, (float) $revenue),
            ];

            if (in_array($method, [PaymentMethod::CreditCard, PaymentMethod::DebitCard], true)) {
                $cardTotal += (float) $methodTotal;
            }
        }

        return [
            'total' => $total,
            'card_total' => $this->money($cardTotal),
            'methods' => $byMethod,
        ];
    }

    private function commissionTotal(Company $company, Carbon $start, Carbon $end, ?int $barberId): string
    {
        $total = Commission::query()
            ->join('service_orders as so', function (JoinClause $join): void {
                $join->on('so.id', '=', 'commissions.service_order_id')
                    ->on('so.company_id', '=', 'commissions.company_id');
            })
            ->where('commissions.company_id', $company->getKey())
            ->where('so.company_id', $company->getKey())
            ->where('so.status', ServiceOrderStatus::Paid->value)
            ->where('commissions.status', CommissionStatus::Pending->value)
            ->whereBetween('so.created_at', [$start, $end])
            ->when($barberId !== null, fn (Builder $query) => $query->where('so.barber_id', $barberId))
            ->sum('commissions.amount');

        return $this->money($total);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, array{key: string, label: string, revenue: string, orders_count: int}>
     */
    private function revenueSeries(Company $company, array $filters): array
    {
        $granularity = $filters['group'];
        $barberId = $filters['barber_id'];

        $rows = ServiceOrder::query()
            ->where('service_orders.company_id', $company->getKey())
            ->where('status', ServiceOrderStatus::Paid)
            ->whereBetween('created_at', [$filters['start_utc'], $filters['end_utc']])
            ->when($barberId !== null, fn (Builder $query) => $query->where('barber_id', $barberId))
            ->selectRaw(
                "date_trunc(CAST(? AS text), service_orders.created_at AT TIME ZONE 'UTC' AT TIME ZONE CAST(? AS text))::date as bucket, COUNT(*) as orders_count, COALESCE(SUM(service_orders.price), 0) as revenue",
                [$granularity, $filters['timezone']],
            )
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get()
            ->mapWithKeys(fn ($row): array => [(string) $row->bucket => $row]);

        $cursor = match ($granularity) {
            'week' => $filters['start_local']->copy()->startOfWeek(Carbon::MONDAY)->startOfDay(),
            'month' => $filters['start_local']->copy()->startOfMonth()->startOfDay(),
            default => $filters['start_local']->copy()->startOfDay(),
        };
        $endLocal = $filters['end_local'];
        $series = [];

        while ($cursor->lte($endLocal)) {
            $key = $cursor->toDateString();
            $row = $rows->get($key);

            $series[] = [
                'key' => $key,
                'label' => match ($granularity) {
                    'week' => $cursor->format('d/m/Y'),
                    'month' => $cursor->format('m/Y'),
                    default => $cursor->format('d/m/Y'),
                },
                'revenue' => $this->money($row?->revenue ?? 0),
                'orders_count' => (int) ($row?->orders_count ?? 0),
            ];

            match ($granularity) {
                'week' => $cursor->addWeek(),
                'month' => $cursor->addMonthNoOverflow(),
                default => $cursor->addDay(),
            };
        }

        return $series;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serviceBreakdown(Company $company, Carbon $start, Carbon $end, ?int $barberId, string $revenue): array
    {
        return ServiceOrderItem::query()
            ->join('service_orders as so', function (JoinClause $join): void {
                $join->on('so.id', '=', 'service_order_items.service_order_id')
                    ->on('so.company_id', '=', 'service_order_items.company_id');
            })
            ->where('service_order_items.company_id', $company->getKey())
            ->where('so.company_id', $company->getKey())
            ->where('so.status', ServiceOrderStatus::Paid->value)
            ->whereBetween('so.created_at', [$start, $end])
            ->when($barberId !== null, fn (Builder $query) => $query->where('so.barber_id', $barberId))
            ->selectRaw('service_order_items.service_id, service_order_items.service_name, COUNT(*) as qty, COALESCE(SUM(service_order_items.price), 0) as total')
            ->groupBy('service_order_items.service_id', 'service_order_items.service_name')
            ->orderByDesc('qty')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => [
                'service_id' => (int) $row->service_id,
                'service_name' => (string) $row->service_name,
                'qty' => (int) $row->qty,
                'total' => $this->money($row->total),
                'share' => $this->share((float) $row->total, (float) $revenue),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function barberPerformance(Company $company, Carbon $start, Carbon $end, ?int $barberId, string $revenue): array
    {
        $orderRows = ServiceOrder::query()
            ->leftJoin('barbers', function (JoinClause $join): void {
                $join->on('barbers.id', '=', 'service_orders.barber_id')
                    ->on('barbers.company_id', '=', 'service_orders.company_id');
            })
            ->where('service_orders.company_id', $company->getKey())
            ->where('service_orders.status', ServiceOrderStatus::Paid->value)
            ->whereBetween('service_orders.created_at', [$start, $end])
            ->when($barberId !== null, fn (Builder $query) => $query->where('service_orders.barber_id', $barberId))
            ->selectRaw('service_orders.barber_id, barbers.name as barber_name, COUNT(*) as orders_count, COALESCE(SUM(service_orders.price), 0) as revenue')
            ->groupBy('service_orders.barber_id', 'barbers.name')
            ->orderByDesc('revenue')
            ->get();

        $commissionRows = Commission::query()
            ->join('service_orders as so', function (JoinClause $join): void {
                $join->on('so.id', '=', 'commissions.service_order_id')
                    ->on('so.company_id', '=', 'commissions.company_id');
            })
            ->where('commissions.company_id', $company->getKey())
            ->where('so.company_id', $company->getKey())
            ->where('so.status', ServiceOrderStatus::Paid->value)
            ->where('commissions.status', CommissionStatus::Pending->value)
            ->whereBetween('so.created_at', [$start, $end])
            ->when($barberId !== null, fn (Builder $query) => $query->where('so.barber_id', $barberId))
            ->selectRaw('so.barber_id, COALESCE(SUM(commissions.amount), 0) as total')
            ->groupBy('so.barber_id')
            ->get()
            ->mapWithKeys(fn ($row): array => [(int) $row->barber_id => (string) $row->total]);

        return $orderRows
            ->map(function ($row) use ($commissionRows, $revenue): array {
                $ordersCount = (int) $row->orders_count;
                $rowRevenue = $this->money($row->revenue);

                return [
                    'barber_id' => (int) $row->barber_id,
                    'barber_name' => (string) ($row->barber_name ?? 'Barbeiro removido'),
                    'orders_count' => $ordersCount,
                    'revenue' => $rowRevenue,
                    'ticket_average' => $ordersCount > 0 ? $this->money((float) $rowRevenue / $ordersCount) : '0.00',
                    'commissions_total' => $this->money($commissionRows[(int) $row->barber_id] ?? 0),
                    'share' => $this->share((float) $rowRevenue, (float) $revenue),
                ];
            })
            ->all();
    }

    private function money(float|int|string|null $value): string
    {
        return number_format((float) ($value ?? 0), 2, '.', '');
    }

    private function share(float $value, float $total): string
    {
        if ($total <= 0) {
            return '0.00';
        }

        return number_format(($value / $total) * 100, 2, '.', '');
    }

    private function percentChange(string|int $current, string|int $previous): ?string
    {
        $previousValue = (float) $previous;

        if ($previousValue <= 0) {
            return null;
        }

        $change = (((float) $current - $previousValue) / $previousValue) * 100;

        return ($change >= 0 ? '+' : '').number_format($change, 1, '.', '');
    }

    private function stringValue(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function positiveInt(mixed $value): ?int
    {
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

    private function isValidDate(string $date): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches) !== 1) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }
}
