<?php

namespace App\Policies;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $company->is_active && $user->belongsToCompany($company);
    }

    public function update(User $user, Company $company): bool
    {
        return $company->is_active && $user->hasRoleIn($company, CompanyRole::Owner);
    }

    public function manageMembers(User $user, Company $company): bool
    {
        return $company->is_active && $user->hasRoleIn($company, CompanyRole::Owner);
    }
}
