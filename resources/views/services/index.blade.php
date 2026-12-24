@extends('layouts.app')

@section('title', 'Serviços')
@section('subtitle', 'Catálogo da ' . $activeCompany?->name)

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-white">Serviços</h2>
                <p class="text-sm text-zinc-400">Gerencie os serviços oferecidos pela empresa ativa.</p>
            </div>
            @can('create', App\Models\Service::class)
                <a href="{{ route('services.create') }}"
                   class="inline-flex items-center justify-center gap-2 rounded-lg bg-gold-400 px-4 py-2.5 text-sm font-semibold text-ink-950 transition hover:bg-gold-300">
                    + Novo serviço
                </a>
            @endcan
        </div>

        <form method="GET" action="{{ route('services.index') }}" class="rounded-xl border border-ink-700 bg-ink-900 p-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
                <div class="lg:col-span-2">
                    <x-input name="search" label="Buscar por nome" :value="$filters['search']" placeholder="Digite o nome do serviço" />
                </div>
                <x-select name="status" label="Status">
                    <option value="" @selected($filters['status'] === '')>Todos</option>
                    <option value="active" @selected($filters['status'] === 'active')>Ativos</option>
                    <option value="inactive" @selected($filters['status'] === 'inactive')>Inativos</option>
                </x-select>
                <x-select name="sort" label="Ordenar por">
                    <option value="name_asc" @selected($filters['sort'] === 'name_asc')>Nome (A–Z)</option>
                    <option value="name_desc" @selected($filters['sort'] === 'name_desc')>Nome (Z–A)</option>
                    <option value="price_asc" @selected($filters['sort'] === 'price_asc')>Menor preço</option>
                    <option value="price_desc" @selected($filters['sort'] === 'price_desc')>Maior preço</option>
                    <option value="duration_asc" @selected($filters['sort'] === 'duration_asc')>Menor duração</option>
                    <option value="duration_desc" @selected($filters['sort'] === 'duration_desc')>Maior duração</option>
                    <option value="created_desc" @selected($filters['sort'] === 'created_desc')>Mais recentes</option>
                </x-select>
                <div class="flex gap-2">
                    <x-button type="submit" class="flex-1">Filtrar</x-button>
                    @if ($filters['search'] !== '' || $filters['status'] !== '' || $filters['sort'] !== 'name_asc')
                        <a href="{{ route('services.index') }}"
                           class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                            Limpar
                        </a>
                    @endif
                </div>
            </div>
        </form>

        <div class="overflow-hidden rounded-xl border border-ink-700 bg-ink-900">
            @if ($services->isEmpty())
                <div class="p-6">
                    <x-empty-state
                        title="Nenhum serviço encontrado"
                        :description="$filters['search'] !== '' || $filters['status'] !== '' ? 'Ajuste a busca ou os filtros para encontrar serviços.' : 'Cadastre o primeiro serviço do catálogo da sua barbearia.'"
                    />
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-ink-800 text-sm">
                        <thead class="bg-ink-850 text-left text-xs uppercase tracking-wider text-zinc-400">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">Serviço</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Preço</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Duração</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Cadastro</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-800">
                            @foreach ($services as $service)
                                <tr class="hover:bg-ink-850/60">
                                    <td class="px-4 py-3">
                                        <a href="{{ route('services.show', $service) }}" class="font-medium text-white hover:text-gold-300">{{ $service->name }}</a>
                                        @if ($service->description)
                                            <p class="mt-0.5 max-w-xs truncate text-xs text-zinc-500">{{ $service->description }}</p>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-medium text-gold-300">
                                        R$ {{ number_format((float) $service->price, 2, ',', '.') }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ $service->duration_minutes }} min</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <x-badge :variant="$service->is_active ? 'success' : 'muted'">
                                            {{ $service->is_active ? 'Ativo' : 'Inativo' }}
                                        </x-badge>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-zinc-400">{{ $service->created_at?->format('d/m/Y') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-2">
                                            <a href="{{ route('services.show', $service) }}" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Ver</a>
                                            @can('update', $service)
                                                <a href="{{ route('services.edit', $service) }}" class="rounded-md border border-ink-700 px-2.5 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Editar</a>
                                                <form method="POST" action="{{ route('services.status', $service) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="is_active" value="{{ $service->is_active ? '0' : '1' }}">
                                                    <button type="submit" class="rounded-md border px-2.5 py-1.5 text-xs transition {{ $service->is_active ? 'border-red-500/30 text-red-300 hover:bg-red-500/10' : 'border-emerald-500/30 text-emerald-300 hover:bg-emerald-500/10' }}">
                                                        {{ $service->is_active ? 'Desativar' : 'Ativar' }}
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

                {{ $services->links('components.pagination') }}
            @endif
        </div>
    </div>
@endsection
