@extends('layouts.app')

@section('title', 'Dashboard')
@section('subtitle', $company->name)

@section('content')
    <div class="space-y-6">
        <section class="rounded-xl border border-ink-700 bg-gradient-to-br from-ink-900 to-ink-850 p-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm text-zinc-400">Bem-vindo(a) de volta</p>
                    <h2 class="mt-1 text-xl font-semibold text-white">{{ auth()->user()->name }}</h2>
                    <p class="mt-1 text-sm text-zinc-400">
                        Empresa ativa: <span class="font-medium text-gold-300">{{ $company->name }}</span>
                    </p>
                </div>
                @if ($role)
                    <x-badge variant="gold">{{ $role->label() }}</x-badge>
                @endif
            </div>
        </section>

        <section aria-labelledby="resumo-title">
            <h2 id="resumo-title" class="mb-3 text-sm font-semibold uppercase tracking-widest text-zinc-500">Resumo de hoje</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @if ($showFinancials)
                    <x-stat-card :label="$isBarberScope ? 'Meus recebimentos hoje' : 'Faturamento hoje'" :value="'R$ ' . number_format((float) $todayReceived, 2, ',', '.')" :hint="$isBarberScope ? 'Seus recebimentos de hoje' : 'Valor efetivamente recebido hoje'" />
                    <x-stat-card :label="$isBarberScope ? 'Meus atendimentos hoje' : 'Atendimentos hoje'" :value="$todayOrdersCount" :hint="'R$ ' . number_format((float) $todayServiceValue, 2, ',', '.') . ' em serviços realizados'" />
                @endif
                <x-stat-card label="Próximos clientes" :value="$upcomingCount" :hint="$upcomingCount === 1 ? '1 agendamento futuro' : $upcomingCount . ' agendamentos futuros'" />
                <x-stat-card label="Equipe" :value="$membersCount" :hint="$membersCount === 1 ? '1 pessoa com acesso' : $membersCount . ' pessoas com acesso'" />
            </div>
        </section>

        @if ($showFinancials)
            <section aria-labelledby="pagamentos-hoje">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 id="pagamentos-hoje" class="text-sm font-semibold uppercase tracking-widest text-zinc-500">{{ $isBarberScope ? 'Meus recebimentos hoje por forma de pagamento' : 'Recebido hoje por forma de pagamento' }}</h2>
                    <a href="{{ route('cash.index') }}" class="text-xs font-medium text-gold-300 hover:text-gold-200">{{ $isBarberScope ? 'Abrir meu caixa' : 'Abrir caixa' }}</a>
                </div>
                <div class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                    <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach (\App\Enums\PaymentMethod::cases() as $method)
                            <li class="rounded-lg border border-ink-800 bg-ink-850 px-4 py-3">
                                <p class="text-xs text-zinc-400">{{ $method->label() }}</p>
                                <p class="mt-1 text-base font-semibold text-gold-300">R$ {{ number_format((float) ($paymentBreakdown[$method->value] ?? 0), 2, ',', '.') }}</p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        <div class="grid gap-6 lg:grid-cols-2">
            <section aria-labelledby="proximos-title">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 id="proximos-title" class="text-sm font-semibold uppercase tracking-widest text-zinc-500">Próximos atendimentos</h2>
                    <a href="{{ route('appointments.index') }}" class="text-xs font-medium text-gold-300 hover:text-gold-200">Ver agenda</a>
                </div>

                @if ($upcomingAppointments->isEmpty())
                    <x-empty-state
                        title="Nenhum agendamento futuro"
                        description="Os próximos atendimentos agendados aparecerão aqui."
                    />
                @else
                    <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
                        <ul class="divide-y divide-ink-800">
                            @foreach ($upcomingAppointments as $appointment)
                                <li class="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="min-w-0">
                                        <a href="{{ route('appointments.show', $appointment) }}" class="block truncate text-sm font-medium text-white hover:text-gold-300">
                                            {{ $appointment->customer?->name ?? 'Cliente' }}
                                        </a>
                                        <p class="truncate text-xs text-zinc-400">
                                            {{ $appointment->barber?->name ?? 'Barbeiro' }} · {{ $appointment->service?->name ?? 'Serviço' }}
                                        </p>
                                    </div>
                                    <div class="whitespace-nowrap text-left text-xs text-gold-300 sm:text-right">
                                        <div>{{ $appointment->starts_at?->format('d/m/Y') }}</div>
                                        <div>{{ $appointment->starts_at?->format('H:i') }} – {{ $appointment->ends_at?->format('H:i') }}</div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>

            <section aria-labelledby="relatorios-title">
                <h2 id="relatorios-title" class="mb-3 text-sm font-semibold uppercase tracking-widest text-zinc-500">Relatórios</h2>
                <div class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                    <p class="text-sm text-zinc-300">
                        {{ $isBarberScope ? 'Acompanhe seus atendimentos, recebimentos e comissões por período.' : 'Analise faturamento, serviços, pagamentos e desempenho da equipe por período.' }}
                    </p>
                    <a href="{{ route('reports.index') }}"
                       class="mt-4 inline-flex items-center justify-center rounded-lg bg-gold-400 px-4 py-2.5 text-sm font-semibold text-ink-950 transition hover:bg-gold-300">
                        {{ $isBarberScope ? 'Ver meus resultados' : 'Abrir relatórios' }}
                    </a>
                </div>
            </section>
        </div>
    </div>
@endsection
