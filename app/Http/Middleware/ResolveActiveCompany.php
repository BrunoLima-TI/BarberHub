<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\User;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class ResolveActiveCompany
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $user = $request->user();

            if (! $user instanceof User) {
                $this->context->clear();

                return $next($request);
            }

            /** @var Collection<int, Company> $companies */
            $companies = $user->companies()
                ->where('companies.is_active', true)
                ->orderBy('company_users.created_at')
                ->orderBy('companies.id')
                ->get();

            $company = $this->resolveCompany($request, $companies);
            $role = $company !== null ? $user->roleIn($company) : null;

            $this->context->setCompany($company);
            $request->attributes->set('active_role', $role);

            View::share('activeCompany', $company);
            View::share('activeRole', $role);
            View::share('userCompanies', $companies);

            if ($company === null && $this->requiresCompany($request)) {
                return redirect()->route('companies.create');
            }

            return $next($request);
        } finally {
            $this->context->clear();
        }
    }

    /**
     * @param  Collection<int, Company>  $companies
     */
    private function resolveCompany(Request $request, Collection $companies): ?Company
    {
        $sessionCompanyId = $request->session()->get('active_company_id');

        if ($sessionCompanyId !== null) {
            $company = $companies->firstWhere('id', (int) $sessionCompanyId);

            if ($company !== null) {
                return $company;
            }

            $request->session()->forget('active_company_id');
        }

        $company = $companies->first();

        if ($company !== null) {
            $request->session()->put('active_company_id', $company->getKey());
        }

        return $company;
    }

    private function requiresCompany(Request $request): bool
    {
        return ! $request->routeIs(
            'companies.create',
            'companies.store',
            'invitations.*',
            'logout',
            'password.*',
            'verification.*',
        );
    }
}
