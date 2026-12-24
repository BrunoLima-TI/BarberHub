@extends('layouts.app')

@section('title', 'Barbeiros')
@section('subtitle', 'Equipe da ' . $activeCompany?->name)

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-white">Equipe</h2>
                <p class="text-sm text-zinc-400">Gerencie os barbeiros vinculados à empresa ativa.</p>
            </div>
            @can('create', App\Models\Barber::class)
                <a href="{{ route('barbers.create') }}"
                   class="inline-flex items-center justify-center gap-2 rounded-lg bg-gold-400 px-4 py-2.5 text-sm font-semibold text-ink-950 transition hover:bg-gold-300">
                    + Novo barbeiro
                </a>
            @endcan
        </div>

        <form method="GET" action="{{ route('barbers.index') }}" class="rounded-xl border border-ink-700 bg-ink-900 p-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                <div class="lg:col-span-2">
                    <x-input name="search" label="Buscar por nome" :value="$filters['search']" placeholder="Digite o nome do barbeiro" />
                </div>
                <x-select name="status" label="Status">
                    <option value="" @selected($filters['status'] === '')>Todos</option>
                    <option value="active" @selected($filters['status'] === 'active')>Ativos</option>
                    <option value="inactive" @selected($filters['status'] === 'inactive')>Inativos</option>
                </x-select>
                <div class="flex gap-2">
                    <x-button type="submit" class="flex-1">Filtrar</x-button>
                    @if ($filters['search'] !== '' || $filters['status'] !== '')
                        <a href="{{ route('barbers.index') }}"
                           class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                            Limpar
                        </a>
                    @endif
                </div>
            </div>
        </form>

        <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
            @if ($barbers->isEmpty())
                <div class="p-6">
                    <x-empty-state
                        title="Nenhum barbeiro encontrado"
                        :description="$filters['search'] !== '' || $filters['status'] !== '' ? 'Ajuste a busca ou os filtros para encontrar barbeiros.' : 'Cadastre o primeiro barbeiro da sua equipe para começar.'"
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
                                <th scope="col" class="px-4 py-3 font-semibold">Acesso</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Cadastro</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-800">
                            @foreach ($barbers as $barber)
                                <tr class="hover:bg-ink-850/60">
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <a href="{{ route('barbers.show', $barber) }}" class="font-medium text-white hover:text-gold-300">{{ $barber->name }}</a>
                                    </td>
                                    <td class="px-4 py-3 text-zinc-300">
                                        <div>{{ $barber->email ?: '—' }}</div>
                                        <div class="text-xs text-zinc-500">{{ $barber->phone ?: 'Sem telefone' }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <x-badge :variant="$barber->is_active ? 'success' : 'muted'">
                                            {{ $barber->is_active ? 'Ativo' : 'Inativo' }}
                                        </x-badge>
                                    </td>
                                    @php
                                        $latestInvitation = $barber->latestInvitation;
                                        $displayTimezone = $activeCompany?->timezone ?: config('app.timezone');
                                    @endphp
                                    <td class="whitespace-nowrap px-4 py-3">
                                        @if ($barber->user_id && $barber->user)
                                            <x-badge variant="success">Conta vinculada</x-badge>
                                            <p class="mt-1 text-xs text-zinc-500">{{ $barber->user->email }}</p>
                                        @elseif ($latestInvitation && $latestInvitation->status === \App\Enums\BarberInvitationStatus::Pending && ! $latestInvitation->isExpired())
                                            <x-badge variant="gold">Convite pendente</x-badge>
                                            <p class="mt-1 text-xs text-zinc-500">{{ $latestInvitation->email }}</p>
                                        @elseif ($latestInvitation && $latestInvitation->status === \App\Enums\BarberInvitationStatus::Pending && $latestInvitation->isExpired())
                                            <x-badge variant="muted">Convite expirado</x-badge>
                                            <p class="mt-1 text-xs text-zinc-500">{{ $latestInvitation->email }}</p>
                                        @else
                                            <x-badge variant="muted">Sem acesso</x-badge>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-400">{{ $barber->created_at?->timezone($displayTimezone)->format('d/m/Y') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-2">
                                            <a href="{{ route('barbers.show', $barber) }}" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Ver</a>
                                            @can('update', $barber)
                                                <a href="{{ route('barbers.show', $barber) }}#acesso" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Acesso</a>
                                                <a href="{{ route('barbers.edit', $barber) }}" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Editar</a>
                                                <form method="POST" action="{{ route('barbers.status', $barber) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="is_active" value="{{ $barber->is_active ? '0' : '1' }}">
                                                    <button type="submit" class="rounded-md border px-2.5 py-1.5 text-xs transition {{ $barber->is_active ? 'border-red-500/30 text-red-300 hover:bg-red-500/10' : 'border-emerald-500/30 text-emerald-300 hover:bg-emerald-500/10' }}">
                                                        {{ $barber->is_active ? 'Desativar' : 'Ativar' }}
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

                {{ $barbers->links('components.pagination') }}
            @endif
        </div>
    </div>
@endsection
