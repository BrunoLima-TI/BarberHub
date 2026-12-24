<?php

namespace Tests\Feature\Tenant;

use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class TenantOwnedRecord extends Model
{
    use BelongsToCompany;

    protected $table = 'tenant_owned_records';

    protected $fillable = ['name', 'company_id'];
}

class BelongsToCompanyScopeTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenant_owned_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        $this->companyA = Company::factory()->create(['name' => 'Empresa A']);
        $this->companyB = Company::factory()->create(['name' => 'Empresa B']);
        $this->context = app(TenantContext::class);
    }

    protected function tearDown(): void
    {
        $this->context->clear();

        parent::tearDown();
    }

    public function test_creating_assigns_company_id_from_active_context(): void
    {
        $record = $this->context->run(
            $this->companyA,
            fn () => TenantOwnedRecord::query()->create(['name' => 'Corte']),
        );

        $this->assertSame($this->companyA->getKey(), $record->company_id);
    }

    public function test_creating_without_context_is_blocked(): void
    {
        $this->expectException(LogicException::class);

        TenantOwnedRecord::query()->create(['name' => 'Corte']);
    }

    public function test_creating_with_explicit_company_id_without_context_is_blocked(): void
    {
        $this->expectException(LogicException::class);

        TenantOwnedRecord::query()->create([
            'name' => 'Corte',
            'company_id' => $this->companyA->getKey(),
        ]);
    }

    public function test_explicit_company_id_from_another_tenant_is_rejected(): void
    {
        $this->expectException(LogicException::class);

        $this->context->run(
            $this->companyA,
            fn () => TenantOwnedRecord::query()->create([
                'name' => 'Corte',
                'company_id' => $this->companyB->getKey(),
            ]),
        );
    }

    public function test_explicit_company_id_from_active_tenant_is_accepted(): void
    {
        $record = $this->context->run(
            $this->companyA,
            fn () => TenantOwnedRecord::query()->create([
                'name' => 'Corte',
                'company_id' => $this->companyA->getKey(),
            ]),
        );

        $this->assertSame($this->companyA->getKey(), $record->company_id);
    }

    public function test_queries_are_scoped_to_active_company(): void
    {
        $this->context->run($this->companyA, function (): void {
            TenantOwnedRecord::query()->create(['name' => 'Corte A']);
        });
        $this->context->run($this->companyB, function (): void {
            TenantOwnedRecord::query()->create(['name' => 'Corte B']);
        });

        $recordsA = $this->context->run($this->companyA, fn () => TenantOwnedRecord::query()->get());
        $recordsB = $this->context->run($this->companyB, fn () => TenantOwnedRecord::query()->get());

        $this->assertCount(1, $recordsA);
        $this->assertSame('Corte A', $recordsA->first()->name);
        $this->assertCount(1, $recordsB);
        $this->assertSame('Corte B', $recordsB->first()->name);
    }

    public function test_queries_without_context_return_nothing(): void
    {
        $this->context->run($this->companyA, function (): void {
            TenantOwnedRecord::query()->create(['name' => 'Corte A']);
        });

        $this->context->clear();

        $this->assertCount(0, TenantOwnedRecord::query()->get());
    }

    public function test_for_company_scope_requires_explicit_company(): void
    {
        $this->context->run($this->companyA, function (): void {
            TenantOwnedRecord::query()->create(['name' => 'Corte A']);
        });
        $this->context->run($this->companyB, function (): void {
            TenantOwnedRecord::query()->create(['name' => 'Corte B']);
        });

        $this->assertCount(1, TenantOwnedRecord::query()->forCompany($this->companyB)->get());
        $this->assertSame(
            'Corte B',
            TenantOwnedRecord::query()->forCompany($this->companyB)->first()->name,
        );
    }

    public function test_updating_company_id_to_another_tenant_is_rejected(): void
    {
        $record = $this->context->run(
            $this->companyA,
            fn () => TenantOwnedRecord::query()->create(['name' => 'Corte']),
        );

        try {
            $this->context->run($this->companyA, function () use ($record): void {
                $record->update(['company_id' => $this->companyB->getKey()]);
            });

            $this->fail('A alteração de company_id deveria ter sido rejeitada.');
        } catch (LogicException) {
            // Esperado.
        }

        $fresh = $this->context->run(
            $this->companyA,
            fn () => TenantOwnedRecord::query()->findOrFail($record->getKey()),
        );

        $this->assertSame($this->companyA->getKey(), $fresh->company_id);
        $this->assertDatabaseHas('tenant_owned_records', [
            'id' => $record->getKey(),
            'company_id' => $this->companyA->getKey(),
        ]);
    }

    public function test_normal_update_keeps_company_id(): void
    {
        $record = $this->context->run(
            $this->companyA,
            fn () => TenantOwnedRecord::query()->create(['name' => 'Corte']),
        );

        $this->context->run($this->companyA, function () use ($record): void {
            $record->update(['name' => 'Corte atualizado']);
        });

        $fresh = $this->context->run(
            $this->companyA,
            fn () => TenantOwnedRecord::query()->findOrFail($record->getKey()),
        );

        $this->assertSame('Corte atualizado', $fresh->name);
        $this->assertSame($this->companyA->getKey(), $fresh->company_id);
    }

    public function test_updating_without_context_is_blocked(): void
    {
        $record = $this->context->run(
            $this->companyA,
            fn () => TenantOwnedRecord::query()->create(['name' => 'Corte']),
        );

        $this->context->clear();

        $this->expectException(LogicException::class);

        $record->update(['name' => 'Corte atualizado']);
    }
}
