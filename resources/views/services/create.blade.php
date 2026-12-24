@extends('layouts.app')

@section('title', 'Novo serviço')
@section('subtitle', 'Cadastro na ' . $activeCompany?->name)

@section('content')
    <div class="mx-auto max-w-2xl">
        <div class="rounded-xl border border-ink-700 bg-ink-900 p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-white">Dados do serviço</h2>
            <p class="mt-1 text-sm text-zinc-400">Defina nome, preço e duração do serviço oferecido.</p>

            @if ($errors->any())
                <div class="mt-4">
                    <x-alert type="error">Verifique os campos destacados para continuar.</x-alert>
                </div>
            @endif

            <form method="POST" action="{{ route('services.store') }}" class="mt-6 space-y-5" novalidate>
                @csrf
                <x-input name="name" label="Nome do serviço" required autofocus placeholder="Ex.: Corte masculino" />
                <x-textarea name="description" label="Descrição" placeholder="Detalhes sobre o serviço (opcional)" />

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="price" label="Preço (R$)" required inputmode="decimal" placeholder="Ex.: 45,00 (m�nimo 0,01)" />
                    <x-input name="duration_minutes" label="Duração (minutos)" type="number" min="5" max="480" step="1" required placeholder="Ex.: 30" />
                </div>

                <x-select name="is_active" label="Status">
                    <option value="1" @selected(old('is_active', '1') === '1')>Ativo</option>
                    <option value="0" @selected(old('is_active') === '0')>Inativo</option>
                </x-select>

                <div class="flex flex-col gap-2 pt-2 sm:flex-row sm:justify-end">
                    <a href="{{ route('services.index') }}"
                       class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                        Cancelar
                    </a>
                    <x-button type="submit">Salvar serviço</x-button>
                </div>
            </form>
        </div>
    </div>
@endsection
