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
use App\Services\AppointmentService;
use App\Services\ServiceOrderService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BarberCashTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $ownerA;

    private User $barberUserA;

    private User $barberWithoutLink;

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

        $this->ownerA = $this->member($this->companyA, CompanyRole::Owner, 'owner@example.com');
        $this->barberUserA = $this->member($this->companyA, CompanyRole::Barber, 'barbeiro@example.com');
        $this->barberWithoutLink = $this->member($this->companyA, CompanyRole::Barber, 'sem-vinculo@example.com');

        $this->barberA = $this->createBarber($this->companyA, ['name' => 'Barbeiro A']);
        $this->barberA2 = $this->createBarber($this->companyA, ['name' => 'Barbeiro A2']);
        $this->linkBarber($this->barberUserA, $this->barberA);

        $this->customerA = $this->createCustomer($this->companyA, ['name' => 'Cliente A']);
        $this->customerA2 = $this->createCustomer($this->companyA, ['name' => 'Cliente Outro']);
        $this->serviceA = $this->createService($this->companyA, [
            'name' => 'Corte',
            'price' => '45.50',
            'duration_minutes' => 45,
        ]);
    }

    private function member(Company $company, CompanyRole $role, ?string $email = null, string $password = 'password123'): User
    {
        $attributes = ['password' => Hash::make($password)];

        if ($email !== null) {
            $attributes['email'] = $email;
        }

        $user = User::factory()->create($attributes);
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
        $payments = $overrides['payments'] ?? [['method' => PaymentMethod::Pix->value, 'amount' => (string) $service->price]];

        return app(TenantContext::class)->run($company, fn () => app(ServiceOrderService::class)->createWalkIn([
            'barber_id' => $barber->getKey(),
            'customer_id' => $customer?->getKey(),
            'service_id' => $service->getKey(),
            'payments' => $payments,
        ]));
    }

    public function test_owner_and_barber_can_login(): void
    {
        $this->post(route('login.store'), [
            'email' => 'owner@example.com',
            'password' => 'password123',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->ownerA);

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'email' => 'barbeiro@example.com',
            'password' => 'password123',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->barberUserA);
    }

    public function test_user_links_to_barber_only_within_same_company(): void
    {
        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $this->linkBarber($this->barberWithoutLink, $barberB);

        $this->assertNull($this->barberWithoutLink->barberIn($this->companyA));
        $this->assertSame($barberB->getKey(), $this->barberWithoutLink->barberIn($this->companyB)?->getKey());
        $this->assertSame($this->barberA->getKey(), $this->barberUserA->barberIn($this->companyA)?->getKey());
        $this->assertNull($this->barberUserA->barberIn($this->companyB));

        // Usuário com papel barbeiro vinculado a barbeiro de outra empresa não acessa o Caixa de A.
        $this->actingAs($this->barberWithoutLink)->get(route('cash.index'))->assertForbidden();
        $this->actingAs($this->barberWithoutLink)->post(route('cash.orders.store'), [
            'service_id' => $this->serviceA->getKey(),
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ])->assertForbidden();
    }

    public function test_barber_cannot_change_own_barber_link_through_barber_update(): void
    {
        $this->actingAs($this->ownerA)
            ->put(route('barbers.update', $this->barberA), [
                'name' => 'Barbeiro A',
                'email' => 'barbeiro@example.com',
                'phone' => null,
                'is_active' => '1',
                'user_id' => $this->barberWithoutLink->getKey(),
                'company_id' => $this->companyB->getKey(),
            ])
            ->assertRedirect(route('barbers.show', $this->barberA));

        $this->barberA->refresh();
        $this->assertSame($this->barberUserA->getKey(), $this->barberA->user_id);
        $this->assertSame($this->companyA->getKey(), $this->barberA->company_id);
    }

    public function test_barber_without_link_cannot_access_or_register_cash(): void
    {
        $this->actingAs($this->barberWithoutLink)->get(route('cash.index'))->assertForbidden();
        $this->actingAs($this->barberWithoutLink)->get(route('cash.orders.index'))->assertForbidden();
        $this->actingAs($this->barberWithoutLink)->get(route('cash.orders.create'))->assertForbidden();
        $this->actingAs($this->barberWithoutLink)->post(route('cash.orders.store'), [
            'service_id' => $this->serviceA->getKey(),
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ])->assertForbidden();

        $this->assertDatabaseCount('service_orders', 0);
    }

    public function test_barber_registers_own_attendance_with_single_payment_and_server_snapshot(): void
    {
        $response = $this->actingAs($this->barberUserA)->post(route('cash.orders.store'), [
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'payments' => [
                ['method' => 'pix', 'amount' => '45.50'],
            ],
            'price' => '0.01',
            'company_id' => $this->companyB->getKey(),
            'notes' => 'Atendimento próprio do barbeiro.',
        ]);

        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();

        $response->assertRedirect(route('cash.orders.create'));
        $response->assertSessionHas('status', 'Atendimento registrado com sucesso!');
        $this->assertSame($this->barberA->getKey(), $order->barber_id);
        $this->assertSame($this->companyA->getKey(), $order->company_id);
        $this->assertSame('Corte', $order->service_name);
        $this->assertSame('45.50', $order->price);
        $this->assertSame(45, $order->duration_minutes);
        $this->assertNull($order->appointment_id);
        $this->assertDatabaseHas('payments', [
            'service_order_id' => $order->getKey(),
            'method' => PaymentMethod::Pix->value,
            'amount' => '45.50',
        ]);

        $this->actingAs($this->barberUserA)
            ->get(route('cash.orders.show', $order))
            ->assertOk()
            ->assertSee('Corte');
    }

    public function test_barber_cannot_register_or_view_attendance_for_another_barber(): void
    {
        $this->actingAs($this->barberUserA)->post(route('cash.orders.store'), [
            'barber_id' => $this->barberA2->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ])->assertSessionHasErrors('barber_id');

        $this->assertDatabaseCount('service_orders', 0);

        $otherOrder = $this->createWalkIn($this->companyA, [
            'barber' => $this->barberA2,
            'customer' => $this->customerA2,
        ]);
        $ownOrder = $this->createWalkIn($this->companyA, [
            'barber' => $this->barberA,
            'customer' => $this->customerA,
        ]);

        $this->actingAs($this->barberUserA)->get(route('cash.orders.show', $otherOrder))->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('cash.orders.show', $ownOrder))->assertOk();

        $this->actingAs($this->barberUserA)
            ->get(route('cash.orders.index'))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 1 && $orders->first()->is($ownOrder))
            ->assertSee('Cliente A');

        // Filtro tentando outro barbeiro é ignorado/forçado para o próprio barbeiro.
        $this->actingAs($this->barberUserA)
            ->get(route('cash.orders.index', ['barber_id' => $this->barberA2->getKey()]))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 1 && $orders->first()->is($ownOrder));
    }

    public function test_barber_cash_and_dashboard_show_only_own_totals(): void
    {
        $this->createWalkIn($this->companyA, [
            'barber' => $this->barberA,
            'customer' => $this->customerA,
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ]);
        $this->createWalkIn($this->companyA, [
            'barber' => $this->barberA2,
            'customer' => $this->customerA2,
            'payments' => [['method' => 'cash', 'amount' => '45.50']],
        ]);
        $this->createAppointment($this->companyA, ['barber' => $this->barberA2, 'customer' => $this->customerA2]);

        $this->actingAs($this->barberUserA)
            ->get(route('cash.index'))
            ->assertOk()
            ->assertViewHas('receivedTotal', '45.50')
            ->assertViewHas('ordersCount', 1)
            ->assertViewHas('byMethod', fn ($byMethod) => (string) $byMethod[PaymentMethod::Pix->value] === '45.50'
                && ! isset($byMethod[PaymentMethod::Cash->value]))
            ->assertViewHas('pendingAppointmentsCount', 0)
            ->assertSee('Meus recebimentos hoje')
            ->assertDontSee('Cliente Outro');

        $this->actingAs($this->barberUserA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Meus recebimentos hoje')
            ->assertDontSee('Faturamento hoje')
            ->assertDontSee('Cliente Outro')
            ->assertViewHas('todayReceived', '45.50')
            ->assertViewHas('todayOrdersCount', 1)
            ->assertViewHas('canViewFinancials', false)
            ->assertViewHas('showFinancials', true);
    }

    public function test_barber_cannot_cancel_or_estornar_own_order(): void
    {
        $order = $this->createWalkIn($this->companyA, ['barber' => $this->barberA]);

        $this->actingAs($this->barberUserA)
            ->patch(route('cash.orders.cancel', $order), ['reason' => 'Tentativa'])
            ->assertForbidden();

        $this->assertSame(ServiceOrderStatus::Paid, $order->refresh()->status);
    }

    public function test_barber_can_conclude_only_own_appointment_idempotently(): void
    {
        $otherAppointment = $this->createAppointment($this->companyA, [
            'barber' => $this->barberA2,
            'customer' => $this->customerA2,
            'starts_at' => $this->futureDate(11, 0),
        ]);
        $ownAppointment = $this->createAppointment($this->companyA, [
            'barber' => $this->barberA,
            'customer' => $this->customerA,
            'starts_at' => $this->futureDate(14, 0),
        ]);

        // Barbeiro não pode abrir checkout nem concluir agendamento de outro profissional.
        $this->actingAs($this->barberUserA)
            ->get(route('cash.orders.create', ['appointment_id' => $otherAppointment->getKey()]))
            ->assertForbidden();
        $this->actingAs($this->barberUserA)->post(route('cash.appointments.conclude', $otherAppointment), [
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ])->assertForbidden();

        $this->assertSame(AppointmentStatus::Scheduled, $otherAppointment->refresh()->status);
        $this->assertDatabaseCount('service_orders', 0);

        // Conclui o próprio agendamento (o snapshot do agendamento é preservado mesmo se o serviço mudar).
        app(TenantContext::class)->run($this->companyA, function (): void {
            Service::query()->findOrFail($this->serviceA->getKey())->update([
                'name' => 'Corte Renomeado',
                'price' => '99.00',
                'duration_minutes' => 90,
            ]);
        });

        $this->actingAs($this->barberUserA)
            ->get(route('cash.orders.create', ['appointment_id' => $ownAppointment->getKey()]))
            ->assertOk()
            ->assertSee('Concluir agendamento')
            ->assertDontSee('name="barber_id"', false);

        $first = $this->actingAs($this->barberUserA)->post(route('cash.appointments.conclude', $ownAppointment), [
            'payments' => [['method' => 'cash', 'amount' => '45.50']],
        ]);
        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();
        $first->assertRedirect(route('cash.orders.create'));

        $this->assertSame($this->barberA->getKey(), $order->barber_id);
        $this->assertSame('45.50', $order->price);
        $this->assertSame(45, $order->duration_minutes);
        $this->assertSame('Corte Renomeado', $order->service_name);
        $this->assertSame(AppointmentStatus::Completed, $ownAppointment->refresh()->status);

        $second = $this->actingAs($this->barberUserA)->post(route('cash.appointments.conclude', $ownAppointment), [
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ]);
        $second->assertRedirect(route('cash.orders.create'));

        $this->assertDatabaseCount('service_orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', ['service_order_id' => $order->getKey(), 'method' => PaymentMethod::Cash->value]);
    }

    public function test_barber_single_payment_supports_all_methods_and_split_payments(): void
    {
        foreach (PaymentMethod::cases() as $method) {
            $this->actingAs($this->barberUserA)->post(route('cash.orders.store'), [
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'payments' => [['method' => $method->value, 'amount' => '45.50']],
            ])->assertRedirect();

            $this->assertDatabaseHas('payments', ['method' => $method->value, 'amount' => '45.50']);
        }

        $this->actingAs($this->barberUserA)->post(route('cash.orders.store'), [
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'payments' => [
                ['method' => 'pix', 'amount' => '20.00'],
                ['method' => 'cash', 'amount' => '25.50'],
            ],
        ])->assertRedirect();

        $this->assertDatabaseCount('service_orders', 5);
        $this->assertDatabaseCount('payments', 6);
    }

    public function test_barber_cannot_tamper_amount_or_use_inactive_service(): void
    {
        $this->actingAs($this->barberUserA)
            ->from(route('cash.orders.create'))
            ->post(route('cash.orders.store'), [
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'payments' => [['method' => 'pix', 'amount' => '0.01']],
            ])
            ->assertSessionHasErrors('payments');

        $this->assertDatabaseCount('service_orders', 0);

        $inactiveService = $this->createService($this->companyA, [
            'name' => 'Inativo',
            'price' => '30.00',
            'duration_minutes' => 30,
            'is_active' => false,
        ]);

        $this->actingAs($this->barberUserA)
            ->from(route('cash.orders.create'))
            ->post(route('cash.orders.store'), [
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $inactiveService->getKey(),
                'payments' => [['method' => 'pix', 'amount' => '30.00']],
            ])
            ->assertSessionHasErrors('service_id');

        $this->assertDatabaseCount('service_orders', 0);
    }

    public function test_barber_cannot_access_cash_data_from_another_company(): void
    {
        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B', 'price' => '30.00', 'duration_minutes' => 30]);
        $orderB = $this->createWalkIn($this->companyB, [
            'barber' => $barberB,
            'customer' => $customerB,
            'service' => $serviceB,
            'payments' => [['method' => 'pix', 'amount' => '30.00']],
        ]);

        $this->actingAs($this->barberUserA)->get(route('cash.orders.show', $orderB))->assertNotFound();
        $this->actingAs($this->barberUserA)->patch(route('cash.orders.cancel', $orderB), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($this->barberUserA)
            ->get(route('cash.orders.index'))
            ->assertOk()
            ->assertDontSee('Cliente B');

        $this->actingAs($this->barberUserA)
            ->get(route('cash.index'))
            ->assertOk()
            ->assertViewHas('receivedTotal', '0.00')
            ->assertDontSee('Cliente B');
    }

    public function test_barber_pdv_page_hides_barber_selection_and_shows_linked_professional(): void
    {
        $this->actingAs($this->barberUserA)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('REGISTRAR GANHO')
            ->assertSee('Barbeiro A')
            ->assertSee('Você')
            ->assertDontSee('name="barber_id"', false);

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('name="barber_id"', false);
    }

    public function test_owner_keeps_global_cash_and_can_select_any_barber(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('cash.orders.store'), [
                'barber_id' => $this->barberA2->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'payments' => [['method' => 'debit_card', 'amount' => '45.50']],
            ])
            ->assertRedirect();

        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->barberA2->getKey(), $order->barber_id);

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.index'))
            ->assertOk()
            ->assertSee('Cliente A');

        $this->actingAs($this->ownerA)
            ->get(route('cash.index'))
            ->assertOk()
            ->assertViewHas('receivedTotal', '45.50')
            ->assertViewHas('ordersCount', 1);
    }
}
