<?php

namespace Tests\Feature\Services;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\Service;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceManagementTest extends TestCase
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
    private function createService(Company $company, array $attributes = []): Service
    {
        return app(TenantContext::class)->run($company, fn () => Service::factory()->create([
            'company_id' => $company->getKey(),
            ...$attributes,
        ]));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('services.index'))->assertRedirect(route('login'));
    }

    public function test_owner_can_create_service_and_company_id_cannot_be_spoofed(): void
    {
        $response = $this->actingAs($this->ownerA)->post(route('services.store'), [
            'name' => 'Corte masculino',
            'description' => 'Corte na tesoura ou máquina.',
            'price' => '45,50',
            'duration_minutes' => 45,
            'is_active' => '1',
            'company_id' => $this->companyB->getKey(),
        ]);

        $service = Service::query()->withoutGlobalScopes()->where('name', 'Corte masculino')->firstOrFail();

        $response->assertRedirect(route('services.show', $service));
        $response->assertSessionHas('status');
        $this->assertSame($this->companyA->getKey(), $service->company_id);
        $this->assertSame('45.50', $service->price);
        $this->assertSame(45, $service->duration_minutes);
        $this->assertSame('Corte na tesoura ou máquina.', $service->description);
        $this->assertTrue($service->is_active);
    }

    public function test_service_creation_validates_fields(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('services.store'), [])
            ->assertSessionHasErrors(['name', 'price', 'duration_minutes']);

        $invalidPayloads = [
            ['price' => '-10'],
            ['price' => 'abc'],
            ['price' => '100000'],
            ['duration_minutes' => 0],
            ['duration_minutes' => -5],
            ['duration_minutes' => 481],
            ['duration_minutes' => 'abc'],
            ['description' => str_repeat('a', 2001)],
            ['is_active' => 'talvez'],
        ];

        foreach ($invalidPayloads as $invalid) {
            $this->actingAs($this->ownerA)
                ->post(route('services.store'), [
                    'name' => 'Serviço válido',
                    'price' => '30.00',
                    'duration_minutes' => 30,
                    ...$invalid,
                ])
                ->assertSessionHasErrors(array_keys($invalid));
        }

        $this->assertDatabaseCount('services', 0);
    }

    public function test_index_lists_only_services_from_active_company(): void
    {
        $this->createService($this->companyA, ['name' => 'Serviço A']);
        $this->createService($this->companyB, ['name' => 'Serviço B']);

        $this->actingAs($this->ownerA)
            ->get(route('services.index'))
            ->assertOk()
            ->assertSee('Serviço A')
            ->assertDontSee('Serviço B');
    }

    public function test_index_supports_search_filter_and_sorting(): void
    {
        $this->createService($this->companyA, [
            'name' => 'Zebra Corte',
            'price' => '100.00',
            'duration_minutes' => 60,
            'is_active' => true,
        ]);
        $this->createService($this->companyA, [
            'name' => 'Alpha Barba',
            'price' => '20.00',
            'duration_minutes' => 15,
            'is_active' => true,
        ]);
        $this->createService($this->companyA, [
            'name' => 'Beta Inativo',
            'price' => '50.00',
            'duration_minutes' => 30,
            'is_active' => false,
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('services.index', ['search' => 'Zeb']))
            ->assertOk()
            ->assertSee('Zebra Corte')
            ->assertDontSee('Alpha Barba');

        $this->actingAs($this->ownerA)
            ->get(route('services.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee('Beta Inativo')
            ->assertDontSee('Alpha Barba');

        $priceAsc = $this->actingAs($this->ownerA)
            ->get(route('services.index', ['sort' => 'price_asc']))
            ->assertOk();
        $priceAsc->assertViewHas('services', fn ($services) => $services->pluck('name')->all() === [
            'Alpha Barba', 'Beta Inativo', 'Zebra Corte',
        ]);

        $durationDesc = $this->actingAs($this->ownerA)
            ->get(route('services.index', ['sort' => 'duration_desc']))
            ->assertOk();
        $durationDesc->assertViewHas('services', fn ($services) => $services->pluck('name')->first() === 'Zebra Corte');
    }

    public function test_search_treats_wildcards_as_literal_characters(): void
    {
        $this->createService($this->companyA, ['name' => 'Corte Normal']);
        $this->createService($this->companyA, ['name' => 'Cem% Literal']);
        $this->createService($this->companyA, ['name' => 'A_B Literal']);

        $this->actingAs($this->ownerA)
            ->get(route('services.index', ['search' => '%']))
            ->assertOk()
            ->assertSee('Cem% Literal')
            ->assertDontSee('Corte Normal')
            ->assertDontSee('A_B Literal');

        $this->actingAs($this->ownerA)
            ->get(route('services.index', ['search' => '_']))
            ->assertOk()
            ->assertSee('A_B Literal')
            ->assertDontSee('Corte Normal')
            ->assertDontSee('Cem% Literal');
    }

    public function test_index_paginates_services(): void
    {
        foreach (range(1, 12) as $index) {
            $this->createService($this->companyA, ['name' => sprintf('Serviço %02d', $index)]);
        }

        $firstPage = $this->actingAs($this->ownerA)->get(route('services.index'))->assertOk();
        $firstPage->assertViewHas('services', fn ($services) => $services->total() === 12 && $services->count() === 10);

        $secondPage = $this->actingAs($this->ownerA)->get(route('services.index', ['page' => 2]))->assertOk();
        $secondPage->assertViewHas('services', fn ($services) => $services->count() === 2);
    }

    public function test_owner_can_edit_own_service_without_changing_company(): void
    {
        $service = $this->createService($this->companyA, ['name' => 'Corte']);

        $this->actingAs($this->ownerA)
            ->put(route('services.update', $service), [
                'name' => 'Corte Atualizado',
                'description' => 'Nova descrição',
                'price' => '55,90',
                'duration_minutes' => 50,
                'is_active' => '1',
                'company_id' => $this->companyB->getKey(),
            ])
            ->assertRedirect(route('services.show', $service));

        $service->refresh();
        $this->assertSame('Corte Atualizado', $service->name);
        $this->assertSame('55.90', $service->price);
        $this->assertSame(50, $service->duration_minutes);
        $this->assertSame($this->companyA->getKey(), $service->company_id);
    }

    public function test_patch_preserves_omitted_fields_while_put_is_full_update(): void
    {
        $service = $this->createService($this->companyA, [
            'name' => 'Corte',
            'description' => 'Descrição original',
            'price' => '45.00',
            'duration_minutes' => 30,
        ]);

        $this->actingAs($this->ownerA)
            ->patch(route('services.update', $service), ['price' => '50,00'])
            ->assertRedirect(route('services.show', $service));

        $service->refresh();
        $this->assertSame('Corte', $service->name);
        $this->assertSame('Descrição original', $service->description);
        $this->assertSame('50.00', $service->price);
        $this->assertSame(30, $service->duration_minutes);

        $this->actingAs($this->ownerA)
            ->put(route('services.update', $service), [
                'name' => 'Corte Completo',
                'price' => '60.00',
                'duration_minutes' => 40,
            ])
            ->assertRedirect(route('services.show', $service));

        $service->refresh();
        $this->assertSame('Corte Completo', $service->name);
        $this->assertNull($service->description);
        $this->assertSame('60.00', $service->price);
        $this->assertSame(40, $service->duration_minutes);
    }

    public function test_owner_can_update_service_status_idempotently(): void
    {
        $service = $this->createService($this->companyA, ['name' => 'Corte', 'is_active' => true]);

        $this->actingAs($this->ownerA)
            ->from(route('services.index'))
            ->patch(route('services.status', $service), ['is_active' => '0'])
            ->assertRedirect(route('services.index'));
        $this->assertFalse($service->refresh()->is_active);

        $this->actingAs($this->ownerA)
            ->from(route('services.index'))
            ->patch(route('services.status', $service), ['is_active' => '0'])
            ->assertRedirect(route('services.index'));
        $this->assertFalse($service->refresh()->is_active);

        $this->actingAs($this->ownerA)
            ->from(route('services.index'))
            ->patch(route('services.status', $service), ['is_active' => '1'])
            ->assertRedirect(route('services.index'));
        $this->assertTrue($service->refresh()->is_active);

        $this->actingAs($this->ownerA)
            ->from(route('services.index'))
            ->patch(route('services.status', $service), ['is_active' => '1'])
            ->assertRedirect(route('services.index'));
        $this->assertTrue($service->refresh()->is_active);

        $this->actingAs($this->ownerA)
            ->from(route('services.index'))
            ->patch(route('services.status', $service), [])
            ->assertSessionHasErrors('is_active');
    }

    public function test_user_cannot_view_edit_update_or_change_status_of_other_company_service(): void
    {
        $serviceB = $this->createService($this->companyB, [
            'name' => 'Serviço B',
            'price' => '80.00',
            'duration_minutes' => 60,
            'is_active' => true,
        ]);

        $this->actingAs($this->ownerA)->get(route('services.show', $serviceB))->assertNotFound();
        $this->actingAs($this->ownerA)->get(route('services.edit', $serviceB))->assertNotFound();
        $this->actingAs($this->ownerA)->put(route('services.update', $serviceB), [
            'name' => 'Hackeado',
            'price' => '1.00',
            'duration_minutes' => 5,
        ])->assertNotFound();
        $this->actingAs($this->ownerA)->patch(route('services.status', $serviceB), [
            'is_active' => '0',
        ])->assertNotFound();

        $fresh = Service::query()->withoutGlobalScopes()->findOrFail($serviceB->getKey());
        $this->assertSame('Serviço B', $fresh->name);
        $this->assertSame('80.00', $fresh->price);
        $this->assertTrue($fresh->is_active);
        $this->assertSame($this->companyB->getKey(), $fresh->company_id);
    }

    public function test_barber_can_view_services_but_cannot_manage_them(): void
    {
        $service = $this->createService($this->companyA, ['name' => 'Corte']);

        $this->actingAs($this->barberUserA)->get(route('services.index'))->assertOk();
        $this->actingAs($this->barberUserA)->get(route('services.show', $service))->assertOk();
        $this->actingAs($this->barberUserA)->get(route('services.create'))->assertForbidden();
        $this->actingAs($this->barberUserA)->post(route('services.store'), [
            'name' => 'Sem permissão',
            'price' => '10.00',
            'duration_minutes' => 30,
        ])->assertForbidden();
        $this->actingAs($this->barberUserA)->get(route('services.edit', $service))->assertForbidden();
        $this->actingAs($this->barberUserA)->put(route('services.update', $service), [
            'name' => 'Hackeado',
            'price' => '1.00',
            'duration_minutes' => 5,
        ])->assertForbidden();
        $this->actingAs($this->barberUserA)->patch(route('services.status', $service), [
            'is_active' => '0',
        ])->assertForbidden();

        $fresh = $service->fresh();
        $this->assertSame('Corte', $fresh->name);
        $this->assertTrue($fresh->is_active);
    }

    public function test_admin_can_manage_services(): void
    {
        $this->actingAs($this->adminA)
            ->post(route('services.store'), [
                'name' => 'Serviço Admin',
                'price' => '35.00',
                'duration_minutes' => 30,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('services', [
            'company_id' => $this->companyA->getKey(),
            'name' => 'Serviço Admin',
            'duration_minutes' => 30,
        ]);
    }

    public function test_owner_can_view_create_show_and_edit_pages(): void
    {
        $service = $this->createService($this->companyA, [
            'name' => 'Corte Premium',
            'description' => 'Corte com finalização.',
            'price' => '75.00',
            'duration_minutes' => 60,
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('services.create'))
            ->assertOk()
            ->assertSee('Novo serviço');

        $this->actingAs($this->ownerA)
            ->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Corte Premium')
            ->assertSee('R$ 75,00')
            ->assertSee('60 minutos');

        $this->actingAs($this->ownerA)
            ->get(route('services.edit', $service))
            ->assertOk()
            ->assertSee('Editar dados');
    }

    public function test_service_name_and_description_are_escaped(): void
    {
        $service = $this->createService($this->companyA, [
            'name' => '<script>alert("xss")</script>',
            'description' => '<img src=x onerror=alert(1)>',
        ]);

        $response = $this->actingAs($this->ownerA)
            ->get(route('services.show', $service))
            ->assertOk();

        $response->assertSee('<script>alert("xss")</script>');
        $response->assertDontSee('<script>alert("xss")</script>', false);
        $response->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_queries_without_tenant_context_return_no_services(): void
    {
        $this->createService($this->companyA, ['name' => 'Corte']);

        app(TenantContext::class)->clear();

        $this->assertSame(0, Service::query()->count());
    }
}
