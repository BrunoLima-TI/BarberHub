<?php

namespace App\Actions\Companies;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CreateCompany
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(User $owner, string $name, array $attributes = []): Company
    {
        $attributes = Arr::only($attributes, ['document', 'email', 'phone', 'timezone']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                return DB::transaction(function () use ($owner, $name, $attributes, $attempt): Company {
                    $company = Company::create([
                        'name' => $name,
                        'slug' => $this->uniqueSlug($name, $attempt),
                        ...$attributes,
                    ]);

                    $company->memberships()->create([
                        'user_id' => $owner->getKey(),
                        'role' => CompanyRole::Owner,
                    ]);

                    return $company;
                });
            } catch (UniqueConstraintViolationException $exception) {
                if ($exception->index !== 'companies_slug_unique'
                    || $attempt === 5) {
                    throw $exception;
                }
            }
        }

        throw new RuntimeException('Não foi possível criar a empresa.');
    }

    private function uniqueSlug(string $name, int $attempt = 1): string
    {
        $base = Str::slug($name) ?: 'empresa';

        if ($attempt > 1) {
            $base .= '-'.Str::lower(Str::random(4));
        }

        $slug = $base;
        $counter = 2;

        while (Company::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
