<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\RegisterUser;
use App\Actions\Companies\CreateCompany;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Mockery;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class RegistrationTransactionTest extends TestCase
{
    use RefreshDatabase;

    private function uniqueViolation(string $constraint): UniqueConstraintViolationException
    {
        return (new UniqueConstraintViolationException(
            'pgsql',
            'insert into "companies" ("slug") values ($1)',
            ['slug'],
            new PDOException("duplicate key value violates unique constraint \"{$constraint}\""),
        ))->setIndex($constraint);
    }

    public function test_persistent_slug_collision_returns_company_name_error_and_rolls_back(): void
    {
        $mock = Mockery::mock(CreateCompany::class);
        $mock->shouldReceive('handle')
            ->once()
            ->andThrow($this->uniqueViolation('companies_slug_unique'));
        $this->app->instance(CreateCompany::class, $mock);

        $response = $this->post(route('register.store'), [
            'name' => 'João Silva',
            'company_name' => 'Barbearia do João',
            'email' => 'joao@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertSessionHasErrors('company_name');
        $response->assertSessionDoesntHaveErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'joao@example.com']);
        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('company_users', 0);
    }

    public function test_email_unique_violation_maps_to_email_error(): void
    {
        User::factory()->create(['email' => 'duplicado@example.com']);

        try {
            app(RegisterUser::class)->handle([
                'name' => 'Outro Usuário',
                'email' => 'duplicado@example.com',
                'password' => 'password123',
                'company_name' => 'Barbearia Nova',
            ]);

            $this->fail('A colisão de e-mail deveria gerar erro de validação.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('email', $exception->errors());
            $this->assertArrayNotHasKey('company_name', $exception->errors());
        }

        $this->assertSame(1, User::query()->where('email', 'duplicado@example.com')->count());
        $this->assertDatabaseCount('companies', 0);
    }

    public function test_unexpected_failure_during_registration_rolls_back_user(): void
    {
        $mock = Mockery::mock(CreateCompany::class);
        $mock->shouldReceive('handle')
            ->once()
            ->andThrow(new RuntimeException('Falha inesperada'));
        $this->app->instance(CreateCompany::class, $mock);

        try {
            app(RegisterUser::class)->handle([
                'name' => 'João Silva',
                'email' => 'joao@example.com',
                'password' => 'password123',
                'company_name' => 'Barbearia do João',
            ]);

            $this->fail('A falha inesperada deveria ser propagada.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Falha inesperada', $exception->getMessage());
        }

        $this->assertDatabaseMissing('users', ['email' => 'joao@example.com']);
        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('company_users', 0);
    }
}
