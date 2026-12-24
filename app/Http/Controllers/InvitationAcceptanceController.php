<?php

namespace App\Http\Controllers;

use App\Enums\BarberInvitationStatus;
use App\Models\Barber;
use App\Models\BarberInvitation;
use App\Models\Company;
use App\Models\User;
use App\Services\BarberInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvitationAcceptanceController extends Controller
{
    public function show(string $token): View
    {
        $invitation = $this->findInvitation($token);
        abort_if($invitation === null, 404);

        $company = Company::query()->findOrFail($invitation->company_id);
        $barber = Barber::query()->withoutGlobalScope('company')->findOrFail($invitation->barber_id);

        $state = 'invalid';
        $accountExists = false;

        if (! $company->is_active) {
            $state = 'inactive_company';
        } elseif ($invitation->status === BarberInvitationStatus::Accepted) {
            $state = 'accepted';
        } elseif ($invitation->status === BarberInvitationStatus::Revoked) {
            $state = 'revoked';
        } elseif ($invitation->isExpired()) {
            $state = 'expired';
        } else {
            $user = Auth::user();

            if ($user instanceof User) {
                $state = Str::lower($user->email) === $invitation->email ? 'can_accept' : 'auth_mismatch';
            } else {
                $accountExists = User::query()->where('email', $invitation->email)->exists();
                $state = $accountExists ? 'needs_login' : 'needs_registration';
            }
        }

        return view('invitations.show', [
            'token' => $token,
            'invitation' => $invitation,
            'company' => $company,
            'barber' => $barber,
            'state' => $state,
            'accountExists' => $accountExists,
        ]);
    }

    public function login(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->findInvitation($token);
        abort_if($invitation === null, 404);

        if ($invitation->status !== BarberInvitationStatus::Pending || $invitation->isExpired()) {
            return redirect()->route('invitations.show', ['token' => $token]);
        }

        $request->validate([
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'Informe sua senha.',
        ]);

        if (! Auth::attempt([
            'email' => $invitation->email,
            'password' => (string) $request->input('password'),
        ])) {
            throw ValidationException::withMessages([
                'password' => 'Credenciais inválidas.',
            ]);
        }

        $request->session()->regenerate();

        return redirect()->route('invitations.show', ['token' => $token]);
    }

    public function accept(
        Request $request,
        string $token,
        BarberInvitationService $invitations,
    ): RedirectResponse {
        $invitation = $this->findInvitation($token);
        abort_if($invitation === null, 404);

        $authenticatedUser = $request->user();

        if ($authenticatedUser === null) {
            $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ], [
                'name.required' => 'Informe seu nome.',
                'password.required' => 'Informe uma senha.',
                'password.min' => 'A senha deve ter pelo menos 8 caracteres.',
                'password.confirmed' => 'A confirmação da senha não confere.',
            ]);

            $invitations->accept($token, null, [
                'name' => (string) $request->input('name'),
                'password' => (string) $request->input('password'),
            ]);

            $user = User::query()->where('email', $invitation->email)->firstOrFail();
            Auth::login($user);
            $request->session()->regenerate();
        } else {
            $invitations->accept($token, $authenticatedUser);
            $request->session()->regenerate();
        }

        $request->session()->put('active_company_id', $invitation->company_id);

        return redirect()
            ->route('dashboard')
            ->with('status', 'Convite aceito com sucesso!');
    }

    private function findInvitation(string $token): ?BarberInvitation
    {
        $hash = hash('sha256', trim($token));

        return BarberInvitation::query()
            ->withoutGlobalScope('company')
            ->where('token_hash', $hash)
            ->first();
    }
}
