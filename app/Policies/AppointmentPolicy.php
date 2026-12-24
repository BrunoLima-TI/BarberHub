<?php

namespace App\Policies;

use App\Enums\CompanyRole;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Company;
use App\Models\User;
use App\Support\TenantContext;

class AppointmentPolicy
{
    public function viewAny(User $user): bool
    {
        $company = app(TenantContext::class)->company();

        if (! $this->activeCompany($company)) {
            return false;
        }

        if ($this->manages($user, $company)) {
            return true;
        }

        return $this->activeLinkedBarber($user, $company) !== null;
    }

    public function view(User $user, Appointment $appointment): bool
    {
        $company = app(TenantContext::class)->company();

        if (! $this->activeCompany($company) || (int) $appointment->company_id !== $company->getKey()) {
            return false;
        }

        if ($this->manages($user, $company)) {
            return true;
        }

        $barber = $this->activeLinkedBarber($user, $company);

        return $barber !== null && (int) $appointment->barber_id === $barber->getKey();
    }

    public function create(User $user): bool
    {
        return $this->manages($user, app(TenantContext::class)->company());
    }

    public function update(User $user, Appointment $appointment): bool
    {
        $company = app(TenantContext::class)->company();

        return $this->activeCompany($company)
            && (int) $appointment->company_id === $company->getKey()
            && $this->manages($user, $company);
    }

    public function conclude(User $user, Appointment $appointment): bool
    {
        $company = app(TenantContext::class)->company();

        if (! $this->activeCompany($company) || (int) $appointment->company_id !== $company->getKey()) {
            return false;
        }

        if ($this->manages($user, $company)) {
            return true;
        }

        $barber = $this->activeLinkedBarber($user, $company);

        return $barber !== null && (int) $appointment->barber_id === $barber->getKey();
    }

    private function activeCompany(?Company $company): bool
    {
        return $company !== null && $company->is_active;
    }

    private function manages(User $user, Company $company): bool
    {
        return $user->hasRoleIn($company, CompanyRole::Owner, CompanyRole::Admin);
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
