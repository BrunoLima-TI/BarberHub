<?php

namespace App\Policies;

use App\Enums\CompanyRole;
use App\Models\Barber;
use App\Models\Company;
use App\Models\User;
use App\Support\TenantContext;

class BarberPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->manages($user, app(TenantContext::class)->company());
    }

    public function view(User $user, Barber $barber): bool
    {
        return $this->manages($user, $barber->company);
    }

    public function create(User $user): bool
    {
        return $this->manages($user, app(TenantContext::class)->company());
    }

    public function update(User $user, Barber $barber): bool
    {
        return $this->manages($user, $barber->company);
    }

    private function manages(User $user, ?Company $company): bool
    {
        return $company !== null
            && $company->is_active
            && $user->hasRoleIn($company, CompanyRole::Owner, CompanyRole::Admin);
    }
}
