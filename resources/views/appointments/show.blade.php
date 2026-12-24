@extends('layouts.app')

@section('title', 'Agendamento')
@section('subtitle', $appointment->customer?->name ?? 'Detalhes')

@section('content')
    @php
        $statusVariant = match ($appointment->status) {
            \App\Enums\AppointmentStatus::Scheduled => 'gold',
            \App\Enums\AppointmentStatus::Completed => 'success',
            \App\Enums\AppointmentStatus::Cancelled => 'muted',
        };
        $displayTimezone = $activeCompany?->timezone ?: config('app.timezone');
        $generalErrors = collect($errors->getBag('default')->messages())
            ->except(['starts_at', 'reason'])
            ->flatten();
    @endphp

    <div class="mx-auto max-w-3xl space-y-6">
        @if ($generalErrors->isNotEmpty())
            <x-alert type="error">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($generalErrors as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </x-alert>
        @endif
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('appointments.index') }}" class="text-sm text-zinc-400 transition hover:text-gold-300">← Voltar para agenda</a>
            <div class="flex flex-wrap gap-2">
                @can('update', $appointment)
                    @if ($appointment->status === \App\Enums\AppointmentStatus::Scheduled)
                        <a href="{{ route('appointments.edit', $appointment) }}"
                           class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                            Editar agendamento
                        </a>
                    @endif
                @endcan
                @can('conclude', $appointment)
                    @if ($appointment->status === \App\Enums\AppointmentStatus::Scheduled)
                        <a href="{{ route('cash.orders.create', ['appointment_id' => $appointment->getKey()]) }}"
                           class="inline-flex items-center justify-center rounded-lg bg-gold-400 px-4 py-2 text-sm font-semibold text-ink-950 transition hover:bg-gold-300">
                            Concluir no Caixa
                        </a>
                    @endif
                @endcan
            </div>
        </div>

        <section class="rounded-xl border border-ink-700 bg-ink-900 p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-white">{{ $appointment->starts_at?->format('d/m/Y H:i') }} – {{ $appointment->ends_at?->format('H:i') }}</h2>
                    <p class="mt-1 text-sm text-zinc-400">Criado em {{ $appointment->created_at?->timezone($displayTimezone)->format('d/m/Y H:i') }}</p>
                </div>
                <x-badge :variant="$statusVariant">{{ $appointment->status->label() }}</x-badge>
            </div>

            <dl class="mt-6 grid gap-4 border-t border-ink-800 pt-6 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Cliente</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $appointment->customer?->name ?? '—' }}</dd>
                    <dd class="text-xs text-zinc-500">{{ $appointment->customer?->phone }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Barbeiro</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $appointment->barber?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Serviço</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $appointment->service?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Preço contratado (snapshot)</dt>
                    <dd class="mt-1 text-lg font-semibold text-gold-300">R$ {{ number_format((float) $appointment->price, 2, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Duração contratada (snapshot)</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $appointment->duration_minutes }} minutos</dd>
                </div>
            </dl>

            <div class="mt-6 border-t border-ink-800 pt-6">
                <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Observações</dt>
                <dd class="mt-2 whitespace-pre-line text-sm text-zinc-200">{{ $appointment->notes ?: 'Nenhuma observação registrada.' }}</dd>
            </div>

            @if ($appointment->status === \App\Enums\AppointmentStatus::Cancelled)
                <div class="mt-6 border-t border-ink-800 pt-6">
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Cancelamento</dt>
                    <dd class="mt-2 text-sm text-zinc-200">
                        Cancelado em {{ $appointment->cancelled_at?->timezone($displayTimezone)->format('d/m/Y H:i') }}
                        @if ($appointment->cancellation_reason)
                            <span class="block text-xs text-zinc-400">Motivo: {{ $appointment->cancellation_reason }}</span>
                        @endif
                    </dd>
                </div>
            @endif
        </section>

        @can('update', $appointment)
            @if ($appointment->status === \App\Enums\AppointmentStatus::Scheduled)
                <div class="grid gap-6 lg:grid-cols-2">
                    <section class="rounded-xl border border-ink-700 bg-ink-900 p-6">
                        <h3 class="text-base font-semibold text-white">Reagendar</h3>
                        <p class="mt-1 text-sm text-zinc-400">Escolha uma nova data e hora. A duração contratada será mantida.</p>

                        <form method="POST" action="{{ route('appointments.reschedule', $appointment) }}" class="mt-4 space-y-4" novalidate>
                            @csrf
                            @method('PATCH')
                            <x-input name="starts_at" label="Nova data e hora" type="datetime-local" :value="old('starts_at', $appointment->starts_at?->format('Y-m-d\TH:i'))" required />
                            <x-button type="submit" variant="secondary">Reagendar</x-button>
                        </form>
                    </section>

                    <section class="rounded-xl border border-ink-700 bg-ink-900 p-6">
                        <h3 class="text-base font-semibold text-white">Cancelar agendamento</h3>
                        <p class="mt-1 text-sm text-zinc-400">O histórico do agendamento será preservado com a situação cancelada.</p>

                        <form method="POST" action="{{ route('appointments.cancel', $appointment) }}" class="mt-4 space-y-4" novalidate onsubmit="return confirm('Cancelar este agendamento?');">
                            @csrf
                            @method('PATCH')
                            <x-input name="reason" label="Motivo (opcional)" placeholder="Ex.: Cliente pediu para remarcar" />
                            <button type="submit" class="inline-flex items-center justify-center rounded-lg border border-red-500/30 px-4 py-2.5 text-sm font-medium text-red-300 transition hover:bg-red-500/10">
                                Cancelar agendamento
                            </button>
                        </form>
                    </section>
                </div>
            @endif
        @endcan
    </div>
@endsection
