<?php

namespace Tests\Feature\Commissions;

use App\Enums\CommissionStatus;
use App\Enums\CompanyRole;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\CommissionService;
use App\Services\ServiceOrderService;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use LogicException;
use Tests\TestCase;

class CommissionManagementTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $ownerA;

    private User $ownerB;

    private User $adminA;

    private User $barberUserA;

    private User $barberUserA2;

    private Barber $barberA;

    private Barber $barberA2;

    private Customer $customerA;

    private Service $serviceA;

    private Service $serviceA2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->companyA = Company::factory()->create(['name' => 'Empresa A']);
        $this->companyB = Company::factory()->create(['name' => 'Empresa B']);

        $this->ownerA = $this->member($this->companyA, CompanyRole::Owner);
        $this->ownerB = $this->member($this->companyB, CompanyRole::Owner);
        $this->adminA = $this->member($this->companyA, CompanyRole::Admin);
        $this->barberUserA = $this->member($this->companyA, CompanyRole::Barber);
        $this->barberUserA2 = $this->member($this->companyA, CompanyRole::Barber);

        $this->barberA = $this->createBarber($this->companyA, ['name' => 'Barbeiro A']);
        $this->barberA2 = $this->createBarber($this->companyA, ['name' => 'Barbeiro B']);
        $this->linkBarber($this->barberA, $this->barberUserA);
        $this->linkBarber($this->barberA2, $this->barberUserA2);

        $this->customerA = $this->createCustomer($this->companyA, ['name' => 'Cliente A']);
        $this->serviceA = $this->createService($this->companyA, [
            'name' => 'Corte masculino',
            'price' => '45.50',
            'duration_minutes' => 45,
        ]);
        $this->serviceA2 = $this->createService($this->companyA, [
            'name' => 'Barba',
            'price' => '20.00',
            'duration_minutes' => 20,
        ]);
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
    private function createCustomer(Company $company, array $attributes = []): Customer
    {
        return app(TenantContext::class)->run($company, fn () => Customer::factory()->create([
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

    private function linkBarber(Barber $barber, User $user): void
    {
        app(TenantContext::class)->run($barber->company, function () use ($barber, $user): void {
            $barber->forceFill(['user_id' => $user->getKey()])->save();
        });
    }

    private function setRule(Company $company, ?Barber $barber, string $percentage, bool $active = true): CommissionRule
    {
        return app(TenantContext::class)->run($company, fn () => CommissionRule::query()->updateOrCreate(
            ['barber_id' => $barber?->getKey()],
            ['percentage' => $percentage, 'is_active' => $active],
        ));
    }

    private function futureDate(int $hour = 10): string
    {
        return now()->addDays(2)->setTime($hour, 0)->format('Y-m-d\TH:i');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createWalkIn(Company $company, array $overrides = []): ServiceOrder
    {
        $barber = $overrides['barber'] ?? $this->barberA;
        $customer = $overrides['customer'] ?? $this->customerA;
        $services = $overrides['services'] ?? [$this->serviceA];

        return app(TenantContext::class)->run($company, fn () => app(ServiceOrderService::class)->createWalkIn([
            'barber_id' => $barber->getKey(),
            'customer_id' => $customer?->getKey(),
            'services' => array_map(fn (Service $service) => $service->getKey(), $services),
            'payments' => $overrides['payments'] ?? [['method' => PaymentMethod::Pix->value, 'amount' => $this->sumServices($services)]],
        ]));
    }

    /**
     * @param  array<int, Service>  $services
     */
    private function sumServices(array $services): string
    {
        $cents = 0;
        foreach ($services as $service) {
            $parts = explode('.', (string) $service->price, 2);
            $cents += ((int) $parts[0]) * 100 + (int) str_pad($parts[1] ?? '0', 2, '0');
        }

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createAppointment(Company $company, array $overrides = []): Appointment
    {
        $barber = $overrides['barber'] ?? $this->barberA;

        return app(TenantContext::class)->run($company, fn () => app(AppointmentService::class)->create([
            'barber_id' => $barber->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => ($overrides['service'] ?? $this->serviceA)->getKey(),
            'starts_at' => $overrides['starts_at'] ?? $this->futureDate(),
        ]));
    }

    public function test_owner_and_admin_can_configure_rules_with_validation(): void
    {
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.default'), ['percentage' => '40,00', 'is_active' => '1'])
            ->assertRedirect(route('commissions.rules'));

        $this->assertDatabaseHas('commission_rules', [
            'company_id' => $this->companyA->getKey(),
            'barber_id' => null,
            'percentage' => '40.00',
            'is_active' => true,
        ]);

        $this->actingAs($this->adminA)
            ->put(route('commissions.rules.barber', $this->barberA), ['percentage' => '50,00', 'is_active' => '1'])
            ->assertRedirect(route('commissions.rules'));

        $this->assertDatabaseHas('commission_rules', [
            'company_id' => $this->companyA->getKey(),
            'barber_id' => $this->barberA->getKey(),
            'percentage' => '50.00',
            'is_active' => true,
        ]);

        // Percentual inválido e regra padrão vazia rejeitados.
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.default'), ['percentage' => '150', 'is_active' => '1'])
            ->assertSessionHasErrors('percentage');
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.default'), ['percentage' => '-1', 'is_active' => '1'])
            ->assertSessionHasErrors('percentage');
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.default'), ['percentage' => '', 'is_active' => '1'])
            ->assertSessionHasErrors('percentage');
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.default'), ['percentage' => '50.555', 'is_active' => '1'])
            ->assertSessionHasErrors('percentage');
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.default'), ['percentage' => '50,555', 'is_active' => '1'])
            ->assertSessionHasErrors('percentage');

        $this->actingAs($this->ownerA)
            ->get(route('commissions.rules'))
            ->assertOk()
            ->assertSee('Regra padrão da empresa')
            ->assertSee('Regra específica por barbeiro')
            ->assertSee('Barbeiro A');
    }

    private function assertDatabaseRejects(callable $callback): void
    {
        try {
            DB::transaction(static function () use ($callback): void {
                $callback();
            });
            $this->fail('A constraint do banco deveria ter rejeitado a operação.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_rule_percentage_accepts_zero_to_hundred_with_max_two_decimals(): void
    {
        $valid = [
            '50' => '50.00',
            '50.5' => '50.50',
            '50.55' => '50.55',
            '50,5' => '50.50',
            '50,55' => '50.55',
            '100' => '100.00',
            '0' => '0.00',
            '0.01' => '0.01',
            '0,50' => '0.50',
        ];

        foreach ($valid as $input => $expected) {
            $this->actingAs($this->ownerA)
                ->put(route('commissions.rules.default'), ['percentage' => (string) $input, 'is_active' => '1'])
                ->assertRedirect(route('commissions.rules'))
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('commission_rules', [
                'company_id' => $this->companyA->getKey(),
                'barber_id' => null,
                'percentage' => $expected,
            ]);
        }

        foreach (['100.01', '100,01', '50.555', '50,555', '0.001', '0,001', '1e2', '101', '-0.01', 'ABC'] as $input) {
            $this->actingAs($this->ownerA)
                ->put(route('commissions.rules.default'), ['percentage' => $input, 'is_active' => '1'])
                ->assertSessionHasErrors('percentage');
        }

        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.default'), ['percentage' => ['50'], 'is_active' => '1'])
            ->assertSessionHasErrors('percentage');

        $this->assertDatabaseHas('commission_rules', [
            'company_id' => $this->companyA->getKey(),
            'barber_id' => null,
            'percentage' => '0.50',
        ]);
    }

    public function test_rule_updates_have_explicit_throttle_middleware(): void
    {
        $router = app('router');

        foreach (['commissions.rules.default', 'commissions.rules.barber'] as $routeName) {
            $middleware = $router->getRoutes()->getByName($routeName)->middleware();
            $this->assertContains('throttle:30,1', $middleware);
            $this->assertContains('auth', $middleware);
        }

        $key = sha1((string) $this->ownerA->getKey());

        try {
            for ($attempt = 1; $attempt <= 30; $attempt++) {
                $this->actingAs($this->ownerA)
                    ->put(route('commissions.rules.default'), ['percentage' => 'invalido'])
                    ->assertStatus(302);
            }

            $this->actingAs($this->ownerA)
                ->put(route('commissions.rules.default'), ['percentage' => 'invalido'])
                ->assertStatus(429);
        } finally {
            RateLimiter::clear($key);
        }
    }

    public function test_resolve_rule_uses_explicit_company_and_fails_closed_for_divergent_context(): void
    {
        $this->setRule($this->companyA, null, '40.00');
        $this->setRule($this->companyB, null, '70.00');
        $service = app(CommissionService::class);

        $divergent = app(TenantContext::class)->run(
            $this->companyB,
            fn () => $service->resolveRule($this->companyA, $this->barberA->getKey()),
        );
        $this->assertNull($divergent);

        $divergentReverse = app(TenantContext::class)->run(
            $this->companyA,
            fn () => $service->resolveRule($this->companyB, $this->barberA->getKey()),
        );
        $this->assertNull($divergentReverse);

        $resolved = app(TenantContext::class)->run(
            $this->companyA,
            fn () => $service->resolveRule($this->companyA, $this->barberA->getKey()),
        );
        $this->assertNotNull($resolved);
        $this->assertSame('40.00', (string) $resolved->percentage);
        $this->assertSame($this->companyA->getKey(), $resolved->company_id);
    }

    public function test_database_constraints_reject_invalid_commission_data(): void
    {
        $now = now();

        $this->assertDatabaseRejects(fn () => DB::table('commission_rules')->insert([
            'company_id' => $this->companyA->getKey(),
            'barber_id' => null,
            'percentage' => '150.00',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        // Pedido sem comissão (criado antes de qualquer regra) para testar constraints.
        $order = $this->createWalkIn($this->companyA);
        $this->assertDatabaseCount('commissions', 0);
        $item = $order->items()->withoutGlobalScope('company')->firstOrFail();

        $this->setRule($this->companyA, null, '40.00');

        $this->assertDatabaseRejects(fn () => DB::table('commission_rules')->insert([
            'company_id' => $this->companyA->getKey(),
            'barber_id' => null,
            'percentage' => '20.00',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        $specificRuleRow = [
            'company_id' => $this->companyA->getKey(),
            'barber_id' => $this->barberA->getKey(),
            'percentage' => '50.00',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        DB::table('commission_rules')->insert($specificRuleRow);
        $this->assertDatabaseRejects(fn () => DB::table('commission_rules')->insert($specificRuleRow));

        $commissionRow = [
            'company_id' => $this->companyA->getKey(),
            'service_order_id' => $order->getKey(),
            'service_order_item_id' => $item->getKey(),
            'barber_id' => $this->barberA->getKey(),
            'service_id' => $item->service_id,
            'service_name' => $item->service_name,
            'commission_rule_id' => null,
            'rule_source' => 'default',
            'percentage' => '40.00',
            'base_amount' => '45.50',
            'amount' => '18.20',
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $this->assertDatabaseRejects(fn () => DB::table('commissions')->insert([...$commissionRow, 'percentage' => '101.00']));
        $this->assertDatabaseRejects(fn () => DB::table('commissions')->insert([...$commissionRow, 'base_amount' => '-1.00']));
        $this->assertDatabaseRejects(fn () => DB::table('commissions')->insert([...$commissionRow, 'amount' => '-0.01']));
        $this->assertDatabaseRejects(fn () => DB::table('commissions')->insert([...$commissionRow, 'status' => 'paid']));
        $this->assertDatabaseRejects(fn () => DB::table('commissions')->insert([...$commissionRow, 'rule_source' => 'manual']));

        DB::table('commissions')->insert($commissionRow);
        $this->assertDatabaseCount('commissions', 1);

        $this->assertDatabaseRejects(fn () => DB::table('commissions')->insert($commissionRow));
    }

    public function test_default_barber_specific_precedence_and_deactivation_fallback(): void
    {
        $this->setRule($this->companyA, null, '40.00');
        $this->setRule($this->companyA, $this->barberA, '50.00');

        $this->createWalkIn($this->companyA, ['barber' => $this->barberA]);

        $commissionBarber = Commission::query()->withoutGlobalScope('company')->firstOrFail();
        $this->assertSame('50.00', $commissionBarber->percentage);
        $this->assertSame('22.75', $commissionBarber->amount);
        $this->assertSame('barber', $commissionBarber->rule_source);

        // Outro barbeiro usa a regra padrão.
        $this->createWalkIn($this->companyA, ['barber' => $this->barberA2]);
        $commissionDefault = Commission::query()->withoutGlobalScope('company')
            ->where('barber_id', $this->barberA2->getKey())->firstOrFail();
        $this->assertSame('default', $commissionDefault->rule_source);
        $this->assertSame('40.00', $commissionDefault->percentage);
        $this->assertSame('18.20', $commissionDefault->amount);

        // Regra específica fica inativa: barbeiro volta a usar a padrão.
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.barber', $this->barberA), ['percentage' => '', 'is_active' => '1'])
            ->assertRedirect(route('commissions.rules'));

        $rule = CommissionRule::query()->withoutGlobalScope('company')
            ->where('barber_id', $this->barberA->getKey())->firstOrFail();
        $this->assertFalse($rule->is_active);

        $this->createWalkIn($this->companyA, ['barber' => $this->barberA]);
        $latest = Commission::query()->withoutGlobalScope('company')
            ->where('barber_id', $this->barberA->getKey())->orderByDesc('id')->firstOrFail();
        $this->assertSame('default', $latest->rule_source);
        $this->assertSame('18.20', $latest->amount);
    }

    public function test_commission_rounding_and_multi_service_per_item(): void
    {
        $serviceRound = $this->createService($this->companyA, [
            'name' => 'Serviço arredondado',
            'price' => '45.55',
            'duration_minutes' => 30,
        ]);
        $this->setRule($this->companyA, null, '33.33');

        $this->createWalkIn($this->companyA, ['services' => [$serviceRound]]);
        $rounded = Commission::query()->withoutGlobalScope('company')->firstOrFail();
        $this->assertSame('45.55', $rounded->base_amount);
        $this->assertSame('33.33', $rounded->percentage);
        $this->assertSame('15.18', $rounded->amount);

        // Múltiplos serviços: uma comissão por item, total = soma.
        $this->setRule($this->companyA, null, '40.00');
        $order = $this->createWalkIn($this->companyA, ['services' => [$this->serviceA, $this->serviceA2]]);
        $commissions = Commission::query()->withoutGlobalScope('company')
            ->where('service_order_id', $order->getKey())->orderBy('id')->get();

        $this->assertCount(2, $commissions);
        $this->assertSame('18.20', $commissions[0]->amount);
        $this->assertSame('8.00', $commissions[1]->amount);
        $this->assertSame('26.20', number_format((float) $commissions->sum('amount'), 2, '.', ''));
        $this->assertSame($order->items()->withoutGlobalScope('company')->count(), 2);
    }

    public function test_inactive_rule_percentage_update_preserves_status_and_ignores_injected_ids(): void
    {
        $this->setRule($this->companyA, $this->barberA, '50.00');
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.barber', $this->barberA), ['percentage' => '', 'is_active' => '1'])
            ->assertRedirect(route('commissions.rules'));

        // Atualizar apenas o percentual sem enviar is_active não reativa a regra.
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.barber', $this->barberA), [
                'percentage' => '30,00',
                'barber_id' => $this->barberA2->getKey(),
                'company_id' => $this->companyB->getKey(),
            ])
            ->assertRedirect(route('commissions.rules'));

        $rule = CommissionRule::query()->withoutGlobalScope('company')
            ->where('barber_id', $this->barberA->getKey())->firstOrFail();
        $this->assertSame('30.00', $rule->percentage);
        $this->assertFalse($rule->is_active);
        $this->assertSame($this->companyA->getKey(), $rule->company_id);
        $this->assertDatabaseMissing('commission_rules', ['barber_id' => $this->barberA2->getKey()]);
        $this->assertDatabaseMissing('commission_rules', ['company_id' => $this->companyB->getKey()]);

        // Regra padrão inativa também permanece inativa ao editar só o percentual.
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.default'), ['percentage' => '40', 'is_active' => '0'])
            ->assertRedirect(route('commissions.rules'));
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.default'), ['percentage' => '35'])
            ->assertRedirect(route('commissions.rules'));

        $defaultRule = CommissionRule::query()->withoutGlobalScope('company')->whereNull('barber_id')->firstOrFail();
        $this->assertSame('35.00', $defaultRule->percentage);
        $this->assertFalse($defaultRule->is_active);

        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.default'), [
                'percentage' => '35',
                'is_active' => '1',
                'company_id' => $this->companyB->getKey(),
                'barber_id' => $this->barberA->getKey(),
            ])
            ->assertRedirect(route('commissions.rules'));
        $defaultRule->refresh();
        $this->assertTrue($defaultRule->is_active);
        $this->assertSame($this->companyA->getKey(), $defaultRule->company_id);
        $this->assertNull($defaultRule->barber_id);

        // Regra específica ativa continua ativa ao atualizar apenas o percentual.
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.barber', $this->barberA2), ['percentage' => '50', 'is_active' => '1'])
            ->assertRedirect(route('commissions.rules'));
        $this->actingAs($this->ownerA)
            ->put(route('commissions.rules.barber', $this->barberA2), ['percentage' => '45'])
            ->assertRedirect(route('commissions.rules'));

        $activeRule = CommissionRule::query()->withoutGlobalScope('company')
            ->where('barber_id', $this->barberA2->getKey())->firstOrFail();
        $this->assertSame('45.00', $activeRule->percentage);
        $this->assertTrue($activeRule->is_active);
    }

    public function test_zero_percent_specific_rule_blocks_default_fallback(): void
    {
        $this->setRule($this->companyA, null, '40.00');
        $this->setRule($this->companyA, $this->barberA, '0.00');

        $this->createWalkIn($this->companyA, ['barber' => $this->barberA]);
        $this->assertDatabaseCount('commissions', 0);

        $this->createWalkIn($this->companyA, ['barber' => $this->barberA2]);
        $this->assertDatabaseCount('commissions', 1);
        $commission = Commission::query()->withoutGlobalScope('company')->firstOrFail();
        $this->assertSame('default', $commission->rule_source);
        $this->assertSame('18.20', $commission->amount);
    }

    public function test_zero_rounded_commission_is_not_persisted(): void
    {
        $centService = $this->createService($this->companyA, [
            'name' => 'Serviço centavo',
            'price' => '0.01',
            'duration_minutes' => 5,
        ]);
        $this->setRule($this->companyA, null, '1.00');

        $order = $this->createWalkIn($this->companyA, ['services' => [$centService]]);

        $this->assertSame('0.01', $order->price);
        $this->assertDatabaseCount('commissions', 0);

        $this->actingAs($this->ownerA)
            ->get(route('commissions.index'))
            ->assertOk()
            ->assertViewHas('pendingTotal', '0.00')
            ->assertViewHas('pendingCount', 0)
            ->assertSee('Nenhuma comissão encontrada');

        // Caso válido mínimo: R$ 1,00 a 1% = R$ 0,01.
        $minimumService = $this->createService($this->companyA, [
            'name' => 'Serviço mínimo',
            'price' => '1.00',
            'duration_minutes' => 5,
        ]);
        $this->createWalkIn($this->companyA, ['services' => [$minimumService]]);

        $commission = Commission::query()->withoutGlobalScope('company')->firstOrFail();
        $this->assertSame('1.00', $commission->base_amount);
        $this->assertSame('0.01', $commission->amount);
        $this->actingAs($this->ownerA)
            ->get(route('commissions.index'))
            ->assertOk()
            ->assertViewHas('pendingTotal', '0.01')
            ->assertViewHas('pendingCount', 1);

        // Empate exato de meio centavo: R$ 0,01 a 50% = R$ 0,005 -> arredonda para R$ 0,01.
        $this->setRule($this->companyA, null, '50.00');
        $this->createWalkIn($this->companyA, ['services' => [$centService]]);

        $tieCommission = Commission::query()->withoutGlobalScope('company')->orderByDesc('id')->firstOrFail();
        $this->assertSame('0.01', $tieCommission->base_amount);
        $this->assertSame('50.00', $tieCommission->percentage);
        $this->assertSame('0.01', $tieCommission->amount);
        $this->actingAs($this->ownerA)
            ->get(route('commissions.index'))
            ->assertOk()
            ->assertViewHas('pendingTotal', '0.02')
            ->assertViewHas('pendingCount', 2);
    }

    public function test_cancelled_order_never_generates_commission_and_retry_converges_pending(): void
    {
        // Atendimento sem regra é estornado antes da criação da regra.
        $order = $this->createWalkIn($this->companyA);
        $this->actingAs($this->ownerA)
            ->patch(route('cash.orders.cancel', $order), ['reason' => 'Estorno'])
            ->assertRedirect();

        $this->setRule($this->companyA, null, '40.00');
        app(TenantContext::class)->run($this->companyA, function () use ($order): void {
            app(CommissionService::class)->generateForOrder($order->refresh());
        });
        $this->assertDatabaseCount('commissions', 0);

        // Estado inconsistente legado: pedido cancelado com uma comissão pendente e outra já cancelada.
        $paidOrder = $this->createWalkIn($this->companyA, ['services' => [$this->serviceA, $this->serviceA2]]);
        $commissions = Commission::query()->withoutGlobalScope('company')
            ->where('service_order_id', $paidOrder->getKey())->orderBy('id')->get();
        $this->assertCount(2, $commissions);

        $historicalAt = now()->subDays(2)->startOfSecond();
        app(TenantContext::class)->run($this->companyA, function () use ($paidOrder, $commissions, $historicalAt): void {
            $paidOrder->forceFill([
                'status' => ServiceOrderStatus::Cancelled,
                'cancelled_at' => now()->subDay(),
                'cancellation_reason' => 'Cancelamento legado',
            ])->save();

            $commissions[0]->forceFill([
                'status' => CommissionStatus::Cancelled,
                'cancelled_at' => $historicalAt,
                'cancellation_reason' => 'Histórico preservado',
            ])->save();
        });

        $this->actingAs($this->ownerA)
            ->patch(route('cash.orders.cancel', $paidOrder), ['reason' => 'Outro motivo'])
            ->assertRedirect();

        $historical = $commissions[0]->refresh();
        $this->assertSame(CommissionStatus::Cancelled, $historical->status);
        $this->assertSame('Histórico preservado', $historical->cancellation_reason);
        $this->assertTrue($historicalAt->equalTo($historical->cancelled_at));

        $converged = $commissions[1]->refresh();
        $this->assertSame(CommissionStatus::Cancelled, $converged->status);
        $this->assertSame('Cancelamento legado', $converged->cancellation_reason);
        $this->assertNotNull($converged->cancelled_at);
        $this->assertDatabaseCount('commissions', 2);
    }

    public function test_generate_for_order_rejects_order_from_another_company(): void
    {
        $this->setRule($this->companyA, null, '40.00');
        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B', 'price' => '30.00', 'duration_minutes' => 30]);

        $orderB = $this->createWalkIn($this->companyB, [
            'barber' => $barberB,
            'customer' => $customerB,
            'services' => [$serviceB],
        ]);
        $this->assertDatabaseCount('commissions', 0);

        $this->setRule($this->companyB, null, '20.00');
        app(TenantContext::class)->run($this->companyB, fn () => $orderB->load('items'));

        try {
            app(TenantContext::class)->run($this->companyA, function () use ($orderB): void {
                app(CommissionService::class)->generateForOrder($orderB);
            });
            $this->fail('Atendimento de outra empresa deveria ser rejeitado.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('não pertence à empresa ativa', $exception->getMessage());
        }

        $this->assertDatabaseCount('commissions', 0);
    }

    public function test_no_commission_for_missing_zero_or_inactive_rules(): void
    {
        $this->createWalkIn($this->companyA);
        $this->assertDatabaseCount('commissions', 0);

        $this->setRule($this->companyA, null, '0.00');
        $this->createWalkIn($this->companyA);
        $this->assertDatabaseCount('commissions', 0);

        $this->setRule($this->companyA, null, '40.00', false);
        $this->createWalkIn($this->companyA);
        $this->assertDatabaseCount('commissions', 0);
    }

    public function test_snapshot_preserved_after_rule_and_service_changes_while_new_orders_use_new_values(): void
    {
        $this->setRule($this->companyA, null, '40.00');
        $order = $this->createWalkIn($this->companyA);
        $commission = Commission::query()->withoutGlobalScope('company')->firstOrFail();

        $this->assertSame('45.50', $commission->base_amount);
        $this->assertSame('40.00', $commission->percentage);
        $this->assertSame('18.20', $commission->amount);
        $this->assertSame('Corte masculino', $commission->service_name);

        // Altera regra e serviço posteriormente.
        app(TenantContext::class)->run($this->companyA, function (): void {
            CommissionRule::query()->whereNull('barber_id')->update(['percentage' => '10.00']);
            Service::query()->findOrFail($this->serviceA->getKey())->update(['name' => 'Corte Novo', 'price' => '99.00']);
        });

        $commission->refresh();
        $this->assertSame('45.50', $commission->base_amount);
        $this->assertSame('40.00', $commission->percentage);
        $this->assertSame('18.20', $commission->amount);
        $this->assertSame('Corte masculino', $commission->service_name);
        $this->serviceA->refresh();

        // Novo atendimento usa a regra/preço vigentes.
        $this->createWalkIn($this->companyA);
        $newCommission = Commission::query()->withoutGlobalScope('company')->orderByDesc('id')->firstOrFail();
        $this->assertSame('99.00', $newCommission->base_amount);
        $this->assertSame('10.00', $newCommission->percentage);
        $this->assertSame('9.90', $newCommission->amount);
        $this->assertSame('Corte Novo', $newCommission->service_name);
        $this->assertNotSame($commission->getKey(), $newCommission->getKey());
        $this->assertSame(1, Commission::query()->withoutGlobalScope('company')->where('service_order_id', $order->getKey())->count());
    }

    public function test_appointment_conclusion_generates_single_commission_and_is_idempotent(): void
    {
        $this->setRule($this->companyA, null, '40.00');
        $appointment = $this->createAppointment($this->companyA);

        $this->actingAs($this->ownerA)->post(route('cash.appointments.conclude', $appointment), [
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ])->assertRedirect(route('cash.orders.create'));

        $this->assertDatabaseCount('commissions', 1);
        $commission = Commission::query()->withoutGlobalScope('company')->firstOrFail();
        $this->assertSame('18.20', $commission->amount);
        $this->assertSame('40.00', $commission->percentage);
        $this->assertSame('45.50', $commission->base_amount);

        // Repetição da conclusão não duplica comissão.
        $this->actingAs($this->ownerA)->post(route('cash.appointments.conclude', $appointment), [
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ])->assertRedirect(route('cash.orders.create'));

        $this->assertDatabaseCount('commissions', 1);
        $this->assertDatabaseCount('service_orders', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_failed_conclusion_does_not_generate_partial_commission(): void
    {
        $this->setRule($this->companyA, null, '40.00');
        $appointment = $this->createAppointment($this->companyA);

        $this->actingAs($this->ownerA)
            ->from(route('appointments.show', $appointment))
            ->post(route('cash.appointments.conclude', $appointment), [
                'payments' => [['method' => 'pix', 'amount' => '10.00']],
            ])
            ->assertSessionHasErrors('payments');

        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('commissions', 0);
    }

    public function test_estorno_cancels_commission_preserving_history_and_is_idempotent(): void
    {
        $this->setRule($this->companyA, null, '40.00');
        $order = $this->createWalkIn($this->companyA, ['services' => [$this->serviceA, $this->serviceA2]]);
        $this->assertDatabaseCount('commissions', 2);

        $this->actingAs($this->ownerA)
            ->patch(route('cash.orders.cancel', $order), ['reason' => 'Cliente desistiu'])
            ->assertRedirect(route('cash.orders.show', $order));

        $commissions = Commission::query()->withoutGlobalScope('company')->orderBy('id')->get();
        foreach ($commissions as $commission) {
            $this->assertSame(CommissionStatus::Cancelled, $commission->status);
            $this->assertNotNull($commission->cancelled_at);
            $this->assertSame('Cliente desistiu', $commission->cancellation_reason);
        }
        $this->assertSame('18.20', $commissions[0]->amount);
        $this->assertSame('8.00', $commissions[1]->amount);
        $cancelledAt = $commissions[0]->cancelled_at;

        // Estorno repetido não duplica nem sobrescreve.
        $this->actingAs($this->ownerA)
            ->patch(route('cash.orders.cancel', $order), ['reason' => 'Outro motivo'])
            ->assertRedirect(route('cash.orders.show', $order));

        $this->assertDatabaseCount('commissions', 2);
        $fresh = $commissions[0]->refresh();
        $this->assertSame('Cliente desistiu', $fresh->cancellation_reason);
        $this->assertTrue($cancelledAt->equalTo($fresh->cancelled_at));
        $this->assertSame(CommissionStatus::Cancelled, $fresh->status);
    }

    public function test_generate_for_order_is_idempotent_when_called_twice(): void
    {
        $this->setRule($this->companyA, null, '40.00');
        $order = $this->createWalkIn($this->companyA);
        $this->assertDatabaseCount('commissions', 1);

        app(TenantContext::class)->run($this->companyA, fn () => app(CommissionService::class)->generateForOrder($order));

        $this->assertDatabaseCount('commissions', 1);
    }

    public function test_owner_and_barber_commission_listing_show_and_filters(): void
    {
        $this->setRule($this->companyA, null, '40.00');
        $orderA = $this->createWalkIn($this->companyA, ['barber' => $this->barberA]);
        $orderA2 = $this->createWalkIn($this->companyA, ['barber' => $this->barberA2, 'services' => [$this->serviceA2]]);
        $commissionA = Commission::query()->withoutGlobalScope('company')->where('service_order_id', $orderA->getKey())->firstOrFail();
        $commissionA2 = Commission::query()->withoutGlobalScope('company')->where('service_order_id', $orderA2->getKey())->firstOrFail();

        // Estorna o segundo para validar status/totais.
        $this->actingAs($this->ownerA)->patch(route('cash.orders.cancel', $orderA2), ['reason' => 'Estorno'])->assertRedirect();

        $this->actingAs($this->ownerA)
            ->get(route('commissions.index'))
            ->assertOk()
            ->assertSee('Comissões')
            ->assertSee('Barbeiro A')
            ->assertSee('Barbeiro B')
            ->assertViewHas('pendingTotal', '18.20')
            ->assertViewHas('cancelledTotal', '8.00')
            ->assertViewHas('pendingCount', 1);

        $this->actingAs($this->ownerA)
            ->get(route('commissions.index', ['barber_id' => $this->barberA->getKey()]))
            ->assertOk()
            ->assertViewHas('commissions', fn ($commissions) => $commissions->total() === 1 && $commissions->first()->is($commissionA));

        $this->actingAs($this->ownerA)
            ->get(route('commissions.index', ['status' => CommissionStatus::Cancelled->value]))
            ->assertOk()
            ->assertViewHas('commissions', fn ($commissions) => $commissions->total() === 1 && $commissions->first()->is($commissionA2));

        $this->actingAs($this->ownerA)
            ->get(route('commissions.index', ['service_id' => $this->serviceA2->getKey()]))
            ->assertOk()
            ->assertViewHas('commissions', fn ($commissions) => $commissions->total() === 1 && $commissions->first()->is($commissionA2));

        $this->actingAs($this->ownerA)
            ->get(route('commissions.index', ['date_from' => '2026-99-99', 'status' => ['x']]))
            ->assertOk();

        // Barbeiro vê apenas as próprias comissões e não acessa de colega.
        $this->actingAs($this->barberUserA)
            ->get(route('commissions.index'))
            ->assertOk()
            ->assertViewHas('pendingTotal', '18.20')
            ->assertViewHas('cancelledTotal', '0.00')
            ->assertViewHas('commissions', fn ($commissions) => $commissions->total() === 1 && $commissions->first()->is($commissionA));

        $this->actingAs($this->barberUserA)
            ->get(route('commissions.index', ['barber_id' => $this->barberA2->getKey()]))
            ->assertOk()
            ->assertViewHas('commissions', fn ($commissions) => $commissions->total() === 1 && $commissions->first()->is($commissionA));

        $this->actingAs($this->barberUserA)->get(route('commissions.show', $commissionA))->assertOk()
            ->assertSee('Corte masculino')->assertSee('R$ 18,20');
        $this->actingAs($this->barberUserA)->get(route('commissions.show', $commissionA2))->assertForbidden();
        $this->actingAs($this->ownerA)->get(route('commissions.show', $commissionA2))->assertOk()->assertSee('Estornada');
    }

    public function test_barber_cannot_access_or_change_rules_and_inactive_or_unlinked_barber_is_denied(): void
    {
        $this->setRule($this->companyA, null, '40.00');

        $this->actingAs($this->barberUserA)->get(route('commissions.rules'))->assertForbidden();
        $this->actingAs($this->barberUserA)
            ->put(route('commissions.rules.default'), ['percentage' => '90', 'is_active' => '1'])
            ->assertForbidden();
        $this->actingAs($this->barberUserA)
            ->put(route('commissions.rules.barber', $this->barberA), ['percentage' => '90', 'is_active' => '1'])
            ->assertForbidden();

        $this->assertDatabaseHas('commission_rules', ['company_id' => $this->companyA->getKey(), 'percentage' => '40.00']);

        // Barbeiro inativo perde acesso.
        app(TenantContext::class)->run($this->companyA, function (): void {
            $this->barberA->forceFill(['is_active' => false])->save();
        });
        $this->actingAs($this->barberUserA)->get(route('commissions.index'))->assertForbidden();

        // Usuário barbeiro sem vínculo.
        $unlinked = $this->member($this->companyA, CompanyRole::Barber);
        $this->actingAs($unlinked)->get(route('commissions.index'))->assertForbidden();
    }

    public function test_cross_tenant_commissions_and_rules_are_isolated(): void
    {
        $this->setRule($this->companyA, null, '40.00');
        $order = $this->createWalkIn($this->companyA);
        $commission = Commission::query()->withoutGlobalScope('company')->firstOrFail();

        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $barberUserB = $this->member($this->companyB, CompanyRole::Barber);
        $this->linkBarber($barberB, $barberUserB);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B', 'price' => '30.00', 'duration_minutes' => 30]);
        $this->setRule($this->companyB, null, '20.00');
        $orderB = $this->createWalkIn($this->companyB, [
            'barber' => $barberB,
            'customer' => $customerB,
            'services' => [$serviceB],
        ]);
        $commissionB = Commission::query()->withoutGlobalScope('company')
            ->where('service_order_id', $orderB->getKey())->firstOrFail();

        $this->actingAs($this->ownerB)->get(route('commissions.show', $commission))->assertNotFound();
        $this->actingAs($this->ownerA)->get(route('commissions.show', $commissionB))->assertNotFound();
        $this->actingAs($this->ownerB)
            ->put(route('commissions.rules.barber', $this->barberA), ['percentage' => '10', 'is_active' => '1'])
            ->assertNotFound();

        $this->actingAs($this->ownerB)
            ->get(route('commissions.index'))
            ->assertOk()
            ->assertViewHas('pendingTotal', '6.00')
            ->assertViewHas('commissions', fn ($commissions) => $commissions->total() === 1 && $commissions->first()->is($commissionB));

        $this->actingAs($this->ownerA)
            ->get(route('commissions.index'))
            ->assertOk()
            ->assertViewHas('pendingTotal', '18.20')
            ->assertViewHas('commissions', fn ($commissions) => $commissions->total() === 1 && $commissions->first()->is($commission));

        // Barbeiro de outra empresa só vê as próprias comissões e não acessa comissão de A.
        $this->actingAs($barberUserB)
            ->get(route('commissions.index'))
            ->assertOk()
            ->assertViewHas('pendingTotal', '6.00')
            ->assertViewHas('commissions', fn ($commissions) => $commissions->total() === 1 && $commissions->first()->is($commissionB));
        $this->actingAs($barberUserB)->get(route('commissions.show', $commission))->assertNotFound();
        $this->actingAs($barberUserB)
            ->put(route('commissions.rules.default'), ['percentage' => '90', 'is_active' => '1'])
            ->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('commissions.show', $commissionB))->assertNotFound();

        // Regra de B não afeta comissão de A.
        $this->assertSame('40.00', $commission->refresh()->percentage);
    }

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $this->get(route('commissions.index'))->assertRedirect(route('login'));
        $this->get(route('commissions.rules'))->assertRedirect(route('login'));
    }

    public function test_legacy_orders_without_commission_are_not_retroactively_charged(): void
    {
        // Sem regra: atendimento antigo sem comissão.
        $order = $this->createWalkIn($this->companyA);
        $this->assertDatabaseCount('commissions', 0);

        // Regra criada depois não gera comissão retroativa automaticamente.
        $this->setRule($this->companyA, null, '40.00');
        $this->assertDatabaseCount('commissions', 0);

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.show', $order))
            ->assertOk();
        $this->actingAs($this->ownerA)->get(route('commissions.index'))->assertOk()->assertSee('Nenhuma comissão encontrada');
    }
}
