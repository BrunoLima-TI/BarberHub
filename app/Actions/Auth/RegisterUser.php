<?php

namespace App\Actions\Auth;

use App\Actions\Companies\CreateCompany;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegisterUser
{
    public function __construct(private readonly CreateCompany $createCompany) {}

    /**
     * @param  array{name: string, email: string, password: string, company_name: string}  $data
     * @return array{0: User, 1: Company}
     */
    public function handle(array $data): array
    {
        try {
            return DB::transaction(function () use ($data): array {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => Str::lower($data['email']),
                    'password' => $data['password'],
                ]);

                $company = $this->createCompany->handle($user, $data['company_name']);

                return [$user, $company];
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($exception->index === 'users_email_unique') {
                throw ValidationException::withMessages([
                    'email' => 'Este e-mail já está cadastrado.',
                ]);
            }

            if ($exception->index === 'companies_slug_unique') {
                throw ValidationException::withMessages([
                    'company_name' => 'Não foi possível criar a empresa com este nome. Tente novamente.',
                ]);
            }

            throw $exception;
        }
    }
}
