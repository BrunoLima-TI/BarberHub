@extends('layouts.app')

@section('title', 'Novo cliente')
@section('subtitle', 'Cadastro na ' . $activeCompany?->name)

@section('content')
    <div class="mx-auto max-w-2xl">
        <div class="rounded-xl border border-ink-700 bg-ink-900 p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-white">Dados do cliente</h2>
            <p class="mt-1 text-sm text-zinc-400">Preencha as informações de contato do cliente.</p>

            @if ($errors->any())
                <div class="mt-4">
                    <x-alert type="error">Verifique os campos destacados para continuar.</x-alert>
                </div>
            @endif

            <form method="POST" action="{{ route('customers.store') }}" class="mt-6 space-y-5" novalidate>
                @csrf
                <x-input name="name" label="Nome completo" required autofocus placeholder="Ex.: Maria Oliveira" />
                <x-input name="phone" label="Telefone" type="tel" required placeholder="(11) 99999-0000" />
                <x-input name="email" label="E-mail" type="email" placeholder="maria@email.com" />
                <x-textarea name="notes" label="Observações" placeholder="Preferências, alergias, informações relevantes..." />
                <x-select name="is_active" label="Status">
                    <option value="1" @selected(old('is_active', '1') === '1')>Ativo</option>
                    <option value="0" @selected(old('is_active') === '0')>Inativo</option>
                </x-select>

                <div class="flex flex-col gap-2 pt-2 sm:flex-row sm:justify-end">
                    <a href="{{ route('customers.index') }}"
                       class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                        Cancelar
                    </a>
                    <x-button type="submit">Salvar cliente</x-button>
                </div>
            </form>
        </div>
    </div>
@endsection
