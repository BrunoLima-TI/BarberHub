@extends('layouts.guest')

@section('title', 'Criar conta')

@section('content')
    <div class="mb-6">
        <h2 class="text-xl font-semibold text-white">Criar conta da barbearia</h2>
        <p class="mt-1 text-sm text-zinc-400">Você será o proprietário da empresa cadastrada.</p>
    </div>

    @if ($errors->any())
        <div class="mb-4">
            <x-alert type="error">Não foi possível concluir o cadastro. Verifique os campos destacados.</x-alert>
        </div>
    @endif

    <form method="POST" action="{{ route('register.store') }}" class="space-y-5" novalidate>
        @csrf

        <x-input name="name" label="Seu nome" required autofocus autocomplete="name" placeholder="Nome completo" />
        <x-input name="company_name" label="Nome da barbearia" required autocomplete="organization" placeholder="Ex.: Barbearia Central" />
        <x-input name="email" label="E-mail" type="email" required autocomplete="email" placeholder="voce@barbearia.com" />
        <x-input name="password" label="Senha" type="password" required autocomplete="new-password" placeholder="Mínimo de 8 caracteres" />
        <x-input name="password_confirmation" label="Confirmar senha" type="password" required autocomplete="new-password" placeholder="Repita a senha" />

        <x-button type="submit" class="w-full">Criar conta</x-button>
    </form>

    <p class="mt-6 text-center text-sm text-zinc-400">
        Já possui uma conta?
        <a href="{{ route('login') }}" class="font-medium text-gold-300 hover:text-gold-200">Entrar</a>
    </p>
@endsection
