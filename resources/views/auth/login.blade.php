@extends('layouts.guest')

@section('title', 'Entrar')

@section('content')
    <div class="mb-6">
        <h2 class="text-xl font-semibold text-white">Entrar na sua conta</h2>
        <p class="mt-1 text-sm text-zinc-400">Acesse o painel da sua barbearia.</p>
    </div>

    @if (session('status'))
        <div class="mb-4">
            <x-alert type="success">{{ session('status') }}</x-alert>
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4">
            <x-alert type="error">Não foi possível entrar. Verifique os dados informados.</x-alert>
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="space-y-5" novalidate>
        @csrf

        <x-input name="email" label="E-mail" type="email" required autofocus autocomplete="email" placeholder="voce@barbearia.com" />
        <x-input name="password" label="Senha" type="password" required autocomplete="current-password" placeholder="Sua senha" />

        <label class="flex items-center gap-2 text-sm text-zinc-300">
            <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="h-4 w-4 rounded border-ink-600 bg-ink-900 text-gold-400 focus:ring-gold-400/60">
            Lembrar-me neste dispositivo
        </label>

        <x-button type="submit" class="w-full">Entrar</x-button>
    </form>

    <p class="mt-6 text-center text-sm text-zinc-400">
        Ainda não tem conta?
        <a href="{{ route('register') }}" class="font-medium text-gold-300 hover:text-gold-200">Cadastrar minha barbearia</a>
    </p>
@endsection
