@extends('layouts.guest')

@section('title', 'Convite')

@section('content')
    <div class="mb-6">
        <p class="text-xs font-semibold uppercase tracking-widest text-gold-400/80">Convite de acesso</p>
        <h2 class="mt-1 text-xl font-semibold text-white">{{ $company->name }}</h2>
        <p class="mt-1 text-sm text-zinc-400">Profissional convidado: <span class="font-medium text-zinc-200">{{ $barber->name }}</span></p>
    </div>

    @if ($errors->any())
        <div class="mb-4">
            <x-alert type="error">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </x-alert>
        </div>
    @endif

    @if ($state === 'inactive_company')
        <x-alert type="error">A empresa deste convite está inativa. Solicite ao responsável que regularize o acesso.</x-alert>
    @elseif ($state === 'accepted')
        <x-alert type="info">Este convite já foi utilizado. Se você já tem acesso, entre com sua conta.</x-alert>
        <div class="mt-5">
            <a href="{{ route('login') }}" class="inline-flex w-full items-center justify-center rounded-lg bg-gold-400 px-4 py-2.5 text-sm font-semibold text-ink-950 transition hover:bg-gold-300">Ir para o login</a>
        </div>
    @elseif ($state === 'revoked')
        <x-alert type="error">Este convite foi revogado. Solicite um novo convite ao responsável pela barbearia.</x-alert>
    @elseif ($state === 'expired')
        <x-alert type="error">Este convite está expirado. Solicite um novo convite ao responsável pela barbearia.</x-alert>
    @elseif ($state === 'auth_mismatch')
        <x-alert type="error">Este convite pertence a outro e-mail. Saia da conta atual e acesse com o e-mail convidado.</x-alert>
        <form method="POST" action="{{ route('logout') }}" class="mt-5">
            @csrf
            <button type="submit" class="inline-flex w-full items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                Sair da conta atual
            </button>
        </form>
    @else
        <dl class="space-y-2 rounded-xl border border-ink-700 bg-ink-850 p-4 text-sm">
            <div class="flex justify-between gap-3">
                <dt class="text-zinc-400">Empresa</dt>
                <dd class="font-medium text-zinc-100">{{ $company->name }}</dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-zinc-400">Barbeiro</dt>
                <dd class="font-medium text-zinc-100">{{ $barber->name }}</dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-zinc-400">E-mail convidado</dt>
                <dd class="font-medium text-zinc-100">{{ $invitation->email }}</dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-zinc-400">Validade</dt>
                <dd class="font-medium text-zinc-100">{{ $invitation->expires_at?->timezone($company->timezone ?: config('app.timezone'))->format('d/m/Y H:i') }}</dd>
            </div>
        </dl>

        @if ($state === 'can_accept')
            <form method="POST" action="{{ route('invitations.accept', ['token' => $token]) }}" class="mt-5 space-y-4" novalidate>
                @csrf
                <p class="text-sm text-zinc-400">Você está autenticado como <span class="text-zinc-200">{{ auth()->user()->email }}</span>.</p>
                <x-button type="submit" class="w-full">Aceitar convite</x-button>
            </form>
        @elseif ($state === 'needs_login')
            <form method="POST" action="{{ route('invitations.login', ['token' => $token]) }}" class="mt-5 space-y-4" novalidate>
                @csrf
                <p class="text-sm text-zinc-400">Já existe uma conta para este e-mail. Entre para aceitar o convite.</p>
                <x-input name="password" label="Senha" type="password" required autofocus autocomplete="current-password" placeholder="Sua senha" />
                <x-button type="submit" class="w-full">Entrar e continuar</x-button>
            </form>
        @elseif ($state === 'needs_registration')
            <form method="POST" action="{{ route('invitations.accept', ['token' => $token]) }}" class="mt-5 space-y-4" novalidate>
                @csrf
                <p class="text-sm text-zinc-400">Crie sua conta para aceitar o convite. O e-mail de acesso será <span class="text-zinc-200">{{ $invitation->email }}</span>.</p>
                <x-input name="name" label="Seu nome" required autofocus autocomplete="name" placeholder="Nome completo" />
                <x-input name="password" label="Senha" type="password" required autocomplete="new-password" placeholder="Mínimo de 8 caracteres" />
                <x-input name="password_confirmation" label="Confirmar senha" type="password" required autocomplete="new-password" placeholder="Repita a senha" />
                <x-button type="submit" class="w-full">Criar conta e aceitar convite</x-button>
            </form>
        @endif
    @endif

    <p class="mt-6 text-center text-xs text-zinc-500">
        <a href="{{ route('login') }}" class="font-medium text-gold-300 hover:text-gold-200">Já tenho uma conta</a>
    </p>
@endsection
