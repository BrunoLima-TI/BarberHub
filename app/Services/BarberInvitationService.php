<?php

namespace App\Services;

use App\Enums\BarberInvitationStatus;
use App\Enums\CompanyRole;
use App\Models\Barber;
use App\Models\BarberInvitation;
use App\Models\Company;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class BarberInvitationService
{
    public const EXPIRES_IN_DAYS = 7;

    /**
     * Cria um novo convite ou reenvia (revogando convites pendentes anteriores do barbeiro).
     *
     * @return array{invitation: BarberInvitation, token: string}
     */
    public function createOrResend(Barber $barber, string $email, User $inviter): array
    {
        $company = $this->company();

        if ((int) $barber->company_id !== $company->getKey()) {
            throw ValidationException::withMessages([
                'barber_id' => 'Barbeiro não pertence à empresa ativa.',
            ]);
        }

        $email = Str::lower(trim($email));

        return DB::transaction(function () use ($company, $barber, $email, $inviter): array {
            $lockedBarber = Barber::query()
                ->whereKey($barber->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $errors = [];

            if (! $lockedBarber->is_active) {
                $errors['barber_id'] = 'Barbeiro inativo não pode receber convite.';
            }

            if ($lockedBarber->user_id !== null) {
                $errors['barber_id'] = 'Este barbeiro já possui conta vinculada.';
            }

            $existingUser = User::query()->where('email', $email)->first();
            if ($existingUser !== null) {
                $linkedBarber = $existingUser->barberIn($company);
                if ($linkedBarber !== null) {
                    $errors['email'] = 'Este e-mail já está vinculado a outro barbeiro desta empresa.';
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $pending = BarberInvitation::query()
                ->where('barber_id', $lockedBarber->getKey())
                ->where('status', BarberInvitationStatus::Pending)
                ->get();

            foreach ($pending as $oldInvitation) {
                $oldInvitation->forceFill([
                    'status' => BarberInvitationStatus::Revoked,
                    'revoked_at' => now(),
                ])->save();
            }

            $plainToken = bin2hex(random_bytes(32));

            $invitation = new BarberInvitation;
            $invitation->fill([
                'barber_id' => $lockedBarber->getKey(),
                'email' => $email,
            ]);
            $invitation->forceFill([
                'token_hash' => hash('sha256', $plainToken),
                'invited_by' => $inviter->getKey(),
                'status' => BarberInvitationStatus::Pending,
                'expires_at' => now()->addDays(self::EXPIRES_IN_DAYS),
            ]);
            $invitation->save();

            return [
                'invitation' => $invitation->refresh(),
                'token' => $plainToken,
            ];
        });
    }

    public function revoke(BarberInvitation $invitation): BarberInvitation
    {
        $this->company();

        return DB::transaction(function () use ($invitation): BarberInvitation {
            $locked = BarberInvitation::query()
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === BarberInvitationStatus::Accepted) {
                throw ValidationException::withMessages([
                    'status' => 'Convite já aceito não pode ser revogado.',
                ]);
            }

            if ($locked->status === BarberInvitationStatus::Revoked) {
                return $locked;
            }

            $locked->forceFill([
                'status' => BarberInvitationStatus::Revoked,
                'revoked_at' => now(),
            ])->save();

            return $locked->refresh();
        });
    }

    /**
     * Aceita um convite pendente e válido, criando/viculando o usuário ao barbeiro em transação.
     *
     * @param  array{name?: string, password?: string}|null  $data
     */
    public function accept(string $plainToken, ?User $authenticatedUser = null, ?array $data = null): BarberInvitation
    {
        $tokenHash = hash('sha256', trim($plainToken));

        $invitation = BarberInvitation::query()
            ->withoutGlobalScope('company')
            ->where('token_hash', $tokenHash)
            ->first();

        if ($invitation === null) {
            throw ValidationException::withMessages([
                'token' => 'Convite inválido ou não encontrado.',
            ]);
        }

        $company = Company::query()->findOrFail($invitation->company_id);

        try {
            return DB::transaction(function () use ($invitation, $company, $authenticatedUser, $data): BarberInvitation {
                return app(TenantContext::class)->run($company, function () use ($invitation, $company, $authenticatedUser, $data): BarberInvitation {
                    // Ordem de locks consistente: Barber -> BarberInvitation (mesma ordem do reenvio).
                    $barber = Barber::query()
                        ->whereKey($invitation->barber_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $locked = BarberInvitation::query()
                        ->whereKey($invitation->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (! $company->is_active) {
                        throw ValidationException::withMessages([
                            'token' => 'A empresa deste convite está inativa.',
                        ]);
                    }

                    if ($locked->status === BarberInvitationStatus::Accepted) {
                        throw ValidationException::withMessages([
                            'token' => 'Este convite já foi utilizado.',
                        ]);
                    }

                    if ($locked->status === BarberInvitationStatus::Revoked) {
                        throw ValidationException::withMessages([
                            'token' => 'Este convite foi revogado.',
                        ]);
                    }

                    if ($locked->expires_at->isPast()) {
                        throw ValidationException::withMessages([
                            'token' => 'Este convite está expirado.',
                        ]);
                    }

                    if ($barber->user_id !== null) {
                        throw ValidationException::withMessages([
                            'token' => 'Este barbeiro já está vinculado a uma conta.',
                        ]);
                    }

                    if ($authenticatedUser !== null) {
                        if (Str::lower($authenticatedUser->email) !== $locked->email) {
                            throw ValidationException::withMessages([
                                'email' => 'Este convite pertence a outro e-mail.',
                            ]);
                        }

                        $user = $authenticatedUser;
                    } else {
                        $name = trim((string) ($data['name'] ?? ''));
                        $password = (string) ($data['password'] ?? '');

                        if ($name === '') {
                            throw ValidationException::withMessages([
                                'name' => 'Informe seu nome.',
                            ]);
                        }

                        if (mb_strlen($password) < 8) {
                            throw ValidationException::withMessages([
                                'password' => 'A senha deve ter pelo menos 8 caracteres.',
                            ]);
                        }

                        if (User::query()->where('email', $locked->email)->exists()) {
                            throw ValidationException::withMessages([
                                'email' => 'Já existe uma conta com este e-mail. Entre para aceitar o convite.',
                            ]);
                        }

                        $user = User::create([
                            'name' => $name,
                            'email' => $locked->email,
                            'password' => $password,
                        ]);
                    }

                    $existingBarber = $user->barberIn($company);

                    if ($existingBarber !== null && $existingBarber->getKey() !== $barber->getKey()) {
                        throw ValidationException::withMessages([
                            'email' => 'Este usuário já está vinculado a outro barbeiro desta empresa.',
                        ]);
                    }

                    $membership = $company->memberships()
                        ->where('user_id', $user->getKey())
                        ->first();

                    if ($membership === null) {
                        $company->memberships()->create([
                            'user_id' => $user->getKey(),
                            'role' => CompanyRole::Barber,
                        ]);
                    }

                    $barber->forceFill(['user_id' => $user->getKey()])->save();

                    $locked->forceFill([
                        'status' => BarberInvitationStatus::Accepted,
                        'accepted_at' => now(),
                    ])->save();

                    return $locked->refresh();
                });
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'token' => 'Não foi possível concluir o aceite do convite. Tente novamente.',
            ]);
        }
    }

    private function company(): Company
    {
        $company = app(TenantContext::class)->company();

        if ($company === null) {
            throw new LogicException('Contexto de empresa ativo é obrigatório para operações de convite.');
        }

        return $company;
    }
}
