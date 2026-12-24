<?php

namespace Tests\Feature\Tenant;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class CompanyIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $ownerA;

    private User $ownerB;

    private Company $companyA;

    private Company $companyB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownerA = User::factory()->create();
        $this->ownerB = User::factory()->create();

        $this->companyA = Company::factory()->create(['name' => 'Empresa A']);
        $this->companyB = Company::factory()->create(['name' => 'Empresa B']);

        $this->companyA->memberships()->create([
            'user_id' => $this->ownerA->getKey(),
            'role' => CompanyRole::Owner,
        ]);

        $this->companyB->memberships()->create([
            'user_id' => $this->ownerB->getKey(),
            'role' => CompanyRole::Owner,
        ]);
    }

    public function test_dashboard_shows_only_the_users_active_company(): void
    {
        $this->actingAs($this->ownerA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Empresa A')
            ->assertDontSee('Empresa B');
    }

    public function test_tampering_with_session_company_id_does_not_grant_access_to_another_company(): void
    {
        $this->actingAs($this->ownerA)
            ->withSession(['active_company_id' => $this->companyB->getKey()])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Empresa A')
            ->assertDontSee('Empresa B');

        $this->assertSame($this->companyA->getKey(), session('active_company_id'));
    }

    public function test_user_cannot_switch_to_another_company(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('companies.switch', $this->companyB))
            ->assertForbidden();

        $this->assertNotSame($this->companyB->getKey(), session('active_company_id'));
    }

    public function test_user_can_switch_between_own_companies(): void
    {
        $this->companyB->memberships()->create([
            'user_id' => $this->ownerA->getKey(),
            'role' => CompanyRole::Barber,
        ]);

        $this->actingAs($this->ownerA)
            ->post(route('companies.switch', $this->companyB))
            ->assertRedirect(route('dashboard'));

        $this->assertSame($this->companyB->getKey(), session('active_company_id'));
    }

    public function test_company_policy_denies_non_members(): void
    {
        $this->assertTrue(Gate::forUser($this->ownerA)->allows('view', $this->companyA));
        $this->assertFalse(Gate::forUser($this->ownerA)->allows('view', $this->companyB));
        $this->assertFalse(Gate::forUser($this->ownerA)->allows('update', $this->companyB));
        $this->assertFalse(Gate::forUser($this->ownerA)->allows('manageMembers', $this->companyB));
    }

    public function test_company_policy_applies_role_based_permissions(): void
    {
        $barber = User::factory()->create();
        $admin = User::factory()->create();

        $this->companyA->memberships()->create([
            'user_id' => $barber->getKey(),
            'role' => CompanyRole::Barber,
        ]);
        $this->companyA->memberships()->create([
            'user_id' => $admin->getKey(),
            'role' => CompanyRole::Admin,
        ]);

        $this->assertTrue(Gate::forUser($barber)->allows('view', $this->companyA));
        $this->assertFalse(Gate::forUser($barber)->allows('update', $this->companyA));
        $this->assertFalse(Gate::forUser($barber)->allows('manageMembers', $this->companyA));

        $this->assertTrue(Gate::forUser($admin)->allows('view', $this->companyA));
        $this->assertFalse(Gate::forUser($admin)->allows('update', $this->companyA));
        $this->assertFalse(Gate::forUser($admin)->allows('manageMembers', $this->companyA));

        $this->assertTrue(Gate::forUser($this->ownerA)->allows('update', $this->companyA));
        $this->assertTrue(Gate::forUser($this->ownerA)->allows('manageMembers', $this->companyA));
    }

    public function test_role_helpers_are_tenant_specific(): void
    {
        $this->companyB->memberships()->create([
            'user_id' => $this->ownerA->getKey(),
            'role' => CompanyRole::Admin,
        ]);

        $this->assertTrue($this->ownerA->belongsToCompany($this->companyA));
        $this->assertTrue($this->ownerA->belongsToCompany($this->companyB));
        $this->assertSame(CompanyRole::Owner, $this->ownerA->roleIn($this->companyA));
        $this->assertSame(CompanyRole::Admin, $this->ownerA->roleIn($this->companyB));
        $this->assertFalse($this->ownerA->hasRoleIn($this->companyB, CompanyRole::Owner));
        $this->assertTrue($this->ownerA->hasRoleIn($this->companyB, CompanyRole::Admin));
    }

    public function test_user_without_company_is_redirected_to_company_onboarding(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('companies.create'));
    }

    public function test_database_unique_constraint_prevents_duplicate_membership(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        CompanyUser::query()->forceCreate([
            'company_id' => $this->companyA->getKey(),
            'user_id' => $this->ownerA->getKey(),
            'role' => CompanyRole::Barber,
        ]);
    }

    public function test_tenant_context_is_cleared_after_request(): void
    {
        $this->actingAs($this->ownerA)
            ->get(route('dashboard'))
            ->assertOk();

        $this->assertFalse(app(TenantContext::class)->hasCompany());
    }

    public function test_inactive_company_cannot_be_switched_to_or_viewed(): void
    {
        $inactive = Company::factory()->inactive()->create(['name' => 'Empresa Inativa']);
        $inactive->memberships()->create([
            'user_id' => $this->ownerA->getKey(),
            'role' => CompanyRole::Owner,
        ]);

        $this->actingAs($this->ownerA)
            ->post(route('companies.switch', $inactive))
            ->assertForbidden();

        $this->assertFalse(Gate::forUser($this->ownerA)->allows('view', $inactive));
        $this->assertFalse(Gate::forUser($this->ownerA)->allows('update', $inactive));
    }

    public function test_user_with_only_inactive_company_is_redirected_to_onboarding(): void
    {
        $user = User::factory()->create();
        $inactive = Company::factory()->inactive()->create(['name' => 'Empresa Inativa']);
        $inactive->memberships()->create([
            'user_id' => $user->getKey(),
            'role' => CompanyRole::Owner,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('companies.create'));

        $this->assertNull(session('active_company_id'));
    }

    public function test_user_with_active_company_can_open_company_creation_page(): void
    {
        $this->actingAs($this->ownerA)
            ->get(route('companies.create'))
            ->assertOk()
            ->assertSee('Dados da barbearia');
    }

    public function test_switching_company_regenerates_session_id(): void
    {
        $this->companyB->memberships()->create([
            'user_id' => $this->ownerA->getKey(),
            'role' => CompanyRole::Barber,
        ]);

        $cookieName = config('session.cookie');
        $firstResponse = $this->actingAs($this->ownerA)
            ->get(route('dashboard'))
            ->assertOk();
        $oldSessionCookie = $firstResponse->getCookie($cookieName);
        $this->assertNotNull($oldSessionCookie);

        $response = $this->actingAs($this->ownerA)
            ->withCookie($cookieName, $oldSessionCookie->getValue())
            ->post(route('companies.switch', $this->companyB))
            ->assertRedirect(route('dashboard'));

        $newSessionCookie = $response->getCookie($cookieName);
        $this->assertNotNull($newSessionCookie);
        $this->assertNotSame($oldSessionCookie->getValue(), $newSessionCookie->getValue());
        $this->assertSame($this->companyB->getKey(), session('active_company_id'));
    }
}
