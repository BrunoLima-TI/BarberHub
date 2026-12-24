<?php

namespace App\Http\Controllers;

use App\Actions\Companies\CreateCompany;
use App\Http\Requests\StoreCompanyRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function create(): View
    {
        return view('companies.create');
    }

    public function store(StoreCompanyRequest $request, CreateCompany $createCompany): RedirectResponse
    {
        $company = $createCompany->handle(
            $request->user(),
            (string) $request->validated('name'),
        );

        $request->session()->put('active_company_id', $company->getKey());

        return redirect()->route('dashboard');
    }
}
