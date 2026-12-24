<?php

namespace App\Http\Controllers;

use App\Enums\CompanyRole;
use App\Models\Barber;
use App\Services\ReportService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const EXPORT_TYPES = ['overview', 'revenue', 'services', 'payments', 'barbers'];

    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request, TenantContext $context): View
    {
        $data = $this->contextData($request, $context);

        return view('reports.index', [
            'report' => $data['report'],
            'filters' => $data['filters'],
            'barbers' => $data['barbers'],
            'isBarber' => $data['isBarber'],
            'ownBarber' => $data['ownBarber'],
            'periods' => ReportService::PERIODS,
            'groups' => ReportService::GROUPS,
            'exportQuery' => $data['exportQuery'],
        ]);
    }

    public function export(Request $request, TenantContext $context, string $type): StreamedResponse
    {
        abort_unless(in_array($type, self::EXPORT_TYPES, true), 404);

        $data = $this->contextData($request, $context);
        [$headers, $rows] = $this->exportRows($type, $data['report'], $data['filters']);
        $filename = sprintf('relatorio-%s-%s-a-%s.csv', $type, $data['filters']['date_from'], $data['filters']['date_to']);

        return response()->streamDownload(function () use ($headers, $rows): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                return;
            }
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headers, ';', '"', '');
            foreach ($rows as $row) {
                fputcsv($output, $row, ';', '"', '');
            }
            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function contextData(Request $request, TenantContext $context): array
    {
        Gate::authorize('view-reports');

        $company = $context->company();
        abort_if($company === null, 403);

        $activeRole = $request->attributes->get('active_role');
        $isBarber = $activeRole === CompanyRole::Barber;
        $ownBarber = $isBarber ? $request->user()->barberIn($company) : null;
        abort_if($isBarber && ($ownBarber === null || ! $ownBarber->is_active), 403);

        $filters = $this->reports->resolveFilters($request->query(), $company, $isBarber ? $ownBarber : null);
        $report = $this->reports->build($company, $filters);
        $barbers = $isBarber ? collect([$ownBarber]) : Barber::query()->orderBy('name')->get();

        $exportQuery = array_filter([
            'period' => $filters['period'],
            'group' => $filters['group'],
            'date_from' => $filters['date_from'],
            'date_to' => $filters['date_to'],
            'barber_id' => $filters['barber_id'],
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        return [
            'company' => $company,
            'isBarber' => $isBarber,
            'ownBarber' => $ownBarber,
            'filters' => $filters,
            'report' => $report,
            'barbers' => $barbers,
            'exportQuery' => $exportQuery,
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $filters
     * @return array{0: array<int, string>, 1: array<int, array<int, string>>}
     */
    private function exportRows(string $type, array $report, array $filters): array
    {
        $period = $filters['date_from'].' a '.$filters['date_to'];

        return match ($type) {
            'overview' => [
                ['Indicador', 'Valor'],
                [
                    ['Período', $period],
                    ['Faturamento (serviços pagos)', $this->csvMoney($report['summary']['revenue'])],
                    ['Atendimentos concluídos', (string) $report['summary']['orders_count']],
                    ['Ticket médio', $this->csvMoney($report['summary']['ticket_average'])],
                    ['Total recebido', $this->csvMoney($report['summary']['received_total'])],
                    ['Total recebido em Pix', $this->csvMoney($report['payments']['methods']['pix']['total'])],
                    ['Total recebido em dinheiro', $this->csvMoney($report['payments']['methods']['cash']['total'])],
                    ['Total recebido em cartão', $this->csvMoney($report['payments']['card_total'])],
                    ['Comissões pendentes (válidas)', $this->csvMoney($report['summary']['commissions_total'])],
                ],
            ],
            'revenue' => [
                ['Data', 'Faturamento', 'Atendimentos', 'Ticket médio'],
                array_map(fn (array $point): array => [
                    $point['key'],
                    $this->csvMoney($point['revenue']),
                    (string) $point['orders_count'],
                    $point['orders_count'] > 0 ? $this->csvMoney((float) $point['revenue'] / $point['orders_count']) : $this->csvMoney(0),
                ], $report['series']),
            ],
            'services' => [
                ['Serviço', 'Quantidade', 'Valor gerado', 'Participação no faturamento (%)'],
                array_map(fn (array $row): array => [
                    $this->csvText($row['service_name']),
                    (string) $row['qty'],
                    $this->csvMoney($row['total']),
                    $this->csvPercent($row['share']),
                ], $report['services']),
            ],
            'payments' => [
                ['Método', 'Valor recebido', 'Participação no faturamento (%)'],
                array_map(fn (array $row): array => [
                    $this->csvText($row['label']),
                    $this->csvMoney($row['total']),
                    $this->csvPercent($row['share']),
                ], array_values($report['payments']['methods'])),
            ],
            'barbers' => [
                ['Barbeiro', 'Atendimentos', 'Faturamento', 'Ticket médio', 'Comissões pendentes', 'Participação no faturamento (%)'],
                array_map(fn (array $row): array => [
                    $this->csvText($row['barber_name']),
                    (string) $row['orders_count'],
                    $this->csvMoney($row['revenue']),
                    $this->csvMoney($row['ticket_average']),
                    $this->csvMoney($row['commissions_total']),
                    $this->csvPercent($row['share']),
                ], $report['barbers']),
            ],
        };
    }

    private function csvMoney(float|string $value): string
    {
        return number_format((float) $value, 2, ',', '');
    }

    private function csvPercent(float|string $value): string
    {
        return number_format((float) $value, 2, ',', '');
    }

    private function csvText(?string $value): string
    {
        $value = (string) ($value ?? '');
        $trimmed = ltrim($value, " \t\r\n");

        if ($value !== '' && (
            in_array($value[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true)
            || ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true))
        )) {
            return "'".$value;
        }

        return $value;
    }
}
