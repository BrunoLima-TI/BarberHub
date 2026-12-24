<?php

namespace App\Http\Controllers;

use App\Enums\BarberInvitationStatus;
use App\Http\Requests\StoreBarberInvitationRequest;
use App\Models\Barber;
use App\Models\BarberInvitation;
use App\Services\BarberInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BarberInvitationController extends Controller
{
    public function store(
        StoreBarberInvitationRequest $request,
        Barber $barber,
        BarberInvitationService $invitations,
    ): RedirectResponse {
        $result = $invitations->createOrResend(
            $barber,
            (string) $request->validated('email'),
            $request->user(),
        );

        return redirect()
            ->route('barbers.show', $barber)
            ->with('status', 'Convite gerado com sucesso.')
            ->with('invitation_url', route('invitations.show', ['token' => $result['token']]));
    }

    public function resend(
        Request $request,
        Barber $barber,
        BarberInvitation $invitation,
        BarberInvitationService $invitations,
    ): RedirectResponse {
        Gate::authorize('update', $barber);
        abort_unless((int) $invitation->barber_id === $barber->getKey(), 404);
        abort_unless($invitation->status === BarberInvitationStatus::Pending, 404);

        $latestId = BarberInvitation::query()
            ->where('barber_id', $barber->getKey())
            ->orderByDesc('id')
            ->value('id');
        abort_unless((int) $latestId === $invitation->getKey(), 404);

        $result = $invitations->createOrResend(
            $barber,
            $invitation->email,
            $request->user(),
        );

        return redirect()
            ->route('barbers.show', $barber)
            ->with('status', 'Convite reenviado com sucesso.')
            ->with('invitation_url', route('invitations.show', ['token' => $result['token']]));
    }

    public function revoke(
        Request $request,
        Barber $barber,
        BarberInvitation $invitation,
        BarberInvitationService $invitations,
    ): RedirectResponse {
        Gate::authorize('update', $barber);
        abort_unless((int) $invitation->barber_id === $barber->getKey(), 404);

        $invitations->revoke($invitation);

        return redirect()
            ->route('barbers.show', $barber)
            ->with('status', 'Convite revogado com sucesso.');
    }
}
