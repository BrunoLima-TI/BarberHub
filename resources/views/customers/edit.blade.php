@extends('layouts.app')

@section('title', 'Editar cliente')
@section('subtitle', $customer->name)

@section('content')
    <div class="mx-auto max-w-2xl">
        <div class="rounded-xl border border-ink-700 bg-ink-900 p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-white">Editar dados</h2>
            <p class="mt-1 text-sm text-zinc-400">Atualize as informações de {{ $customer->name }}.</p>

            @if ($errors->any())
                <div class="mt-4">
                    <x-alert type="error">Verifique os campos destacados para continuar.</x-alert>
                </div>
            @endif

            <form method="POST" action="{{ route('customers.update', $customer) }}" class="mt-6 space-y-5" novalidate>
                @csrf
                @method('PUT')
                <x-input name="name" label="Nome completo" :value="$customer->name" required autofocus />
                <x-input name="phone" label="Telefone" type="tel" :value="$customer->phone" required />
                <x-input name="email" label="E-mail" type="email" :value="$customer->email" />
                <x-textarea name="notes" label="Observações" :value="$customer->notes" />
                <x-select name="is_active" label="Status">
                    <option value="1" @selected((string) old('is_active', $customer->is_active ? '1' : '0') === '1')>Ativo</option>
                    <option value="0" @selected((string) old('is_active', $customer->is_active ? '1' : '0') === '0')>Inativo</option>
                </x-select>

                <div class="flex flex-col gap-2 pt-2 sm:flex-row sm:justify-end">
                    <a href="{{ route('customers.show', $customer) }}"
                       class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                        Cancelar
                    </a>
                    <x-button type="submit">Salvar alterações</x-button>
                </div>
            </form>
        </div>
    </div>
@endsection
