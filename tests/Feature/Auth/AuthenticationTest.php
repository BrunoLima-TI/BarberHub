<?php

namespace Tests\Feature\Auth;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_dashboard_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_user_can_register_and_becomes_owner_of_new_company(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'João Silva',
            'company_name' => 'Barbearia do João',
            'email' => 'joao@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'joao@example.com')->firstOrFail();
        $company = Company::query()->where('name', 'Barbearia do João')->firstOrFail();

        $this->assertSame('barbearia-do-joao', $company->slug);
        $this->assertDatabaseHas('company_users', [
            'company_id' => $company->getKey(),
            'user_id' => $user->getKey(),
            'role' => CompanyRole::Owner->value,
        ]);
        $this->assertSame($company->getKey(), session('active_company_id'));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Barbearia do João')
            ->assertSee('Proprietário');
    }

    public function test_register_validates_required_fields_and_unique_email(): void
    {
        User::factory()->create(['email' => 'existente@example.com']);

        $response = $this->post(route('register.store'), [
            'email' => 'existente@example.com',
        ]);

        $response->assertSessionHasErrors(['name', 'company_name', 'email', 'password']);
        $this->assertGuest();
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'barbeiro@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $company = Company::factory()->create(['name' => 'Empresa A']);
        $company->memberships()->create([
            'user_id' => $user->getKey(),
            'role' => CompanyRole::Owner,
        ]);

        $response = $this->post(route('login.store'), [
            'email' => 'BARBEIRO@example.com',
            'password' => 'secret123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_user_cannot_login_with_invalid_password(): void
    {
        $user = User::factory()->create([
            'email' => 'barbeiro@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'senha-errada',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_user_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_authenticated_user_can_create_additional_company(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('companies.store'), ['name' => 'Segunda Barbearia'])
            ->assertRedirect(route('dashboard'));

        $company = Company::query()->where('name', 'Segunda Barbearia')->firstOrFail();

        $this->assertDatabaseHas('company_users', [
            'company_id' => $company->getKey(),
            'user_id' => $user->getKey(),
            'role' => CompanyRole::Owner->value,
        ]);
        $this->assertSame($company->getKey(), session('active_company_id'));
    }

    public function test_register_is_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('register.store'), [])->assertSessionHasErrors();
        }

        $this->post(route('register.store'), [])->assertStatus(429);
    }

    public function test_company_creation_is_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($user)
                ->post(route('companies.store'), [])
                ->assertSessionHasErrors('name');
        }

        $this->actingAs($user)
            ->post(route('companies.store'), [])
            ->assertStatus(429);
    }

    public function test_login_route_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('login.store'), [
                'email' => "user{$i}@example.com",
                'password' => 'senha-errada',
            ])->assertSessionHasErrors('email');
        }

        $this->post(route('login.store'), [
            'email' => 'user10@example.com',
            'password' => 'senha-errada',
        ])->assertStatus(429);
    }

    public function test_login_regenerates_session_id(): void
    {
        $user = User::factory()->create([
            'email' => 'barbeiro@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $company = Company::factory()->create();
        $company->memberships()->create([
            'user_id' => $user->getKey(),
            'role' => CompanyRole::Owner,
        ]);

        $cookieName = config('session.cookie');
        $firstResponse = $this->get(route('login'))->assertOk();
        $oldSessionCookie = $firstResponse->getCookie($cookieName);
        $this->assertNotNull($oldSessionCookie);

        $response = $this->withCookie($cookieName, $oldSessionCookie->getValue())
            ->post(route('login.store'), [
                'email' => 'barbeiro@example.com',
                'password' => 'secret123',
            ])
            ->assertRedirect(route('dashboard'));

        $newSessionCookie = $response->getCookie($cookieName);
        $this->assertNotNull($newSessionCookie);
        $this->assertNotSame($oldSessionCookie->getValue(), $newSessionCookie->getValue());
        $this->assertAuthenticatedAs($user);
    }
}
