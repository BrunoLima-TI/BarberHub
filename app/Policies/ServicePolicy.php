<?php

namespace App\Policies;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\Service;
use App\Models\User;
use App\Support\TenantContext;

class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canView($user, app(TenantContext::class)->company());
    }

    public function view(User $user, Service $service): bool
    {
        return $this->canView($user, $service->company);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user, app(TenantContext::class)->company());
    }

    public function update(User $user, Service $service): bool
    {
        return $this->canManage($user, $service->company);
    }

    private function canView(User $user, ?Company $company): bool
    {
        return $company !== null
            && $company->is_active
            && $user->belongsToCompany($company);
    }

    private function canManage(User $user, ?Company $company): bool
    {
        return $company !== null
            && $company->is_active
            && $user->hasRoleIn($company, CompanyRole::Owner, CompanyRole::Admin);
    }
}
