<?php

namespace Tests\Feature\Tenant;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TenantBindingRecord extends Model
{
    use BelongsToCompany;

    protected $table = 'tenant_binding_records';

    protected $fillable = ['name', 'company_id'];
}

class RouteModelBindingIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $ownerA;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenant_binding_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        $this->companyA = Company::factory()->create(['name' => 'Empresa A']);
        $this->companyB = Company::factory()->create(['name' => 'Empresa B']);

        $this->ownerA = User::factory()->create();
        $this->companyA->memberships()->create([
            'user_id' => $this->ownerA->getKey(),
            'role' => CompanyRole::Owner,
        ]);

        Route::middleware(['web', 'auth'])->get(
            '/_test/tenant-binding/{record}',
            fn (TenantBindingRecord $record) => response()->json([
                'name' => $record->name,
                'company_id' => $record->company_id,
            ]),
        );
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    private function createRecord(Company $company, string $name): TenantBindingRecord
    {
        return app(TenantContext::class)->run(
            $company,
            fn () => TenantBindingRecord::query()->create(['name' => $name]),
        );
    }

    public function test_tenant_can_access_own_bound_record(): void
    {
        $recordA = $this->createRecord($this->companyA, 'Registro A');

        $this->actingAs($this->ownerA)
            ->get("/_test/tenant-binding/{$recordA->getKey()}")
            ->assertOk()
            ->assertJson([
                'name' => 'Registro A',
                'company_id' => $this->companyA->getKey(),
            ]);
    }

    public function test_tenant_cannot_access_another_tenants_bound_record(): void
    {
        $recordB = $this->createRecord($this->companyB, 'Registro B');

        $response = $this->actingAs($this->ownerA)
            ->get("/_test/tenant-binding/{$recordB->getKey()}");

        $response->assertNotFound();
        $response->assertDontSee('Registro B');
    }

    public function test_user_without_active_company_is_denied_binding_access(): void
    {
        $recordA = $this->createRecord($this->companyA, 'Registro A');
        $userWithoutCompany = User::factory()->create();

        $this->actingAs($userWithoutCompany)
            ->get("/_test/tenant-binding/{$recordA->getKey()}")
            ->assertRedirect(route('companies.create'));
    }
}
