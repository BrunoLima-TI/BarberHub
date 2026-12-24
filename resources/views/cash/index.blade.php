@extends('layouts.app')

@section('title', $isBarber ? 'Meu Caixa' : 'Caixa')
@section('subtitle', $isBarber ? 'Meus atendimentos · ' . $company->name : 'Movimentação da ' . $company->name)

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-white">{{ $isBarber ? 'Meu caixa' : 'Caixa do dia' }}</h2>
                <p class="text-sm text-zinc-400">{{ $isBarber ? 'Seus atendimentos e recebimentos.' : 'Resumo financeiro da empresa ativa.' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('cash.orders.index') }}"
                   class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                    Atendimentos
                </a>
                @can('create', App\Models\ServiceOrder::class)
                    <a href="{{ route('cash.orders.create') }}"
                       class="inline-flex items-center justify-center gap-2 rounded-lg bg-gold-400 px-4 py-2.5 text-sm font-semibold text-ink-950 transition hover:bg-gold-300">
                        + Novo atendimento
                    </a>
                @endcan
            </div>
        </div>

        <section aria-labelledby="caixa-resumo">
            <h2 id="caixa-resumo" class="mb-3 text-sm font-semibold uppercase tracking-widest text-zinc-500">Resumo de hoje</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-stat-card :label="$isBarber ? 'Meus recebimentos hoje' : 'Total recebido hoje'" :value="'R$ ' . number_format((float) $receivedTotal, 2, ',', '.')" hint="Pagamentos de atendimentos pagos" />
                <x-stat-card :label="$isBarber ? 'Meus serviços realizados' : 'Serviços realizados'" :value="'R$ ' . number_format((float) $serviceValue, 2, ',', '.')" :hint="$ordersCount === 1 ? '1 atendimento concluído' : $ordersCount . ' atendimentos concluídos'" />
                <x-stat-card :label="$isBarber ? 'Meus atendimentos concluídos hoje' : 'Atendimentos concluídos hoje'" :value="$ordersCount" hint="Atendimentos pagos" />
                <x-stat-card :label="$isBarber ? 'Meus agendamentos futuros' : 'Aguardando conclusão'" :value="$pendingAppointmentsCount" hint="Agendamentos futuros na agenda" />
            </div>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <section aria-labelledby="formas-pagamento">
                <h2 id="formas-pagamento" class="mb-3 text-sm font-semibold uppercase tracking-widest text-zinc-500">{{ $isBarber ? 'Meus recebimentos hoje por forma de pagamento' : 'Recebido hoje por forma de pagamento' }}</h2>
                <div class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                    <ul class="divide-y divide-ink-800 text-sm">
                        @foreach ($paymentMethods as $method)
                            <li class="flex items-center justify-between gap-3 py-2.5">
                                <span class="text-zinc-300">{{ $method->label() }}</span>
                                <span class="font-medium text-gold-300">R$ {{ number_format((float) ($byMethod[$method->value] ?? 0), 2, ',', '.') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section aria-labelledby="aguardando">
                <h2 id="aguardando" class="mb-3 text-sm font-semibold uppercase tracking-widest text-zinc-500">Próximos passos</h2>
                <div class="rounded-xl border border-ink-700 bg-ink-900 p-5 text-sm text-zinc-300">
                    <p>
                        <span class="font-semibold text-white">{{ $pendingAppointmentsCount }}</span>
                        agendamento(s) futuro(s) aguardando conclusão.
                    </p>
                    <a href="{{ route('appointments.index') }}" class="mt-3 inline-flex text-sm font-medium text-gold-300 hover:text-gold-200">
                        Abrir agenda →
                    </a>
                </div>
            </section>
        </div>

        <section aria-labelledby="movimentacoes">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 id="movimentacoes" class="text-sm font-semibold uppercase tracking-widest text-zinc-500">Movimentações recentes</h2>
                <a href="{{ route('cash.orders.index') }}" class="text-xs font-medium text-gold-300 hover:text-gold-200">Ver todos</a>
            </div>

            @if ($recentOrders->isEmpty())
                <x-empty-state
                    title="Nenhum atendimento registrado"
                    description="Conclua um agendamento ou registre um atendimento avulso para começar."
                />
            @else
                <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-ink-800 text-sm">
                            <thead class="bg-ink-850 text-left text-xs uppercase tracking-wider text-zinc-400">
                                <tr>
                                    <th scope="col" class="px-4 py-3 font-semibold">Data</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Cliente</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Serviço</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Pagamento</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Valor</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                                    <th scope="col" class="px-4 py-3 text-right font-semibold">Ações</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-800">
                                @foreach ($recentOrders as $order)
                                    <tr class="hover:bg-ink-850/60">
                                        <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ $order->created_at?->timezone($timezone)->format('d/m/Y H:i') }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-zinc-200">{{ $order->customer?->name ?? 'Sem cliente' }}</td>
                                        <td class="px-4 py-3 text-zinc-300">
                                            @if ($order->items->isNotEmpty())
                                                {{ $order->items->pluck('service_name')->join(', ') }}
                                            @else
                                                {{ $order->service_name }}
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-zinc-300">
                                            @foreach ($order->payments as $payment)
                                                <span class="block text-xs">{{ $payment->method->label() }}: R$ {{ number_format((float) $payment->amount, 2, ',', '.') }}</span>
                                            @endforeach
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 font-medium text-gold-300">R$ {{ number_format((float) $order->price, 2, ',', '.') }}</td>
                                        <td class="whitespace-nowrap px-4 py-3">
                                            <x-badge :variant="$order->status === \App\Enums\ServiceOrderStatus::Paid ? 'success' : 'muted'">{{ $order->status->label() }}</x-badge>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            <a href="{{ route('cash.orders.show', $order) }}" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Ver</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </section>
    </div>
@endsection
