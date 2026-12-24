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
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\ServiceOrderService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceOrderManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $ownerA;

    private User $ownerB;

    private User $adminA;

    private User $barberUserA;

    private Company $companyA;

    private Company $companyB;

    private Barber $barberA;

    private Barber $barberA2;

    private Customer $customerA;

    private Customer $customerA2;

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

        $this->barberA = $this->createBarber($this->companyA, ['name' => 'Carlos Barbeiro']);
        $this->barberA2 = $this->createBarber($this->companyA, ['name' => 'Bruno Barbeiro']);
        $this->customerA = $this->createCustomer($this->companyA, ['name' => 'Maria Cliente']);
        $this->customerA2 = $this->createCustomer($this->companyA, ['name' => 'João Cliente']);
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

    private function futureDate(int $hour, int $minute = 0, int $days = 2): string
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
            'starts_at' => $overrides['starts_at'] ?? $this->futureDate(10, 0),
            'notes' => $overrides['notes'] ?? null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createWalkIn(Company $company, array $overrides = []): ServiceOrder
    {
        $barber = $overrides['barber'] ?? $this->barberA;
        $customer = array_key_exists('customer', $overrides) ? $overrides['customer'] : $this->customerA;
        $service = $overrides['service'] ?? $this->serviceA;
        $payments = $overrides['payments'] ?? [['method' => PaymentMethod::Pix->value, 'amount' => (string) $service->price]];

        return app(TenantContext::class)->run($company, fn () => app(ServiceOrderService::class)->createWalkIn([
            'barber_id' => $barber->getKey(),
            'customer_id' => $customer?->getKey(),
            'service_id' => $service->getKey(),
            'payments' => $payments,
            'notes' => $overrides['notes'] ?? null,
        ]));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('cash.index'))->assertRedirect(route('login'));
        $this->get(route('cash.orders.index'))->assertRedirect(route('login'));
    }

    public function test_barber_cannot_access_cash_module_and_admin_can(): void
    {
        $appointment = $this->createAppointment($this->companyA);
        $order = $this->createWalkIn($this->companyA);

        $this->actingAs($this->barberUserA)->get(route('cash.index'))->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('cash.orders.index'))->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('cash.orders.create'))->assertForbidden();
        $this->actingAs($this->barberUserA)->post(route('cash.orders.store'), [])->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('cash.orders.show', $order))->assertForbidden();
        $this->actingAs($this->barberUserA)->patch(route('cash.orders.cancel', $order), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->barberUserA)->post(route('cash.appointments.conclude', $appointment), [])->assertForbidden();

        $this->actingAs($this->adminA)->get(route('cash.index'))->assertOk();
        $this->actingAs($this->adminA)->get(route('cash.orders.index'))->assertOk();
    }

    public function test_owner_can_conclude_appointment_with_payment_and_snapshot(): void
    {
        $appointment = $this->createAppointment($this->companyA);

        $response = $this->actingAs($this->ownerA)->post(route('cash.appointments.conclude', $appointment), [
            'payments' => [
                ['method' => 'pix', 'amount' => '45,50'],
            ],
            'notes' => 'Pago no Pix.',
            'price' => '0.01',
            'status' => 'cancelled',
            'company_id' => $this->companyB->getKey(),
        ]);

        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();

        $response->assertRedirect(route('cash.orders.create'));
        $response->assertSessionHas('status', 'Atendimento concluído e registrado com sucesso!');

        $this->assertSame($this->companyA->getKey(), $order->company_id);
        $this->assertSame($appointment->getKey(), $order->appointment_id);
        $this->assertSame($this->barberA->getKey(), $order->barber_id);
        $this->assertSame($this->customerA->getKey(), $order->customer_id);
        $this->assertSame($this->serviceA->getKey(), $order->service_id);
        $this->assertSame('Corte masculino', $order->service_name);
        $this->assertSame('45.50', $order->price);
        $this->assertSame(45, $order->duration_minutes);
        $this->assertSame(ServiceOrderStatus::Paid, $order->status);
        $this->assertSame('Pago no Pix.', $order->notes);

        $this->assertDatabaseHas('service_order_items', [
            'company_id' => $this->companyA->getKey(),
            'service_order_id' => $order->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'service_name' => 'Corte masculino',
            'price' => '45.50',
            'duration_minutes' => 45,
        ]);

        $payment = Payment::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->companyA->getKey(), $payment->company_id);
        $this->assertSame($order->getKey(), $payment->service_order_id);
        $this->assertSame(PaymentMethod::Pix, $payment->method);
        $this->assertSame('45.50', $payment->amount);
        $this->assertNotNull($payment->paid_at);

        $this->assertSame(AppointmentStatus::Completed, $appointment->refresh()->status);
    }

    public function test_concluding_same_appointment_twice_is_idempotent(): void
    {
        $appointment = $this->createAppointment($this->companyA);

        $first = $this->actingAs($this->ownerA)->post(route('cash.appointments.conclude', $appointment), [
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ]);
        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();
        $first->assertRedirect(route('cash.orders.create'));

        $second = $this->actingAs($this->ownerA)->post(route('cash.appointments.conclude', $appointment), [
            'payments' => [['method' => 'cash', 'amount' => '45.50']],
        ]);
        $second->assertRedirect(route('cash.orders.create'));

        $this->assertDatabaseCount('service_orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', [
            'service_order_id' => $order->getKey(),
            'method' => PaymentMethod::Pix->value,
        ]);
        $this->assertSame(AppointmentStatus::Completed, $appointment->refresh()->status);
    }

    public function test_cancelled_appointment_cannot_be_concluded(): void
    {
        $appointment = $this->createAppointment($this->companyA);
        $this->actingAs($this->ownerA)->patch(route('appointments.cancel', $appointment), [])->assertRedirect();

        $this->actingAs($this->ownerA)
            ->from(route('appointments.show', $appointment))
            ->post(route('cash.appointments.conclude', $appointment), [
                'payments' => [['method' => 'pix', 'amount' => '45.50']],
            ])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(AppointmentStatus::Cancelled, $appointment->refresh()->status);
    }

    public function test_failed_payment_validation_rolls_back_appointment_completion(): void
    {
        $appointment = $this->createAppointment($this->companyA);

        $this->actingAs($this->ownerA)
            ->from(route('appointments.show', $appointment))
            ->post(route('cash.appointments.conclude', $appointment), [
                'payments' => [['method' => 'pix', 'amount' => '20.00']],
            ])
            ->assertSessionHasErrors('payments');

        $this->assertSame(AppointmentStatus::Scheduled, $appointment->refresh()->status);
        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_payments_validation_rejects_invalid_values_and_duplicate_methods(): void
    {
        $appointment = $this->createAppointment($this->companyA);

        $invalidCases = [
            ['payments' => [['method' => 'pix', 'amount' => '-5']]],
            ['payments' => [['method' => 'pix', 'amount' => '0']]],
            ['payments' => [['method' => 'pix', 'amount' => '10.555']]],
            ['payments' => [['method' => 'bitcoin', 'amount' => '45.50']]],
            ['payments' => [['method' => 'pix', 'amount' => '20.00'], ['method' => 'pix', 'amount' => '25.50']]],
        ];

        foreach ($invalidCases as $payload) {
            $this->actingAs($this->ownerA)
                ->from(route('appointments.show', $appointment))
                ->post(route('cash.appointments.conclude', $appointment), $payload)
                ->assertSessionHasErrors();
        }

        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(AppointmentStatus::Scheduled, $appointment->refresh()->status);
    }

    public function test_split_payments_are_accepted_when_sum_matches_total(): void
    {
        $appointment = $this->createAppointment($this->companyA);

        $this->actingAs($this->ownerA)->post(route('cash.appointments.conclude', $appointment), [
            'payments' => [
                ['method' => 'pix', 'amount' => '20.00'],
                ['method' => 'cash', 'amount' => '25.50'],
            ],
        ])->assertRedirect();

        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseHas('payments', ['service_order_id' => $order->getKey(), 'method' => 'pix', 'amount' => '20.00']);
        $this->assertDatabaseHas('payments', ['service_order_id' => $order->getKey(), 'method' => 'cash', 'amount' => '25.50']);
    }

    public function test_owner_can_create_walk_in_order_without_customer_and_snapshot_survives_service_changes(): void
    {
        $response = $this->actingAs($this->ownerA)->post(route('cash.orders.store'), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => null,
            'service_id' => $this->serviceA->getKey(),
            'payments' => [
                ['method' => 'credit_card', 'amount' => '25.00'],
                ['method' => 'debit_card', 'amount' => '20.50'],
            ],
            'notes' => 'Cliente sem cadastro.',
            'company_id' => $this->companyB->getKey(),
            'price' => '1.00',
        ]);

        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();
        $response->assertRedirect(route('cash.orders.create'));

        $this->assertNull($order->appointment_id);
        $this->assertNull($order->customer_id);
        $this->assertSame($this->companyA->getKey(), $order->company_id);
        $this->assertSame('Corte masculino', $order->service_name);
        $this->assertSame('45.50', $order->price);
        $this->assertSame(45, $order->duration_minutes);
        $this->assertDatabaseCount('payments', 2);

        app(TenantContext::class)->run($this->companyA, function () use ($order): void {
            Service::query()->findOrFail($order->service_id)->update([
                'name' => 'Corte Premium',
                'price' => '99.00',
                'duration_minutes' => 90,
            ]);
        });

        $order->refresh();
        $this->assertSame('Corte masculino', $order->service_name);
        $this->assertSame('45.50', $order->price);
        $this->assertSame(45, $order->duration_minutes);
    }

    public function test_walk_in_validation_rejects_inactive_missing_and_cross_tenant_resources(): void
    {
        $inactiveBarber = $this->createBarber($this->companyA, ['name' => 'Inativo', 'is_active' => false]);
        $inactiveCustomer = $this->createCustomer($this->companyA, ['name' => 'Inativo', 'is_active' => false]);
        $inactiveService = $this->createService($this->companyA, ['name' => 'Inativo', 'is_active' => false]);

        $this->actingAs($this->ownerA)->post(route('cash.orders.store'), [
            'barber_id' => $inactiveBarber->getKey(),
            'customer_id' => $inactiveCustomer->getKey(),
            'service_id' => $inactiveService->getKey(),
            'payments' => [['method' => 'pix', 'amount' => '20.00']],
        ])->assertSessionHasErrors(['barber_id', 'customer_id', 'service_id']);

        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B', 'price' => '30.00', 'duration_minutes' => 30]);

        $this->actingAs($this->ownerA)->post(route('cash.orders.store'), [
            'barber_id' => $barberB->getKey(),
            'customer_id' => $customerB->getKey(),
            'service_id' => $serviceB->getKey(),
            'payments' => [['method' => 'pix', 'amount' => '30.00']],
        ])->assertSessionHasErrors(['barber_id', 'customer_id', 'service_id']);

        $this->assertDatabaseCount('service_orders', 0);
    }

    public function test_cross_tenant_appointment_cannot_be_concluded_or_accessed(): void
    {
        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B', 'price' => '30.00', 'duration_minutes' => 30]);
        $appointmentB = $this->createAppointment($this->companyB, [
            'barber' => $barberB,
            'customer' => $customerB,
            'service' => $serviceB,
        ]);

        $this->actingAs($this->ownerA)->get(route('cash.orders.create', ['appointment_id' => $appointmentB->getKey()]))->assertNotFound();
        $this->actingAs($this->ownerA)->post(route('cash.appointments.conclude', $appointmentB), [
            'payments' => [['method' => 'pix', 'amount' => '30.00']],
        ])->assertNotFound();

        $this->assertDatabaseCount('service_orders', 0);
        $this->assertSame(AppointmentStatus::Scheduled, $appointmentB->refresh()->status);
    }

    public function test_estorno_requires_permission_reason_and_preserves_history(): void
    {
        $order = $this->createWalkIn($this->companyA);
        $orderB = $this->createWalkIn($this->companyB, [
            'barber' => $this->createBarber($this->companyB, ['name' => 'Barbeiro B']),
            'customer' => $this->createCustomer($this->companyB, ['name' => 'Cliente B']),
            'service' => $this->createService($this->companyB, ['name' => 'Serviço B', 'price' => '30.00', 'duration_minutes' => 30]),
            'payments' => [['method' => 'pix', 'amount' => '30.00']],
        ]);

        $this->actingAs($this->ownerA)->get(route('cash.orders.show', $orderB))->assertNotFound();
        $this->actingAs($this->ownerA)->patch(route('cash.orders.cancel', $orderB), ['reason' => 'x'])->assertNotFound();

        $this->actingAs($this->ownerA)
            ->from(route('cash.orders.show', $order))
            ->patch(route('cash.orders.cancel', $order), [])
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->ownerA)
            ->patch(route('cash.orders.cancel', $order), ['reason' => 'Cliente desistiu'])
            ->assertRedirect(route('cash.orders.show', $order));

        $order->refresh();
        $this->assertSame(ServiceOrderStatus::Cancelled, $order->status);
        $this->assertNotNull($order->cancelled_at);
        $this->assertSame('Cliente desistiu', $order->cancellation_reason);
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseHas('payments', ['service_order_id' => $order->getKey(), 'amount' => '45.50']);

        $cancelledAt = $order->cancelled_at;

        $this->actingAs($this->ownerA)
            ->patch(route('cash.orders.cancel', $order), ['reason' => 'Outro motivo'])
            ->assertRedirect(route('cash.orders.show', $order))
            ->assertSessionHas('status', 'Atendimento já estava estornado.');

        $order->refresh();
        $this->assertSame('Cliente desistiu', $order->cancellation_reason);
        $this->assertTrue($cancelledAt->equalTo($order->cancelled_at));

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.show', $order))
            ->assertOk()
            ->assertSee('Estornado')
            ->assertSee('Cliente desistiu');
    }

    public function test_cash_dashboard_totals_and_payment_breakdown_exclude_cancelled_and_other_companies(): void
    {
        $order1 = $this->createWalkIn($this->companyA, [
            'payments' => [
                ['method' => 'pix', 'amount' => '20.00'],
                ['method' => 'cash', 'amount' => '25.50'],
            ],
        ]);
        $this->createWalkIn($this->companyA, [
            'service' => $this->serviceA2,
            'payments' => [['method' => 'cash', 'amount' => '20.00']],
        ]);
        $cancelled = $this->createWalkIn($this->companyA, [
            'service' => $this->serviceA2,
            'payments' => [['method' => 'pix', 'amount' => '20.00']],
        ]);
        app(TenantContext::class)->run($this->companyA, fn () => app(ServiceOrderService::class)->cancel($cancelled, 'Estorno de teste'));

        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B', 'price' => '30.00', 'duration_minutes' => 30]);
        $this->createWalkIn($this->companyB, [
            'barber' => $barberB,
            'customer' => $customerB,
            'service' => $serviceB,
            'payments' => [['method' => 'pix', 'amount' => '30.00']],
        ]);

        $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);

        $this->actingAs($this->ownerA)
            ->get(route('cash.index'))
            ->assertOk()
            ->assertViewHas('receivedTotal', '65.50')
            ->assertViewHas('ordersCount', 2)
            ->assertViewHas('serviceValue', '65.50')
            ->assertViewHas('pendingAppointmentsCount', 1)
            ->assertViewHas('byMethod', fn ($byMethod) => (string) $byMethod[PaymentMethod::Pix->value] === '20.00'
                && (string) $byMethod[PaymentMethod::Cash->value] === '45.50'
                && ! isset($byMethod[PaymentMethod::DebitCard->value]));

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.show', $order1))
            ->assertOk()
            ->assertSee('Maria Cliente')
            ->assertSee('Corte masculino')
            ->assertSee('Pix')
            ->assertSee('R$ 45,50');
    }

    public function test_orders_listing_filters_sort_search_and_handles_malformed_filters(): void
    {
        $order1 = $this->createWalkIn($this->companyA);
        $order2 = $this->createWalkIn($this->companyA, [
            'barber' => $this->barberA2,
            'customer' => $this->customerA2,
            'service' => $this->serviceA2,
            'payments' => [['method' => 'cash', 'amount' => '20.00']],
        ]);
        $cancelled = $this->createWalkIn($this->companyA, [
            'service' => $this->serviceA2,
            'payments' => [['method' => 'pix', 'amount' => '20.00']],
        ]);
        app(TenantContext::class)->run($this->companyA, fn () => app(ServiceOrderService::class)->cancel($cancelled, 'Estorno'));

        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B', 'price' => '30.00', 'duration_minutes' => 30]);
        $this->createWalkIn($this->companyB, [
            'barber' => $barberB,
            'customer' => $customerB,
            'service' => $serviceB,
            'payments' => [['method' => 'pix', 'amount' => '30.00']],
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.index'))
            ->assertOk()
            ->assertSee('Maria Cliente')
            ->assertDontSee('Cliente B');

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.index', ['method' => 'cash']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 1 && $orders->first()->is($order2));

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.index', ['status' => 'cancelled']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 1 && $orders->first()->is($cancelled));

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.index', ['search' => 'João']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 1 && $orders->first()->is($order2));

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.index', ['barber_id' => $this->barberA2->getKey(), 'customer_id' => $this->customerA2->getKey(), 'sort' => 'price_asc']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 1 && $orders->first()->is($order2));

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.index', ['sort' => 'price_asc']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$cancelled->getKey(), $order2->getKey(), $order1->getKey()]);

        $malformedFilters = [
            ['date_from' => '2026-99-99'],
            ['date_to' => '2026-02-31'],
            ['date_from' => ['2026-12-21']],
            ['status' => ['paid']],
            ['method' => ['pix']],
            ['barber_id' => ['1']],
            ['barber_id' => 'abc'],
            ['barber_id' => '-1'],
            ['barber_id' => '1.5'],
            ['customer_id' => ['1']],
            ['search' => ['x']],
        ];

        foreach ($malformedFilters as $filters) {
            $this->actingAs($this->ownerA)
                ->get(route('cash.orders.index', $filters))
                ->assertOk()
                ->assertDontSee('Cliente B');
        }
    }

    public function test_orders_listing_paginates(): void
    {
        foreach (range(1, 11) as $index) {
            $customer = $index === 1 ? $this->customerA : $this->createCustomer($this->companyA, ['name' => 'Cliente '.$index]);
            $this->createWalkIn($this->companyA, ['customer' => $customer]);
        }

        $first = $this->actingAs($this->ownerA)->get(route('cash.orders.index'))->assertOk();
        $first->assertViewHas('orders', fn ($orders) => $orders->total() === 11 && $orders->count() === 10);

        $second = $this->actingAs($this->ownerA)->get(route('cash.orders.index', ['page' => 2]))->assertOk();
        $second->assertViewHas('orders', fn ($orders) => $orders->count() === 1);
    }

    public function test_dashboard_shows_financial_totals_for_owner_and_hides_them_from_barber(): void
    {
        $this->createWalkIn($this->companyA, [
            'payments' => [['method' => 'pix', 'amount' => '45.50']],
        ]);
        $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);

        $this->actingAs($this->ownerA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Faturamento hoje')
            ->assertSee('R$ 45,50')
            ->assertSee('Recebido hoje por forma de pagamento')
            ->assertViewHas('todayReceived', '45.50')
            ->assertViewHas('todayOrdersCount', 1)
            ->assertViewHas('canViewFinancials', true);

        // Barbeiro vinculado ativo vê apenas indicadores próprios, nunca o faturamento geral.
        app(TenantContext::class)->run($this->companyA, function (): void {
            $this->barberA->forceFill(['user_id' => $this->barberUserA->getKey()])->save();
        });

        $this->actingAs($this->barberUserA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Meus recebimentos hoje')
            ->assertDontSee('Faturamento hoje')
            ->assertDontSee('Recebido hoje por forma de pagamento')
            ->assertViewHas('todayReceived', '45.50')
            ->assertViewHas('canViewFinancials', false)
            ->assertViewHas('showFinancials', true);
    }

    public function test_conclude_checkout_page_renders_for_scheduled_appointment(): void
    {
        $appointment = $this->createAppointment($this->companyA);

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.create', ['appointment_id' => $appointment->getKey()]))
            ->assertOk()
            ->assertSee('Concluir agendamento')
            ->assertSee('Maria Cliente')
            ->assertSee('R$ 45,50');

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('Novo atendimento')
            ->assertSee('Dividir pagamento');
    }

    public function test_owner_can_register_walk_in_with_multiple_services_and_snapshots(): void
    {
        $response = $this->actingAs($this->ownerA)->post(route('cash.orders.store'), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'services' => [$this->serviceA->getKey(), $this->serviceA2->getKey()],
            'payments' => [['method' => 'pix', 'amount' => '65.50']],
            'idempotency_key' => 'multi-service-key-1',
        ]);

        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();
        $response->assertRedirect(route('cash.orders.create'));

        $this->assertSame('65.50', $order->price);
        $this->assertSame(65, $order->duration_minutes);
        $this->assertSame($this->serviceA->getKey(), $order->service_id);
        $this->assertSame('Corte masculino', $order->service_name);
        $this->assertDatabaseCount('service_order_items', 2);

        $items = app(TenantContext::class)->run(
            $this->companyA,
            fn () => $order->items()->orderBy('id')->get(),
        );
        $this->assertSame('Corte masculino', $items[0]->service_name);
        $this->assertSame('45.50', $items[0]->price);
        $this->assertSame(45, $items[0]->duration_minutes);
        $this->assertSame('Barba', $items[1]->service_name);
        $this->assertSame('20.00', $items[1]->price);
        $this->assertSame(20, $items[1]->duration_minutes);
        $this->assertSame($this->companyA->getKey(), $items[1]->company_id);
        $this->assertDatabaseHas('payments', [
            'service_order_id' => $order->getKey(),
            'method' => PaymentMethod::Pix->value,
            'amount' => '65.50',
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.show', $order))
            ->assertOk()
            ->assertSee('Corte masculino')
            ->assertSee('Barba')
            ->assertSee('R$ 65,50');

        // Alterações posteriores nos serviços não alteram snapshots do atendimento/item.
        app(TenantContext::class)->run($this->companyA, function (): void {
            Service::query()->findOrFail($this->serviceA->getKey())->update(['name' => 'Corte Novo', 'price' => '99.00', 'duration_minutes' => 60]);
        });

        $order->refresh();
        $freshItems = app(TenantContext::class)->run($this->companyA, fn () => $order->items()->orderBy('id')->get());
        $this->assertSame('Corte masculino', $freshItems[0]->service_name);
        $this->assertSame('45.50', $freshItems[0]->price);
        $this->assertSame(45, $freshItems[0]->duration_minutes);
        $this->assertSame('65.50', $order->price);
        $this->assertSame(65, $order->duration_minutes);
    }

    public function test_multi_service_validation_rejects_duplicate_inactive_cross_tenant_and_wrong_sum(): void
    {
        $inactive = $this->createService($this->companyA, ['name' => 'Inativo', 'price' => '10.00', 'duration_minutes' => 10, 'is_active' => false]);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B', 'price' => '30.00', 'duration_minutes' => 30]);

        $payload = [
            'barber_id' => $this->barberA->getKey(),
            'services' => [$this->serviceA->getKey(), $this->serviceA2->getKey()],
            'payments' => [['method' => 'pix', 'amount' => '65.50']],
        ];

        // Serviço duplicado (validação distinct).
        $this->actingAs($this->ownerA)
            ->post(route('cash.orders.store'), [...$payload, 'services' => [$this->serviceA->getKey(), $this->serviceA->getKey()]])
            ->assertSessionHasErrors();

        // Serviço de outra empresa.
        $this->actingAs($this->ownerA)
            ->post(route('cash.orders.store'), [...$payload, 'services' => [$this->serviceA->getKey(), $serviceB->getKey()]])
            ->assertSessionHasErrors();

        // Serviço inativo.
        $this->actingAs($this->ownerA)
            ->post(route('cash.orders.store'), [...$payload, 'services' => [$this->serviceA->getKey(), $inactive->getKey()], 'payments' => [['method' => 'pix', 'amount' => '55.50']]])
            ->assertSessionHasErrors();

        // Soma incorreta.
        $this->actingAs($this->ownerA)
            ->post(route('cash.orders.store'), [...$payload, 'payments' => [['method' => 'pix', 'amount' => '45.50']]])
            ->assertSessionHasErrors('payments');

        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('service_order_items', 0);
    }

    public function test_walk_in_idempotency_key_prevents_duplicate_orders(): void
    {
        $payload = [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'services' => [$this->serviceA->getKey(), $this->serviceA2->getKey()],
            'payments' => [['method' => 'cash', 'amount' => '65.50']],
            'idempotency_key' => 'same-request-key',
        ];

        $first = $this->actingAs($this->ownerA)->post(route('cash.orders.store'), $payload);
        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();
        $first->assertRedirect(route('cash.orders.create'));

        $second = $this->actingAs($this->ownerA)->post(route('cash.orders.store'), $payload);
        $second->assertRedirect(route('cash.orders.create'));

        $this->assertDatabaseCount('service_orders', 1);
        $this->assertDatabaseCount('service_order_items', 2);
        $this->assertDatabaseCount('payments', 1);

        $this->actingAs($this->ownerA)->post(route('cash.orders.store'), [
            ...$payload,
            'idempotency_key' => 'another-request-key',
        ])->assertRedirect();

        $this->assertDatabaseCount('service_orders', 2);
        $this->assertDatabaseCount('service_order_items', 4);
        $this->assertDatabaseCount('payments', 2);
    }

    public function test_frontend_total_cannot_override_server_calculated_multi_service_total(): void
    {
        $this->actingAs($this->ownerA)
            ->from(route('cash.orders.create'))
            ->post(route('cash.orders.store'), [
                'barber_id' => $this->barberA->getKey(),
                'services' => [$this->serviceA->getKey(), $this->serviceA2->getKey()],
                'payments' => [['method' => 'pix', 'amount' => '45.50']],
                'price' => '1.00',
                'total' => '1.00',
            ])
            ->assertSessionHasErrors('payments');

        $this->assertDatabaseCount('service_orders', 0);

        $this->actingAs($this->ownerA)->post(route('cash.orders.store'), [
            'barber_id' => $this->barberA->getKey(),
            'services' => [$this->serviceA->getKey(), $this->serviceA2->getKey()],
            'payments' => [['method' => 'pix', 'amount' => '65.50']],
            'price' => '1.00',
            'total' => '1.00',
        ])->assertRedirect();

        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame('65.50', $order->price);
    }

    public function test_pdv_page_renders_visual_sections_services_and_payment_controls(): void
    {
        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('REGISTRAR GANHO')
            ->assertSee('Fluxo rápido de balcão')
            ->assertSee('Quem atendeu')
            ->assertSee('Serviços')
            ->assertSee('Pagamento')
            ->assertSee('Pix')
            ->assertSee('Dinheiro')
            ->assertSee('Cartão')
            ->assertSee('Dividir pagamento')
            ->assertSee('Resumo financeiro')
            ->assertSee('Confirmar atendimento')
            ->assertSee('Corte masculino')
            ->assertSee('Barba')
            ->assertSee('data-service-checkbox', false)
            ->assertSee('name="barber_id"', false);
    }

    public function test_legacy_order_without_items_falls_back_to_legacy_service_snapshot(): void
    {
        $order = $this->createWalkIn($this->companyA);

        app(TenantContext::class)->run($this->companyA, function () use ($order): void {
            $order->items()->delete();
        });

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.show', $order))
            ->assertOk()
            ->assertSee('Corte masculino')
            ->assertSee('R$ 45,50');

        $this->actingAs($this->ownerA)
            ->get(route('cash.orders.index'))
            ->assertOk()
            ->assertSee('Corte masculino');
    }

    public function test_pdv_confirmation_stays_on_register_page_with_success_message_and_clean_form(): void
    {
        $response = $this->actingAs($this->ownerA)->post(route('cash.orders.store'), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'services' => [$this->serviceA->getKey(), $this->serviceA2->getKey()],
            'payments' => [['method' => 'pix', 'amount' => '65.50']],
            'notes' => 'Atendimento concluído.',
            'idempotency_key' => 'first-pdv-key',
        ]);

        $response->assertRedirect(route('cash.orders.create'));
        $response->assertSessionHas('status', 'Atendimento registrado com sucesso!');

        $order = ServiceOrder::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertDatabaseHas('service_orders', [
            'id' => $order->getKey(),
            'price' => '65.50',
            'barber_id' => $this->barberA->getKey(),
        ]);
        $this->assertDatabaseHas('service_order_items', [
            'service_order_id' => $order->getKey(),
            'service_id' => $this->serviceA->getKey(),
        ]);
        $this->assertDatabaseHas('service_order_items', [
            'service_order_id' => $order->getKey(),
            'service_id' => $this->serviceA2->getKey(),
        ]);
        $this->assertDatabaseHas('payments', [
            'service_order_id' => $order->getKey(),
            'method' => PaymentMethod::Pix->value,
            'amount' => '65.50',
        ]);

        $page = $this->actingAs($this->ownerA)->get(route('cash.orders.create'));
        $page->assertOk()
            ->assertSee('REGISTRAR GANHO')
            ->assertSee('Atendimento registrado com sucesso!')
            ->assertSee('Nenhum serviço selecionado.')
            ->assertDontSee('first-pdv-key')
            ->assertDontSee('Atendimento concluído.');

        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/data-summary-count[^>]*>\s*0\s*</', $html);
        $this->assertMatchesRegularExpression('/data-summary-total[^>]*>\s*R\$\s*0,00\s*</', $html);
    }

    public function test_pdv_validation_error_preserves_filled_data_and_does_not_create_order(): void
    {
        $response = $this->actingAs($this->ownerA)
            ->from(route('cash.orders.create'))
            ->post(route('cash.orders.store'), [
                'barber_id' => $this->barberA->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'services' => [$this->serviceA->getKey()],
                'payments' => [['method' => 'pix', 'amount' => '1.00']],
                'notes' => 'Notas preservadas',
                'idempotency_key' => 'error-key',
            ]);

        $response->assertRedirect(route('cash.orders.create'));
        $response->assertSessionHasErrors('payments');
        $this->assertEquals([$this->serviceA->getKey()], session()->getOldInput('services'));

        $page = $this->actingAs($this->ownerA)->get(route('cash.orders.create'));
        $page->assertOk()->assertSee('Notas preservadas');
        $this->assertMatchesRegularExpression(
            '/name="services\[\]" value="'.$this->serviceA->getKey().'"[^>]*checked/s',
            $page->getContent(),
        );
        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_queries_without_tenant_context_return_no_service_orders_or_payments(): void
    {
        $this->createWalkIn($this->companyA);

        app(TenantContext::class)->clear();

        $this->assertSame(0, ServiceOrder::query()->count());
        $this->assertSame(0, Payment::query()->count());
    }
}
