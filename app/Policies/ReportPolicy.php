<?php

namespace App\Policies;

use App\Enums\CompanyRole;
use App\Models\Barber;
use App\Models\Company;
use App\Models\User;
use App\Support\TenantContext;

class ReportPolicy
{
    public function viewAny(User $user): bool
    {
        $company = $this->company();

        if ($company === null || ! $company->is_active) {
            return false;
        }

        if ($user->hasRoleIn($company, CompanyRole::Owner, CompanyRole::Admin)) {
            return true;
        }

        return $this->activeLinkedBarber($user, $company) !== null;
    }

    private function company(): ?Company
    {
        return app(TenantContext::class)->company();
    }

    private function activeLinkedBarber(User $user, Company $company): ?Barber
    {
        if (! $user->hasRoleIn($company, CompanyRole::Barber)) {
            return null;
        }

        $barber = $user->barberIn($company);

        return $barber !== null && $barber->is_active ? $barber : null;
    }
}
