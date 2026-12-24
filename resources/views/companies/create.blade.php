@extends('layouts.app')

@section('title', 'Criar barbearia')
@section('subtitle', 'Configure sua empresa para começar')

@section('content')
    <div class="mx-auto max-w-xl">
        <div class="rounded-xl border border-ink-700 bg-ink-900 p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-white">Dados da barbearia</h2>
            <p class="mt-1 text-sm text-zinc-400">Informe o nome da empresa. Você poderá complementar os dados depois.</p>

            <form method="POST" action="{{ route('companies.store') }}" class="mt-6 space-y-5" novalidate>
                @csrf
                <x-input name="name" label="Nome da barbearia" required autofocus placeholder="Ex.: Barbearia Central" />
                <x-button type="submit" class="w-full">Criar barbearia</x-button>
            </form>
        </div>
    </div>
@endsection
