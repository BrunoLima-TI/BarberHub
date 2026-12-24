@extends('layouts.app')

@section('title', 'Novo agendamento')
@section('subtitle', 'Agenda da ' . $activeCompany?->name)

@section('content')
    <div class="mx-auto max-w-2xl">
        <div class="rounded-xl border border-ink-700 bg-ink-900 p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-white">Dados do agendamento</h2>
            <p class="mt-1 text-sm text-zinc-400">O preço e a duração do serviço serão registrados como snapshot no agendamento.</p>

            @if ($errors->any())
                <div class="mt-4">
                    <x-alert type="error">Verifique os campos destacados para continuar.</x-alert>
                </div>
            @endif

            @if ($barbers->isEmpty() || $customers->isEmpty() || $services->isEmpty())
                <div class="mt-4">
                    <x-alert type="warning">
                        Cadastre ao menos um barbeiro, um cliente e um serviço ativos antes de criar um agendamento.
                        <div class="mt-2 flex flex-wrap gap-3 text-xs">
                            @if ($barbers->isEmpty())
                                <a href="{{ route('barbers.create') }}" class="font-medium underline hover:text-gold-200">Cadastrar barbeiro</a>
                            @endif
                            @if ($customers->isEmpty())
                                <a href="{{ route('customers.create') }}" class="font-medium underline hover:text-gold-200">Cadastrar cliente</a>
                            @endif
                            @if ($services->isEmpty())
                                <a href="{{ route('services.create') }}" class="font-medium underline hover:text-gold-200">Cadastrar serviço</a>
                            @endif
                        </div>
                    </x-alert>
                </div>
            @endif

            <form method="POST" action="{{ route('appointments.store') }}" class="mt-6 space-y-5" novalidate>
                @csrf

                <x-select name="barber_id" label="Barbeiro" required>
                    <option value="">Selecione...</option>
                    @foreach ($barbers as $barber)
                        <option value="{{ $barber->id }}" @selected((string) old('barber_id') === (string) $barber->id)>{{ $barber->name }}</option>
                    @endforeach
                </x-select>

                <x-select name="customer_id" label="Cliente" required>
                    <option value="">Selecione...</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}" @selected((string) old('customer_id') === (string) $customer->id)>{{ $customer->name }} — {{ $customer->phone }}</option>
                    @endforeach
                </x-select>

                <x-select name="service_id" label="Serviço" required>
                    <option value="">Selecione...</option>
                    @foreach ($services as $service)
                        <option value="{{ $service->id }}" @selected((string) old('service_id') === (string) $service->id)>
                            {{ $service->name }} — R$ {{ number_format((float) $service->price, 2, ',', '.') }} · {{ $service->duration_minutes }} min
                        </option>
                    @endforeach
                </x-select>

                <x-input name="starts_at" label="Data e hora de início" type="datetime-local" :value="old('starts_at')" required />
                <x-textarea name="notes" label="Observações" placeholder="Informações adicionais sobre o atendimento (opcional)" />

                <div class="flex flex-col gap-2 pt-2 sm:flex-row sm:justify-end">
                    <a href="{{ route('appointments.index') }}"
                       class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                        Cancelar
                    </a>
                    <x-button type="submit" :disabled="$barbers->isEmpty() || $customers->isEmpty() || $services->isEmpty()">Salvar agendamento</x-button>
                </div>
            </form>
        </div>
    </div>
@endsection
