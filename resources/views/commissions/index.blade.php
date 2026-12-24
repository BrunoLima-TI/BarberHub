@extends('layouts.app')

@section('title', 'Comissões')
@section('subtitle', $isBarber ? 'Minhas comissões · ' . $activeCompany?->name : 'Comissões dos barbeiros · ' . $activeCompany?->name)

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-white">{{ $isBarber ? 'Minhas comissões' : 'Comissões' }}</h2>
                <p class="text-sm text-zinc-400">{{ $isBarber ? 'Acompanhe suas comissões geradas pelos atendimentos.' : 'Acompanhe as comissões geradas pelos atendimentos da empresa.' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('cash.index') }}"
                   class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                    Caixa
                </a>
                @can('manageRules', App\Models\Commission::class)
                    <a href="{{ route('commissions.rules') }}"
                       class="inline-flex items-center justify-center rounded-lg bg-gold-400 px-4 py-2.5 text-sm font-semibold text-ink-950 transition hover:bg-gold-300">
                        Regras de comissão
                    </a>
                @endcan
            </div>
        </div>

        <section aria-labelledby="comissoes-resumo">
            <h2 id="comissoes-resumo" class="mb-3 text-sm font-semibold uppercase tracking-widest text-zinc-500">Resumo do período</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <x-stat-card label="Comissões pendentes" :value="'R$ ' . number_format((float) $pendingTotal, 2, ',', '.')" hint="Comissões geradas e não estornadas" />
                <x-stat-card label="Atendimentos com comissão" :value="$pendingCount" hint="Itens de atendimento com comissão pendente" />
                <x-stat-card label="Comissões estornadas" :value="'R$ ' . number_format((float) $cancelledTotal, 2, ',', '.')" hint="Comissões de atendimentos estornados" />
            </div>
        </section>

        <form method="GET" action="{{ route('commissions.index') }}" class="rounded-xl border border-ink-700 bg-ink-900 p-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
                <x-input name="date_from" label="De" type="date" :value="$filters['date_from']" />
                <x-input name="date_to" label="Até" type="date" :value="$filters['date_to']" />
                @if (! $isBarber)
                    <x-select name="barber_id" label="Barbeiro">
                        <option value="">Todos</option>
                        @foreach ($barbers as $barber)
                            <option value="{{ $barber->id }}" @selected((string) $filters['barber_id'] === (string) $barber->id)>{{ $barber->name }}</option>
                        @endforeach
                    </x-select>
                @endif
                <x-select name="status" label="Status">
                    <option value="">Todos</option>
                    @foreach ($statuses as $statusOption)
                        <option value="{{ $statusOption->value }}" @selected($filters['status'] === $statusOption->value)>{{ $statusOption->label() }}</option>
                    @endforeach
                </x-select>
                <x-select name="sort" label="Ordenar por">
                    <option value="created_desc" @selected($filters['sort'] === 'created_desc')>Mais recentes</option>
                    <option value="created_asc" @selected($filters['sort'] === 'created_asc')>Mais antigos</option>
                    <option value="amount_desc" @selected($filters['sort'] === 'amount_desc')>Maior valor</option>
                    <option value="amount_asc" @selected($filters['sort'] === 'amount_asc')>Menor valor</option>
                </x-select>
                <div class="flex gap-2">
                    <x-button type="submit" class="flex-1">Filtrar</x-button>
                    @if ($filters['date_from'] !== '' || $filters['date_to'] !== '' || $filters['barber_id'] || $filters['status'] !== '')
                        <a href="{{ route('commissions.index') }}"
                           class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                            Limpar
                        </a>
                    @endif
                </div>
            </div>
        </form>

        @if ($serviceBreakdown->isNotEmpty())
            <section aria-labelledby="por-servico">
                <h2 id="por-servico" class="mb-3 text-sm font-semibold uppercase tracking-widest text-zinc-500">Comissões pendentes por serviço</h2>
                <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-ink-800 text-sm">
                            <thead class="bg-ink-850 text-left text-xs uppercase tracking-wider text-zinc-400">
                                <tr>
                                    <th scope="col" class="px-4 py-3 font-semibold">Serviço</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Itens</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Comissão</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-800">
                                @foreach ($serviceBreakdown as $row)
                                    <tr>
                                        <td class="px-4 py-3 text-zinc-200">{{ $row->service_name }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-zinc-400">{{ $row->qty }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 font-medium text-gold-300">R$ {{ number_format((float) $row->total, 2, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        @endif

        <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
            @if ($commissions->isEmpty())
                <div class="p-6">
                    <x-empty-state
                        title="Nenhuma comissão encontrada"
                        description="Comissões são geradas ao registrar atendimentos quando existe uma regra ativa para o barbeiro ou regra padrão da empresa."
                    />
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-ink-800 text-sm">
                        <thead class="bg-ink-850 text-left text-xs uppercase tracking-wider text-zinc-400">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">Data</th>
                                @if (! $isBarber)
                                    <th scope="col" class="px-4 py-3 font-semibold">Barbeiro</th>
                                @endif
                                <th scope="col" class="px-4 py-3 font-semibold">Serviço</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Base de cálculo</th>
                                <th scope="col" class="px-4 py-3 font-semibold">%</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Comissão</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-800">
                            @foreach ($commissions as $commission)
                                <tr class="hover:bg-ink-850/60">
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ $commission->created_at?->timezone($timezone)->format('d/m/Y H:i') }}</td>
                                    @if (! $isBarber)
                                        <td class="whitespace-nowrap px-4 py-3 text-zinc-200">{{ $commission->barber?->name ?? '—' }}</td>
                                    @endif
                                    <td class="px-4 py-3 text-zinc-300">{{ $commission->service_name }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-300">R$ {{ number_format((float) $commission->base_amount, 2, ',', '.') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ number_format((float) $commission->percentage, 2, ',', '.') }}%</td>
                                    <td class="whitespace-nowrap px-4 py-3 font-medium text-gold-300">R$ {{ number_format((float) $commission->amount, 2, ',', '.') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <x-badge :variant="$commission->status === \App\Enums\CommissionStatus::Pending ? 'gold' : 'muted'">{{ $commission->status->label() }}</x-badge>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <a href="{{ route('commissions.show', $commission) }}" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Detalhes</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $commissions->links('components.pagination') }}
            @endif
        </div>
    </div>
@endsection
