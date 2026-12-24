<?php

namespace Tests\Feature\Cash;

use App\Enums\CompanyRole;
use App\Enums\PaymentMethod;
use App\Models\Barber;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PdvBarberSelectionTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_owner_and_admin_see_only_active_barbers_of_current_company_regardless_of_user_link(): void
    {
        $companyA = Company::factory()->create(['name' => 'Empresa A']);
        $companyB = Company::factory()->create(['name' => 'Empresa B']);
        $ownerA = $this->member($companyA, CompanyRole::Owner);
        $adminA = $this->member($companyA, CompanyRole::Admin);
        $ownerB = $this->member($companyB, CompanyRole::Owner);

        $barberWithoutAccount = $this->createBarber($companyA, [
            'name' => 'Barbeiro Sem Conta',
            'is_active' => true,
            'user_id' => null,
        ]);
        $barberWithAccount = $this->createBarber($companyA, [
            'name' => 'Barbeiro Com Conta',
            'is_active' => true,
        ]);
        $linkedUser = $this->member($companyA, CompanyRole::Barber);
        $this->linkBarber($barberWithAccount, $linkedUser);

        $inactiveBarber = $this->createBarber($companyA, [
            'name' => 'Barbeiro Inativo',
            'is_active' => false,
        ]);
        $barberFromOtherCompany = $this->createBarber($companyB, [
            'name' => 'Barbeiro Outra Empresa',
            'is_active' => true,
        ]);

        $this->actingAs($ownerA)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('Quem atendeu')
            ->assertSee('Barbeiro Sem Conta')
            ->assertSee('Barbeiro Com Conta')
            ->assertSee('value="'.$barberWithoutAccount->getKey().'"', false)
            ->assertSee('value="'.$barberWithAccount->getKey().'"', false)
            ->assertDontSee('Barbeiro Inativo')
            ->assertDontSee('Barbeiro Outra Empresa')
            ->assertDontSee('Nenhum barbeiro ativo cadastrado.')
            ->assertViewHas('barbers', fn ($barbers) => $barbers->pluck('id')->sort()->values()->all()
                === collect([$barberWithoutAccount->getKey(), $barberWithAccount->getKey()])->sort()->values()->all());

        $this->actingAs($adminA)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('Barbeiro Sem Conta')
            ->assertSee('Barbeiro Com Conta')
            ->assertDontSee('Barbeiro Inativo');

        $this->actingAs($ownerB)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('Barbeiro Outra Empresa')
            ->assertDontSee('Barbeiro Sem Conta')
            ->assertDontSee('Barbeiro Com Conta')
            ->assertDontSee('Barbeiro Inativo');

        // A barreira é o tenant ativo, não o vínculo de usuário do barbeiro.
        $this->assertNull($barberWithoutAccount->refresh()->user_id);
        $this->assertSame($linkedUser->getKey(), $barberWithAccount->refresh()->user_id);
        $this->assertFalse($inactiveBarber->refresh()->is_active);
        $this->assertTrue($barberFromOtherCompany->refresh()->is_active);
    }

    public function test_company_without_active_barbers_shows_clear_empty_state(): void
    {
        $companyWithInactive = Company::factory()->create(['name' => 'Empresa Só Inativos']);
        $ownerWithInactive = $this->member($companyWithInactive, CompanyRole::Owner);
        $inactive = $this->createBarber($companyWithInactive, [
            'name' => 'Barbeiro Desativado',
            'is_active' => false,
        ]);

        $this->actingAs($ownerWithInactive)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('Nenhum barbeiro ativo cadastrado.')
            ->assertSee('Existem barbeiros inativos na empresa. Ative um profissional para que ele apareça aqui.')
            ->assertSee(route('barbers.index'), false)
            ->assertDontSee('Barbeiro Desativado')
            ->assertViewHas('hasInactiveBarbers', true)
            ->assertViewHas('barbers', fn ($barbers) => $barbers->isEmpty());

        $companyWithoutBarbers = Company::factory()->create(['name' => 'Empresa Sem Barbeiros']);
        $ownerWithoutBarbers = $this->member($companyWithoutBarbers, CompanyRole::Owner);

        $this->actingAs($ownerWithoutBarbers)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('Nenhum barbeiro ativo cadastrado.')
            ->assertSee('Cadastre um profissional para que ele apareça aqui.')
            ->assertSee(route('barbers.index'), false)
            ->assertDontSee('Existem barbeiros inativos na empresa.')
            ->assertViewHas('hasInactiveBarbers', false)
            ->assertViewHas('barbers', fn ($barbers) => $barbers->isEmpty());

        $this->assertFalse($inactive->refresh()->is_active);
    }

    public function test_created_and_activated_barber_appears_in_pdv_and_deactivated_barber_disappears(): void
    {
        $company = Company::factory()->create(['name' => 'Empresa A']);
        $owner = $this->member($company, CompanyRole::Owner);

        $this->actingAs($owner)
            ->post(route('barbers.store'), [
                'name' => 'Profissional Novo',
                'email' => 'profissional@example.com',
                'phone' => '(11) 90000-0000',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $barber = Barber::query()->withoutGlobalScope('company')
            ->where('company_id', $company->getKey())
            ->where('name', 'Profissional Novo')
            ->firstOrFail();
        $this->assertTrue($barber->is_active);

        $this->actingAs($owner)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('Profissional Novo')
            ->assertDontSee('Nenhum barbeiro ativo cadastrado.');

        $this->actingAs($owner)
            ->patch(route('barbers.status', $barber), ['is_active' => '0'])
            ->assertRedirect();
        $this->assertFalse($barber->refresh()->is_active);

        $this->actingAs($owner)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertDontSee('Profissional Novo')
            ->assertSee('Nenhum barbeiro ativo cadastrado.');

        $this->actingAs($owner)
            ->patch(route('barbers.status', $barber), ['is_active' => '1'])
            ->assertRedirect();
        $this->assertTrue($barber->refresh()->is_active);

        $this->actingAs($owner)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('Profissional Novo')
            ->assertDontSee('Nenhum barbeiro ativo cadastrado.');
    }

    public function test_barber_without_linked_account_can_be_selected_and_receive_walk_in_order(): void
    {
        $company = Company::factory()->create(['name' => 'Empresa A']);
        $owner = $this->member($company, CompanyRole::Owner);
        $barber = $this->createBarber($company, [
            'name' => 'Barbeiro Autônomo',
            'is_active' => true,
            'user_id' => null,
        ]);
        $service = $this->createService($company, [
            'name' => 'Corte',
            'price' => '45.50',
            'duration_minutes' => 30,
            'is_active' => true,
        ]);
        $customer = $this->createCustomer($company, ['name' => 'Cliente', 'is_active' => true]);

        $this->actingAs($owner)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('Barbeiro Autônomo');

        $this->actingAs($owner)
            ->post(route('cash.orders.store'), [
                'barber_id' => $barber->getKey(),
                'customer_id' => $customer->getKey(),
                'services' => [$service->getKey()],
                'payments' => [['method' => PaymentMethod::Pix->value, 'amount' => '45.50']],
            ])
            ->assertRedirect(route('cash.orders.create'));

        $order = ServiceOrder::query()->withoutGlobalScope('company')->firstOrFail();
        $this->assertSame($company->getKey(), $order->company_id);
        $this->assertSame($barber->getKey(), $order->barber_id);
        $this->assertSame('45.50', $order->price);
        $this->assertDatabaseCount('service_order_items', 1);
        $this->assertDatabaseHas('payments', [
            'company_id' => $company->getKey(),
            'service_order_id' => $order->getKey(),
            'method' => PaymentMethod::Pix->value,
            'amount' => '45.50',
        ]);
        $this->assertNull($barber->refresh()->user_id);
    }

    public function test_barber_permissions_and_own_selection_remain_intact(): void
    {
        $company = Company::factory()->create(['name' => 'Empresa A']);
        $owner = $this->member($company, CompanyRole::Owner);
        $linkedUser = $this->member($company, CompanyRole::Barber);
        $unlinkedUser = $this->member($company, CompanyRole::Barber);
        $barber = $this->createBarber($company, ['name' => 'Barbeiro Vinculado', 'is_active' => true]);
        $this->linkBarber($barber, $linkedUser);

        $this->actingAs($linkedUser)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('Barbeiro Vinculado')
            ->assertSee('Atendimento registrado automaticamente para você.')
            ->assertDontSee('name="barber_id"', false);

        $this->actingAs($unlinkedUser)
            ->get(route('cash.orders.create'))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('cash.orders.create'))
            ->assertOk()
            ->assertSee('name="barber_id"', false)
            ->assertSee('Barbeiro Vinculado');
    }
}
