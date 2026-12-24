@extends('layouts.app')

@section('title', $isBarber ? 'Meus atendimentos' : 'Atendimentos')
@section('subtitle', $isBarber ? 'Meus atendimentos · ' . $activeCompany?->name : 'Histórico do caixa da ' . $activeCompany?->name)

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-white">{{ $isBarber ? 'Meus atendimentos' : 'Atendimentos' }}</h2>
                <p class="text-sm text-zinc-400">{{ $isBarber ? 'Consulte os atendimentos registrados por você.' : 'Consulte os atendimentos registrados no caixa.' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('cash.index') }}"
                   class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                    Caixa
                </a>
                @can('create', App\Models\ServiceOrder::class)
                    <a href="{{ route('cash.orders.create') }}"
                       class="inline-flex items-center justify-center gap-2 rounded-lg bg-gold-400 px-4 py-2.5 text-sm font-semibold text-ink-950 transition hover:bg-gold-300">
                        + Novo atendimento
                    </a>
                @endcan
            </div>
        </div>

        <form method="GET" action="{{ route('cash.orders.index') }}" class="rounded-xl border border-ink-700 bg-ink-900 p-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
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
                <x-select name="customer_id" label="Cliente">
                    <option value="">Todos</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}" @selected((string) $filters['customer_id'] === (string) $customer->id)>{{ $customer->name }}</option>
                    @endforeach
                </x-select>
                <x-select name="method" label="Forma de pagamento">
                    <option value="">Todas</option>
                    @foreach ($paymentMethods as $method)
                        <option value="{{ $method->value }}" @selected($filters['method'] === $method->value)>{{ $method->label() }}</option>
                    @endforeach
                </x-select>
                <x-select name="status" label="Status">
                    <option value="">Todos</option>
                    @foreach ($statuses as $statusOption)
                        <option value="{{ $statusOption->value }}" @selected($filters['status'] === $statusOption->value)>{{ $statusOption->label() }}</option>
                    @endforeach
                </x-select>
                <x-select name="sort" label="Ordenar por">
                    <option value="created_desc" @selected($filters['sort'] === 'created_desc')>Mais recentes</option>
                    <option value="created_asc" @selected($filters['sort'] === 'created_asc')>Mais antigos</option>
                    <option value="price_desc" @selected($filters['sort'] === 'price_desc')>Maior valor</option>
                    <option value="price_asc" @selected($filters['sort'] === 'price_asc')>Menor valor</option>
                </x-select>
                <div class="lg:col-span-2">
                    <x-input name="search" label="Buscar" :value="$filters['search']" placeholder="Cliente, barbeiro ou serviço" />
                </div>
                <div class="flex gap-2 lg:col-span-2 lg:items-end">
                    <x-button type="submit">Filtrar</x-button>
                    @if (array_filter($filters, fn ($value) => $value !== '' && $value !== null))
                        <a href="{{ route('cash.orders.index') }}"
                           class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                            Limpar
                        </a>
                    @endif
                </div>
            </div>
        </form>

        <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
            @if ($orders->isEmpty())
                <div class="p-6">
                    <x-empty-state
                        title="Nenhum atendimento encontrado"
                        description="Ajuste os filtros ou registre um novo atendimento no caixa."
                    />
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-ink-800 text-sm">
                        <thead class="bg-ink-850 text-left text-xs uppercase tracking-wider text-zinc-400">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">Data</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Cliente</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Barbeiro</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Serviço</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Valor</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Pagamento</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-800">
                            @foreach ($orders as $order)
                                <tr class="hover:bg-ink-850/60">
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ $order->created_at?->timezone($timezone)->format('d/m/Y H:i') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-200">{{ $order->customer?->name ?? 'Sem cliente' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ $order->barber?->name ?? '—' }}</td>
                                    <td class="px-4 py-3 text-zinc-300">
                                        @if ($order->items->isNotEmpty())
                                            @foreach ($order->items as $item)
                                                <div>{{ $item->service_name }}</div>
                                            @endforeach
                                        @else
                                            <div>{{ $order->service_name }}</div>
                                        @endif
                                        <div class="text-xs text-zinc-500">{{ $order->duration_minutes }} min</div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-medium text-gold-300">R$ {{ number_format((float) $order->price, 2, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-zinc-300">
                                        @foreach ($order->payments as $payment)
                                            <span class="block text-xs">{{ $payment->method->label() }}: R$ {{ number_format((float) $payment->amount, 2, ',', '.') }}</span>
                                        @endforeach
                                    </td>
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

                {{ $orders->links('components.pagination') }}
            @endif
        </div>
    </div>
@endsection
