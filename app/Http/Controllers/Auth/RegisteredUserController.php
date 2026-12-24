<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request, RegisterUser $registerUser): RedirectResponse
    {
        /** @var array{name: string, email: string, password: string, company_name: string} $data */
        $data = $request->validated();

        [$user, $company] = $registerUser->handle($data);

        Auth::login($user);

        $request->session()->regenerate();
        $request->session()->put('active_company_id', $company->getKey());

        return redirect()->route('dashboard');
    }
}
