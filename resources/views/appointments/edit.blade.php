@extends('layouts.app')

@section('title', 'Editar agendamento')
@section('subtitle', $appointment->customer?->name ?? 'Agendamento')

@section('content')
    <div class="mx-auto max-w-2xl">
        <div class="rounded-xl border border-ink-700 bg-ink-900 p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-white">Editar dados do agendamento</h2>
            <p class="mt-1 text-sm text-zinc-400">Altere os campos desejados. O snapshot de preço/duração é preservado se o serviço não mudar.</p>

            @if ($errors->any())
                <div class="mt-4">
                    <x-alert type="error">Verifique os campos destacados para continuar.</x-alert>
                </div>
            @endif

            <form method="POST" action="{{ route('appointments.update', $appointment) }}" class="mt-6 space-y-5" novalidate>
                @csrf
                @method('PUT')

                <x-select name="barber_id" label="Barbeiro" required>
                    <option value="">Selecione...</option>
                    @foreach ($barbers as $barber)
                        <option value="{{ $barber->id }}" @selected((string) old('barber_id', $appointment->barber_id) === (string) $barber->id)>
                            {{ $barber->name }}{{ $barber->is_active ? '' : ' (inativo)' }}
                        </option>
                    @endforeach
                </x-select>

                <x-select name="customer_id" label="Cliente" required>
                    <option value="">Selecione...</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}" @selected((string) old('customer_id', $appointment->customer_id) === (string) $customer->id)>
                            {{ $customer->name }} — {{ $customer->phone }}{{ $customer->is_active ? '' : ' (inativo)' }}
                        </option>
                    @endforeach
                </x-select>

                <x-select name="service_id" label="Serviço" required>
                    <option value="">Selecione...</option>
                    @foreach ($services as $service)
                        <option value="{{ $service->id }}" @selected((string) old('service_id', $appointment->service_id) === (string) $service->id)>
                            {{ $service->name }} — R$ {{ number_format((float) $service->price, 2, ',', '.') }} · {{ $service->duration_minutes }} min{{ $service->is_active ? '' : ' (inativo)' }}
                        </option>
                    @endforeach
                </x-select>

                <x-input name="starts_at" label="Data e hora de início" type="datetime-local" :value="old('starts_at', $appointment->starts_at?->format('Y-m-d\TH:i'))" required />
                <x-textarea name="notes" label="Observações" :value="$appointment->notes" />

                <div class="flex flex-col gap-2 pt-2 sm:flex-row sm:justify-end">
                    <a href="{{ route('appointments.show', $appointment) }}"
                       class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                        Cancelar
                    </a>
                    <x-button type="submit">Salvar alterações</x-button>
                </div>
            </form>
        </div>
    </div>
@endsection
