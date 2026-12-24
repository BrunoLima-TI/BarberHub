<?php

namespace App\Models;

use App\Enums\CompanyRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * @return BelongsToMany<Company, $this>
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_users')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return HasMany<CompanyUser, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    public function membershipIn(Company $company): ?CompanyUser
    {
        return $this->memberships()
            ->where('company_id', $company->getKey())
            ->first();
    }

    public function roleIn(Company $company): ?CompanyRole
    {
        return $this->membershipIn($company)?->role;
    }

    public function belongsToCompany(Company $company): bool
    {
        return $this->memberships()
            ->where('company_id', $company->getKey())
            ->exists();
    }

    public function hasRoleIn(Company $company, CompanyRole ...$roles): bool
    {
        $role = $this->roleIn($company);

        return $role !== null && in_array($role, $roles, true);
    }

    /**
     * @return HasMany<Barber, $this>
     */
    public function barberProfiles(): HasMany
    {
        return $this->hasMany(Barber::class);
    }

    public function barberIn(Company $company): ?Barber
    {
        return $this->barberProfiles()
            ->withoutGlobalScope('company')
            ->where('company_id', $company->getKey())
            ->first();
    }
}
