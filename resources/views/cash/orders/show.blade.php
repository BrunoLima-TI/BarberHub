@extends('layouts.app')

@section('title', 'Atendimento')
@section('subtitle', 'Caixa da ' . $activeCompany?->name)

@section('content')
    @php
        $generalErrors = collect($errors->getBag('default')->messages())
            ->except(['reason'])
            ->flatten();
    @endphp

    <div class="mx-auto max-w-3xl space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('cash.orders.index') }}" class="text-sm text-zinc-400 transition hover:text-gold-300">← Voltar para atendimentos</a>
            <a href="{{ route('cash.index') }}" class="text-sm text-zinc-400 transition hover:text-gold-300">Ir para o caixa</a>
        </div>

        @if ($generalErrors->isNotEmpty())
            <x-alert type="error">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($generalErrors as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </x-alert>
        @endif

        <section class="rounded-xl border border-ink-700 bg-ink-900 p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-white">Atendimento #{{ $order->id }}</h2>
                    <p class="mt-1 text-sm text-zinc-400">Registrado em {{ $order->created_at?->timezone($timezone)->format('d/m/Y H:i') }}</p>
                </div>
                <x-badge :variant="$order->status === \App\Enums\ServiceOrderStatus::Paid ? 'success' : 'muted'">{{ $order->status->label() }}</x-badge>
            </div>

            <dl class="mt-6 grid gap-4 border-t border-ink-800 pt-6 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Cliente</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $order->customer?->name ?? 'Sem cliente' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Barbeiro</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $order->barber?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Serviços (snapshot)</dt>
                    <dd class="mt-1 space-y-2 text-sm text-zinc-100">
                        @if ($order->items->isNotEmpty())
                            @foreach ($order->items as $item)
                                <div class="flex flex-col gap-0.5">
                                    <span class="font-medium text-zinc-100">{{ $item->service_name }}</span>
                                    <span class="text-xs text-zinc-400">R$ {{ number_format((float) $item->price, 2, ',', '.') }} · {{ $item->duration_minutes }} min</span>
                                </div>
                            @endforeach
                        @else
                            <span>{{ $order->service_name }} · {{ $order->duration_minutes }} min</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Preço cobrado (snapshot)</dt>
                    <dd class="mt-1 text-lg font-semibold text-gold-300">R$ {{ number_format((float) $order->price, 2, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Duração registrada (snapshot)</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $order->duration_minutes }} minutos</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Agendamento de origem</dt>
                    <dd class="mt-1 text-sm text-zinc-100">
                        @if ($order->appointment)
                            <a href="{{ route('appointments.show', $order->appointment) }}" class="text-gold-300 hover:text-gold-200">Ver agendamento #{{ $order->appointment->id }}</a>
                        @else
                            Atendimento avulso
                        @endif
                    </dd>
                </div>
            </dl>

            <div class="mt-6 border-t border-ink-800 pt-6">
                <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Observações</dt>
                <dd class="mt-2 whitespace-pre-line text-sm text-zinc-200">{{ $order->notes ?: 'Nenhuma observação registrada.' }}</dd>
            </div>

            @if ($order->status === \App\Enums\ServiceOrderStatus::Cancelled)
                <div class="mt-6 border-t border-ink-800 pt-6">
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Estorno</dt>
                    <dd class="mt-2 text-sm text-zinc-200">
                        Estornado em {{ $order->cancelled_at?->timezone($timezone)->format('d/m/Y H:i') }}
                        @if ($order->cancellation_reason)
                            <span class="block text-xs text-zinc-400">Motivo: {{ $order->cancellation_reason }}</span>
                        @endif
                    </dd>
                </div>
            @endif
        </section>

        <section class="rounded-xl border border-ink-700 bg-ink-900 p-6">
            <h3 class="text-base font-semibold text-white">Pagamentos</h3>
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-ink-800 text-sm">
                    <thead class="text-left text-xs uppercase tracking-wider text-zinc-400">
                        <tr>
                            <th scope="col" class="py-2 pr-4 font-semibold">Forma</th>
                            <th scope="col" class="py-2 pr-4 font-semibold">Valor</th>
                            <th scope="col" class="py-2 font-semibold">Recebido em</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-800">
                        @foreach ($order->payments as $payment)
                            <tr>
                                <td class="py-2.5 pr-4 text-zinc-200">{{ $payment->method->label() }}</td>
                                <td class="py-2.5 pr-4 font-medium text-gold-300">R$ {{ number_format((float) $payment->amount, 2, ',', '.') }}</td>
                                <td class="py-2.5 text-zinc-400">{{ $payment->paid_at?->timezone($timezone)->format('d/m/Y H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        @can('cancel', $order)
            @if ($order->status === \App\Enums\ServiceOrderStatus::Paid)
                <section class="rounded-xl border border-ink-700 bg-ink-900 p-6">
                    <h3 class="text-base font-semibold text-white">Estornar atendimento</h3>
                    <p class="mt-1 text-sm text-zinc-400">O histórico financeiro é preservado; o atendimento passa a constar como estornado e deixa de compor o faturamento.</p>

                    <form method="POST" action="{{ route('cash.orders.cancel', $order) }}" class="mt-4 space-y-4" novalidate onsubmit="return confirm('Estornar este atendimento?');">
                        @csrf
                        @method('PATCH')
                        <x-input name="reason" label="Motivo do estorno" required placeholder="Ex.: Pagamento duplicado / cliente desistiu" />
                        <button type="submit" class="inline-flex items-center justify-center rounded-lg border border-red-500/30 px-4 py-2.5 text-sm font-medium text-red-300 transition hover:bg-red-500/10">
                            Estornar atendimento
                        </button>
                    </form>
                </section>
            @endif
        @endcan
    </div>
@endsection
