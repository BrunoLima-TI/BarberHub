<?php

namespace Database\Factories;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyUser>
 */
class CompanyUserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'user_id' => User::factory(),
            'role' => CompanyRole::Barber,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function newModel(array $attributes = []): CompanyUser
    {
        $model = new CompanyUser;
        $model->forceFill($attributes);

        return $model;
    }

    public function owner(): static
    {
        return $this->state(fn (): array => ['role' => CompanyRole::Owner]);
    }

    public function admin(): static
    {
        return $this->state(fn (): array => ['role' => CompanyRole::Admin]);
    }

    public function barber(): static
    {
        return $this->state(fn (): array => ['role' => CompanyRole::Barber]);
    }
}
