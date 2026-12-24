<?php

namespace Tests\Feature\Customers;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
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
    private function createCustomer(Company $company, array $attributes = []): Customer
    {
        return app(TenantContext::class)->run($company, fn () => Customer::factory()->create([
            'company_id' => $company->getKey(),
            ...$attributes,
        ]));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('customers.index'))->assertRedirect(route('login'));
    }

    public function test_owner_can_create_customer_and_company_id_cannot_be_spoofed(): void
    {
        $response = $this->actingAs($this->ownerA)->post(route('customers.store'), [
            'name' => 'Maria Oliveira',
            'phone' => '(11) 97777-6666',
            'email' => 'MARIA@example.com',
            'notes' => 'Prefere corte baixo.',
            'is_active' => '1',
            'company_id' => $this->companyB->getKey(),
        ]);

        $customer = Customer::query()->withoutGlobalScopes()->where('name', 'Maria Oliveira')->firstOrFail();

        $response->assertRedirect(route('customers.show', $customer));
        $response->assertSessionHas('status');
        $this->assertSame($this->companyA->getKey(), $customer->company_id);
        $this->assertSame('maria@example.com', $customer->email);
        $this->assertSame('Prefere corte baixo.', $customer->notes);
        $this->assertTrue($customer->is_active);
    }

    public function test_customer_creation_validates_required_fields_and_email(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('customers.store'), [])
            ->assertSessionHasErrors(['name', 'phone']);

        $this->actingAs($this->ownerA)
            ->post(route('customers.store'), [
                'name' => 'Maria',
                'phone' => '(11) 90000-0000',
                'email' => 'email-invalido',
            ])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_index_lists_only_customers_from_active_company(): void
    {
        $this->createCustomer($this->companyA, ['name' => 'Cliente A']);
        $this->createCustomer($this->companyB, ['name' => 'Cliente B']);

        $this->actingAs($this->ownerA)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertSee('Cliente A')
            ->assertDontSee('Cliente B');
    }

    public function test_index_search_matches_name_phone_and_email(): void
    {
        $this->createCustomer($this->companyA, [
            'name' => 'Maria Oliveira',
            'phone' => '(11) 91111-1111',
            'email' => 'maria@example.com',
        ]);
        $this->createCustomer($this->companyA, [
            'name' => 'João Santos',
            'phone' => '(21) 92222-2222',
            'email' => 'joao@example.com',
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('customers.index', ['search' => 'Maria']))
            ->assertOk()
            ->assertSee('Maria Oliveira')
            ->assertDontSee('João Santos');

        $this->actingAs($this->ownerA)
            ->get(route('customers.index', ['search' => '92222']))
            ->assertOk()
            ->assertSee('João Santos')
            ->assertDontSee('Maria Oliveira');

        $this->actingAs($this->ownerA)
            ->get(route('customers.index', ['search' => 'maria@example.com']))
            ->assertOk()
            ->assertSee('Maria Oliveira')
            ->assertDontSee('João Santos');
    }

    public function test_index_supports_status_filter_and_pagination(): void
    {
        $this->createCustomer($this->companyA, ['name' => 'Cliente Inativo', 'is_active' => false]);

        foreach (range(1, 11) as $index) {
            $this->createCustomer($this->companyA, ['name' => sprintf('Cliente %02d', $index)]);
        }

        $this->actingAs($this->ownerA)
            ->get(route('customers.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee('Cliente Inativo')
            ->assertDontSee('Cliente 01');

        $firstPage = $this->actingAs($this->ownerA)->get(route('customers.index'))->assertOk();
        $firstPage->assertViewHas('customers', fn ($customers) => $customers->total() === 12 && $customers->count() === 10);

        $secondPage = $this->actingAs($this->ownerA)->get(route('customers.index', ['page' => 2]))->assertOk();
        $secondPage->assertViewHas('customers', fn ($customers) => $customers->count() === 2);
    }

    public function test_owner_can_edit_own_customer_without_changing_company(): void
    {
        $customer = $this->createCustomer($this->companyA, ['name' => 'Maria']);

        $this->actingAs($this->ownerA)
            ->put(route('customers.update', $customer), [
                'name' => 'Maria Atualizada',
                'phone' => '(11) 98888-7777',
                'email' => 'maria@example.com',
                'notes' => 'Atualizado',
                'is_active' => '1',
                'company_id' => $this->companyB->getKey(),
            ])
            ->assertRedirect(route('customers.show', $customer));

        $customer->refresh();
        $this->assertSame('Maria Atualizada', $customer->name);
        $this->assertSame('Atualizado', $customer->notes);
        $this->assertSame($this->companyA->getKey(), $customer->company_id);
    }

    public function test_owner_can_toggle_customer_status(): void
    {
        $customer = $this->createCustomer($this->companyA, ['name' => 'Maria', 'is_active' => true]);

        $this->actingAs($this->ownerA)
            ->from(route('customers.index'))
            ->patch(route('customers.status', $customer), ['is_active' => '0'])
            ->assertRedirect(route('customers.index'));

        $this->assertFalse($customer->refresh()->is_active);

        $this->actingAs($this->ownerA)
            ->from(route('customers.index'))
            ->patch(route('customers.status', $customer), ['is_active' => '0'])
            ->assertRedirect(route('customers.index'));

        $this->assertFalse($customer->refresh()->is_active);

        $this->actingAs($this->ownerA)
            ->from(route('customers.index'))
            ->patch(route('customers.status', $customer), ['is_active' => '1'])
            ->assertRedirect(route('customers.index'));

        $this->assertTrue($customer->refresh()->is_active);

        $this->actingAs($this->ownerA)
            ->from(route('customers.index'))
            ->patch(route('customers.status', $customer), ['is_active' => '1'])
            ->assertRedirect(route('customers.index'));

        $this->assertTrue($customer->refresh()->is_active);
    }

    public function test_customer_status_update_requires_valid_desired_state(): void
    {
        $customer = $this->createCustomer($this->companyA, ['name' => 'Maria', 'is_active' => true]);

        $this->actingAs($this->ownerA)
            ->from(route('customers.index'))
            ->patch(route('customers.status', $customer), [])
            ->assertSessionHasErrors('is_active');

        $this->actingAs($this->ownerA)
            ->from(route('customers.index'))
            ->patch(route('customers.status', $customer), ['is_active' => 'invalido'])
            ->assertSessionHasErrors('is_active');

        $this->assertTrue($customer->refresh()->is_active);
    }

    public function test_user_cannot_view_edit_or_toggle_customer_from_another_company(): void
    {
        $customerB = $this->createCustomer($this->companyB, ['name' => 'Cliente B', 'is_active' => true]);

        $this->actingAs($this->ownerA)->get(route('customers.show', $customerB))->assertNotFound();
        $this->actingAs($this->ownerA)->get(route('customers.edit', $customerB))->assertNotFound();
        $this->actingAs($this->ownerA)->put(route('customers.update', $customerB), [
            'name' => 'Hackeado',
            'phone' => '(11) 90000-0000',
        ])->assertNotFound();
        $this->actingAs($this->ownerA)->patch(route('customers.status', $customerB))->assertNotFound();

        $fresh = Customer::query()->withoutGlobalScopes()->findOrFail($customerB->getKey());
        $this->assertSame('Cliente B', $fresh->name);
        $this->assertTrue($fresh->is_active);
        $this->assertSame($this->companyB->getKey(), $fresh->company_id);
    }

    public function test_barber_can_view_customers_but_cannot_manage_them(): void
    {
        $customer = $this->createCustomer($this->companyA, ['name' => 'Cliente A']);

        $this->actingAs($this->barberUserA)->get(route('customers.index'))->assertOk();
        $this->actingAs($this->barberUserA)->get(route('customers.show', $customer))->assertOk();
        $this->actingAs($this->barberUserA)->get(route('customers.create'))->assertForbidden();
        $this->actingAs($this->barberUserA)->post(route('customers.store'), [
            'name' => 'Sem permissão',
            'phone' => '(11) 90000-0000',
        ])->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('customers.edit', $customer))->assertForbidden();
        $this->actingAs($this->barberUserA)->put(route('customers.update', $customer), [
            'name' => 'Hackeado',
            'phone' => '(11) 90000-0000',
        ])->assertForbidden();
        $this->actingAs($this->barberUserA)->patch(route('customers.status', $customer))->assertForbidden();
    }

    public function test_customer_name_and_notes_are_escaped(): void
    {
        $customer = $this->createCustomer($this->companyA, [
            'name' => '<script>alert("xss")</script>',
            'notes' => '<img src=x onerror=alert(1)>',
        ]);

        $response = $this->actingAs($this->ownerA)
            ->get(route('customers.show', $customer))
            ->assertOk();

        $response->assertSee('<script>alert("xss")</script>');
        $response->assertDontSee('<script>alert("xss")</script>', false);
        $response->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_search_treats_wildcards_as_literal_characters(): void
    {
        $this->createCustomer($this->companyA, [
            'name' => 'Maria Normal',
            'phone' => '(11) 90000-0001',
            'email' => 'maria@example.com',
        ]);
        $this->createCustomer($this->companyA, [
            'name' => 'Cem% Literal',
            'phone' => '(11) 90000-0002',
            'email' => 'cem@example.com',
        ]);
        $this->createCustomer($this->companyA, [
            'name' => 'A_B Literal',
            'phone' => '(11) 90000-0003',
            'email' => 'ab@example.com',
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('customers.index', ['search' => '%']))
            ->assertOk()
            ->assertSee('Cem% Literal')
            ->assertDontSee('Maria Normal')
            ->assertDontSee('A_B Literal');

        $this->actingAs($this->ownerA)
            ->get(route('customers.index', ['search' => '_']))
            ->assertOk()
            ->assertSee('A_B Literal')
            ->assertDontSee('Maria Normal')
            ->assertDontSee('Cem% Literal');
    }

    public function test_patch_preserves_omitted_fields_while_put_is_full_update(): void
    {
        $customer = $this->createCustomer($this->companyA, [
            'name' => 'Maria',
            'phone' => '(11) 90000-0000',
            'email' => 'maria@example.com',
            'notes' => 'Observação original',
        ]);

        $this->actingAs($this->ownerA)
            ->patch(route('customers.update', $customer), ['name' => 'Maria Parcial'])
            ->assertRedirect(route('customers.show', $customer));

        $customer->refresh();
        $this->assertSame('Maria Parcial', $customer->name);
        $this->assertSame('(11) 90000-0000', $customer->phone);
        $this->assertSame('maria@example.com', $customer->email);
        $this->assertSame('Observação original', $customer->notes);

        $this->actingAs($this->ownerA)
            ->put(route('customers.update', $customer), [
                'name' => 'Maria Completa',
                'phone' => '(11) 91111-1111',
            ])
            ->assertRedirect(route('customers.show', $customer));

        $customer->refresh();
        $this->assertSame('Maria Completa', $customer->name);
        $this->assertSame('(11) 91111-1111', $customer->phone);
        $this->assertNull($customer->email);
        $this->assertNull($customer->notes);
    }

    public function test_admin_can_manage_customers(): void
    {
        $this->actingAs($this->adminA)
            ->post(route('customers.store'), [
                'name' => 'Cliente Admin',
                'phone' => '(11) 93333-3333',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('customers', [
            'company_id' => $this->companyA->getKey(),
            'name' => 'Cliente Admin',
        ]);
    }

    public function test_owner_can_view_create_show_and_edit_pages(): void
    {
        $customer = $this->createCustomer($this->companyA, [
            'name' => 'Maria Oliveira',
            'notes' => 'Cliente VIP',
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('customers.create'))
            ->assertOk()
            ->assertSee('Novo cliente');

        $this->actingAs($this->ownerA)
            ->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Maria Oliveira')
            ->assertSee('Cliente VIP');

        $this->actingAs($this->ownerA)
            ->get(route('customers.edit', $customer))
            ->assertOk()
            ->assertSee('Editar dados');
    }
}
