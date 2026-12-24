<?php

namespace Tests\Feature\Cash;

use App\Enums\AppointmentStatus;
use App\Enums\CompanyRole;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Policies\AppointmentPolicy;
use App\Policies\ServiceOrderPolicy;
use App\Services\AppointmentService;
use App\Services\ServiceOrderService;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PostAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $ownerA;

    private User $adminA;

    private User $barberUserA;

    private Barber $barberA;

    private Barber $barberA2;

    private Customer $customerA;

    private Customer $customerA2;

    private Service $serviceA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->companyA = Company::factory()->create(['name' => 'Empresa A']);
        $this->companyB = Company::factory()->create(['name' => 'Empresa B']);

        $this->ownerA = $this->member($this->companyA, CompanyRole::Owner);
        $this->adminA = $this->member($this->companyA, CompanyRole::Admin);
        $this->barberUserA = $this->member($this->companyA, CompanyRole::Barber);

        $this->barberA = $this->createBarber($this->companyA, ['name' => 'Barbeiro A']);
        $this->barberA2 = $this->createBarber($this->companyA, ['name' => 'Barbeiro B']);
        $this->linkBarber($this->barberUserA, $this->barberA);

        $this->customerA = $this->createCustomer($this->companyA, ['name' => 'Cliente A']);
        $this->customerA2 = $this->createCustomer($this->companyA, ['name' => 'Cliente B']);
        $this->serviceA = $this->createService($this->companyA, [
            'name' => 'Corte',
            'price' => '45.50',
            'duration_minutes' => 45,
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

    private function linkBarber(User $user, Barber $barber): void
    {
        app(TenantContext::class)->run($barber->company, function () use ($user, $barber): void {
            $barber->forceFill(['user_id' => $user->getKey()])->save();
        });
    }

    private function futureDate(int $hour = 10, int $minute = 0, int $days = 2): string
    {
        return now()->addDays($days)->setTime($hour, $minute)->format('Y-m-d\TH:i');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createAppointment(Company $company, array $overrides = []): Appointment
    {
        $barber = $overrides['barber'] ?? $this->barberA;
        $customer = $overrides['customer'] ?? $this->customerA;
        $service = $overrides['service'] ?? $this->serviceA;

        return app(TenantContext::class)->run($company, fn () => app(AppointmentService::class)->create([
            'barber_id' => $barber->getKey(),
            'customer_id' => $customer->getKey(),
            'service_id' => $service->getKey(),
            'starts_at' => $overrides['starts_at'] ?? $this->futureDate(),
        ]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createWalkIn(Company $company, array $overrides = []): ServiceOrder
    {
        $barber = $overrides['barber'] ?? $this->barberA;
        $customer = $overrides['customer'] ?? $this->customerA;
        $service = $overrides['service'] ?? $this->serviceA;

        return app(TenantContext::class)->run($company, fn () => app(ServiceOrderService::class)->createWalkIn([
            'barber_id' => $barber->getKey(),
            'customer_id' => $customer?->getKey(),
            'service_id' => $service->getKey(),
            'payments' => $overrides['payments'] ?? [['method' => PaymentMethod::Pix->value, 'amount' => (string) $service->price]],
        ]));
    }

    public function test_f01_estorno_de_atendimento_vinculado_a_agendamento_bloqueia_nova_conclusao_com_erro(): void
    {
        $appointment = $this->createAppointment($this->companyA);

        $this->actingAs($this->ownerA)->post(route('cash.appointments.conclude', $appointment), [
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ])->assertRedirect(route('cash.orders.create'));

        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();
        $this->actingAs($this->ownerA)
            ->patch(route('cash.orders.cancel', $order), ['reason' => 'Estorno para teste'])
            ->assertRedirect(route('cash.orders.show', $order));

        $this->actingAs($this->ownerA)
            ->from(route('appointments.show', $appointment))
            ->post(route('cash.appointments.conclude', $appointment), [
                'payments' => [['method' => 'cash', 'amount' => '45.50']],
            ])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseCount('service_orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(ServiceOrderStatus::Cancelled, $order->refresh()->status);
        $this->assertSame(AppointmentStatus::Completed, $appointment->refresh()->status);

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.create', ['appointment_id' => $appointment->getKey()]))
            ->assertRedirect(route('appointments.show', $appointment))
            ->assertSessionHas('status', 'Este agendamento não está disponível para conclusão.');
    }

    public function test_f02_servico_com_preco_zero_rejeitado_no_cadastro_e_atualizacao(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('services.store'), [
                'name' => 'Serviço grátis',
                'price' => '0',
                'duration_minutes' => 30,
            ])
            ->assertSessionHasErrors('price');

        $this->assertDatabaseMissing('services', ['name' => 'Serviço grátis']);

        $this->actingAs($this->ownerA)
            ->post(route('services.store'), [
                'name' => 'Serviço mínimo',
                'price' => '0,01',
                'duration_minutes' => 30,
            ])
            ->assertRedirect();

        $service = Service::query()->withoutGlobalScopes()->where('name', 'Serviço mínimo')->firstOrFail();
        $this->assertSame('0.01', $service->price);

        $this->actingAs($this->ownerA)
            ->put(route('services.update', $service), [
                'name' => 'Serviço mínimo',
                'price' => '0',
                'duration_minutes' => 30,
            ])
            ->assertSessionHasErrors('price');

        $this->assertSame('0.01', $service->refresh()->price);

        $this->actingAs($this->ownerA)->post(route('cash.orders.store'), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $service->getKey(),
            'payments' => [['method' => 'pix', 'amount' => '0.01']],
        ])->assertRedirect(route('cash.orders.create'));

        $this->assertDatabaseHas('service_orders', ['price' => '0.01']);
    }

    public function test_f03_barbeiro_inativo_perde_acesso_operacional_e_owner_preserva_historico(): void
    {
        $order = $this->createWalkIn($this->companyA);
        $appointment = $this->createAppointment($this->companyA);

        app(TenantContext::class)->run($this->companyA, function (): void {
            $this->barberA->forceFill(['is_active' => false])->save();
        });

        $this->actingAs($this->barberUserA)->get(route('dashboard'))->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('appointments.index'))->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('appointments.show', $appointment))->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('cash.index'))->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('cash.orders.index'))->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('cash.orders.show', $order))->assertForbidden();
        $this->actingAs($this->barberUserA)->post(route('cash.orders.store'), [
            'service_id' => $this->serviceA->getKey(),
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ])->assertForbidden();
        $this->actingAs($this->barberUserA)->post(route('cash.appointments.conclude', $appointment), [
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ])->assertForbidden();

        // Histórico preservado e acessível para owner/admin.
        $this->assertSame(ServiceOrderStatus::Paid, $order->refresh()->status);
        $this->assertDatabaseCount('service_orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->actingAs($this->ownerA)->get(route('cash.orders.show', $order))->assertOk();
        $this->actingAs($this->ownerA)->get(route('cash.orders.index'))->assertOk();
        $this->actingAs($this->ownerA)->get(route('appointments.show', $appointment))->assertOk();
        $this->actingAs($this->adminA)->get(route('appointments.index'))->assertOk();
    }

    public function test_f04_idempotencia_vinculada_ao_solicitante_e_payload(): void
    {
        $payload = [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'services' => [$this->serviceA->getKey()],
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
            'idempotency_key' => 'regression-key',
        ];

        $this->actingAs($this->ownerA)->post(route('cash.orders.store'), $payload)->assertRedirect(route('cash.orders.create'));
        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertNotNull($order->idempotency_hash);

        // Mesma requisição (mesmo usuário/payload) continua idempotente.
        $this->actingAs($this->ownerA)->post(route('cash.orders.store'), $payload)->assertRedirect(route('cash.orders.create'));
        $this->assertDatabaseCount('service_orders', 1);
        $this->assertDatabaseCount('payments', 1);

        // Mesma chave com payload diferente pelo mesmo usuário: rejeitada.
        $this->actingAs($this->ownerA)
            ->from(route('cash.orders.create'))
            ->post(route('cash.orders.store'), [...$payload, 'notes' => 'payload divergente'])
            ->assertSessionHasErrors('idempotency_key');
        $this->assertDatabaseCount('service_orders', 1);
        $this->assertDatabaseCount('payments', 1);

        // Mesma chave por outro usuário (admin): rejeitada, não retorna/duplica o atendimento do owner.
        $this->actingAs($this->adminA)
            ->from(route('cash.orders.create'))
            ->post(route('cash.orders.store'), $payload)
            ->assertSessionHasErrors('idempotency_key');
        $this->assertDatabaseCount('service_orders', 1);
        $this->assertDatabaseCount('payments', 1);

        // Mesma chave por outro barbeiro: rejeitada e não recebe o atendimento do primeiro.
        $barberUserB = $this->member($this->companyA, CompanyRole::Barber);
        $this->linkBarber($barberUserB, $this->barberA2);

        $this->actingAs($barberUserB)
            ->from(route('cash.orders.create'))
            ->post(route('cash.orders.store'), [...$payload, 'barber_id' => null])
            ->assertSessionHasErrors('idempotency_key');
        $this->assertDatabaseCount('service_orders', 1);
        $this->actingAs($barberUserB)->get(route('cash.orders.show', $order))->assertForbidden();
    }

    public function test_pagamentos_acima_do_limite_de_quatro_formas_sao_rejeitados(): void
    {
        $this->actingAs($this->ownerA)
            ->from(route('cash.orders.create'))
            ->post(route('cash.orders.store'), [
                'barber_id' => $this->barberA->getKey(),
                'services' => [$this->serviceA->getKey()],
                'payments' => [
                    ['method' => 'pix', 'amount' => '10.00'],
                    ['method' => 'cash', 'amount' => '10.00'],
                    ['method' => 'credit_card', 'amount' => '10.00'],
                    ['method' => 'debit_card', 'amount' => '10.00'],
                    ['method' => 'pix', 'amount' => '5.50'],
                ],
            ])
            ->assertSessionHasErrors('payments');

        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_f05_pdv_custom_controls_have_visible_focus_styles(): void
    {
        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('peer-focus-visible:ring-2', false);
    }

    public function test_f06_limites_de_quantidade_e_duracao_dos_servicos(): void
    {
        $services = [];
        foreach (range(1, 11) as $index) {
            $services[] = $this->createService($this->companyA, [
                'name' => 'Serviço '.$index,
                'price' => '10.00',
                'duration_minutes' => 30,
                'is_active' => true,
            ]);
        }

        $serviceIds = array_map(fn (Service $service) => $service->getKey(), $services);

        // Mais de 10 serviços: rejeitado na validação do request.
        $this->actingAs($this->ownerA)
            ->from(route('cash.orders.create'))
            ->post(route('cash.orders.store'), [
                'barber_id' => $this->barberA->getKey(),
                'services' => $serviceIds,
                'payments' => [['method' => 'pix', 'amount' => '110.00']],
            ])
            ->assertSessionHasErrors('services');

        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('service_order_items', 0);

        // Duração total acima de 1440 min (4 x 480): rejeitada no service, sem 500/registro parcial.
        $longServices = [];
        foreach (range(1, 4) as $index) {
            $longServices[] = $this->createService($this->companyA, [
                'name' => 'Longo '.$index,
                'price' => '50.00',
                'duration_minutes' => 480,
                'is_active' => true,
            ])->getKey();
        }

        $this->actingAs($this->ownerA)
            ->from(route('cash.orders.create'))
            ->post(route('cash.orders.store'), [
                'barber_id' => $this->barberA->getKey(),
                'services' => $longServices,
                'payments' => [['method' => 'pix', 'amount' => '200.00']],
            ])
            ->assertSessionHasErrors('services');

        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('service_order_items', 0);

        // Dentro do limite (3 x 480 = 1440): aceito.
        $this->actingAs($this->ownerA)->post(route('cash.orders.store'), [
            'barber_id' => $this->barberA->getKey(),
            'services' => array_slice($longServices, 0, 3),
            'payments' => [['method' => 'pix', 'amount' => '150.00']],
        ])->assertRedirect(route('cash.orders.create'));

        $this->assertDatabaseCount('service_orders', 1);
        $this->assertDatabaseHas('service_orders', ['duration_minutes' => 1440]);
    }

    public function test_f07_database_rejects_invalid_service_order_status(): void
    {
        $order = $this->createWalkIn($this->companyA);

        $this->expectException(QueryException::class);

        DB::table('service_orders')->where('id', $order->getKey())->update(['status' => 'invalid']);
    }

    public function test_f07_database_rejects_non_positive_payment_amount(): void
    {
        $order = $this->createWalkIn($this->companyA);

        $this->expectException(QueryException::class);

        DB::table('payments')->insert([
            'company_id' => $this->companyA->getKey(),
            'service_order_id' => $order->getKey(),
            'method' => PaymentMethod::DebitCard->value,
            'amount' => '0',
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_f09_barbeiro_ve_somente_proprios_agendamentos_e_owner_admin_veem_todos(): void
    {
        $own = $this->createAppointment($this->companyA, [
            'barber' => $this->barberA,
            'customer' => $this->customerA,
            'starts_at' => $this->futureDate(9, 0),
        ]);
        $other = $this->createAppointment($this->companyA, [
            'barber' => $this->barberA2,
            'customer' => $this->customerA2,
            'starts_at' => $this->futureDate(11, 0),
        ]);

        $this->actingAs($this->barberUserA)
            ->get(route('appointments.index'))
            ->assertOk()
            ->assertViewHas('appointments', fn ($appointments) => $appointments->total() === 1 && $appointments->first()->is($own));

        // Filtro tentando outro barbeiro é forçado ao próprio.
        $this->actingAs($this->barberUserA)
            ->get(route('appointments.index', ['barber_id' => $this->barberA2->getKey()]))
            ->assertOk()
            ->assertViewHas('appointments', fn ($appointments) => $appointments->total() === 1 && $appointments->first()->is($own));

        $this->actingAs($this->barberUserA)->get(route('appointments.show', $own))->assertOk();
        $this->actingAs($this->barberUserA)->get(route('appointments.show', $other))->assertForbidden();

        $this->actingAs($this->ownerA)
            ->get(route('appointments.index'))
            ->assertOk()
            ->assertViewHas('appointments', fn ($appointments) => $appointments->total() === 2);
        $this->actingAs($this->ownerA)->get(route('appointments.show', $other))->assertOk();
        $this->actingAs($this->adminA)->get(route('appointments.show', $other))->assertOk();

        $appointmentB = $this->createAppointment($this->companyB, [
            'barber' => $this->createBarber($this->companyB, ['name' => 'Barbeiro B']),
            'customer' => $this->createCustomer($this->companyB, ['name' => 'Cliente B']),
            'service' => $this->createService($this->companyB, ['name' => 'Serviço B', 'price' => '30.00', 'duration_minutes' => 30]),
        ]);
        $this->actingAs($this->barberUserA)->get(route('appointments.show', $appointmentB))->assertNotFound();
    }

    public function test_usuario_com_multiplas_empresas_respeita_tenant_ativo_no_caixa(): void
    {
        // Usuário é owner em A e barbeiro (vinculado) em B.
        $user = $this->ownerA;
        $companyB = $this->companyB;
        $companyB->memberships()->create(['user_id' => $user->getKey(), 'role' => CompanyRole::Barber]);

        $barberB = $this->createBarber($companyB, ['name' => 'Barbeiro B']);
        $this->linkBarber($user, $barberB);
        $customerB = $this->createCustomer($companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($companyB, ['name' => 'Serviço B', 'price' => '30.00', 'duration_minutes' => 30]);

        $this->createWalkIn($this->companyA, [
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ]);
        $this->createWalkIn($companyB, [
            'barber' => $barberB,
            'customer' => $customerB,
            'service' => $serviceB,
            'payments' => [['method' => 'cash', 'amount' => '30.00']],
        ]);

        $this->actingAs($user)->post(route('companies.switch', $companyB))->assertRedirect(route('dashboard'));
        $this->actingAs($user)
            ->get(route('cash.index'))
            ->assertOk()
            ->assertViewHas('receivedTotal', '30.00')
            ->assertViewHas('ordersCount', 1);

        $this->actingAs($user)->post(route('companies.switch', $this->companyA))->assertRedirect(route('dashboard'));
        $this->actingAs($user)
            ->get(route('cash.index'))
            ->assertOk()
            ->assertViewHas('receivedTotal', '45.50')
            ->assertViewHas('ordersCount', 1);
    }

    public function test_policies_negam_tenant_nulo_empresa_inativa_e_barbeiro_inativo(): void
    {
        $order = $this->createWalkIn($this->companyA);
        $appointment = $this->createAppointment($this->companyA);
        $serviceOrderPolicy = new ServiceOrderPolicy;
        $appointmentPolicy = new AppointmentPolicy;

        // Sem contexto de tenant ativo.
        app(TenantContext::class)->clear();
        $this->assertFalse($serviceOrderPolicy->viewAny($this->ownerA));
        $this->assertFalse($serviceOrderPolicy->view($this->ownerA, $order));
        $this->assertFalse($serviceOrderPolicy->create($this->ownerA));
        $this->assertFalse($appointmentPolicy->viewAny($this->ownerA));
        $this->assertFalse($appointmentPolicy->view($this->ownerA, $appointment));

        // Empresa inativa.
        app(TenantContext::class)->run($this->companyA, function () use ($serviceOrderPolicy, $appointmentPolicy, $order, $appointment): void {
            $this->companyA->forceFill(['is_active' => false])->save();

            $this->assertFalse($serviceOrderPolicy->viewAny($this->ownerA));
            $this->assertFalse($serviceOrderPolicy->view($this->ownerA, $order));
            $this->assertFalse($appointmentPolicy->viewAny($this->ownerA));
            $this->assertFalse($appointmentPolicy->view($this->ownerA, $appointment));

            $this->companyA->forceFill(['is_active' => true])->save();
        });

        // Barbeiro inativo não visualiza nem conclui.
        app(TenantContext::class)->run($this->companyA, function () use ($serviceOrderPolicy, $appointmentPolicy, $order, $appointment): void {
            $this->barberA->forceFill(['is_active' => false])->save();

            $this->assertFalse($serviceOrderPolicy->viewAny($this->barberUserA));
            $this->assertFalse($serviceOrderPolicy->view($this->barberUserA, $order));
            $this->assertFalse($appointmentPolicy->viewAny($this->barberUserA));
            $this->assertFalse($appointmentPolicy->view($this->barberUserA, $appointment));
            $this->assertFalse($appointmentPolicy->conclude($this->barberUserA, $appointment));
        });
    }
}
