<?php

namespace Tests\Feature\Companies;

use App\Actions\Companies\CreateCompany;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateCompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_restricted_attributes_cannot_override_core_fields(): void
    {
        $user = User::factory()->create();

        $company = app(CreateCompany::class)->handle($user, 'Barbearia X', [
            'name' => 'Nome Hackeado',
            'slug' => 'slug-hackeado',
            'is_active' => false,
            'email' => 'contato@barbeariax.test',
            'timezone' => 'America/Manaus',
        ]);

        $this->assertSame('Barbearia X', $company->name);
        $this->assertSame('barbearia-x', $company->slug);
        $this->assertTrue($company->is_active);
        $this->assertSame('contato@barbeariax.test', $company->email);
        $this->assertSame('America/Manaus', $company->timezone);

        $this->assertDatabaseHas('company_users', [
            'company_id' => $company->getKey(),
            'user_id' => $user->getKey(),
            'role' => CompanyRole::Owner->value,
        ]);
    }

    public function test_duplicate_name_generates_unique_slug(): void
    {
        $action = app(CreateCompany::class);

        $first = $action->handle(User::factory()->create(), 'Barbearia X');
        $second = $action->handle(User::factory()->create(), 'Barbearia X');

        $this->assertSame('barbearia-x', $first->slug);
        $this->assertSame('barbearia-x-2', $second->slug);
        $this->assertSame(2, Company::query()->where('name', 'Barbearia X')->count());
    }
}
