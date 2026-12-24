@extends('layouts.app')

@section('title', 'Relatórios')
@section('subtitle', ($isBarber ? 'Meus resultados' : 'Relatórios') . ' · ' . $activeCompany?->name)

@section('content')
    @php
        $formatMoney = fn ($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
        $formatPercent = fn ($value) => number_format((float) $value, 2, ',', '.') . '%';
        $formatDate = fn ($value) => \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $value)->format('d/m/Y');
        $exportUrl = fn (string $type) => route('reports.export', array_merge($exportQuery, ['type' => $type]));
        $series = $report['series'];
        $maxSeriesRevenue = collect($series)->max(fn ($point) => (float) $point['revenue']) ?? 0;
        $hasSeriesRevenue = collect($series)->contains(fn ($point) => (float) $point['revenue'] > 0);
    @endphp

    <div class="space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-white">{{ $isBarber ? 'Meus resultados' : 'Relatórios' }}</h2>
                <p class="text-sm text-zinc-400">
                    {{ $isBarber ? 'Acompanhe seus atendimentos, recebimentos e comissões no período.' : 'Acompanhe faturamento, serviços, pagamentos e desempenho da equipe.' }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2 text-xs font-medium">
                <a href="#faturamento" class="rounded-lg border border-ink-700 bg-ink-900 px-3 py-2 text-zinc-300 transition hover:border-gold-400/50 hover:text-gold-300">Faturamento</a>
                <a href="#servicos" class="rounded-lg border border-ink-700 bg-ink-900 px-3 py-2 text-zinc-300 transition hover:border-gold-400/50 hover:text-gold-300">Serviços</a>
                <a href="#pagamentos" class="rounded-lg border border-ink-700 bg-ink-900 px-3 py-2 text-zinc-300 transition hover:border-gold-400/50 hover:text-gold-300">Pagamentos</a>
                <a href="#barbeiros" class="rounded-lg border border-ink-700 bg-ink-900 px-3 py-2 text-zinc-300 transition hover:border-gold-400/50 hover:text-gold-300">Barbeiros</a>
            </div>
        </div>

        @if ($filters['error'])
            <x-alert type="warning">{{ $filters['error'] }} O período padrão de últimos 30 dias foi aplicado.</x-alert>
        @endif

        <form method="GET" action="{{ route('reports.index') }}" class="rounded-xl border border-ink-700 bg-ink-900 p-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-6 lg:items-end">
                <x-select name="period" label="Período">
                    @foreach ($periods as $value => $label)
                        <option value="{{ $value }}" @selected($filters['period'] === $value)>{{ $label }}</option>
                    @endforeach
                </x-select>
                <x-input name="date_from" label="Data inicial" type="date" :value="$filters['date_from']" />
                <x-input name="date_to" label="Data final" type="date" :value="$filters['date_to']" />
                <x-select name="group" label="Agrupar por">
                    @foreach ($groups as $value => $label)
                        <option value="{{ $value }}" @selected($filters['group'] === $value)>{{ $label }}</option>
                    @endforeach
                </x-select>
                @if (! $isBarber)
                    <x-select name="barber_id" label="Barbeiro">
                        <option value="">Todos</option>
                        @foreach ($barbers as $barber)
                            <option value="{{ $barber->id }}" @selected((string) $filters['barber_id'] === (string) $barber->id)>{{ $barber->name }}</option>
                        @endforeach
                    </x-select>
                @endif
                <div class="flex gap-2">
                    <x-button type="submit" class="flex-1">Filtrar</x-button>
                    <a href="{{ route('reports.index') }}"
                       class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                        Limpar
                    </a>
                </div>
            </div>
            <p class="mt-3 text-xs text-zinc-500">
                Período aplicado: <span class="font-medium text-zinc-300">{{ $filters['period_label'] }}</span>
                ({{ $formatDate($filters['date_from']) }} a {{ $formatDate($filters['date_to']) }})
                · Agrupamento: {{ $filters['group_label'] }}
                · Fuso horário: {{ $filters['timezone'] }}
                @if (! $isBarber)
                    · As datas são usadas apenas quando o período “Personalizado” está selecionado.
                @endif
            </p>
        </form>

        <section aria-labelledby="visao-geral-title">
            <h2 id="visao-geral-title" class="mb-3 text-sm font-semibold uppercase tracking-widest text-zinc-500">Visão geral</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-stat-card :label="$isBarber ? 'Meu faturamento' : 'Faturamento no período'" :value="$formatMoney($report['summary']['revenue'])" hint="Atendimentos pagos; estornados excluídos" />
                <x-stat-card :label="$isBarber ? 'Meus atendimentos' : 'Atendimentos concluídos'" :value="$report['summary']['orders_count']" hint="Atendimentos pagos no período" />
                <x-stat-card label="Ticket médio" :value="$formatMoney($report['summary']['ticket_average'])" hint="Faturamento dividido pelos atendimentos" />
                <x-stat-card :label="$isBarber ? 'Minhas comissões geradas (pendentes)' : 'Comissões geradas (pendentes)'" :value="$formatMoney($report['summary']['commissions_total'])" hint="Comissões válidas (pendentes); estornadas excluídas" />
            </div>
        </section>

        <section aria-labelledby="recebimentos-title">
            <h2 id="recebimentos-title" class="mb-3 text-sm font-semibold uppercase tracking-widest text-zinc-500">Valores recebidos</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-stat-card label="Total recebido" :value="$formatMoney($report['summary']['received_total'])" hint="Soma dos pagamentos de atendimentos pagos" />
                <x-stat-card label="Pix" :value="$formatMoney($report['payments']['methods']['pix']['total'])" :hint="'Participação: ' . $formatPercent($report['payments']['methods']['pix']['share'])" />
                <x-stat-card label="Dinheiro" :value="$formatMoney($report['payments']['methods']['cash']['total'])" :hint="'Participação: ' . $formatPercent($report['payments']['methods']['cash']['share'])" />
                <x-stat-card label="Cartão (crédito + débito)" :value="$formatMoney($report['payments']['card_total'])" hint="Soma de crédito e débito" />
            </div>
            <p class="mt-2 text-xs text-zinc-500">
                Faturamento considera os serviços pagos no período; valores recebidos consideram os pagamentos desses atendimentos, inclusive pagamentos divididos. Comissões não são receita da empresa.
            </p>
        </section>

        <section aria-labelledby="comparacao-title">
            <h2 id="comparacao-title" class="mb-3 text-sm font-semibold uppercase tracking-widest text-zinc-500">Comparação com período anterior</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach ([
                    ['label' => 'Faturamento', 'key' => 'revenue', 'money' => true],
                    ['label' => 'Atendimentos', 'key' => 'orders_count', 'money' => false],
                    ['label' => 'Ticket médio', 'key' => 'ticket_average', 'money' => true],
                ] as $item)
                    @php
                        $comparison = $report['comparison'][$item['key']];
                        $currentLabel = $item['money'] ? $formatMoney($comparison['current']) : (string) $comparison['current'];
                        $previousLabel = $item['money'] ? $formatMoney($comparison['previous']) : (string) $comparison['previous'];
                    @endphp
                    <div class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                        <p class="text-sm font-medium text-zinc-400">{{ $item['label'] }}</p>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <p class="text-xl font-semibold text-white">{{ $currentLabel }}</p>
                            @if ($comparison['change'] !== null)
                                <span class="rounded-full border px-2 py-0.5 text-xs font-medium {{ str_starts_with($comparison['change'], '-') ? 'border-red-500/30 bg-red-500/10 text-red-300' : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300' }}">
                                    {{ $comparison['change'] }}%
                                </span>
                            @else
                                <span class="rounded-full border border-ink-700 bg-ink-850 px-2 py-0.5 text-xs text-zinc-400">Sem base anterior</span>
                            @endif
                        </div>
                        <p class="mt-1 text-xs text-zinc-500">Período anterior: {{ $previousLabel }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <section id="faturamento" aria-labelledby="faturamento-title">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="faturamento-title" class="text-sm font-semibold uppercase tracking-widest text-zinc-500">Evolução do faturamento</h2>
                    <p class="mt-1 text-xs text-zinc-500">{{ $filters['group_label'] }} · {{ $formatDate($filters['date_from']) }} a {{ $formatDate($filters['date_to']) }}</p>
                </div>
                <a href="{{ $exportUrl('revenue') }}" class="rounded-lg border border-ink-600 bg-ink-800 px-3 py-2 text-xs font-medium text-zinc-200 transition hover:bg-ink-700">Exportar CSV</a>
            </div>

            <div class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                @if (! $hasSeriesRevenue)
                    <x-empty-state
                        title="Sem faturamento no período"
                        description="Não há atendimentos pagos para o período e filtros selecionados."
                    />
                @else
                    <div class="overflow-x-auto">
                        <div class="flex min-h-64 min-w-full items-end gap-3 pb-2">
                            @foreach ($series as $point)
                                @php
                                    $height = $maxSeriesRevenue > 0 ? max(3, ((float) $point['revenue'] / $maxSeriesRevenue) * 100) : 3;
                                @endphp
                                <div class="flex min-w-16 flex-1 flex-col items-center gap-1.5">
                                    <span class="whitespace-nowrap text-[10px] text-zinc-400">{{ $formatMoney($point['revenue']) }}</span>
                                    <div class="flex h-44 w-full items-end justify-center rounded-t-lg bg-ink-850">
                                        <div class="w-full rounded-t-md bg-gold-400/80 transition hover:bg-gold-300"
                                             style="height: {{ number_format($height, 2, '.', '') }}%"
                                             title="{{ $point['label'] }}: {{ $formatMoney($point['revenue']) }} · {{ $point['orders_count'] }} atendimento(s)"></div>
                                    </div>
                                    <span class="whitespace-nowrap text-[10px] text-zinc-400">{{ $point['label'] }}</span>
                                    <span class="whitespace-nowrap text-[10px] text-zinc-500">{{ $point['orders_count'] }} atend.</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            @if (count($series) > 0)
                <details class="mt-3 rounded-xl border border-ink-700 bg-ink-900">
                    <summary class="cursor-pointer px-4 py-3 text-sm font-medium text-zinc-300">Ver dados do gráfico em tabela</summary>
                    <div class="overflow-x-auto border-t border-ink-800">
                        <table class="min-w-full divide-y divide-ink-800 text-sm">
                            <thead class="bg-ink-850 text-left text-xs uppercase tracking-wider text-zinc-400">
                                <tr>
                                    <th scope="col" class="px-4 py-3 font-semibold">Data</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Faturamento</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Atendimentos</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-800">
                                @foreach ($series as $point)
                                    <tr>
                                        <td class="whitespace-nowrap px-4 py-2.5 text-zinc-300">{{ $point['label'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-2.5 font-medium text-gold-300">{{ $formatMoney($point['revenue']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-2.5 text-zinc-300">{{ $point['orders_count'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
        </section>

        <section id="servicos" aria-labelledby="servicos-title">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="servicos-title" class="text-sm font-semibold uppercase tracking-widest text-zinc-500">Serviços realizados</h2>
                    <p class="mt-1 text-xs text-zinc-500">Ranking por quantidade; nomes e preços usam o snapshot registrado no atendimento.</p>
                </div>
                <a href="{{ $exportUrl('services') }}" class="rounded-lg border border-ink-600 bg-ink-800 px-3 py-2 text-xs font-medium text-zinc-200 transition hover:bg-ink-700">Exportar CSV</a>
            </div>

            <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
                @if (empty($report['services']))
                    <div class="p-6">
                        <x-empty-state title="Nenhum serviço realizado no período" description="Atendimentos pagos com serviços aparecerão neste ranking." />
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-ink-800 text-sm">
                            <thead class="bg-ink-850 text-left text-xs uppercase tracking-wider text-zinc-400">
                                <tr>
                                    <th scope="col" class="px-4 py-3 font-semibold">#</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Serviço</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Realizações</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Valor total gerado</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Participação</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-800">
                                @foreach ($report['services'] as $row)
                                    <tr class="hover:bg-ink-850/60">
                                        <td class="px-4 py-3 text-zinc-500">{{ $loop->iteration }}º</td>
                                        <td class="px-4 py-3 font-medium text-zinc-200">{{ $row['service_name'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ $row['qty'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 font-medium text-gold-300">{{ $formatMoney($row['total']) }}</td>
                                        <td class="min-w-40 px-4 py-3">
                                            <div class="flex items-center gap-2">
                                                <div class="h-1.5 w-24 overflow-hidden rounded-full bg-ink-800">
                                                    <div class="h-full rounded-full bg-gold-400" style="width: {{ min(100, (float) $row['share']) }}%"></div>
                                                </div>
                                                <span class="text-xs text-zinc-400">{{ $formatPercent($row['share']) }}</span>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

        <section id="pagamentos" aria-labelledby="pagamentos-title">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="pagamentos-title" class="text-sm font-semibold uppercase tracking-widest text-zinc-500">Recebimentos por forma de pagamento</h2>
                    <p class="mt-1 text-xs text-zinc-500">Pagamentos divididos são contabilizados por método, sem duplicar o faturamento total.</p>
                </div>
                <a href="{{ $exportUrl('payments') }}" class="rounded-lg border border-ink-600 bg-ink-800 px-3 py-2 text-xs font-medium text-zinc-200 transition hover:bg-ink-700">Exportar CSV</a>
            </div>

            <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-ink-800 text-sm">
                        <thead class="bg-ink-850 text-left text-xs uppercase tracking-wider text-zinc-400">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">Método</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Valor recebido</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Participação no faturamento</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-800">
                            @foreach ($report['payments']['methods'] as $row)
                                <tr class="hover:bg-ink-850/60">
                                    <td class="px-4 py-3 font-medium text-zinc-200">{{ $row['label'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 font-medium text-gold-300">{{ $formatMoney($row['total']) }}</td>
                                    <td class="min-w-40 px-4 py-3">
                                        <div class="flex items-center gap-2">
                                            <div class="h-1.5 w-24 overflow-hidden rounded-full bg-ink-800">
                                                <div class="h-full rounded-full bg-gold-400" style="width: {{ min(100, (float) $row['share']) }}%"></div>
                                            </div>
                                            <span class="text-xs text-zinc-400">{{ $formatPercent($row['share']) }}</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-ink-850/60">
                            <tr>
                                <td class="px-4 py-3 text-sm font-semibold text-zinc-200">Total recebido</td>
                                <td class="whitespace-nowrap px-4 py-3 text-sm font-semibold text-white">{{ $formatMoney($report['summary']['received_total']) }}</td>
                                <td class="px-4 py-3 text-xs text-zinc-500">Soma dos pagamentos de atendimentos pagos</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </section>

        <section id="barbeiros" aria-labelledby="barbeiros-title">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="barbeiros-title" class="text-sm font-semibold uppercase tracking-widest text-zinc-500">{{ $isBarber ? 'Meu desempenho' : 'Desempenho dos barbeiros' }}</h2>
                    <p class="mt-1 text-xs text-zinc-500">Faturamento gerado não é o mesmo que comissão devida; comissões consideram apenas registros pendentes (estornados excluídos).</p>
                </div>
                <a href="{{ $exportUrl('barbers') }}" class="rounded-lg border border-ink-600 bg-ink-800 px-3 py-2 text-xs font-medium text-zinc-200 transition hover:bg-ink-700">Exportar CSV</a>
            </div>

            <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
                @if (empty($report['barbers']))
                    <div class="p-6">
                        <x-empty-state title="Nenhum atendimento no período" description="O desempenho dos profissionais aparecerá após o registro de atendimentos pagos." />
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-ink-800 text-sm">
                            <thead class="bg-ink-850 text-left text-xs uppercase tracking-wider text-zinc-400">
                                <tr>
                                    @if (! $isBarber)
                                        <th scope="col" class="px-4 py-3 font-semibold">#</th>
                                    @endif
                                    <th scope="col" class="px-4 py-3 font-semibold">Barbeiro</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Atendimentos</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Faturamento gerado</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Ticket médio</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Comissões pendentes</th>
                                    @if (! $isBarber)
                                        <th scope="col" class="px-4 py-3 font-semibold">Participação</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-800">
                                @foreach ($report['barbers'] as $row)
                                    <tr class="hover:bg-ink-850/60">
                                        @if (! $isBarber)
                                            <td class="px-4 py-3 text-zinc-500">{{ $loop->iteration }}º</td>
                                        @endif
                                        <td class="px-4 py-3 font-medium text-zinc-200">{{ $row['barber_name'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ $row['orders_count'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 font-medium text-gold-300">{{ $formatMoney($row['revenue']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ $formatMoney($row['ticket_average']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ $formatMoney($row['commissions_total']) }}</td>
                                        @if (! $isBarber)
                                            <td class="min-w-40 px-4 py-3">
                                                <div class="flex items-center gap-2">
                                                    <div class="h-1.5 w-24 overflow-hidden rounded-full bg-ink-800">
                                                        <div class="h-full rounded-full bg-gold-400" style="width: {{ min(100, (float) $row['share']) }}%"></div>
                                                    </div>
                                                    <span class="text-xs text-zinc-400">{{ $formatPercent($row['share']) }}</span>
                                                </div>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-ink-700 bg-ink-900 px-4 py-3">
            <p class="text-xs text-zinc-500">Exportações usam os mesmos filtros, permissões e dados do servidor desta tela.</p>
            <div class="flex flex-wrap gap-2">
                @foreach (['overview' => 'Resumo', 'revenue' => 'Faturamento', 'services' => 'Serviços', 'payments' => 'Pagamentos', 'barbers' => 'Barbeiros'] as $type => $label)
                    <a href="{{ $exportUrl($type) }}" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">CSV {{ $label }}</a>
                @endforeach
            </div>
        </div>
    </div>
@endsection
