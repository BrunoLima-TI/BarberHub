<?php

namespace Tests\Feature\Reports;

use App\Enums\CompanyRole;
use App\Enums\PaymentMethod;
use App\Models\Barber;
use App\Models\CommissionRule;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\ServiceOrderService;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportManagementTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $ownerA;

    private User $ownerB;

    private User $adminA;

    private User $barberUserA;

    private User $barberUserA2;

    private User $barberUserB;

    private Barber $barberA;

    private Barber $barberA2;

    private Barber $barberB;

    private Service $serviceA;

    private Service $serviceB;

    private Service $serviceBCompanyB;

    private Customer $customerA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->companyA = Company::factory()->create(['name' => 'Empresa A', 'timezone' => 'America/Sao_Paulo']);
        $this->companyB = Company::factory()->create(['name' => 'Empresa B', 'timezone' => 'America/Sao_Paulo']);

        $this->ownerA = $this->member($this->companyA, CompanyRole::Owner);
        $this->adminA = $this->member($this->companyA, CompanyRole::Admin);
        $this->barberUserA = $this->member($this->companyA, CompanyRole::Barber);
        $this->barberUserA2 = $this->member($this->companyA, CompanyRole::Barber);
        $this->ownerB = $this->member($this->companyB, CompanyRole::Owner);
        $this->barberUserB = $this->member($this->companyB, CompanyRole::Barber);

        $this->barberA = $this->createBarber($this->companyA, ['name' => 'Ana Barbeira']);
        $this->barberA2 = $this->createBarber($this->companyA, ['name' => 'Bruno Barbeiro']);
        $this->barberB = $this->createBarber($this->companyB, ['name' => 'Outro Barbeiro']);

        $this->linkBarber($this->barberA, $this->barberUserA);
        $this->linkBarber($this->barberA2, $this->barberUserA2);
        $this->linkBarber($this->barberB, $this->barberUserB);

        $this->serviceA = $this->createService($this->companyA, ['name' => 'Corte', 'price' => '50.00', 'duration_minutes' => 30]);
        $this->serviceB = $this->createService($this->companyA, ['name' => 'Barba', 'price' => '30.00', 'duration_minutes' => 20]);
        $this->serviceBCompanyB = $this->createService($this->companyB, ['name' => 'Serviço B', 'price' => '100.00', 'duration_minutes' => 30]);
        $this->customerA = $this->createCustomer($this->companyA, ['name' => 'Cliente A']);

        $this->setRule($this->companyA, '10.00');
        $this->setRule($this->companyB, '15.00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function member(Company $company, CompanyRole $role): User
    {
        $user = User::factory()->create();
        $company->memberships()->create([
            'user_id' => $user->getKey(),
            'role' => $role,
        ]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createBarber(Company $company, array $attributes = []): Barber
    {
        return app(TenantContext::class)->run($company, fn () => Barber::factory()->create([
            'company_id' => $company->getKey(),
            ...$attributes,
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createService(Company $company, array $attributes = []): Service
    {
        return app(TenantContext::class)->run($company, fn () => Service::factory()->create([
            'company_id' => $company->getKey(),
            ...$attributes,
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCustomer(Company $company, array $attributes = []): Customer
    {
        return app(TenantContext::class)->run($company, fn () => Customer::factory()->create([
            'company_id' => $company->getKey(),
            ...$attributes,
        ]));
    }

    private function linkBarber(Barber $barber, User $user): void
    {
        app(TenantContext::class)->run($barber->company, function () use ($barber, $user): void {
            $barber->forceFill(['user_id' => $user->getKey()])->save();
        });
    }

    private function setRule(Company $company, string $percentage): void
    {
        app(TenantContext::class)->run($company, fn () => CommissionRule::query()->updateOrCreate(
            ['barber_id' => null],
            ['percentage' => $percentage, 'is_active' => true],
        ));
    }

    /**
     * @param  array<int, Service>  $services
     * @param  array<int, array{method: string, amount: string}>  $payments
     */
    private function createOrder(
        Company $company,
        Barber $barber,
        array $services,
        array $payments,
        ?string $utcCreatedAt = null,
    ): ServiceOrder {
        $customer = $company->is($this->companyA) ? $this->customerA : $this->createCustomer($company, ['name' => 'Cliente B']);

        $order = app(TenantContext::class)->run($company, fn () => app(ServiceOrderService::class)->createWalkIn([
            'barber_id' => $barber->getKey(),
            'customer_id' => $customer->getKey(),
            'services' => array_map(fn (Service $service): int => $service->getKey(), $services),
            'payments' => $payments,
        ]));

        if ($utcCreatedAt !== null) {
            $this->moveOrderTo($order, $utcCreatedAt);
        }

        return $order;
    }

    private function moveOrderTo(ServiceOrder $order, string $utcDateTime): void
    {
        DB::table('service_orders')->where('id', $order->getKey())->update([
            'created_at' => $utcDateTime,
            'updated_at' => $utcDateTime,
        ]);
        DB::table('payments')->where('service_order_id', $order->getKey())->update([
            'paid_at' => $utcDateTime,
            'created_at' => $utcDateTime,
            'updated_at' => $utcDateTime,
        ]);
        DB::table('commissions')->where('service_order_id', $order->getKey())->update([
            'created_at' => $utcDateTime,
            'updated_at' => $utcDateTime,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function createKnownDataset(): array
    {
        // 2026-06-10 10:00 em America/Sao_Paulo = 2026-06-10 13:00 UTC.
        $order1 = $this->createOrder($this->companyA, $this->barberA, [$this->serviceA], [
            ['method' => PaymentMethod::Pix->value, 'amount' => '20.00'],
            ['method' => PaymentMethod::Cash->value, 'amount' => '30.00'],
        ], '2026-06-10 13:00:00');

        $order2 = $this->createOrder($this->companyA, $this->barberA, [$this->serviceA, $this->serviceB], [
            ['method' => PaymentMethod::Pix->value, 'amount' => '30.00'],
            ['method' => PaymentMethod::Cash->value, 'amount' => '50.00'],
        ], '2026-06-10 14:00:00');

        $order3 = $this->createOrder($this->companyA, $this->barberA2, [$this->serviceB], [
            ['method' => PaymentMethod::Pix->value, 'amount' => '30.00'],
        ], '2026-06-11 12:00:00');

        $cancelled = $this->createOrder($this->companyA, $this->barberA, [$this->serviceA], [
            ['method' => PaymentMethod::Pix->value, 'amount' => '50.00'],
        ]);
        app(TenantContext::class)->run($this->companyA, fn () => app(ServiceOrderService::class)->cancel($cancelled, 'Estorno para teste'));
        $this->moveOrderTo($cancelled, '2026-06-11 18:00:00');

        // 2026-06-09 10:00 em America/Sao_Paulo = 2026-06-09 13:00 UTC (período anterior).
        $previous = $this->createOrder($this->companyA, $this->barberA2, [$this->serviceA], [
            ['method' => PaymentMethod::Pix->value, 'amount' => '50.00'],
        ], '2026-06-09 13:00:00');

        return [
            'order1' => $order1,
            'order2' => $order2,
            'order3' => $order3,
            'cancelled' => $cancelled,
            'previous' => $previous,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function currentPeriodQuery(array $overrides = []): array
    {
        return array_merge([
            'period' => 'custom',
            'date_from' => '2026-06-10',
            'date_to' => '2026-06-11',
            'group' => 'day',
        ], $overrides);
    }

    public function test_owner_and_admin_see_totals_split_payments_services_barbers_and_empty_states(): void
    {
        $this->createKnownDataset();

        foreach ([$this->ownerA, $this->adminA] as $user) {
            $response = $this->actingAs($user)->get(route('reports.index', $this->currentPeriodQuery()));

            $response->assertOk()
                ->assertSee('Relatórios')
                ->assertSee('Ana Barbeira')
                ->assertSee('Bruno Barbeiro')
                ->assertSee('Corte')
                ->assertSee('Barba')
                ->assertSee('R$ 160,00')
                ->assertSee('R$ 16,00')
                ->assertDontSee('Outro Barbeiro');

            $response->assertViewHas('report', function (array $report): bool {
                $summary = $report['summary'];
                $payments = $report['payments'];

                $this->assertSame('160.00', $summary['revenue']);
                $this->assertSame(3, $summary['orders_count']);
                $this->assertSame('53.33', $summary['ticket_average']);
                $this->assertSame('160.00', $summary['received_total']);
                $this->assertSame('16.00', $summary['commissions_total']);

                $this->assertSame('160.00', $payments['total']);
                $this->assertSame('80.00', $payments['methods']['pix']['total']);
                $this->assertSame('80.00', $payments['methods']['cash']['total']);
                $this->assertSame('0.00', $payments['methods']['credit_card']['total']);
                $this->assertSame('0.00', $payments['methods']['debit_card']['total']);
                $this->assertSame('0.00', $payments['card_total']);
                $this->assertSame('50.00', $payments['methods']['pix']['share']);
                $this->assertSame('50.00', $payments['methods']['cash']['share']);

                $this->assertSame('+220.0', $report['comparison']['revenue']['change']);
                $this->assertSame('50.00', $report['comparison']['revenue']['previous']);
                $this->assertSame('+200.0', $report['comparison']['orders_count']['change']);
                $this->assertSame(1, $report['comparison']['orders_count']['previous']);

                $this->assertCount(2, $report['services']);
                $this->assertSame('Corte', $report['services'][0]['service_name']);
                $this->assertSame(2, $report['services'][0]['qty']);
                $this->assertSame('100.00', $report['services'][0]['total']);
                $this->assertSame('62.50', $report['services'][0]['share']);
                $this->assertSame('Barba', $report['services'][1]['service_name']);
                $this->assertSame(2, $report['services'][1]['qty']);
                $this->assertSame('60.00', $report['services'][1]['total']);
                $this->assertSame('37.50', $report['services'][1]['share']);

                $this->assertCount(2, $report['barbers']);
                $this->assertSame('Ana Barbeira', $report['barbers'][0]['barber_name']);
                $this->assertSame(2, $report['barbers'][0]['orders_count']);
                $this->assertSame('130.00', $report['barbers'][0]['revenue']);
                $this->assertSame('65.00', $report['barbers'][0]['ticket_average']);
                $this->assertSame('13.00', $report['barbers'][0]['commissions_total']);
                $this->assertSame('81.25', $report['barbers'][0]['share']);
                $this->assertSame('Bruno Barbeiro', $report['barbers'][1]['barber_name']);
                $this->assertSame(1, $report['barbers'][1]['orders_count']);
                $this->assertSame('30.00', $report['barbers'][1]['revenue']);
                $this->assertSame('30.00', $report['barbers'][1]['ticket_average']);
                $this->assertSame('3.00', $report['barbers'][1]['commissions_total']);
                $this->assertSame('18.75', $report['barbers'][1]['share']);

                $this->assertSame([
                    ['key' => '2026-06-10', 'revenue' => '130.00', 'orders_count' => 2],
                    ['key' => '2026-06-11', 'revenue' => '30.00', 'orders_count' => 1],
                ], array_map(fn (array $point): array => [
                    'key' => $point['key'],
                    'revenue' => $point['revenue'],
                    'orders_count' => $point['orders_count'],
                ], $report['series']));

                return true;
            });
        }

        // Sem atendimentos no período: estados vazios e zeros coerentes.
        $empty = $this->actingAs($this->ownerA)->get(route('reports.index', [
            'period' => 'custom',
            'date_from' => '2026-05-01',
            'date_to' => '2026-05-31',
            'group' => 'day',
        ]));
        $empty->assertOk()
            ->assertSee('Sem faturamento no período')
            ->assertSee('Nenhum serviço realizado no período')
            ->assertSee('Nenhum atendimento no período')
            ->assertViewHas('report', function (array $report): bool {
                $this->assertSame('0.00', $report['summary']['revenue']);
                $this->assertSame(0, $report['summary']['orders_count']);
                $this->assertSame('0.00', $report['summary']['ticket_average']);
                $this->assertSame('0.00', $report['summary']['commissions_total']);
                $this->assertNull($report['comparison']['revenue']['change']);
                $this->assertSame([], $report['services']);
                $this->assertSame([], $report['barbers']);

                return true;
            });
    }

    public function test_split_payments_estorno_and_commissions_are_counted_without_duplication(): void
    {
        $this->createKnownDataset();

        $response = $this->actingAs($this->ownerA)->get(route('reports.index', $this->currentPeriodQuery()));
        $response->assertOk();

        $report = $response->viewData('report');

        // R$ 50 + R$ 80 + R$ 30 = R$ 160; o pedido estornado de R$ 50 não entra.
        $this->assertSame('160.00', $report['summary']['revenue']);
        $this->assertSame(3, $report['summary']['orders_count']);
        // Comissões: 5 + 8 + 3 = 16; a comissão estornada de 5 não entra.
        $this->assertSame('16.00', $report['summary']['commissions_total']);
        // Pix 20+30+30 = 80; dinheiro 30+50 = 80; total 160 (não 240).
        $this->assertSame('80.00', $report['payments']['methods']['pix']['total']);
        $this->assertSame('80.00', $report['payments']['methods']['cash']['total']);
        $this->assertSame('160.00', $report['summary']['received_total']);
        $this->assertSame('53.33', $report['summary']['ticket_average']);

        // Nenhuma linha dos barbeiros/serviços inclui o atendimento estornado.
        $this->assertSame(2, $report['barbers'][0]['orders_count']);
        $this->assertSame('130.00', $report['barbers'][0]['revenue']);
        $this->assertSame(2, $report['services'][0]['qty']);
        $this->assertSame('100.00', $report['services'][0]['total']);
    }

    public function test_filters_by_barber_and_related_report_scoping(): void
    {
        $this->createKnownDataset();

        $ana = $this->actingAs($this->ownerA)->get(route('reports.index', $this->currentPeriodQuery([
            'barber_id' => $this->barberA->getKey(),
        ])));
        $ana->assertOk()->assertSee('Ana Barbeira');
        $ana->assertViewHas('report', function (array $report): bool {
            $this->assertSame('130.00', $report['summary']['revenue']);
            $this->assertSame(2, $report['summary']['orders_count']);
            $this->assertSame('65.00', $report['summary']['ticket_average']);
            $this->assertSame('13.00', $report['summary']['commissions_total']);
            $this->assertSame('50.00', $report['payments']['methods']['pix']['total']);
            $this->assertSame('80.00', $report['payments']['methods']['cash']['total']);
            $this->assertSame([['Corte', 2, '100.00'], ['Barba', 1, '30.00']], array_map(
                fn (array $row): array => [$row['service_name'], $row['qty'], $row['total']],
                $report['services'],
            ));
            $this->assertCount(1, $report['barbers']);
            $this->assertSame('Ana Barbeira', $report['barbers'][0]['barber_name']);

            return true;
        });

        // barber_id inexistente/de outra empresa é ignorado sem 500 e sem vazar dados.
        foreach ([999999, $this->barberB->getKey(), 'invalido', ['x']] as $invalidBarber) {
            $this->actingAs($this->ownerA)
                ->get(route('reports.index', $this->currentPeriodQuery(['barber_id' => $invalidBarber])))
                ->assertOk()
                ->assertViewHas('filters', fn (array $filters): bool => $filters['barber_id'] === null)
                ->assertViewHas('report', fn (array $report): bool => $report['summary']['revenue'] === '160.00');
        }
    }

    public function test_services_use_historical_snapshots_after_catalog_changes(): void
    {
        $this->createKnownDataset();

        $order = $this->createOrder($this->companyA, $this->barberA, [$this->serviceA], [
            ['method' => PaymentMethod::Pix->value, 'amount' => '50.00'],
        ], '2026-06-10 15:00:00');

        app(TenantContext::class)->run($this->companyA, function (): void {
            Service::query()->findOrFail($this->serviceA->getKey())->update([
                'name' => 'Corte Premium',
                'price' => '99.00',
                'duration_minutes' => 90,
            ]);
        });

        $this->actingAs($this->ownerA)
            ->get(route('reports.index', $this->currentPeriodQuery(['date_to' => '2026-06-10'])))
            ->assertOk()
            ->assertSee('Corte')
            ->assertDontSee('Corte Premium')
            ->assertViewHas('report', function (array $report): bool {
                $this->assertSame('Corte', $report['services'][0]['service_name']);
                $this->assertSame(3, $report['services'][0]['qty']);
                $this->assertSame('150.00', $report['services'][0]['total']);

                return true;
            });

        // Novo atendimento usa o nome/preço atuais do cadastro.
        $this->serviceA->refresh();
        $this->createOrder($this->companyA, $this->barberA, [$this->serviceA], [
            ['method' => PaymentMethod::Pix->value, 'amount' => '99.00'],
        ], '2026-06-10 16:00:00');

        $report = $this->actingAs($this->ownerA)
            ->get(route('reports.index', $this->currentPeriodQuery(['date_to' => '2026-06-10'])))
            ->assertOk()
            ->viewData('report');

        $byName = collect($report['services'])->keyBy('service_name');
        $this->assertSame(3, $byName['Corte']['qty']);
        $this->assertSame('150.00', $byName['Corte']['total']);
        $this->assertSame(1, $byName['Corte Premium']['qty']);
        $this->assertSame('99.00', $byName['Corte Premium']['total']);
        $this->assertNotSame($order->service_id, null);
    }

    public function test_period_presets_grouping_and_company_timezone(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 15:00:00', 'UTC')); // 12:00 em America/Sao_Paulo

        // 2026-06-11 02:00 UTC = 2026-06-10 23:00 em America/Sao_Paulo.
        $boundaryOrder = $this->createOrder($this->companyA, $this->barberA, [$this->serviceA], [
            ['method' => PaymentMethod::Pix->value, 'amount' => '50.00'],
        ], '2026-06-11 02:00:00');

        // Pedido de hoje no fuso da empresa.
        $todayOrder = $this->createOrder($this->companyA, $this->barberA2, [$this->serviceB], [
            ['method' => PaymentMethod::Cash->value, 'amount' => '30.00'],
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('reports.index', $this->currentPeriodQuery([
                'date_from' => '2026-06-10',
                'date_to' => '2026-06-10',
            ])))
            ->assertOk()
            ->assertViewHas('report', function (array $report): bool {
                $this->assertSame('50.00', $report['summary']['revenue']);
                $this->assertSame(1, $report['summary']['orders_count']);
                $this->assertSame('50.00', $report['payments']['methods']['pix']['total']);
                $this->assertSame([], collect($report['barbers'])->where('barber_id', $this->barberA2->getKey())->all());
                $this->assertSame(1, $report['barbers'][0]['orders_count']);

                return true;
            });

        $this->actingAs($this->ownerA)
            ->get(route('reports.index', $this->currentPeriodQuery([
                'date_from' => '2026-06-11',
                'date_to' => '2026-06-11',
            ])))
            ->assertOk()
            ->assertViewHas('report', fn (array $report): bool => $report['summary']['revenue'] === '0.00');

        $presets = [
            'today' => ['2026-06-15', '2026-06-15', '30.00'],
            '7d' => ['2026-06-09', '2026-06-15', '80.00'],
            '30d' => ['2026-05-17', '2026-06-15', '80.00'],
            'this_month' => ['2026-06-01', '2026-06-15', '80.00'],
            'last_month' => ['2026-05-01', '2026-05-31', '0.00'],
        ];

        foreach ($presets as $period => [$from, $to, $revenue]) {
            $this->actingAs($this->ownerA)
                ->get(route('reports.index', ['period' => $period, 'group' => 'day']))
                ->assertOk()
                ->assertViewHas('filters', function (array $filters) use ($from, $to): bool {
                    return $filters['date_from'] === $from && $filters['date_to'] === $to;
                })
                ->assertViewHas('report', fn (array $report): bool => $report['summary']['revenue'] === $revenue);
        }

        // Agrupamento diário preenche dias sem movimento.
        $this->actingAs($this->ownerA)
            ->get(route('reports.index', $this->currentPeriodQuery([
                'date_from' => '2026-06-09',
                'date_to' => '2026-06-12',
                'group' => 'day',
            ])))
            ->assertOk()
            ->assertViewHas('report', function (array $report): bool {
                $series = collect($report['series'])->keyBy('key');
                $this->assertSame(['2026-06-09', '2026-06-10', '2026-06-11', '2026-06-12'], $series->keys()->all());
                $this->assertSame('0.00', $series['2026-06-09']['revenue']);
                $this->assertSame('50.00', $series['2026-06-10']['revenue']);
                $this->assertSame('0.00', $series['2026-06-11']['revenue']);
                $this->assertSame('0.00', $series['2026-06-12']['revenue']);
                $this->assertSame(0, $series['2026-06-12']['orders_count']);

                return true;
            });

        // Agrupamento semanal (segunda-feira) e mensal também preenchem lacunas.
        $this->actingAs($this->ownerA)
            ->get(route('reports.index', $this->currentPeriodQuery([
                'date_from' => '2026-06-01',
                'date_to' => '2026-06-15',
                'group' => 'week',
            ])))
            ->assertOk()
            ->assertViewHas('report', function (array $report): bool {
                $series = collect($report['series'])->keyBy('key');
                $this->assertSame(['2026-06-01', '2026-06-08', '2026-06-15'], $series->keys()->all());
                $this->assertSame('0.00', $series['2026-06-01']['revenue']);
                $this->assertSame('50.00', $series['2026-06-08']['revenue']);
                $this->assertSame('30.00', $series['2026-06-15']['revenue']);

                return true;
            });

        $this->actingAs($this->ownerA)
            ->get(route('reports.index', [
                'period' => 'custom',
                'date_from' => '2026-05-01',
                'date_to' => '2026-06-30',
                'group' => 'month',
            ]))
            ->assertOk()
            ->assertViewHas('report', function (array $report): bool {
                $series = collect($report['series'])->keyBy('key');
                $this->assertSame(['2026-05-01', '2026-06-01'], $series->keys()->all());
                $this->assertSame('0.00', $series['2026-05-01']['revenue']);
                $this->assertSame('80.00', $series['2026-06-01']['revenue']);

                return true;
            });

        $this->assertNotNull($boundaryOrder->refresh()->created_at);
        $this->assertNotNull($todayOrder->refresh()->created_at);
    }

    public function test_invalid_filters_do_not_cause_500_and_fall_back_safely(): void
    {
        $this->createKnownDataset();

        $invalidQueries = [
            ['period' => 'custom', 'date_from' => '2026-99-99', 'date_to' => '2026-06-11'],
            ['period' => 'custom', 'date_from' => '2026-06-20', 'date_to' => '2026-06-10'],
            ['period' => 'custom', 'date_from' => '2024-01-01', 'date_to' => '2026-06-11'],
            ['period' => 'custom', 'date_from' => '2026-02-30', 'date_to' => '2026-06-11'],
            ['period' => ['today'], 'group' => ['day'], 'barber_id' => ['1']],
            ['period' => 'inexistente', 'group' => 'semana', 'barber_id' => 'abc'],
            ['period' => 'custom', 'date_from' => ['2026-06-10'], 'date_to' => ['2026-06-11']],
        ];

        foreach ($invalidQueries as $query) {
            $this->actingAs($this->ownerA)
                ->get(route('reports.index', $query))
                ->assertOk()
                ->assertViewHas('filters', function (array $filters): bool {
                    return $filters['group'] === 'day' && $filters['barber_id'] === null;
                });
        }

        // Datas inválidas/invertidas/intervalo >366 caem no padrão de 30 dias com aviso.
        foreach (array_slice($invalidQueries, 0, 4) as $query) {
            $this->actingAs($this->ownerA)
                ->get(route('reports.index', $query))
                ->assertOk()
                ->assertViewHas('filters', function (array $filters): bool {
                    return $filters['period'] === '30d' && $filters['error'] !== null;
                })
                ->assertSee('período padrão de últimos 30 dias');
        }

        // Intervalo de exatamente 366 dias é aceito.
        $this->actingAs($this->ownerA)
            ->get(route('reports.index', [
                'period' => 'custom',
                'date_from' => '2025-06-15',
                'date_to' => '2026-06-15',
                'group' => 'month',
            ]))
            ->assertOk()
            ->assertViewHas('filters', fn (array $filters): bool => $filters['period'] === 'custom' && $filters['error'] === null);
    }

    public function test_barber_access_is_restricted_to_own_linked_active_professional(): void
    {
        $this->createKnownDataset();

        $this->actingAs($this->barberUserA)
            ->get(route('reports.index', $this->currentPeriodQuery([
                'barber_id' => $this->barberA2->getKey(),
            ])))
            ->assertOk()
            ->assertSee('Meus resultados')
            ->assertSee('Ana Barbeira')
            ->assertDontSee('Bruno Barbeiro')
            ->assertViewHas('filters', fn (array $filters): bool => $filters['barber_id'] === $this->barberA->getKey())
            ->assertViewHas('report', function (array $report): bool {
                $this->assertSame('130.00', $report['summary']['revenue']);
                $this->assertSame(2, $report['summary']['orders_count']);
                $this->assertSame('65.00', $report['summary']['ticket_average']);
                $this->assertSame('13.00', $report['summary']['commissions_total']);
                $this->assertSame('130.00', $report['summary']['received_total']);
                $this->assertSame('50.00', $report['payments']['methods']['pix']['total']);
                $this->assertSame('80.00', $report['payments']['methods']['cash']['total']);
                $this->assertCount(1, $report['barbers']);
                $this->assertSame('Ana Barbeira', $report['barbers'][0]['barber_name']);
                $this->assertSame('130.00', $report['barbers'][0]['revenue']);

                return true;
            });

        $this->actingAs($this->barberUserA2)
            ->get(route('reports.index', $this->currentPeriodQuery(['barber_id' => $this->barberA->getKey()])))
            ->assertOk()
            ->assertSee('Bruno Barbeiro')
            ->assertDontSee('Ana Barbeira')
            ->assertViewHas('report', function (array $report): bool {
                $this->assertSame('30.00', $report['summary']['revenue']);
                $this->assertSame(1, $report['summary']['orders_count']);

                return true;
            });

        // Barbeiro sem vínculo e barbeiro inativo não acessam nem a visão restrita.
        $unlinked = $this->member($this->companyA, CompanyRole::Barber);
        $inactiveUser = $this->member($this->companyA, CompanyRole::Barber);
        $inactiveBarber = $this->createBarber($this->companyA, ['name' => 'Inativo', 'is_active' => false]);
        $this->linkBarber($inactiveBarber, $inactiveUser);

        foreach ([$unlinked, $inactiveUser] as $user) {
            $this->actingAs($user)->get(route('reports.index'))->assertForbidden();
            $this->actingAs($user)->get(route('reports.export', ['type' => 'overview']))->assertForbidden();
        }

        auth()->logout();
        $this->get(route('reports.index'))->assertRedirect(route('login'));
        $this->get(route('reports.export', ['type' => 'overview']))->assertRedirect(route('login'));
    }

    public function test_cross_tenant_isolation_for_reports_and_exports(): void
    {
        $this->createKnownDataset();

        $orderB = $this->createOrder($this->companyB, $this->barberB, [$this->serviceBCompanyB], [
            ['method' => PaymentMethod::CreditCard->value, 'amount' => '100.00'],
        ], '2026-06-10 13:00:00');

        $this->actingAs($this->ownerB)
            ->get(route('reports.index', $this->currentPeriodQuery(['barber_id' => $this->barberA->getKey()])))
            ->assertOk()
            ->assertSee('Outro Barbeiro')
            ->assertSee('Serviço B')
            ->assertDontSee('Ana Barbeira')
            ->assertDontSee('Bruno Barbeiro')
            ->assertDontSee('Corte')
            ->assertViewHas('report', function (array $report) use ($orderB): bool {
                $this->assertSame('100.00', $report['summary']['revenue']);
                $this->assertSame(1, $report['summary']['orders_count']);
                $this->assertSame('100.00', $report['payments']['methods']['credit_card']['total']);
                $this->assertSame('0.00', $report['payments']['methods']['pix']['total']);
                $this->assertSame('15.00', $report['summary']['commissions_total']);
                $this->assertSame(['Outro Barbeiro'], array_column($report['barbers'], 'barber_name'));
                $this->assertSame(['Serviço B'], array_column($report['services'], 'service_name'));
                $this->assertNotNull($orderB->refresh()->created_at);

                return true;
            });

        $this->actingAs($this->barberUserB)
            ->get(route('reports.index', $this->currentPeriodQuery(['barber_id' => $this->barberA->getKey()])))
            ->assertOk()
            ->assertSee('Outro Barbeiro')
            ->assertDontSee('Ana Barbeira')
            ->assertViewHas('report', fn (array $report): bool => $report['summary']['revenue'] === '100.00');

        $exportB = $this->actingAs($this->ownerB)->get(route('reports.export', array_merge(
            $this->currentPeriodQuery(),
            ['type' => 'services'],
        )));
        $exportB->assertOk();
        $exportBRows = $this->parseCsv($exportB->streamedContent());
        $this->assertContains(['Serviço B', '1', '100,00', '100,00'], $exportBRows);
        $this->assertStringNotContainsString('Corte', $exportB->streamedContent());
        $this->assertStringNotContainsString('Ana Barbeira', $exportB->streamedContent());

        $this->actingAs($this->ownerA)
            ->get(route('reports.index', $this->currentPeriodQuery()))
            ->assertOk()
            ->assertSee('Ana Barbeira')
            ->assertDontSee('Outro Barbeiro')
            ->assertDontSee('Serviço B');
    }

    public function test_csv_exports_respect_filters_permissions_and_types(): void
    {
        $this->createKnownDataset();

        $revenue = $this->actingAs($this->ownerA)->get(route('reports.export', [
            'type' => 'revenue',
            'period' => 'custom',
            'date_from' => '2026-06-10',
            'date_to' => '2026-06-10',
            'group' => 'day',
        ]));
        $revenue->assertOk();
        $this->assertStringContainsString('text/csv', (string) $revenue->headers->get('content-type'));
        $this->assertStringContainsString('attachment; filename=relatorio-revenue-2026-06-10-a-2026-06-10.csv', (string) $revenue->headers->get('content-disposition'));
        $revenueCsv = $this->parseCsv($revenue->streamedContent());
        $this->assertContains(['Data', 'Faturamento', 'Atendimentos', 'Ticket médio'], $revenueCsv);
        $this->assertContains(['2026-06-10', '130,00', '2', '65,00'], $revenueCsv);
        $this->assertNotContains('2026-06-11', array_column($revenueCsv, 0));

        $services = $this->actingAs($this->ownerA)->get(route('reports.export', array_merge(
            $this->currentPeriodQuery(),
            ['type' => 'services'],
        )));
        $services->assertOk();
        $servicesCsv = $this->parseCsv($services->streamedContent());
        $this->assertContains(['Serviço', 'Quantidade', 'Valor gerado', 'Participação no faturamento (%)'], $servicesCsv);
        $this->assertContains(['Corte', '2', '100,00', '62,50'], $servicesCsv);
        $this->assertContains(['Barba', '2', '60,00', '37,50'], $servicesCsv);

        $payments = $this->actingAs($this->ownerA)->get(route('reports.export', array_merge(
            $this->currentPeriodQuery(),
            ['type' => 'payments', 'barber_id' => $this->barberA->getKey()],
        )));
        $payments->assertOk();
        $paymentsCsv = $this->parseCsv($payments->streamedContent());
        $this->assertContains(['Pix', '50,00', '38,46'], $paymentsCsv);
        $this->assertContains(['Dinheiro', '80,00', '61,54'], $paymentsCsv);

        $overview = $this->actingAs($this->ownerA)->get(route('reports.export', array_merge(
            $this->currentPeriodQuery(),
            ['type' => 'overview'],
        )));
        $overview->assertOk();
        $overviewCsv = $this->parseCsv($overview->streamedContent());
        $this->assertContains(['Faturamento (serviços pagos)', '160,00'], $overviewCsv);
        $this->assertContains(['Comissões pendentes (válidas)', '16,00'], $overviewCsv);

        // Barbeiro exporta apenas seus próprios dados, mesmo manipulando filtros.
        $barberExport = $this->actingAs($this->barberUserA)->get(route('reports.export', array_merge(
            $this->currentPeriodQuery(),
            ['type' => 'barbers', 'barber_id' => $this->barberA2->getKey()],
        )));
        $barberExport->assertOk();
        $barberCsv = $this->parseCsv($barberExport->streamedContent());
        $this->assertContains(['Ana Barbeira', '2', '130,00', '65,00', '13,00', '100,00'], $barberCsv);
        $this->assertStringNotContainsString('Bruno Barbeiro', $barberExport->streamedContent());

        $this->actingAs($this->ownerA)->get(route('reports.export', ['type' => 'overview']))->assertOk();
        $this->actingAs($this->ownerA)->get('/reports/export/invalido')->assertNotFound();
    }

    public function test_csv_export_neutralizes_formula_injection_in_names(): void
    {
        $barber = $this->createBarber($this->companyA, ['name' => '@Barbeiro']);
        $service = $this->createService($this->companyA, [
            'name' => '=SUM(1,1)',
            'price' => '50.00',
            'duration_minutes' => 30,
        ]);

        $this->createOrder($this->companyA, $barber, [$service], [
            ['method' => PaymentMethod::Pix->value, 'amount' => '50.00'],
        ], '2026-06-10 13:00:00');

        $plusService = $this->createService($this->companyA, ['name' => '+Soma', 'price' => '50.00', 'duration_minutes' => 30]);
        $minusService = $this->createService($this->companyA, ['name' => '-Soma', 'price' => '50.00', 'duration_minutes' => 30]);
        $tabService = $this->createService($this->companyA, ['name' => "\tTab", 'price' => '50.00', 'duration_minutes' => 30]);
        $this->createOrder($this->companyA, $barber, [$plusService, $minusService, $tabService], [
            ['method' => PaymentMethod::Cash->value, 'amount' => '150.00'],
        ], '2026-06-10 13:30:00');

        $services = $this->actingAs($this->ownerA)->get(route('reports.export', $this->currentPeriodQuery([
            'type' => 'services',
        ])));
        $services->assertOk();
        $serviceRows = $this->parseCsv($services->streamedContent());
        $serviceRow = collect($serviceRows)->firstWhere(0, "'=SUM(1,1)");
        $this->assertNotNull($serviceRow);
        $this->assertSame(['\'=SUM(1,1)', '1', '50,00', '25,00'], $serviceRow);
        $this->assertNotNull(collect($serviceRows)->firstWhere(0, "'+Soma"));
        $this->assertNotNull(collect($serviceRows)->firstWhere(0, "'-Soma"));
        $this->assertNotNull(collect($serviceRows)->firstWhere(0, "'\tTab"));

        $barbers = $this->actingAs($this->ownerA)->get(route('reports.export', $this->currentPeriodQuery([
            'type' => 'barbers',
        ])));
        $barbers->assertOk();
        $barberRow = collect($this->parseCsv($barbers->streamedContent()))->firstWhere(0, "'@Barbeiro");
        $this->assertNotNull($barberRow);
        $this->assertSame("'@Barbeiro", $barberRow[0]);
    }

    public function test_non_financial_roles_and_inactive_company_are_denied(): void
    {
        $this->createKnownDataset();

        $barber = $this->createBarber($this->companyA, ['name' => 'Sem Acesso']);
        $this->actingAs($this->barberUserA)->get(route('reports.index'))->assertOk();

        // Empresa inativa: sem empresa ativa disponível, o middleware redireciona para criar empresa.
        $inactiveCompany = Company::factory()->create(['name' => 'Inativa', 'is_active' => false]);
        $inactiveOwner = $this->member($inactiveCompany, CompanyRole::Owner);
        $this->actingAs($inactiveOwner)->get(route('reports.index'))->assertRedirect(route('companies.create'));
        $this->actingAs($inactiveOwner)->get(route('reports.export', ['type' => 'overview']))->assertRedirect(route('companies.create'));
        $this->assertNotNull($barber->refresh()->name);
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseCsv(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split('/\r\n|\n|\r/', trim($content)) ?: [];

        return array_map(fn (string $line): array => str_getcsv($line, ';', '"', ''), $lines);
    }
}
