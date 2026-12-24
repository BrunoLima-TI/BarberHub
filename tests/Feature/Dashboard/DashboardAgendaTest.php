<?php

namespace Tests\Feature\Dashboard;

use App\Enums\CompanyRole;
use App\Models\Barber;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use App\Services\AppointmentService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAgendaTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $ownerA;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->companyA = Company::factory()->create(['name' => 'Empresa A']);
        $this->companyB = Company::factory()->create(['name' => 'Empresa B']);

        $this->ownerA = User::factory()->create();
        $this->ownerB = User::factory()->create();

        $this->companyA->memberships()->create(['user_id' => $this->ownerA->getKey(), 'role' => CompanyRole::Owner]);
        $this->companyB->memberships()->create(['user_id' => $this->ownerB->getKey(), 'role' => CompanyRole::Owner]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function resource(string $model, Company $company, array $attributes): mixed
    {
        return app(TenantContext::class)->run($company, fn () => $model::factory()->create([
            'company_id' => $company->getKey(),
            ...$attributes,
        ]));
    }

    public function test_dashboard_shows_upcoming_appointments_from_active_company_only(): void
    {
        $startsAt = now()->addDay()->setTime(14, 0)->format('Y-m-d\TH:i');

        $barberA = $this->resource(Barber::class, $this->companyA, ['name' => 'Carlos Barbeiro']);
        $customerA = $this->resource(Customer::class, $this->companyA, ['name' => 'Maria Cliente']);
        $serviceA = $this->resource(Service::class, $this->companyA, [
            'name' => 'Corte',
            'price' => '45.00',
            'duration_minutes' => 30,
        ]);
        app(TenantContext::class)->run($this->companyA, fn () => app(AppointmentService::class)->create([
            'barber_id' => $barberA->getKey(),
            'customer_id' => $customerA->getKey(),
            'service_id' => $serviceA->getKey(),
            'starts_at' => $startsAt,
        ]));

        $barberB = $this->resource(Barber::class, $this->companyB, ['name' => 'Barbeiro B']);
        $customerB = $this->resource(Customer::class, $this->companyB, ['name' => 'Cliente B']);
        $serviceB = $this->resource(Service::class, $this->companyB, [
            'name' => 'Serviço B',
            'price' => '50.00',
            'duration_minutes' => 30,
        ]);
        app(TenantContext::class)->run($this->companyB, fn () => app(AppointmentService::class)->create([
            'barber_id' => $barberB->getKey(),
            'customer_id' => $customerB->getKey(),
            'service_id' => $serviceB->getKey(),
            'starts_at' => $startsAt,
        ]));

        $this->actingAs($this->ownerA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Maria Cliente')
            ->assertSee('Carlos Barbeiro')
            ->assertSee('Corte')
            ->assertDontSee('Cliente B')
            ->assertDontSee('Barbeiro B')
            ->assertDontSee('Agenda em breve')
            ->assertViewHas('upcomingCount', 1)
            ->assertViewHas('upcomingAppointments', fn ($appointments) => $appointments->count() === 1);
    }

    public function test_dashboard_shows_empty_state_without_upcoming_appointments(): void
    {
        $this->actingAs($this->ownerA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Nenhum agendamento futuro')
            ->assertDontSee('Agenda em breve')
            ->assertViewHas('upcomingCount', 0);
    }
}
