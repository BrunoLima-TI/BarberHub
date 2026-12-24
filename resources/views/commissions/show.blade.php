@extends('layouts.app')

@section('title', 'Detalhes da comissão')
@section('subtitle', $commission->service_name)

@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <a href="{{ route('commissions.index') }}" class="text-sm text-zinc-400 transition hover:text-gold-300">← Voltar para comissões</a>

        <section class="rounded-xl border border-ink-700 bg-ink-900 p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-white">{{ $commission->service_name }}</h2>
                    <p class="mt-1 text-sm text-zinc-400">Gerada em {{ $commission->created_at?->timezone($timezone)->format('d/m/Y H:i') }}</p>
                </div>
                <x-badge :variant="$commission->status === \App\Enums\CommissionStatus::Pending ? 'gold' : 'muted'">{{ $commission->status->label() }}</x-badge>
            </div>

            <dl class="mt-6 grid gap-4 border-t border-ink-800 pt-6 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Barbeiro</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $commission->barber?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Atendimento</dt>
                    <dd class="mt-1 text-sm text-zinc-100">
                        @can('view', $commission->serviceOrder)
                            <a href="{{ route('cash.orders.show', $commission->serviceOrder) }}" class="text-gold-300 hover:text-gold-200">Atendimento #{{ $commission->service_order_id }}</a>
                        @else
                            Atendimento #{{ $commission->service_order_id }}
                        @endcan
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Base de cálculo (snapshot)</dt>
                    <dd class="mt-1 text-sm text-zinc-100">R$ {{ number_format((float) $commission->base_amount, 2, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Percentual aplicado (snapshot)</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ number_format((float) $commission->percentage, 2, ',', '.') }}%</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Regra aplicada</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $commission->ruleSourceLabel() }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Valor da comissão (snapshot)</dt>
                    <dd class="mt-1 text-lg font-semibold text-gold-300">R$ {{ number_format((float) $commission->amount, 2, ',', '.') }}</dd>
                </div>
            </dl>

            @if ($commission->status === \App\Enums\CommissionStatus::Cancelled)
                <div class="mt-6 border-t border-ink-800 pt-6">
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Estorno</dt>
                    <dd class="mt-2 text-sm text-zinc-200">
                        Estornada em {{ $commission->cancelled_at?->timezone($timezone)->format('d/m/Y H:i') }}
                        @if ($commission->cancellation_reason)
                            <span class="block text-xs text-zinc-400">Motivo: {{ $commission->cancellation_reason }}</span>
                        @endif
                    </dd>
                </div>
            @endif

            <p class="mt-6 border-t border-ink-800 pt-4 text-xs text-zinc-500">
                Este registro preserva o snapshot da regra, base de cálculo e valor no momento do atendimento. Alterações futuras nas regras ou nos serviços não modificam esta comissão.
            </p>
        </section>
    </div>
@endsection
