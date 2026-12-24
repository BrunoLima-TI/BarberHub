<?php

namespace App\Policies;

use App\Enums\CompanyRole;
use App\Models\Barber;
use App\Models\Company;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Support\TenantContext;

class ServiceOrderPolicy
{
    public function viewAny(User $user): bool
    {
        $company = $this->company();

        return $this->manages($user, $company) || $this->linkedBarber($user, $company) !== null;
    }

    public function view(User $user, ServiceOrder $serviceOrder): bool
    {
        $company = $this->company();

        if (! $this->activeCompany($company) || (int) $serviceOrder->company_id !== $company->getKey()) {
            return false;
        }

        if ($this->manages($user, $company)) {
            return true;
        }

        $barber = $this->linkedBarber($user, $company);

        return $barber !== null && (int) $serviceOrder->barber_id === $barber->getKey();
    }

    public function create(User $user): bool
    {
        $company = $this->company();

        return $this->manages($user, $company) || $this->linkedBarber($user, $company) !== null;
    }

    public function cancel(User $user, ServiceOrder $serviceOrder): bool
    {
        $company = $this->company();

        return $this->activeCompany($company)
            && (int) $serviceOrder->company_id === $company->getKey()
            && $this->manages($user, $company);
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

    private function linkedBarber(User $user, ?Company $company): ?Barber
    {
        if (! $this->activeCompany($company) || ! $user->hasRoleIn($company, CompanyRole::Barber)) {
            return null;
        }

        $barber = $user->barberIn($company);

        return $barber !== null && $barber->is_active ? $barber : null;
    }
}
