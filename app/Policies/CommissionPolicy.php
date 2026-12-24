<?php

namespace App\Policies;

use App\Enums\CompanyRole;
use App\Models\Barber;
use App\Models\Commission;
use App\Models\Company;
use App\Models\User;
use App\Support\TenantContext;

class CommissionPolicy
{
    public function viewAny(User $user): bool
    {
        $company = $this->company();

        return $this->manages($user, $company) || $this->activeLinkedBarber($user, $company) !== null;
    }

    public function view(User $user, Commission $commission): bool
    {
        $company = $this->company();

        if (! $this->activeCompany($company) || (int) $commission->company_id !== $company->getKey()) {
            return false;
        }

        if ($this->manages($user, $company)) {
            return true;
        }

        $barber = $this->activeLinkedBarber($user, $company);

        return $barber !== null && (int) $commission->barber_id === $barber->getKey();
    }

    public function manageRules(User $user): bool
    {
        return $this->manages($user, $this->company());
    }

    private function company(): ?Company
    {
        return app(TenantContext::class)->company();
    }

    private function activeCompany(?Company $company): bool
    {
        return $company !== null && $company->is_active;
    }

    private function manages(User $user, ?Company $company): bool
    {
        return $this->activeCompany($company)
            && $user->hasRoleIn($company, CompanyRole::Owner, CompanyRole::Admin);
    }

    private function activeLinkedBarber(User $user, ?Company $company): ?Barber
    {
        if (! $this->activeCompany($company) || ! $user->hasRoleIn($company, CompanyRole::Barber)) {
            return null;
        }

        $barber = $user->barberIn($company);

        return $barber !== null && $barber->is_active ? $barber : null;
    }
}
