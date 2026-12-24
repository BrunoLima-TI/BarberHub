@extends('layouts.app')

@section('title', 'Serviço')
@section('subtitle', $service->name)

@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('services.index') }}" class="text-sm text-zinc-400 transition hover:text-gold-300">← Voltar para serviços</a>
            <div class="flex flex-wrap gap-2">
                @can('update', $service)
                    <a href="{{ route('services.edit', $service) }}"
                       class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                        Editar
                    </a>
                    <form method="POST" action="{{ route('services.status', $service) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="is_active" value="{{ $service->is_active ? '0' : '1' }}">
                        <button type="submit" class="inline-flex items-center justify-center rounded-lg border px-4 py-2 text-sm font-medium transition {{ $service->is_active ? 'border-red-500/30 text-red-300 hover:bg-red-500/10' : 'border-emerald-500/30 text-emerald-300 hover:bg-emerald-500/10' }}">
                            {{ $service->is_active ? 'Desativar' : 'Ativar' }}
                        </button>
                    </form>
                @endcan
            </div>
        </div>

        <section class="rounded-xl border border-ink-700 bg-ink-900 p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-white">{{ $service->name }}</h2>
                    <p class="mt-1 text-sm text-zinc-400">Cadastrado em {{ $service->created_at?->format('d/m/Y H:i') }}</p>
                </div>
                <x-badge :variant="$service->is_active ? 'success' : 'muted'">
                    {{ $service->is_active ? 'Ativo' : 'Inativo' }}
                </x-badge>
            </div>

            <dl class="mt-6 grid gap-4 border-t border-ink-800 pt-6 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Preço</dt>
                    <dd class="mt-1 text-lg font-semibold text-gold-300">R$ {{ number_format((float) $service->price, 2, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Duração</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $service->duration_minutes }} minutos</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Última atualização</dt>
                    <dd class="mt-1 text-sm text-zinc-100">{{ $service->updated_at?->format('d/m/Y H:i') }}</dd>
                </div>
            </dl>

            <div class="mt-6 border-t border-ink-800 pt-6">
                <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Descrição</dt>
                <dd class="mt-2 whitespace-pre-line text-sm text-zinc-200">{{ $service->description ?: 'Nenhuma descrição cadastrada.' }}</dd>
            </div>
        </section>
    </div>
@endsection
