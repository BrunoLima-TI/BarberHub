<?php

namespace Tests\Feature\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\CompanyRole;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use App\Services\AppointmentService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AppointmentManagementTest extends TestCase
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

    private Service $serviceA;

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
        $this->serviceA = $this->createService($this->companyA, [
            'name' => 'Corte masculino',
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

    private function futureDate(int $hour, int $minute = 0, int $days = 2): string
    {
        return now()->addDays($days)->setTime($hour, $minute)->format('Y-m-d\TH:i');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('appointments.index'))->assertRedirect(route('login'));
    }

    public function test_owner_can_create_appointment_with_snapshot_and_company_id_cannot_be_spoofed(): void
    {
        $startsAt = $this->futureDate(10, 0);

        $response = $this->actingAs($this->ownerA)->post(route('appointments.store'), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $startsAt,
            'notes' => 'Cliente prefere máquina 2.',
            'company_id' => $this->companyB->getKey(),
        ]);

        $appointment = Appointment::query()->withoutGlobalScopes()->firstOrFail();

        $response->assertRedirect(route('appointments.show', $appointment));
        $response->assertSessionHas('status');
        $this->assertSame($this->companyA->getKey(), $appointment->company_id);
        $this->assertSame($this->barberA->getKey(), $appointment->barber_id);
        $this->assertSame($this->customerA->getKey(), $appointment->customer_id);
        $this->assertSame($this->serviceA->getKey(), $appointment->service_id);
        $this->assertSame('45.50', $appointment->price);
        $this->assertSame(45, $appointment->duration_minutes);
        $this->assertSame(AppointmentStatus::Scheduled, $appointment->status);
        $this->assertSame('Cliente prefere máquina 2.', $appointment->notes);
        $this->assertTrue($appointment->ends_at->equalTo(Carbon::parse($startsAt)->addMinutes(45)));

        app(TenantContext::class)->run($this->companyA, function () use ($appointment): void {
            Service::query()->findOrFail($appointment->service_id)->update([
                'price' => '99.00',
                'duration_minutes' => 90,
            ]);
        });

        $appointment->refresh();
        $this->assertSame('45.50', $appointment->price);
        $this->assertSame(45, $appointment->duration_minutes);
    }

    public function test_appointment_creation_validates_required_payload_and_future_date(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('appointments.store'), [])
            ->assertSessionHasErrors(['barber_id', 'customer_id', 'service_id', 'starts_at']);

        $this->actingAs($this->ownerA)
            ->post(route('appointments.store'), [
                'barber_id' => $this->barberA->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'starts_at' => now()->subDay()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('starts_at');

        $this->actingAs($this->ownerA)
            ->post(route('appointments.store'), [
                'barber_id' => $this->barberA->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'starts_at' => $this->futureDate(10, 0),
                'notes' => str_repeat('a', 2001),
            ])
            ->assertSessionHasErrors('notes');

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_inactive_resources_cannot_be_booked(): void
    {
        $inactiveBarber = $this->createBarber($this->companyA, ['name' => 'Inativo', 'is_active' => false]);
        $inactiveCustomer = $this->createCustomer($this->companyA, ['name' => 'Inativo', 'is_active' => false]);
        $inactiveService = $this->createService($this->companyA, ['name' => 'Inativo', 'is_active' => false]);

        $this->actingAs($this->ownerA)
            ->post(route('appointments.store'), [
                'barber_id' => $inactiveBarber->getKey(),
                'customer_id' => $inactiveCustomer->getKey(),
                'service_id' => $inactiveService->getKey(),
                'starts_at' => $this->futureDate(10, 0),
            ])
            ->assertSessionHasErrors(['barber_id', 'customer_id', 'service_id']);

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_cannot_associate_resources_from_another_company(): void
    {
        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B']);

        $this->actingAs($this->ownerA)
            ->post(route('appointments.store'), [
                'barber_id' => $barberB->getKey(),
                'customer_id' => $customerB->getKey(),
                'service_id' => $serviceB->getKey(),
                'starts_at' => $this->futureDate(10, 0),
            ])
            ->assertSessionHasErrors(['barber_id', 'customer_id', 'service_id']);

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_conflicts_for_same_barber_are_blocked_while_adjacent_or_other_barber_are_allowed(): void
    {
        $this->actingAs($this->ownerA)->post(route('appointments.store'), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $this->futureDate(10, 0),
        ])->assertRedirect();

        // Sobreposto (10:30 dentro de 10:00–10:45).
        $this->actingAs($this->ownerA)->post(route('appointments.store'), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $this->futureDate(10, 30),
        ])->assertSessionHasErrors('starts_at');

        $this->assertDatabaseCount('appointments', 1);

        // Adjacente (10:45 inicia exatamente no fim).
        $this->actingAs($this->ownerA)->post(route('appointments.store'), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $this->futureDate(10, 45),
        ])->assertRedirect();

        // Outro barbeiro no mesmo horário.
        $this->actingAs($this->ownerA)->post(route('appointments.store'), [
            'barber_id' => $this->barberA2->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $this->futureDate(10, 0),
        ])->assertRedirect();

        $this->assertDatabaseCount('appointments', 3);
    }

    public function test_cancelled_appointment_does_not_block_the_slot(): void
    {
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);

        $this->actingAs($this->ownerA)
            ->patch(route('appointments.cancel', $appointment), ['reason' => 'Cliente desmarcou'])
            ->assertRedirect(route('appointments.show', $appointment));

        $this->actingAs($this->ownerA)->post(route('appointments.store'), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $this->futureDate(10, 0),
        ])->assertRedirect();

        $this->assertDatabaseCount('appointments', 2);
    }

    public function test_overlapping_requests_never_create_double_booking(): void
    {
        $payload = [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $this->futureDate(15, 0),
        ];

        $this->actingAs($this->ownerA)->post(route('appointments.store'), $payload)->assertRedirect();
        $this->actingAs($this->ownerA)->post(route('appointments.store'), $payload)->assertSessionHasErrors('starts_at');

        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_index_filters_and_isolates_by_company(): void
    {
        $appointmentA = $this->createAppointment($this->companyA, [
            'starts_at' => $this->futureDate(9, 0, 3),
        ]);
        $appointmentA2 = $this->createAppointment($this->companyA, [
            'barber' => $this->barberA2,
            'starts_at' => $this->futureDate(14, 0, 4),
        ]);

        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B']);
        $this->createAppointment($this->companyB, [
            'barber' => $barberB,
            'customer' => $customerB,
            'service' => $serviceB,
            'starts_at' => $this->futureDate(9, 0, 3),
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('appointments.index'))
            ->assertOk()
            ->assertSee($this->customerA->name)
            ->assertDontSee('Cliente B');

        $this->actingAs($this->ownerA)
            ->get(route('appointments.index', ['date' => now()->addDays(3)->format('Y-m-d')]))
            ->assertOk()
            ->assertViewHas('appointments', fn ($appointments) => $appointments->total() === 1 &&
                $appointments->first()->is($appointmentA));

        $this->actingAs($this->ownerA)
            ->get(route('appointments.index', ['barber_id' => $this->barberA2->getKey()]))
            ->assertOk()
            ->assertViewHas('appointments', fn ($appointments) => $appointments->total() === 1 &&
                $appointments->first()->is($appointmentA2));

        $this->actingAs($this->ownerA)
            ->get(route('appointments.index', ['customer_id' => $this->customerA->getKey()]))
            ->assertOk()
            ->assertViewHas('appointments', fn ($appointments) => $appointments->total() === 2);

        $this->actingAs($this->ownerA)
            ->patch(route('appointments.cancel', $appointmentA), [])
            ->assertRedirect();

        $this->actingAs($this->ownerA)
            ->get(route('appointments.index', ['status' => AppointmentStatus::Cancelled->value]))
            ->assertOk()
            ->assertViewHas('appointments', fn ($appointments) => $appointments->total() === 1 &&
                $appointments->first()->is($appointmentA));
    }

    public function test_owner_can_update_appointment_and_snapshot_follows_only_when_service_changes(): void
    {
        $serviceB = $this->createService($this->companyA, [
            'name' => 'Barba completa',
            'price' => '30.00',
            'duration_minutes' => 30,
        ]);
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);

        // Serviço muda de preço/duração, mas o agendamento mantém o snapshot.
        app(TenantContext::class)->run($this->companyA, function () use ($serviceB): void {
            Service::query()->findOrFail($serviceB->getKey())->update([
                'price' => '35.00',
                'duration_minutes' => 40,
            ]);
        });

        $this->actingAs($this->ownerA)
            ->put(route('appointments.update', $appointment), [
                'barber_id' => $this->barberA2->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'starts_at' => $this->futureDate(11, 0),
                'notes' => 'Atualizado',
                'company_id' => $this->companyB->getKey(),
            ])
            ->assertRedirect(route('appointments.show', $appointment));

        $appointment->refresh();
        $this->assertSame($this->barberA2->getKey(), $appointment->barber_id);
        $this->assertSame('45.50', $appointment->price);
        $this->assertSame(45, $appointment->duration_minutes);
        $this->assertSame($this->companyA->getKey(), $appointment->company_id);

        // Trocando o serviço, o snapshot passa a refletir o novo serviço contratado.
        $this->actingAs($this->ownerA)
            ->put(route('appointments.update', $appointment), [
                'barber_id' => $this->barberA2->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $serviceB->getKey(),
                'starts_at' => $this->futureDate(12, 0),
                'notes' => 'Novo serviço',
            ])
            ->assertRedirect(route('appointments.show', $appointment));

        $appointment->refresh();
        $this->assertSame('35.00', $appointment->price);
        $this->assertSame(40, $appointment->duration_minutes);
    }

    public function test_reschedule_updates_time_using_snapshot_duration_and_checks_conflicts(): void
    {
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);
        $blocking = $this->createAppointment($this->companyA, [
            'customer' => $this->createCustomer($this->companyA, ['name' => 'Outro Cliente']),
            'starts_at' => $this->futureDate(14, 0),
        ]);

        // Duração atual do serviço muda, mas o snapshot do agendamento permanece 45 min.
        app(TenantContext::class)->run($this->companyA, function () use ($appointment): void {
            Service::query()->findOrFail($appointment->service_id)->update(['duration_minutes' => 90]);
        });

        $this->actingAs($this->ownerA)
            ->patch(route('appointments.reschedule', $appointment), [
                'starts_at' => $this->futureDate(14, 15),
            ])
            ->assertSessionHasErrors('starts_at');

        $this->actingAs($this->ownerA)
            ->patch(route('appointments.reschedule', $appointment), [
                'starts_at' => $this->futureDate(16, 0),
            ])
            ->assertRedirect(route('appointments.show', $appointment));

        $appointment->refresh();
        $this->assertSame($this->futureDate(16, 0), $appointment->starts_at->format('Y-m-d\TH:i'));
        $this->assertTrue($appointment->ends_at->equalTo($appointment->starts_at->copy()->addMinutes(45)));
        $this->assertSame(AppointmentStatus::Scheduled, $blocking->refresh()->status);
    }

    public function test_cancel_is_idempotent_and_completed_appointments_cannot_be_cancelled(): void
    {
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);

        $this->actingAs($this->ownerA)
            ->patch(route('appointments.cancel', $appointment), ['reason' => 'Cliente desmarcou'])
            ->assertRedirect(route('appointments.show', $appointment));

        $firstCancelledAt = $appointment->refresh()->cancelled_at;
        $this->assertSame(AppointmentStatus::Cancelled, $appointment->status);
        $this->assertSame('Cliente desmarcou', $appointment->cancellation_reason);

        $this->actingAs($this->ownerA)
            ->patch(route('appointments.cancel', $appointment), ['reason' => 'Outro motivo'])
            ->assertRedirect(route('appointments.show', $appointment))
            ->assertSessionHas('status', 'Agendamento já estava cancelado.');

        $appointment->refresh();
        $this->assertSame(AppointmentStatus::Cancelled, $appointment->status);
        $this->assertTrue($firstCancelledAt->equalTo($appointment->cancelled_at));
        $this->assertSame('Cliente desmarcou', $appointment->cancellation_reason);

        // Agendamento concluído não pode ser cancelado.
        $completed = $this->createAppointment($this->companyA, [
            'customer' => $this->createCustomer($this->companyA, ['name' => 'Cliente Concluído']),
            'starts_at' => $this->futureDate(13, 0),
        ]);
        app(TenantContext::class)->run($this->companyA, function () use ($completed): void {
            $completed->forceFill(['status' => AppointmentStatus::Completed])->save();
        });

        $this->actingAs($this->ownerA)
            ->from(route('appointments.show', $completed))
            ->patch(route('appointments.cancel', $completed), [])
            ->assertSessionHasErrors('status');

        $this->assertSame(AppointmentStatus::Completed, $completed->refresh()->status);
    }

    public function test_cancelled_appointment_cannot_be_edited_or_rescheduled(): void
    {
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);
        $this->actingAs($this->ownerA)->patch(route('appointments.cancel', $appointment), [])->assertRedirect();

        $this->actingAs($this->ownerA)->get(route('appointments.edit', $appointment))->assertForbidden();
        $this->actingAs($this->ownerA)->put(route('appointments.update', $appointment), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $this->futureDate(11, 0),
        ])->assertForbidden();
        $this->actingAs($this->ownerA)->patch(route('appointments.reschedule', $appointment), [
            'starts_at' => $this->futureDate(11, 0),
        ])->assertForbidden();
    }

    public function test_user_cannot_access_or_modify_appointment_from_another_company(): void
    {
        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B']);
        $appointmentB = $this->createAppointment($this->companyB, [
            'barber' => $barberB,
            'customer' => $customerB,
            'service' => $serviceB,
            'starts_at' => $this->futureDate(10, 0),
        ]);

        $this->actingAs($this->ownerA)->get(route('appointments.show', $appointmentB))->assertNotFound();
        $this->actingAs($this->ownerA)->get(route('appointments.edit', $appointmentB))->assertNotFound();
        $this->actingAs($this->ownerA)->put(route('appointments.update', $appointmentB), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $this->futureDate(12, 0),
        ])->assertNotFound();
        $this->actingAs($this->ownerA)->patch(route('appointments.reschedule', $appointmentB), [
            'starts_at' => $this->futureDate(12, 0),
        ])->assertNotFound();
        $this->actingAs($this->ownerA)->patch(route('appointments.cancel', $appointmentB), [
            'reason' => 'Hack',
        ])->assertNotFound();

        $fresh = Appointment::query()->withoutGlobalScopes()->findOrFail($appointmentB->getKey());
        $this->assertSame(AppointmentStatus::Scheduled, $fresh->status);
        $this->assertSame($this->companyB->getKey(), $fresh->company_id);
        $this->assertSame($this->futureDate(10, 0), $fresh->starts_at->format('Y-m-d\TH:i'));
    }

    public function test_authorization_by_role_and_admin_can_manage(): void
    {
        app(TenantContext::class)->run($this->companyA, function (): void {
            $this->barberA->forceFill(['user_id' => $this->barberUserA->getKey()])->save();
        });
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);

        $this->actingAs($this->barberUserA)->get(route('appointments.index'))->assertOk();
        $this->actingAs($this->barberUserA)->get(route('appointments.show', $appointment))->assertOk();
        $this->actingAs($this->barberUserA)->get(route('appointments.create'))->assertForbidden();
        $this->actingAs($this->barberUserA)->post(route('appointments.store'), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $this->futureDate(14, 0),
        ])->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('appointments.edit', $appointment))->assertForbidden();
        $this->actingAs($this->barberUserA)->put(route('appointments.update', $appointment), [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $this->futureDate(14, 0),
        ])->assertForbidden();
        $this->actingAs($this->barberUserA)->patch(route('appointments.reschedule', $appointment), [
            'starts_at' => $this->futureDate(14, 0),
        ])->assertForbidden();
        $this->actingAs($this->barberUserA)->patch(route('appointments.cancel', $appointment), [])->assertForbidden();

        $this->assertDatabaseCount('appointments', 1);

        $this->actingAs($this->adminA)->post(route('appointments.store'), [
            'barber_id' => $this->barberA2->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
            'starts_at' => $this->futureDate(15, 0),
        ])->assertRedirect();

        $this->assertDatabaseCount('appointments', 2);
    }

    public function test_owner_can_view_create_show_and_edit_pages_and_notes_are_escaped(): void
    {
        $appointment = $this->createAppointment($this->companyA, [
            'starts_at' => $this->futureDate(10, 0),
            'notes' => '<script>alert("xss")</script>',
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('appointments.create'))
            ->assertOk()
            ->assertSee('Novo agendamento');

        $show = $this->actingAs($this->ownerA)
            ->get(route('appointments.show', $appointment))
            ->assertOk()
            ->assertSee($this->customerA->name)
            ->assertSee('R$ 45,50');
        $show->assertSee('<script>alert("xss")</script>');
        $show->assertDontSee('<script>alert("xss")</script>', false);

        $this->actingAs($this->ownerA)
            ->get(route('appointments.edit', $appointment))
            ->assertOk()
            ->assertSee('Editar dados do agendamento');
    }

    public function test_queries_without_tenant_context_return_no_appointments(): void
    {
        $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);

        app(TenantContext::class)->clear();

        $this->assertSame(0, Appointment::query()->count());
    }

    public function test_timezone_uses_company_local_time_for_future_validation_and_display(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 15:00:00', 'UTC'));

        try {
            // 12:00 em America/Sao_Paulo; 14:00 local = 2h no futuro.
            $this->actingAs($this->ownerA)->post(route('appointments.store'), [
                'barber_id' => $this->barberA->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'starts_at' => '2026-12-21T14:00',
            ])->assertRedirect();

            $appointment = Appointment::query()->withoutGlobalScopes()->firstOrFail();
            $this->assertSame('2026-12-21 14:00:00', $appointment->starts_at->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-21 14:45:00', $appointment->ends_at->format('Y-m-d H:i:s'));

            // 11:00 local = 1h no passado, deve ser rejeitado.
            $this->actingAs($this->ownerA)->post(route('appointments.store'), [
                'barber_id' => $this->barberA->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'starts_at' => '2026-12-21T11:00',
            ])->assertSessionHasErrors('starts_at');

            $this->actingAs($this->ownerA)->patch(route('appointments.cancel', $appointment), [])->assertRedirect();

            $this->actingAs($this->ownerA)
                ->get(route('appointments.show', $appointment))
                ->assertOk()
                ->assertSee('Cancelado em 21/12/2026 12:00');

            $this->assertSame('2026-12-21 15:00:00', $appointment->refresh()->cancelled_at->format('Y-m-d H:i:s'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_past_scheduled_appointment_metadata_can_be_edited_without_changing_time(): void
    {
        $startsInput = $this->futureDate(10, 0, 2);
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $startsInput]);

        $this->travelTo(Carbon::parse($startsInput, 'America/Sao_Paulo')->addDay());

        try {
            // PATCH só de observações em agendamento passado.
            $this->actingAs($this->ownerA)
                ->patch(route('appointments.update', $appointment), ['notes' => 'Observação corrigida'])
                ->assertRedirect(route('appointments.show', $appointment));

            $appointment->refresh();
            $this->assertSame('Observação corrigida', $appointment->notes);
            $this->assertSame($startsInput, $appointment->starts_at->format('Y-m-d\TH:i'));
            $this->assertSame($this->serviceA->getKey(), $appointment->service_id);

            // PUT com o mesmo horário passado (sem reagendar) também é permitido.
            $this->actingAs($this->ownerA)
                ->put(route('appointments.update', $appointment), [
                    'barber_id' => $this->barberA->getKey(),
                    'customer_id' => $this->customerA->getKey(),
                    'service_id' => $this->serviceA->getKey(),
                    'starts_at' => $startsInput,
                    'notes' => 'Observação via PUT',
                ])
                ->assertRedirect(route('appointments.show', $appointment));

            $this->assertSame('Observação via PUT', $appointment->refresh()->notes);

            // Alterar para outro horário passado deve falhar.
            $anotherPast = Carbon::parse($startsInput, 'America/Sao_Paulo')->subHour()->format('Y-m-d\TH:i');
            $this->actingAs($this->ownerA)
                ->patch(route('appointments.update', $appointment), ['starts_at' => $anotherPast])
                ->assertSessionHasErrors('starts_at');

            // Reagendar para o passado deve falhar.
            $this->actingAs($this->ownerA)
                ->patch(route('appointments.reschedule', $appointment), ['starts_at' => $anotherPast])
                ->assertSessionHasErrors('starts_at');
        } finally {
            $this->travelBack();
        }
    }

    public function test_update_checks_conflicts_and_allows_keeping_same_time(): void
    {
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);
        $otherCustomer = $this->createCustomer($this->companyA, ['name' => 'Outro Cliente']);
        $blocking = $this->createAppointment($this->companyA, [
            'customer' => $otherCustomer,
            'starts_at' => $this->futureDate(12, 0),
        ]);

        // Mover para horário ocupado pelo mesmo barbeiro.
        $this->actingAs($this->ownerA)
            ->put(route('appointments.update', $appointment), [
                'barber_id' => $this->barberA->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'starts_at' => $this->futureDate(12, 0),
            ])
            ->assertSessionHasErrors('starts_at');

        // Salvar mantendo o mesmo horário não gera auto-conflito.
        $this->actingAs($this->ownerA)
            ->patch(route('appointments.update', $appointment), [
                'starts_at' => $this->futureDate(10, 0),
                'notes' => 'Mesmo horário',
            ])
            ->assertRedirect(route('appointments.show', $appointment));

        $appointment->refresh();
        $this->assertSame($this->futureDate(10, 0), $appointment->starts_at->format('Y-m-d\TH:i'));
        $this->assertSame('Mesmo horário', $appointment->notes);
        $this->assertSame($blocking->starts_at->format('Y-m-d\TH:i'), $this->futureDate(12, 0));
    }

    public function test_update_rejects_resources_from_another_company(): void
    {
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);
        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B']);

        $this->actingAs($this->ownerA)
            ->put(route('appointments.update', $appointment), [
                'barber_id' => $barberB->getKey(),
                'customer_id' => $customerB->getKey(),
                'service_id' => $serviceB->getKey(),
                'starts_at' => $this->futureDate(11, 0),
            ])
            ->assertSessionHasErrors(['barber_id', 'customer_id', 'service_id']);

        $appointment->refresh();
        $this->assertSame($this->barberA->getKey(), $appointment->barber_id);
        $this->assertSame($this->customerA->getKey(), $appointment->customer_id);
        $this->assertSame($this->serviceA->getKey(), $appointment->service_id);
    }

    public function test_completed_appointment_cannot_be_edited_or_rescheduled(): void
    {
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);
        app(TenantContext::class)->run($this->companyA, function () use ($appointment): void {
            $appointment->forceFill(['status' => AppointmentStatus::Completed])->save();
        });

        $this->actingAs($this->ownerA)->get(route('appointments.edit', $appointment))->assertForbidden();
        $this->actingAs($this->ownerA)->patch(route('appointments.update', $appointment), ['notes' => 'x'])->assertForbidden();
        $this->actingAs($this->ownerA)->patch(route('appointments.reschedule', $appointment), [
            'starts_at' => $this->futureDate(11, 0),
        ])->assertForbidden();
        $this->assertSame(AppointmentStatus::Completed, $appointment->refresh()->status);
    }

    public function test_inactive_resources_are_consistent_between_edit_and_reschedule(): void
    {
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);

        // Recursos existentes ficam inativos após o agendamento.
        app(TenantContext::class)->run($this->companyA, function () use ($appointment): void {
            Service::query()->findOrFail($appointment->service_id)->update(['is_active' => false]);
            Barber::query()->findOrFail($appointment->barber_id)->update(['is_active' => false]);
        });

        // Editar apenas observações mantendo recursos inativos atuais: permitido.
        $this->actingAs($this->ownerA)
            ->patch(route('appointments.update', $appointment), ['notes' => 'Mantém inativos'])
            ->assertRedirect(route('appointments.show', $appointment));

        // Reagendar mantendo recursos inativos atuais: permitido (regra consistente).
        $this->actingAs($this->ownerA)
            ->patch(route('appointments.reschedule', $appointment), ['starts_at' => $this->futureDate(15, 0)])
            ->assertRedirect(route('appointments.show', $appointment));

        $this->assertSame($this->futureDate(15, 0), $appointment->refresh()->starts_at->format('Y-m-d\TH:i'));

        // Trocar para um recurso inativo diferente: rejeitado.
        $inactiveBarber = $this->createBarber($this->companyA, ['name' => 'Inativo', 'is_active' => false]);
        $this->actingAs($this->ownerA)
            ->patch(route('appointments.update', $appointment), ['barber_id' => $inactiveBarber->getKey()])
            ->assertSessionHasErrors('barber_id');

        $this->assertSame($this->barberA->getKey(), $appointment->refresh()->barber_id);
    }

    public function test_service_revalidates_critical_rules_for_future_api_calls(): void
    {
        $company = $this->companyA;
        $data = [
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'service_id' => $this->serviceA->getKey(),
        ];

        app(TenantContext::class)->run($company, function () use ($data, $company): void {
            $service = app(AppointmentService::class);
            $timezone = $company->timezone ?: (string) config('app.timezone');

            try {
                $service->create([...$data, 'starts_at' => now($timezone)->subHour()->format('Y-m-d\TH:i')]);
                $this->fail('Data passada deveria ser rejeitada pelo service.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('starts_at', $exception->errors());
            }

            try {
                $service->create([
                    ...$data,
                    'starts_at' => now($timezone)->addDay()->format('Y-m-d\TH:i'),
                    'notes' => str_repeat('a', 2001),
                ]);
                $this->fail('Notas longas deveriam ser rejeitadas pelo service.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('notes', $exception->errors());
            }

            try {
                $service->create([...$data, 'starts_at' => 'data-invalida']);
                $this->fail('Data inválida deveria ser rejeitada pelo service.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('starts_at', $exception->errors());
            }
        });

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_policy_requires_active_tenant_context_even_for_member_of_both_companies(): void
    {
        $this->companyB->memberships()->create([
            'user_id' => $this->ownerA->getKey(),
            'role' => CompanyRole::Owner,
        ]);
        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B']);
        $appointmentB = $this->createAppointment($this->companyB, [
            'barber' => $barberB,
            'customer' => $customerB,
            'service' => $serviceB,
            'starts_at' => $this->futureDate(10, 0),
        ]);

        app(TenantContext::class)->run($this->companyA, function () use ($appointmentB): void {
            $this->assertFalse(Gate::forUser($this->ownerA)->allows('view', $appointmentB));
            $this->assertFalse(Gate::forUser($this->ownerA)->allows('update', $appointmentB));
        });
    }

    public function test_show_page_displays_general_status_errors_and_field_errors(): void
    {
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);
        app(TenantContext::class)->run($this->companyA, function () use ($appointment): void {
            $appointment->forceFill(['status' => AppointmentStatus::Completed])->save();
        });

        $this->actingAs($this->ownerA)
            ->from(route('appointments.show', $appointment))
            ->followingRedirects()
            ->patch(route('appointments.cancel', $appointment), [])
            ->assertOk()
            ->assertSee('Somente agendamentos ativos podem ser cancelados.');
    }

    public function test_agenda_accepts_only_local_wall_clock_without_timezone_offset(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 15:00:00', 'UTC'));

        try {
            $invalidStarts = [
                '2026-12-21T15:00:00Z',
                '2026-12-21T11:00:00-10:00',
                '2026-12-21T14:00:00-03:00',
                '2026-12-21 14:00',
                '2026-02-31T14:00',
                '2026-12-21T11:00',
            ];

            foreach ($invalidStarts as $invalid) {
                $this->actingAs($this->ownerA)->post(route('appointments.store'), [
                    'barber_id' => $this->barberA->getKey(),
                    'customer_id' => $this->customerA->getKey(),
                    'service_id' => $this->serviceA->getKey(),
                    'starts_at' => $invalid,
                ])->assertSessionHasErrors('starts_at');
            }

            $this->assertDatabaseCount('appointments', 0);

            // Formato local válido (AAAA-MM-DDTHH:mm), sem offset.
            $this->actingAs($this->ownerA)->post(route('appointments.store'), [
                'barber_id' => $this->barberA->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'starts_at' => '2026-12-21T14:00',
            ])->assertRedirect();

            $appointment = Appointment::query()->withoutGlobalScopes()->firstOrFail();
            $this->assertSame('2026-12-21 14:00:00', $appointment->starts_at->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-21 14:45:00', $appointment->ends_at->format('Y-m-d H:i:s'));

            // Update também rejeita offset/Z; horário local válido persiste sem deslocamento.
            $this->actingAs($this->ownerA)->put(route('appointments.update', $appointment), [
                'barber_id' => $this->barberA->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'starts_at' => '2026-12-22T14:00:00Z',
            ])->assertSessionHasErrors('starts_at');

            $this->actingAs($this->ownerA)->put(route('appointments.update', $appointment), [
                'barber_id' => $this->barberA->getKey(),
                'customer_id' => $this->customerA->getKey(),
                'service_id' => $this->serviceA->getKey(),
                'starts_at' => '2026-12-22T15:00',
            ])->assertRedirect(route('appointments.show', $appointment));

            $appointment->refresh();
            $this->assertSame('2026-12-22 15:00:00', $appointment->starts_at->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-22 15:45:00', $appointment->ends_at->format('Y-m-d H:i:s'));

            // Reagendamento também rejeita offset/Z e aceita local válido.
            $this->actingAs($this->ownerA)->patch(route('appointments.reschedule', $appointment), [
                'starts_at' => '2026-12-22T14:00:00-03:00',
            ])->assertSessionHasErrors('starts_at');

            $this->actingAs($this->ownerA)->patch(route('appointments.reschedule', $appointment), [
                'starts_at' => '2026-12-23T14:00',
            ])->assertRedirect(route('appointments.show', $appointment));

            $this->assertSame('2026-12-23 14:00:00', $appointment->refresh()->starts_at->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-23 14:45:00', $appointment->ends_at->format('Y-m-d H:i:s'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_invalid_listing_filters_are_ignored_without_server_error(): void
    {
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);

        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->createService($this->companyB, ['name' => 'Serviço B']);
        $this->createAppointment($this->companyB, [
            'barber' => $barberB,
            'customer' => $customerB,
            'service' => $serviceB,
            'starts_at' => $this->futureDate(10, 0),
        ]);

        $malformedFilters = [
            ['date' => '2026-99-99'],
            ['date' => '2026-02-31'],
            ['date' => '21/12/2026'],
            ['date' => ['2026-12-21']],
            ['status' => ['scheduled']],
            ['barber_id' => ['1']],
            ['barber_id' => 'abc'],
            ['barber_id' => '-1'],
            ['barber_id' => '1.5'],
            ['customer_id' => ['1']],
            ['customer_id' => 'abc'],
            ['date' => '2026-99-99', 'status' => ['scheduled'], 'barber_id' => ['1'], 'customer_id' => 'x'],
        ];

        foreach ($malformedFilters as $filters) {
            $response = $this->actingAs($this->ownerA)
                ->get(route('appointments.index', $filters))
                ->assertOk()
                ->assertDontSee('Cliente B');

            $response->assertViewHas('appointments', fn ($appointments) => $appointments->total() === 1 &&
                $appointments->first()->is($appointment));
        }

        $validCombination = [
            'date' => $appointment->starts_at->format('Y-m-d'),
            'barber_id' => $this->barberA->getKey(),
            'customer_id' => $this->customerA->getKey(),
            'status' => AppointmentStatus::Scheduled->value,
        ];

        $this->actingAs($this->ownerA)
            ->get(route('appointments.index', $validCombination))
            ->assertOk()
            ->assertViewHas('appointments', fn ($appointments) => $appointments->total() === 1)
            ->assertDontSee('Cliente B');
    }

    public function test_service_revalidates_status_after_reload_under_lock_and_preserves_cancellation_history(): void
    {
        $appointment = $this->createAppointment($this->companyA, ['starts_at' => $this->futureDate(10, 0)]);
        $staleScheduled = app(TenantContext::class)->run(
            $this->companyA,
            fn () => Appointment::query()->findOrFail($appointment->getKey()),
        );

        $this->actingAs($this->ownerA)
            ->patch(route('appointments.cancel', $appointment), ['reason' => 'Motivo original'])
            ->assertRedirect(route('appointments.show', $appointment));

        app(TenantContext::class)->run($this->companyA, function () use ($staleScheduled): void {
            $service = app(AppointmentService::class);

            try {
                $service->update($staleScheduled, ['notes' => 'Tentativa após cancelamento']);
                $this->fail('Update com model obsoleto deveria ser rejeitado após recarregar o status.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('status', $exception->errors());
            }

            try {
                $service->reschedule($staleScheduled, now()->addDays(5)->format('Y-m-d\TH:i'));
                $this->fail('Reschedule com model obsoleto deveria ser rejeitado após recarregar o status.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('status', $exception->errors());
            }

            $cancelled = Appointment::query()->findOrFail($staleScheduled->getKey());
            $originalCancelledAt = $cancelled->cancelled_at;

            // Cancelar novamente usando o model obsoleto preserva data/motivo originais.
            $service->cancel($staleScheduled, 'Motivo diferente');

            $fresh = Appointment::query()->findOrFail($staleScheduled->getKey());
            $this->assertSame(AppointmentStatus::Cancelled, $fresh->status);
            $this->assertSame('Motivo original', $fresh->cancellation_reason);
            $this->assertTrue($originalCancelledAt->equalTo($fresh->cancelled_at));
            $this->assertNull($fresh->notes);
        });
    }
}
