@extends('layouts.app')

@section('title', 'Agenda')
@section('subtitle', 'Agendamentos da ' . $activeCompany?->name)

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-white">Agendamentos</h2>
                <p class="text-sm text-zinc-400">Organize a rotina de atendimentos da empresa ativa.</p>
            </div>
            @can('create', App\Models\Appointment::class)
                <a href="{{ route('appointments.create') }}"
                   class="inline-flex items-center justify-center gap-2 rounded-lg bg-gold-400 px-4 py-2.5 text-sm font-semibold text-ink-950 transition hover:bg-gold-300">
                    + Novo agendamento
                </a>
            @endcan
        </div>

        <form method="GET" action="{{ route('appointments.index') }}" class="rounded-xl border border-ink-700 bg-ink-900 p-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
                <x-input name="date" label="Data" type="date" :value="$filters['date']" />
                @if (! $isBarber)
                    <x-select name="barber_id" label="Barbeiro">
                        <option value="">Todos</option>
                        @foreach ($barbers as $barber)
                            <option value="{{ $barber->id }}" @selected((string) $filters['barber_id'] === (string) $barber->id)>{{ $barber->name }}</option>
                        @endforeach
                    </x-select>
                @endif
                <x-select name="customer_id" label="Cliente">
                    <option value="">Todos</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}" @selected((string) $filters['customer_id'] === (string) $customer->id)>{{ $customer->name }}</option>
                    @endforeach
                </x-select>
                <x-select name="status" label="Situação">
                    <option value="">Todas</option>
                    @foreach ($statuses as $statusOption)
                        <option value="{{ $statusOption->value }}" @selected($filters['status'] === $statusOption->value)>{{ $statusOption->label() }}</option>
                    @endforeach
                </x-select>
                <div class="flex gap-2">
                    <x-button type="submit" class="flex-1">Filtrar</x-button>
                    @if ($filters['date'] !== '' || $filters['barber_id'] || $filters['customer_id'] || $filters['status'] !== '')
                        <a href="{{ route('appointments.index') }}"
                           class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                            Limpar
                        </a>
                    @endif
                </div>
            </div>
        </form>

        <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
            @if ($appointments->isEmpty())
                <div class="p-6">
                    <x-empty-state
                        title="Nenhum agendamento encontrado"
                        :description="$filters['date'] !== '' || $filters['barber_id'] || $filters['customer_id'] || $filters['status'] !== '' ? 'Ajuste os filtros para encontrar agendamentos.' : 'Crie o primeiro agendamento para organizar a agenda da sua barbearia.'"
                    />
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-ink-800 text-sm">
                        <thead class="bg-ink-850 text-left text-xs uppercase tracking-wider text-zinc-400">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">Data e hora</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Cliente</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Barbeiro</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Serviço</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Valor</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Situação</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-800">
                            @foreach ($appointments as $appointment)
                                @php
                                    $statusVariant = match ($appointment->status) {
                                        \App\Enums\AppointmentStatus::Scheduled => 'gold',
                                        \App\Enums\AppointmentStatus::Completed => 'success',
                                        \App\Enums\AppointmentStatus::Cancelled => 'muted',
                                    };
                                @endphp
                                <tr class="hover:bg-ink-850/60">
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <div class="font-medium text-white">{{ $appointment->starts_at?->format('d/m/Y') }}</div>
                                        <div class="text-xs text-zinc-400">{{ $appointment->starts_at?->format('H:i') }} – {{ $appointment->ends_at?->format('H:i') }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-200">{{ $appointment->customer?->name ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ $appointment->barber?->name ?? '—' }}</td>
                                    <td class="px-4 py-3 text-zinc-300">
                                        <div>{{ $appointment->service?->name ?? '—' }}</div>
                                        <div class="text-xs text-zinc-500">{{ $appointment->duration_minutes }} min</div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-medium text-gold-300">R$ {{ number_format((float) $appointment->price, 2, ',', '.') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <x-badge :variant="$statusVariant">{{ $appointment->status->label() }}</x-badge>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-2">
                                            <a href="{{ route('appointments.show', $appointment) }}" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Ver</a>
                                            @if ($canManage && $appointment->status === \App\Enums\AppointmentStatus::Scheduled)
                                                <a href="{{ route('appointments.edit', $appointment) }}" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Editar</a>
                                                <form method="POST" action="{{ route('appointments.cancel', $appointment) }}" onsubmit="return confirm('Cancelar este agendamento?');">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="rounded-md border border-red-500/30 px-2.5 py-1.5 text-xs text-red-300 transition hover:bg-red-500/10">Cancelar</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $appointments->links('components.pagination') }}
            @endif
        </div>
    </div>
@endsection
