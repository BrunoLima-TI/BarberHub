<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Models\Barber;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_creates_barber_user_linked_and_is_idempotent(): void
    {
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('slug', 'barbearia-demo')->firstOrFail();
        $owner = User::query()->where('email', 'demo@barberhub.test')->firstOrFail();
        $barberUser = User::query()->where('email', 'barbeiro@barberhub.test')->firstOrFail();

        $this->assertSame('Barbearia Demo', $company->name);
        $this->assertTrue($owner->hasRoleIn($company, CompanyRole::Owner));
        $this->assertTrue(Hash::check('Demo@Barbearia#2026', $owner->password));

        $this->assertSame('Carlos Barbeiro', $barberUser->name);
        $this->assertTrue($barberUser->hasRoleIn($company, CompanyRole::Barber));
        $this->assertFalse($barberUser->hasRoleIn($company, CompanyRole::Owner));
        $this->assertTrue(Hash::check('Barbeiro@123456', $barberUser->password));

        $linkedBarber = $barberUser->barberIn($company);
        $this->assertNotNull($linkedBarber);
        $this->assertSame($barberUser->getKey(), $linkedBarber->user_id);
        $this->assertSame($company->getKey(), $linkedBarber->company_id);

        $counts = [
            'users' => User::query()->count(),
            'barbers' => Barber::query()->withoutGlobalScope('company')->count(),
            'orders' => ServiceOrder::query()->withoutGlobalScope('company')->count(),
            'commissions' => Commission::query()->withoutGlobalScope('company')->count(),
            'commission_rules' => CommissionRule::query()->withoutGlobalScope('company')->count(),
            'memberships' => CompanyUser::query()->count(),
        ];

        $this->assertSame(2, $counts['users']);
        $this->assertSame(2, $counts['barbers']);
        $this->assertSame(3, $counts['orders']);
        $this->assertSame(3, $counts['commissions']);
        $this->assertSame(2, $counts['commission_rules']);

        $this->seed(DemoSeeder::class);

        $this->assertSame($counts['users'], User::query()->count());
        $this->assertSame($counts['barbers'], Barber::query()->withoutGlobalScope('company')->count());
        $this->assertSame($counts['orders'], ServiceOrder::query()->withoutGlobalScope('company')->count());
        $this->assertSame($counts['commissions'], Commission::query()->withoutGlobalScope('company')->count());
        $this->assertSame($counts['commission_rules'], CommissionRule::query()->withoutGlobalScope('company')->count());
        $this->assertSame($counts['memberships'], CompanyUser::query()->count());
        $this->assertSame(1, Barber::query()->withoutGlobalScope('company')->where('user_id', $barberUser->getKey())->count());
    }

    public function test_demo_seeder_preserves_preexisting_role_and_barber_link(): void
    {
        $company = Company::factory()->create(['slug' => 'barbearia-demo', 'name' => 'Barbearia Demo']);

        $barberUser = User::factory()->create([
            'email' => 'barbeiro@barberhub.test',
            'name' => 'Usuário Existente',
        ]);
        $company->memberships()->create([
            'user_id' => $barberUser->getKey(),
            'role' => CompanyRole::Owner,
        ]);

        $otherUser = User::factory()->create();
        $barber = app(TenantContext::class)->run($company, fn () => Barber::factory()->create([
            'company_id' => $company->getKey(),
            'name' => 'Rafael Almeida',
            'user_id' => $otherUser->getKey(),
        ]));

        $this->seed(DemoSeeder::class);

        // Papel preexistente não é sobrescrito pelo seeder.
        $this->assertTrue($barberUser->fresh()->hasRoleIn($company, CompanyRole::Owner));
        $this->assertFalse($barberUser->fresh()->hasRoleIn($company, CompanyRole::Barber));

        // Vínculo profissional preexistente com outro usuário não é sobrescrito.
        $this->assertSame($otherUser->getKey(), $barber->refresh()->user_id);
        $this->assertSame(1, Barber::query()->withoutGlobalScope('company')->where('company_id', $company->getKey())->where('name', 'Rafael Almeida')->count());
    }

    public function test_demo_seeder_does_not_link_demo_user_already_linked_to_another_barber(): void
    {
        $company = Company::factory()->create(['slug' => 'barbearia-demo', 'name' => 'Barbearia Demo']);

        $barberUser = User::factory()->create(['email' => 'barbeiro@barberhub.test']);
        $company->memberships()->create([
            'user_id' => $barberUser->getKey(),
            'role' => CompanyRole::Barber,
        ]);

        $existingBarber = app(TenantContext::class)->run($company, fn () => Barber::factory()->create([
            'company_id' => $company->getKey(),
            'name' => 'Bruno Costa',
            'user_id' => $barberUser->getKey(),
        ]));

        $this->seed(DemoSeeder::class);

        $this->assertSame($barberUser->getKey(), $existingBarber->refresh()->user_id);
        $rafael = Barber::query()->withoutGlobalScope('company')
            ->where('company_id', $company->getKey())
            ->where('name', 'Rafael Almeida')
            ->firstOrFail();
        $this->assertNull($rafael->user_id);
        $this->assertSame(1, Barber::query()->withoutGlobalScope('company')
            ->where('company_id', $company->getKey())
            ->where('name', 'Rafael Almeida')
            ->count());
    }

    public function test_demo_seeder_does_not_generate_commission_for_cancelled_legacy_order(): void
    {
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('slug', 'barbearia-demo')->firstOrFail();
        $barber = Barber::query()->withoutGlobalScope('company')
            ->where('company_id', $company->getKey())->firstOrFail();
        $service = Service::query()->withoutGlobalScope('company')
            ->where('company_id', $company->getKey())->firstOrFail();
        $now = now();

        $orderId = DB::table('service_orders')->insertGetId([
            'company_id' => $company->getKey(),
            'barber_id' => $barber->getKey(),
            'service_id' => $service->getKey(),
            'service_name' => $service->name,
            'price' => $service->price,
            'duration_minutes' => $service->duration_minutes,
            'status' => 'cancelled',
            'cancelled_at' => $now,
            'cancellation_reason' => 'Pedido legado estornado',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('service_order_items')->insert([
            'company_id' => $company->getKey(),
            'service_order_id' => $orderId,
            'service_id' => $service->getKey(),
            'service_name' => $service->name,
            'price' => $service->price,
            'duration_minutes' => $service->duration_minutes,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->seed(DemoSeeder::class);

        $this->assertDatabaseMissing('commissions', ['service_order_id' => $orderId]);
        $this->assertSame(3, Commission::query()->withoutGlobalScope('company')->count());
    }

    public function test_demo_owner_and_barber_can_login(): void
    {
        $this->seed(DemoSeeder::class);

        $owner = User::query()->where('email', 'demo@barberhub.test')->firstOrFail();
        $barber = User::query()->where('email', 'barbeiro@barberhub.test')->firstOrFail();

        $this->post(route('login.store'), [
            'email' => 'demo@barberhub.test',
            'password' => 'Demo@Barbearia#2026',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($owner);
        $this->get(route('dashboard'))->assertOk()->assertSee('Barbearia Demo');

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'email' => 'barbeiro@barberhub.test',
            'password' => 'Barbeiro@123456',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($barber);
        $this->get(route('dashboard'))->assertOk()->assertSee('Barbearia Demo');
        $this->get(route('cash.index'))->assertOk()->assertSee('Meu caixa');
    }
}
