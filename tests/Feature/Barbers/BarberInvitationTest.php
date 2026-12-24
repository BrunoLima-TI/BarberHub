<?php

namespace Tests\Feature\Barbers;

use App\Enums\BarberInvitationStatus;
use App\Enums\CompanyRole;
use App\Models\Barber;
use App\Models\BarberInvitation;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use App\Services\AppointmentService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BarberInvitationTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $ownerA;

    private User $ownerB;

    private User $adminA;

    private User $barberUserA;

    private Barber $barberA;

    private Barber $barberB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->companyA = Company::factory()->create(['name' => 'Empresa A']);
        $this->companyB = Company::factory()->create(['name' => 'Empresa B']);

        $this->ownerA = $this->member($this->companyA, CompanyRole::Owner);
        $this->ownerB = $this->member($this->companyB, CompanyRole::Owner);
        $this->adminA = $this->member($this->companyA, CompanyRole::Admin);
        $this->barberUserA = $this->member($this->companyA, CompanyRole::Barber);

        $this->barberA = $this->createBarber($this->companyA, ['name' => 'Barbeiro A']);
        $this->barberB = $this->createBarber($this->companyA, ['name' => 'Barbeiro B']);
    }

    private function member(Company $company, CompanyRole $role): User
    {
        $user = User::factory()->create();
        $company->memberships()->create([
            'user_id' => $user->getKey(),
            'role' => $role,
        ]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createBarber(Company $company, array $attributes = []): Barber
    {
        return app(TenantContext::class)->run($company, fn () => Barber::factory()->create([
            'company_id' => $company->getKey(),
            ...$attributes,
        ]));
    }

    private function linkBarber(Barber $barber, User $user): void
    {
        app(TenantContext::class)->run($barber->company, function () use ($barber, $user): void {
            $barber->forceFill(['user_id' => $user->getKey()])->save();
        });
    }

    /**
     * @return array{0: BarberInvitation, 1: string}
     */
    private function inviteBarber(Barber $barber, string $email, ?User $inviter = null): array
    {
        $inviter ??= $this->ownerA;

        $response = $this->actingAs($inviter)->post(route('barbers.invitations.store', $barber), [
            'email' => $email,
        ]);

        $response->assertRedirect(route('barbers.show', $barber));
        $response->assertSessionHas('status', 'Convite gerado com sucesso.');

        $url = (string) session('invitation_url');
        $token = basename(parse_url($url, PHP_URL_PATH));
        $invitation = BarberInvitation::query()
            ->withoutGlobalScope('company')
            ->where('barber_id', $barber->getKey())
            ->orderByDesc('id')
            ->firstOrFail();

        return [$invitation, $token];
    }

    private function futureDate(int $hour = 10): string
    {
        return now()->addDays(2)->setTime($hour, 0)->format('Y-m-d\TH:i');
    }

    public function test_owner_can_create_invitation_with_hashed_token_and_expiration(): void
    {
        [$invitation, $token] = $this->inviteBarber($this->barberA, '  NOVO@Example.com ');

        $this->assertSame('novo@example.com', $invitation->email);
        $this->assertSame($this->companyA->getKey(), $invitation->company_id);
        $this->assertSame($this->barberA->getKey(), $invitation->barber_id);
        $this->assertSame($this->ownerA->getKey(), $invitation->invited_by);
        $this->assertSame(BarberInvitationStatus::Pending, $invitation->status);
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertNotSame($token, $invitation->token_hash);
        $this->assertTrue($invitation->expires_at->isFuture());
        $this->assertTrue($invitation->expires_at->lessThanOrEqualTo(now()->addDays(7)));
    }

    public function test_admin_can_invite_and_barber_cannot(): void
    {
        [$invitation] = $this->inviteBarber($this->barberA, 'novo@example.com', $this->adminA);
        $this->assertSame($this->adminA->getKey(), $invitation->invited_by);

        $this->actingAs($this->barberUserA)
            ->post(route('barbers.invitations.store', $this->barberB), ['email' => 'x@example.com'])
            ->assertForbidden();

        $this->actingAs($this->barberUserA)
            ->post(route('barbers.invitations.resend', [$this->barberA, $invitation]))
            ->assertForbidden();
        $this->actingAs($this->barberUserA)
            ->post(route('barbers.invitations.revoke', [$this->barberA, $invitation]))
            ->assertForbidden();
    }

    public function test_invitation_cannot_cross_companies(): void
    {
        $this->actingAs($this->ownerB)
            ->post(route('barbers.invitations.store', $this->barberA), ['email' => 'x@example.com'])
            ->assertNotFound();

        [$invitation] = $this->inviteBarber($this->barberA, 'novo@example.com');

        $this->actingAs($this->ownerB)
            ->post(route('barbers.invitations.resend', [$this->barberA, $invitation]))
            ->assertNotFound();
        $this->actingAs($this->ownerB)
            ->post(route('barbers.invitations.revoke', [$this->barberA, $invitation]))
            ->assertNotFound();

        $this->assertSame(BarberInvitationStatus::Pending, $invitation->refresh()->status);
        $this->assertSame(1, BarberInvitation::query()->withoutGlobalScope('company')->count());
    }

    public function test_barber_already_linked_or_inactive_cannot_be_invited(): void
    {
        $this->linkBarber($this->barberA, $this->barberUserA);

        $this->actingAs($this->ownerA)
            ->from(route('barbers.show', $this->barberA))
            ->post(route('barbers.invitations.store', $this->barberA), ['email' => 'novo@example.com'])
            ->assertSessionHasErrors('barber_id');

        app(TenantContext::class)->run($this->companyA, function (): void {
            $this->barberB->forceFill(['is_active' => false])->save();
        });

        $this->actingAs($this->ownerA)
            ->from(route('barbers.show', $this->barberB))
            ->post(route('barbers.invitations.store', $this->barberB), ['email' => 'outro@example.com'])
            ->assertSessionHasErrors('barber_id');

        $this->assertSame(0, BarberInvitation::query()->withoutGlobalScope('company')->count());
    }

    public function test_email_linked_to_another_barber_in_same_company_is_rejected(): void
    {
        $linkedUser = User::factory()->create(['email' => 'ocupado@example.com']);
        $this->companyA->memberships()->create(['user_id' => $linkedUser->getKey(), 'role' => CompanyRole::Barber]);
        $this->linkBarber($this->barberB, $linkedUser);

        $this->actingAs($this->ownerA)
            ->from(route('barbers.show', $this->barberA))
            ->post(route('barbers.invitations.store', $this->barberA), ['email' => 'ocupado@example.com'])
            ->assertSessionHasErrors('email');

        $this->assertSame(0, BarberInvitation::query()->withoutGlobalScope('company')->count());
    }

    public function test_new_user_accepts_invitation_creates_account_and_linked_barber(): void
    {
        [$invitation, $token] = $this->inviteBarber($this->barberA, 'novo@example.com');
        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->get(route('invitations.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Empresa A')
            ->assertSee('Barbeiro A')
            ->assertSee('novo@example.com')
            ->assertSee('Criar conta e aceitar convite');

        $response = $this->post(route('invitations.accept', ['token' => $token]), [
            'name' => 'Novo Barbeiro',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas('status', 'Convite aceito com sucesso!');

        $user = User::query()->where('email', 'novo@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('password123', $user->password));
        $this->assertSame('Novo Barbeiro', $user->name);
        $this->assertTrue($user->hasRoleIn($this->companyA, CompanyRole::Barber));
        $this->assertSame($this->barberA->getKey(), $user->barberIn($this->companyA)?->getKey());
        $this->assertSame($user->getKey(), $this->barberA->refresh()->user_id);
        $this->assertSame($this->companyA->getKey(), session('active_company_id'));
        $this->assertSame(BarberInvitationStatus::Accepted, $invitation->refresh()->status);
        $this->assertNotNull($invitation->accepted_at);

        $this->get(route('dashboard'))->assertOk()->assertSee('Empresa A');
        $this->get(route('cash.index'))->assertOk();
        $this->get(route('barbers.index'))->assertForbidden();
    }

    public function test_existing_user_authenticates_and_accepts_invitation_without_changing_other_company_membership(): void
    {
        $existing = User::factory()->create([
            'name' => 'Barbeiro Existente',
            'email' => 'existente@example.com',
            'password' => Hash::make('secret123'),
        ]);
        $this->companyB->memberships()->create(['user_id' => $existing->getKey(), 'role' => CompanyRole::Barber]);

        [$invitation, $token] = $this->inviteBarber($this->barberA, 'existente@example.com');
        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->get(route('invitations.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Entrar e continuar');

        $this->post(route('invitations.login', ['token' => $token]), ['password' => 'senha-errada'])
            ->assertSessionHasErrors('password');
        $this->assertGuest();

        $this->post(route('invitations.login', ['token' => $token]), ['password' => 'secret123'])
            ->assertRedirect(route('invitations.show', ['token' => $token]));
        $this->assertAuthenticatedAs($existing);

        $this->get(route('invitations.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Aceitar convite');

        $this->post(route('invitations.accept', ['token' => $token]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'Convite aceito com sucesso!');

        $this->assertSame($this->barberA->getKey(), $existing->barberIn($this->companyA)?->getKey());
        $this->assertTrue($existing->hasRoleIn($this->companyA, CompanyRole::Barber));
        $this->assertTrue($existing->hasRoleIn($this->companyB, CompanyRole::Barber));
        $this->assertSame($this->companyA->getKey(), session('active_company_id'));
        $this->assertSame(BarberInvitationStatus::Accepted, $invitation->refresh()->status);
        $this->assertSame(1, User::query()->where('email', 'existente@example.com')->count());
    }

    public function test_email_mismatch_cannot_accept_invitation(): void
    {
        $otherUser = User::factory()->create(['email' => 'outro@example.com', 'password' => Hash::make('password123')]);
        [$invitation, $token] = $this->inviteBarber($this->barberA, 'convidado@example.com');
        $this->post(route('logout'));

        $this->actingAs($otherUser)
            ->get(route('invitations.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Este convite pertence a outro e-mail');

        $this->actingAs($otherUser)
            ->post(route('invitations.accept', ['token' => $token]))
            ->assertSessionHasErrors('email');

        $this->assertNull($this->barberA->refresh()->user_id);
        $this->assertSame(BarberInvitationStatus::Pending, $invitation->refresh()->status);
        $this->assertNull($otherUser->barberIn($this->companyA));
    }

    public function test_expired_revoked_used_and_invalid_tokens_cannot_be_accepted(): void
    {
        // Expired
        [$expired, $expiredToken] = $this->inviteBarber($this->barberA, 'expirado@example.com');
        app(TenantContext::class)->run($this->companyA, function () use ($expired): void {
            $expired->forceFill(['expires_at' => now()->subMinute()])->save();
        });
        $this->post(route('logout'));
        $this->get(route('invitations.show', ['token' => $expiredToken]))
            ->assertOk()
            ->assertSee('Este convite está expirado');
        $this->post(route('invitations.accept', ['token' => $expiredToken]), [
            'name' => 'Expirado',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('token');
        $this->assertDatabaseMissing('users', ['email' => 'expirado@example.com']);

        // Revoked
        [$revoked, $revokedToken] = $this->inviteBarber($this->barberB, 'revogado@example.com');
        $this->actingAs($this->ownerA)
            ->post(route('barbers.invitations.revoke', [$this->barberB, $revoked]))
            ->assertRedirect(route('barbers.show', $this->barberB));
        $this->assertSame(BarberInvitationStatus::Revoked, $revoked->refresh()->status);
        $this->post(route('logout'));
        $this->get(route('invitations.show', ['token' => $revokedToken]))
            ->assertOk()
            ->assertSee('Este convite foi revogado');
        $this->post(route('invitations.accept', ['token' => $revokedToken]), [
            'name' => 'Revogado',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('token');
        $this->assertDatabaseMissing('users', ['email' => 'revogado@example.com']);

        // Already used
        [$used, $usedToken] = $this->inviteBarber($this->barberA, 'usado@example.com');
        $this->post(route('logout'));
        $this->post(route('invitations.accept', ['token' => $usedToken]), [
            'name' => 'Usado',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard'));
        $this->assertSame(BarberInvitationStatus::Accepted, $used->refresh()->status);

        $this->post(route('logout'));
        $this->get(route('invitations.show', ['token' => $usedToken]))
            ->assertOk()
            ->assertSee('Este convite já foi utilizado');
        $this->post(route('invitations.accept', ['token' => $usedToken]), [
            'name' => 'Outro',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('token');
        $this->assertSame(1, User::query()->where('email', 'usado@example.com')->count());

        // Invalid token
        $this->get(route('invitations.show', ['token' => str_repeat('a', 64)]))->assertNotFound();
        $this->post(route('invitations.accept', ['token' => str_repeat('b', 64)]), [
            'name' => 'Invalido',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'invalido@example.com']);
    }

    public function test_resend_revokes_previous_token_and_creates_new_one(): void
    {
        [$first, $firstToken] = $this->inviteBarber($this->barberA, 'reenvio@example.com');

        $response = $this->actingAs($this->ownerA)
            ->post(route('barbers.invitations.resend', [$this->barberA, $first]));

        $response->assertRedirect(route('barbers.show', $this->barberA));
        $response->assertSessionHas('status', 'Convite reenviado com sucesso.');

        $secondToken = basename(parse_url((string) session('invitation_url'), PHP_URL_PATH));
        $second = BarberInvitation::query()->withoutGlobalScope('company')
            ->where('barber_id', $this->barberA->getKey())
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertNotSame($first->getKey(), $second->getKey());
        $this->assertNotSame($firstToken, $secondToken);
        $this->assertSame(BarberInvitationStatus::Revoked, $first->refresh()->status);
        $this->assertNotNull($first->revoked_at);
        $this->assertSame(BarberInvitationStatus::Pending, $second->status);
        $this->assertSame(hash('sha256', $secondToken), $second->token_hash);

        // Token antigo não funciona; token novo sim.
        $this->post(route('logout'));
        $this->post(route('invitations.accept', ['token' => $firstToken]), [
            'name' => 'Reenvio',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('token');

        $this->post(route('invitations.accept', ['token' => $secondToken]), [
            'name' => 'Reenvio',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard'));

        $this->assertSame(BarberInvitationStatus::Accepted, $second->refresh()->status);
        $this->assertSame(0, BarberInvitation::query()->withoutGlobalScope('company')
            ->where('barber_id', $this->barberA->getKey())
            ->where('status', BarberInvitationStatus::Pending->value)
            ->count());
    }

    public function test_revoke_pending_and_cannot_revoke_accepted_invitation(): void
    {
        [$invitation] = $this->inviteBarber($this->barberA, 'revogar@example.com');

        $this->actingAs($this->ownerA)
            ->post(route('barbers.invitations.revoke', [$this->barberA, $invitation]))
            ->assertRedirect(route('barbers.show', $this->barberA))
            ->assertSessionHas('status', 'Convite revogado com sucesso.');

        $this->assertSame(BarberInvitationStatus::Revoked, $invitation->refresh()->status);
        $this->assertNotNull($invitation->revoked_at);

        // Revogar convite aceito é rejeitado.
        $this->linkBarber($this->barberB, $this->barberUserA);
        $accepted = app(TenantContext::class)->run($this->companyA, function () {
            $inv = new BarberInvitation;
            $inv->forceFill([
                'company_id' => $this->companyA->getKey(),
                'barber_id' => $this->barberB->getKey(),
                'email' => $this->barberUserA->email,
                'token_hash' => hash('sha256', 'accepted-token'),
                'status' => BarberInvitationStatus::Accepted,
                'expires_at' => now()->addDay(),
                'accepted_at' => now(),
            ])->save();

            return $inv;
        });

        $this->actingAs($this->ownerA)
            ->from(route('barbers.show', $this->barberB))
            ->post(route('barbers.invitations.revoke', [$this->barberB, $accepted]))
            ->assertSessionHasErrors('status');

        $this->assertSame(BarberInvitationStatus::Accepted, $accepted->refresh()->status);
    }

    public function test_acceptance_preserves_existing_owner_role_and_rejects_user_linked_to_another_barber(): void
    {
        // Owner existente aceita convite: papel owner é preservado (não vira barber).
        [$invitation, $token] = $this->inviteBarber($this->barberA, $this->ownerA->email);
        $this->actingAs($this->ownerA)->post(route('invitations.accept', ['token' => $token]))
            ->assertRedirect(route('dashboard'));

        $this->assertTrue($this->ownerA->hasRoleIn($this->companyA, CompanyRole::Owner));
        $this->assertFalse($this->ownerA->hasRoleIn($this->companyA, CompanyRole::Barber));
        $this->assertSame($this->ownerA->getKey(), $this->barberA->refresh()->user_id);
        $this->assertSame(BarberInvitationStatus::Accepted, $invitation->refresh()->status);

        // Usuário que passou a ser vinculado a outro barbeiro antes do aceite é rejeitado.
        $user = User::factory()->create(['email' => 'conflito@example.com', 'password' => Hash::make('password123')]);
        $this->companyA->memberships()->create(['user_id' => $user->getKey(), 'role' => CompanyRole::Barber]);

        [$conflictInvitation, $conflictToken] = $this->inviteBarber($this->barberB, 'conflito@example.com');

        $barberC = $this->createBarber($this->companyA, ['name' => 'Barbeiro C']);
        $this->linkBarber($barberC, $user);

        $this->actingAs($user)
            ->post(route('invitations.accept', ['token' => $conflictToken]))
            ->assertSessionHasErrors('email');

        $this->assertSame($barberC->getKey(), $user->barberIn($this->companyA)?->getKey());
        $this->assertNull($this->barberB->refresh()->user_id);
        $this->assertSame(BarberInvitationStatus::Pending, $conflictInvitation->refresh()->status);
    }

    public function test_acceptance_failure_rolls_back_user_creation_and_link(): void
    {
        [$invitation, $token] = $this->inviteBarber($this->barberA, 'falha@example.com');
        // Barbeiro é vinculado a outro usuário após o convite ser criado.
        $other = User::factory()->create();
        $this->linkBarber($this->barberA, $other);
        $this->post(route('logout'));

        $this->post(route('invitations.accept', ['token' => $token]), [
            'name' => 'Falha Usuario',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('token');

        $this->assertDatabaseMissing('users', ['email' => 'falha@example.com']);
        $this->assertSame($this->barberA->refresh()->user_id, $other->getKey());
        $this->assertSame(BarberInvitationStatus::Pending, $invitation->refresh()->status);
        $this->assertSame(0, CompanyUser::query()
            ->where('company_id', $this->companyA->getKey())
            ->where('user_id', $other->getKey())
            ->count());
    }

    public function test_double_acceptance_is_idempotent_only_once_and_no_duplicate_links_or_memberships(): void
    {
        [$invitation, $token] = $this->inviteBarber($this->barberA, 'duplo@example.com');
        $this->post(route('logout'));

        $payload = [
            'name' => 'Duplo Aceite',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];

        $this->post(route('invitations.accept', ['token' => $token]), $payload)->assertRedirect(route('dashboard'));
        $this->post(route('logout'));

        $this->post(route('invitations.accept', ['token' => $token]), $payload)
            ->assertSessionHasErrors('token');

        $this->assertSame(1, User::query()->where('email', 'duplo@example.com')->count());
        $this->assertSame(1, CompanyUser::query()
            ->where('company_id', $this->companyA->getKey())
            ->where('user_id', User::query()->where('email', 'duplo@example.com')->value('id'))
            ->count());
        $this->assertSame(1, Barber::query()->withoutGlobalScope('company')
            ->where('user_id', User::query()->where('email', 'duplo@example.com')->value('id'))
            ->count());
        $this->assertSame(BarberInvitationStatus::Accepted, $invitation->refresh()->status);
    }

    public function test_invited_barber_permissions_are_limited_to_own_appointments_and_cash(): void
    {
        [$invitation, $token] = $this->inviteBarber($this->barberA, 'barbeiro.convidado@example.com');
        $this->post(route('logout'));
        $this->post(route('invitations.accept', ['token' => $token]), [
            'name' => 'Barbeiro Convidado',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'barbeiro.convidado@example.com')->firstOrFail();

        // Owner cria agendamentos para o barbeiro convidado e para outro barbeiro.
        $customer = app(TenantContext::class)->run($this->companyA, fn () => Customer::factory()->create([
            'company_id' => $this->companyA->getKey(),
            'name' => 'Cliente Teste',
        ]));
        $service = app(TenantContext::class)->run($this->companyA, fn () => Service::factory()->create([
            'company_id' => $this->companyA->getKey(),
            'name' => 'Corte',
            'price' => '45.00',
            'duration_minutes' => 30,
        ]));

        $createAppointment = fn (Barber $barber, int $hour) => app(TenantContext::class)->run(
            $this->companyA,
            fn () => app(AppointmentService::class)->create([
                'barber_id' => $barber->getKey(),
                'customer_id' => $customer->getKey(),
                'service_id' => $service->getKey(),
                'starts_at' => $this->futureDate($hour),
            ]),
        );

        $own = $createAppointment($this->barberA, 10);
        $other = $createAppointment($this->barberB, 12);

        $this->actingAs($user)
            ->get(route('appointments.index'))
            ->assertOk()
            ->assertViewHas('appointments', fn ($appointments) => $appointments->total() === 1 && $appointments->first()->is($own));
        $this->actingAs($user)->get(route('appointments.show', $own))->assertOk();
        $this->actingAs($user)->get(route('appointments.show', $other))->assertForbidden();

        $this->actingAs($user)->get(route('cash.index'))->assertOk();
        $this->actingAs($user)->get(route('cash.orders.create'))->assertOk();
        $this->actingAs($user)->get(route('barbers.index'))->assertForbidden();
        $this->actingAs($user)->post(route('barbers.invitations.store', $this->barberB), ['email' => 'x@example.com'])->assertForbidden();
    }

    public function test_barber_pages_show_access_and_invitation_status(): void
    {
        [$invitation, $token] = $this->inviteBarber($this->barberA, 'status@example.com');

        $this->actingAs($this->ownerA)
            ->get(route('barbers.index'))
            ->assertOk()
            ->assertSee('Convite pendente')
            ->assertSee('status@example.com');

        $this->actingAs($this->ownerA)
            ->get(route('barbers.show', $this->barberA))
            ->assertOk()
            ->assertSee('Acesso ao sistema')
            ->assertSee('Convite pendente')
            ->assertSee('Reenviar convite')
            ->assertSee('Revogar convite')
            ->assertSee('status@example.com');

        $this->post(route('logout'));
        $this->post(route('invitations.accept', ['token' => $token]), [
            'name' => 'Status Barbeiro',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard'));

        $this->actingAs($this->ownerA)
            ->get(route('barbers.show', $this->barberA))
            ->assertOk()
            ->assertSee('Conta vinculada')
            ->assertSee('status@example.com');

        $this->actingAs($this->ownerA)
            ->get(route('barbers.index'))
            ->assertOk()
            ->assertSee('Conta vinculada');
    }

    public function test_inactive_company_cannot_be_accepted_and_does_not_create_user_or_link(): void
    {
        [$invitation, $token] = $this->inviteBarber($this->barberA, 'empresa.inativa@example.com');
        $this->post(route('logout'));

        $this->companyA->forceFill(['is_active' => false])->save();

        $this->get(route('invitations.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('A empresa deste convite está inativa');

        $this->post(route('invitations.accept', ['token' => $token]), [
            'name' => 'Empresa Inativa',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('token');

        $this->assertDatabaseMissing('users', ['email' => 'empresa.inativa@example.com']);
        $this->assertNull($this->barberA->refresh()->user_id);
        $this->assertSame(BarberInvitationStatus::Pending, $invitation->refresh()->status);
    }

    public function test_resend_from_old_or_non_pending_invitation_is_rejected_without_revoking_current_pending(): void
    {
        [$first] = $this->inviteBarber($this->barberA, 'antigo@example.com');

        $this->actingAs($this->ownerA)
            ->post(route('barbers.invitations.resend', [$this->barberA, $first]))
            ->assertRedirect(route('barbers.show', $this->barberA));

        $second = BarberInvitation::query()->withoutGlobalScope('company')
            ->where('barber_id', $this->barberA->getKey())
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame(BarberInvitationStatus::Revoked, $first->refresh()->status);
        $this->assertSame(BarberInvitationStatus::Pending, $second->status);

        // Reenviar usando o convite antigo (revogado) é rejeitado e não mexe no pendente atual.
        $this->actingAs($this->ownerA)
            ->post(route('barbers.invitations.resend', [$this->barberA, $first]))
            ->assertNotFound();

        $this->assertSame(BarberInvitationStatus::Pending, $second->refresh()->status);
        $this->assertSame(1, BarberInvitation::query()->withoutGlobalScope('company')
            ->where('barber_id', $this->barberA->getKey())
            ->where('status', BarberInvitationStatus::Pending->value)
            ->count());
    }

    public function test_email_array_payload_returns_validation_error_instead_of_server_error(): void
    {
        $this->actingAs($this->ownerA)
            ->from(route('barbers.show', $this->barberA))
            ->post(route('barbers.invitations.store', $this->barberA), [
                'email' => ['invalido@example.com'],
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame(0, BarberInvitation::query()->withoutGlobalScope('company')->count());
    }

    public function test_invitation_dates_are_displayed_in_company_timezone(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 15:00:00', 'UTC'));
        // 12:00 em America/Sao_Paulo; expira em 28/12/2026 12:00 local.
        try {
            $this->inviteBarber($this->barberA, 'timezone@example.com');

            $this->actingAs($this->ownerA)
                ->get(route('barbers.show', $this->barberA))
                ->assertOk()
                ->assertSee('28/12/2026 12:00');
        } finally {
            $this->travelBack();
        }
    }

    public function test_active_email_without_account_cannot_be_accepted_via_register_when_user_exists(): void
    {
        User::factory()->create(['email' => 'jaexiste@example.com', 'password' => Hash::make('secret123')]);
        [$invitation, $token] = $this->inviteBarber($this->barberA, 'jaexiste@example.com');
        $this->post(route('logout'));

        $this->post(route('invitations.accept', ['token' => $token]), [
            'name' => 'Outro Nome',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertSame(1, User::query()->where('email', 'jaexiste@example.com')->count());
        $this->assertNull($this->barberA->refresh()->user_id);
        $this->assertSame(BarberInvitationStatus::Pending, $invitation->refresh()->status);
    }
}
