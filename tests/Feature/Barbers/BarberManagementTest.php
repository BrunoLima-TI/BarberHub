<?php

namespace Tests\Feature\Barbers;

use App\Enums\CompanyRole;
use App\Models\Barber;
use App\Models\Company;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarberManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $ownerA;

    private User $ownerB;

    private User $adminA;

    private User $barberUserA;

    private Company $companyA;

    private Company $companyB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->companyA = Company::factory()->create(['name' => 'Empresa A']);
        $this->companyB = Company::factory()->create(['name' => 'Empresa B']);

        $this->ownerA = $this->member($this->companyA, CompanyRole::Owner);
        $this->ownerB = $this->member($this->companyB, CompanyRole::Owner);
        $this->adminA = $this->member($this->companyA, CompanyRole::Admin);
        $this->barberUserA = $this->member($this->companyA, CompanyRole::Barber);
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

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('barbers.index'))->assertRedirect(route('login'));
    }

    public function test_owner_can_create_barber_and_company_id_cannot_be_spoofed(): void
    {
        $response = $this->actingAs($this->ownerA)->post(route('barbers.store'), [
            'name' => 'Carlos Souza',
            'email' => 'CARLOS@example.com',
            'phone' => '(11) 99999-0000',
            'is_active' => '1',
            'company_id' => $this->companyB->getKey(),
        ]);

        $barber = Barber::query()->withoutGlobalScopes()->where('name', 'Carlos Souza')->firstOrFail();

        $response->assertRedirect(route('barbers.show', $barber));
        $response->assertSessionHas('status');
        $this->assertSame($this->companyA->getKey(), $barber->company_id);
        $this->assertSame('carlos@example.com', $barber->email);
        $this->assertTrue($barber->is_active);
    }

    public function test_barber_creation_validates_required_fields_and_email(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('barbers.store'), [])
            ->assertSessionHasErrors('name');

        $this->actingAs($this->ownerA)
            ->post(route('barbers.store'), [
                'name' => 'Carlos',
                'email' => 'email-invalido',
            ])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('barbers', 0);
    }

    public function test_index_lists_only_barbers_from_active_company(): void
    {
        $this->createBarber($this->companyA, ['name' => 'Barbeiro A']);
        $this->createBarber($this->companyB, ['name' => 'Barbeiro B']);

        $this->actingAs($this->ownerA)
            ->get(route('barbers.index'))
            ->assertOk()
            ->assertSee('Barbeiro A')
            ->assertDontSee('Barbeiro B');
    }

    public function test_index_supports_search_and_status_filter(): void
    {
        $this->createBarber($this->companyA, ['name' => 'Carlos Ativo', 'is_active' => true]);
        $this->createBarber($this->companyA, ['name' => 'Bruno Inativo', 'is_active' => false]);

        $this->actingAs($this->ownerA)
            ->get(route('barbers.index', ['search' => 'Carlos']))
            ->assertOk()
            ->assertSee('Carlos Ativo')
            ->assertDontSee('Bruno Inativo');

        $this->actingAs($this->ownerA)
            ->get(route('barbers.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee('Bruno Inativo')
            ->assertDontSee('Carlos Ativo');
    }

    public function test_index_paginates_barbers(): void
    {
        foreach (range(1, 12) as $index) {
            $this->createBarber($this->companyA, ['name' => sprintf('Barbeiro %02d', $index)]);
        }

        $firstPage = $this->actingAs($this->ownerA)->get(route('barbers.index'))->assertOk();
        $firstPage->assertViewHas('barbers', fn ($barbers) => $barbers->total() === 12 && $barbers->count() === 10);

        $secondPage = $this->actingAs($this->ownerA)->get(route('barbers.index', ['page' => 2]))->assertOk();
        $secondPage->assertViewHas('barbers', fn ($barbers) => $barbers->count() === 2);
    }

    public function test_owner_can_edit_own_barber_without_changing_company(): void
    {
        $barber = $this->createBarber($this->companyA, ['name' => 'Carlos']);

        $this->actingAs($this->ownerA)
            ->put(route('barbers.update', $barber), [
                'name' => 'Carlos Atualizado',
                'email' => 'carlos@example.com',
                'phone' => '(11) 98888-7777',
                'is_active' => '1',
                'company_id' => $this->companyB->getKey(),
            ])
            ->assertRedirect(route('barbers.show', $barber));

        $barber->refresh();
        $this->assertSame('Carlos Atualizado', $barber->name);
        $this->assertSame($this->companyA->getKey(), $barber->company_id);
    }

    public function test_owner_can_toggle_barber_status(): void
    {
        $barber = $this->createBarber($this->companyA, ['name' => 'Carlos', 'is_active' => true]);

        $this->actingAs($this->ownerA)
            ->from(route('barbers.index'))
            ->patch(route('barbers.status', $barber), ['is_active' => '0'])
            ->assertRedirect(route('barbers.index'));

        $this->assertFalse($barber->refresh()->is_active);

        $this->actingAs($this->ownerA)
            ->from(route('barbers.index'))
            ->patch(route('barbers.status', $barber), ['is_active' => '0'])
            ->assertRedirect(route('barbers.index'));

        $this->assertFalse($barber->refresh()->is_active);

        $this->actingAs($this->ownerA)
            ->from(route('barbers.index'))
            ->patch(route('barbers.status', $barber), ['is_active' => '1'])
            ->assertRedirect(route('barbers.index'));

        $this->assertTrue($barber->refresh()->is_active);

        $this->actingAs($this->ownerA)
            ->from(route('barbers.index'))
            ->patch(route('barbers.status', $barber), ['is_active' => '1'])
            ->assertRedirect(route('barbers.index'));

        $this->assertTrue($barber->refresh()->is_active);
    }

    public function test_barber_status_update_requires_valid_desired_state(): void
    {
        $barber = $this->createBarber($this->companyA, ['name' => 'Carlos', 'is_active' => true]);

        $this->actingAs($this->ownerA)
            ->from(route('barbers.index'))
            ->patch(route('barbers.status', $barber), [])
            ->assertSessionHasErrors('is_active');

        $this->actingAs($this->ownerA)
            ->from(route('barbers.index'))
            ->patch(route('barbers.status', $barber), ['is_active' => 'invalido'])
            ->assertSessionHasErrors('is_active');

        $this->assertTrue($barber->refresh()->is_active);
    }

    public function test_user_cannot_view_edit_or_toggle_barber_from_another_company(): void
    {
        $barberB = $this->createBarber($this->companyB, ['name' => 'Barbeiro B', 'is_active' => true]);

        $this->actingAs($this->ownerA)->get(route('barbers.show', $barberB))->assertNotFound();
        $this->actingAs($this->ownerA)->get(route('barbers.edit', $barberB))->assertNotFound();
        $this->actingAs($this->ownerA)->put(route('barbers.update', $barberB), [
            'name' => 'Hackeado',
        ])->assertNotFound();
        $this->actingAs($this->ownerA)->patch(route('barbers.status', $barberB))->assertNotFound();

        $fresh = Barber::query()->withoutGlobalScopes()->findOrFail($barberB->getKey());
        $this->assertSame('Barbeiro B', $fresh->name);
        $this->assertTrue($fresh->is_active);
        $this->assertSame($this->companyB->getKey(), $fresh->company_id);
    }

    public function test_barber_role_cannot_manage_barbers(): void
    {
        $barber = $this->createBarber($this->companyA, ['name' => 'Carlos']);

        $this->actingAs($this->barberUserA)->get(route('barbers.index'))->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('barbers.create'))->assertForbidden();
        $this->actingAs($this->barberUserA)->post(route('barbers.store'), [
            'name' => 'Sem permissão',
        ])->assertForbidden();
        $this->actingAs($this->barberUserA)->put(route('barbers.update', $barber), [
            'name' => 'Hackeado',
        ])->assertForbidden();
        $this->actingAs($this->barberUserA)->patch(route('barbers.status', $barber))->assertForbidden();

        $this->assertSame('Carlos', $barber->refresh()->name);
        $this->assertTrue($barber->is_active);
    }

    public function test_admin_can_manage_barbers(): void
    {
        $this->actingAs($this->adminA)
            ->post(route('barbers.store'), ['name' => 'Barbeiro Admin'])
            ->assertRedirect();

        $this->assertDatabaseHas('barbers', [
            'company_id' => $this->companyA->getKey(),
            'name' => 'Barbeiro Admin',
        ]);
    }

    public function test_owner_can_view_create_show_and_edit_pages(): void
    {
        $barber = $this->createBarber($this->companyA, ['name' => 'Carlos Souza']);

        $this->actingAs($this->ownerA)
            ->get(route('barbers.create'))
            ->assertOk()
            ->assertSee('Novo barbeiro');

        $this->actingAs($this->ownerA)
            ->get(route('barbers.show', $barber))
            ->assertOk()
            ->assertSee('Carlos Souza');

        $this->actingAs($this->ownerA)
            ->get(route('barbers.edit', $barber))
            ->assertOk()
            ->assertSee('Editar dados');
    }

    public function test_search_treats_wildcards_as_literal_characters(): void
    {
        $this->createBarber($this->companyA, ['name' => 'Carlos Normal']);
        $this->createBarber($this->companyA, ['name' => 'Cem% Literal']);
        $this->createBarber($this->companyA, ['name' => 'A_B Literal']);

        $this->actingAs($this->ownerA)
            ->get(route('barbers.index', ['search' => '%']))
            ->assertOk()
            ->assertSee('Cem% Literal')
            ->assertDontSee('Carlos Normal')
            ->assertDontSee('A_B Literal');

        $this->actingAs($this->ownerA)
            ->get(route('barbers.index', ['search' => '_']))
            ->assertOk()
            ->assertSee('A_B Literal')
            ->assertDontSee('Carlos Normal')
            ->assertDontSee('Cem% Literal');
    }

    public function test_patch_preserves_omitted_fields_while_put_is_full_update(): void
    {
        $barber = $this->createBarber($this->companyA, [
            'name' => 'Carlos',
            'email' => 'carlos@example.com',
            'phone' => '(11) 99999-0000',
        ]);

        $this->actingAs($this->ownerA)
            ->patch(route('barbers.update', $barber), ['name' => 'Carlos Parcial'])
            ->assertRedirect(route('barbers.show', $barber));

        $barber->refresh();
        $this->assertSame('Carlos Parcial', $barber->name);
        $this->assertSame('carlos@example.com', $barber->email);
        $this->assertSame('(11) 99999-0000', $barber->phone);

        $this->actingAs($this->ownerA)
            ->put(route('barbers.update', $barber), ['name' => 'Carlos Completo'])
            ->assertRedirect(route('barbers.show', $barber));

        $barber->refresh();
        $this->assertSame('Carlos Completo', $barber->name);
        $this->assertNull($barber->email);
        $this->assertNull($barber->phone);
    }

    public function test_barber_name_is_escaped_on_show_page(): void
    {
        $barber = $this->createBarber($this->companyA, [
            'name' => '<script>alert("xss")</script>',
        ]);

        $response = $this->actingAs($this->ownerA)
            ->get(route('barbers.show', $barber))
            ->assertOk();

        $response->assertSee('<script>alert("xss")</script>');
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }
}
