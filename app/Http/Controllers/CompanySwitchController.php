<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CompanySwitchController extends Controller
{
    public function __invoke(Request $request, Company $company, TenantContext $context): RedirectResponse
    {
        Gate::authorize('view', $company);

        $request->session()->put('active_company_id', $company->getKey());
        $request->session()->regenerate();
        $context->setCompany($company);

        return redirect()->route('dashboard');
    }
}
