@extends('layouts.app')

@section('title', 'Barbeiro')
@section('subtitle', $barber->name)

@section('content')
    @php
        $displayTimezone = $activeCompany?->timezone ?: config('app.timezone');
    @endphp

    <div class="mx-auto max-w-3xl space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('barbers.index') }}" class="text-sm text-zinc-400 transition hover:text-gold-300">← Voltar para barbeiros</a>
            <div class="flex flex-wrap gap-2">
                @can('update', $barber)
                    <a href="{{ route('barbers.edit', $barber) }}"
                       class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                        Editar
                    </a>
                    <form method="POST" action="{{ route('barbers.status', $barber) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="is_active" value="{{ $barber->is_active ? '0' : '1' }}">
                        <button type="submit" class="inline-flex items-center justify-center rounded-lg border px-4 py-2 text-sm font-medium transition {{ $barber->is_active ? 'border-red-500/30 text-red-300 hover:bg-red-500/10' : 'border-emerald-500/30 text-emerald-300 hover:bg-emerald-500/10' }}">
                            {{ $barber->is_active ? 'Desativar' : 'Ativar' }}
                        </button>
                    </form>
                @endcan
            </div>
        </div>

        <section class="rounded-xl border border-ink-700 bg-ink-900 p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-white">{{ $barber->name }}</h2>
                    <p class="mt-1 text-sm text-zinc-400">Cadastrado em {{ $barber->created_at?->timezone($displayTimezone)->format('d/m/Y H:i') }}</p>
                </div>
                <x-badge :variant="$barber->is_active ? 'success' : 'muted'">
                    {{ $barber->is_active ? 'Ativo' : 'Inativo' }}
                </x-badge>
            </div>

            <dl class="mt-6 grid gap-4 border-t border-ink-800 pt-6 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">E-mail</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $barber->email ?: 'Não informado' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Telefone</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $barber->phone ?: 'Não informado' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Última atualização</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $barber->updated_at?->timezone($displayTimezone)->format('d/m/Y H:i') }}</dd>
                </div>
            </dl>
        </section>

        <section id="acesso" class="rounded-xl border border-ink-700 bg-ink-900 p-6">
            <h2 class="text-lg font-semibold text-white">Acesso ao sistema</h2>
            <p class="mt-1 text-sm text-zinc-400">Convide este barbeiro para acessar o Barbearia Hub com o perfil de barbeiro.</p>

            @if (session('invitation_url'))
                <div class="mt-4">
                    <x-alert type="info">
                        Link do convite (válido por 7 dias). Copie e envie ao barbeiro:
                        <a href="{{ session('invitation_url') }}" class="mt-2 block break-all font-medium text-gold-300 underline hover:text-gold-200">
                            {{ session('invitation_url') }}
                        </a>
                    </x-alert>
                </div>
            @endif

            @php
                $accessErrors = collect($errors->getBag('default')->messages())->except(['email'])->flatten();
                $latestInvitation = $barber->latestInvitation;
            @endphp
            @if ($accessErrors->isNotEmpty())
                <div class="mt-4">
                    <x-alert type="error">
                        <ul class="list-disc space-y-1 pl-4">
                            @foreach ($accessErrors as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </x-alert>
                </div>
            @endif

            @if ($barber->user_id && $barber->user)
                <div class="mt-4 flex flex-col gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <x-badge variant="success">Conta vinculada</x-badge>
                        <p class="mt-1 text-sm text-zinc-100">{{ $barber->user->email }}</p>
                    </div>
                    <p class="text-xs text-zinc-400">Este barbeiro já possui acesso ao sistema.</p>
                </div>
            @elseif (! $barber->is_active)
                <div class="mt-4">
                    <x-alert type="warning">Barbeiro inativo não pode receber convite. Ative o cadastro antes de convidar.</x-alert>
                </div>
            @else
                @if ($latestInvitation && $latestInvitation->status === \App\Enums\BarberInvitationStatus::Pending)
                    <div class="mt-4 flex flex-col gap-3 rounded-xl border {{ $latestInvitation->isExpired() ? 'border-ink-700 bg-ink-850' : 'border-gold-400/40 bg-gold-400/10' }} px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <x-badge :variant="$latestInvitation->isExpired() ? 'muted' : 'gold'">Convite {{ mb_strtolower($latestInvitation->statusLabel()) }}</x-badge>
                            <p class="mt-1 text-sm text-zinc-100">{{ $latestInvitation->email }}</p>
                            <p class="text-xs text-zinc-500">
                                {{ $latestInvitation->isExpired() ? 'Expirou em ' : 'Expira em ' }}{{ $latestInvitation->expires_at?->timezone($displayTimezone)->format('d/m/Y H:i') }}
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @can('update', $barber)
                                <form method="POST" action="{{ route('barbers.invitations.resend', [$barber, $latestInvitation]) }}">
                                    @csrf
                                    <button type="submit" class="rounded-md border border-ink-600 bg-ink-800 px-3 py-2 text-xs font-medium text-zinc-200 transition hover:bg-ink-700">
                                        Reenviar convite
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('barbers.invitations.revoke', [$barber, $latestInvitation]) }}" onsubmit="return confirm('Revogar este convite?');">
                                    @csrf
                                    <button type="submit" class="rounded-md border border-red-500/30 px-3 py-2 text-xs font-medium text-red-300 transition hover:bg-red-500/10">
                                        Revogar convite
                                    </button>
                                </form>
                            @endcan
                        </div>
                    </div>
                @else
                    @if ($latestInvitation && $latestInvitation->status === \App\Enums\BarberInvitationStatus::Revoked)
                        <p class="mt-4 text-xs text-zinc-500">
                            Último convite ({{ $latestInvitation->email }}) revogado em {{ $latestInvitation->revoked_at?->timezone($displayTimezone)->format('d/m/Y H:i') }}.
                        </p>
                    @endif

                    @can('update', $barber)
                        <form method="POST" action="{{ route('barbers.invitations.store', $barber) }}" class="mt-4 space-y-4" novalidate>
                            @csrf
                            <x-input name="email" label="E-mail para acesso" type="email" required
                                     :value="old('email', $latestInvitation?->email ?? $barber->email)"
                                     placeholder="barbeiro@exemplo.com" />
                            <x-button type="submit">Enviar convite</x-button>
                        </form>
                    @endcan
                @endif
            @endif
        </section>
    </div>
@endsection
