@extends('layouts.app')

@section('title', 'Clientes')
@section('subtitle', 'Clientes da ' . $activeCompany?->name)

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-white">Clientes</h2>
                <p class="text-sm text-zinc-400">Gerencie os clientes da empresa ativa.</p>
            </div>
            @can('create', App\Models\Customer::class)
                <a href="{{ route('customers.create') }}"
                   class="inline-flex items-center justify-center gap-2 rounded-lg bg-gold-400 px-4 py-2.5 text-sm font-semibold text-ink-950 transition hover:bg-gold-300">
                    + Novo cliente
                </a>
            @endcan
        </div>

        <form method="GET" action="{{ route('customers.index') }}" class="rounded-xl border border-ink-700 bg-ink-900 p-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                <div class="lg:col-span-2">
                    <x-input name="search" label="Buscar" :value="$filters['search']" placeholder="Nome, telefone ou e-mail" />
                </div>
                <x-select name="status" label="Status">
                    <option value="" @selected($filters['status'] === '')>Todos</option>
                    <option value="active" @selected($filters['status'] === 'active')>Ativos</option>
                    <option value="inactive" @selected($filters['status'] === 'inactive')>Inativos</option>
                </x-select>
                <div class="flex gap-2">
                    <x-button type="submit" class="flex-1">Filtrar</x-button>
                    @if ($filters['search'] !== '' || $filters['status'] !== '')
                        <a href="{{ route('customers.index') }}"
                           class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                            Limpar
                        </a>
                    @endif
                </div>
            </div>
        </form>

        <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
            @if ($customers->isEmpty())
                <div class="p-6">
                    <x-empty-state
                        title="Nenhum cliente encontrado"
                        :description="$filters['search'] !== '' || $filters['status'] !== '' ? 'Ajuste a busca ou os filtros para encontrar clientes.' : 'Cadastre o primeiro cliente da sua barbearia para começar.'"
                    />
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-ink-800 text-sm">
                        <thead class="bg-ink-850 text-left text-xs uppercase tracking-wider text-zinc-400">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">Nome</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Contato</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Cadastro</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-800">
                            @foreach ($customers as $customer)
                                <tr class="hover:bg-ink-850/60">
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <a href="{{ route('customers.show', $customer) }}" class="font-medium text-white hover:text-gold-300">{{ $customer->name }}</a>
                                    </td>
                                    <td class="px-4 py-3 text-zinc-300">
                                        <div>{{ $customer->phone }}</div>
                                        <div class="text-xs text-zinc-500">{{ $customer->email ?: 'Sem e-mail' }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <x-badge :variant="$customer->is_active ? 'success' : 'muted'">
                                            {{ $customer->is_active ? 'Ativo' : 'Inativo' }}
                                        </x-badge>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-400">{{ $customer->created_at?->format('d/m/Y') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-2">
                                            <a href="{{ route('customers.show', $customer) }}" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Ver</a>
                                            @can('update', $customer)
                                                <a href="{{ route('customers.edit', $customer) }}" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Editar</a>
                                                <form method="POST" action="{{ route('customers.status', $customer) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="is_active" value="{{ $customer->is_active ? '0' : '1' }}">
                                                    <button type="submit" class="rounded-md border px-2.5 py-1.5 text-xs transition {{ $customer->is_active ? 'border-red-500/30 text-red-300 hover:bg-red-500/10' : 'border-emerald-500/30 text-emerald-300 hover:bg-emerald-500/10' }}">
                                                        {{ $customer->is_active ? 'Desativar' : 'Ativar' }}
                                                    </button>
                                                </form>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $customers->links('components.pagination') }}
            @endif
        </div>
    </div>
@endsection
