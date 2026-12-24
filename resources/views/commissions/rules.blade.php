@extends('layouts.app')

@section('title', 'Regras de comissão')
@section('subtitle', 'Configuração da ' . $activeCompany?->name)

@section('content')
    <div class="mx-auto max-w-4xl space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('commissions.index') }}" class="text-sm text-zinc-400 transition hover:text-gold-300">← Voltar para comissões</a>
        </div>

        @if ($errors->any())
            <x-alert type="error">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </x-alert>
        @endif

        <div class="rounded-xl border border-ink-700 bg-ink-900 p-4 text-sm text-zinc-300">
            <p class="font-medium text-white">Como funciona</p>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-zinc-400">
                <li>Precedência: regra específica <strong>ativa</strong> do barbeiro → regra padrão <strong>ativa</strong> da empresa → sem comissão.</li>
                <li>Percentual 0% (ou ausência de regra) significa sem comissão para novos atendimentos.</li>
                <li>As alterações valem somente para atendimentos futuros; comissões já geradas preservam o snapshot da regra aplicada.</li>
                <li>A comissão é calculada por item de atendimento sobre o preço snapshot do serviço, com arredondamento em centavos.</li>
            </ul>
        </div>

        <section class="rounded-xl border border-ink-700 bg-ink-900 p-6">
            <h2 class="text-lg font-semibold text-white">Regra padrão da empresa</h2>
            <p class="mt-1 text-sm text-zinc-400">Aplicada a barbeiros sem regra específica ativa.</p>

            <form method="POST" action="{{ route('commissions.rules.default') }}" class="mt-4 grid gap-4 sm:grid-cols-3 sm:items-end" novalidate>
                @csrf
                @method('PUT')
                <x-input name="percentage" label="Percentual (%)" required inputmode="decimal"
                         :value="old('percentage', $defaultRule ? number_format((float) $defaultRule->percentage, 2, ',', '.') : '')"
                         placeholder="Ex.: 40,00" />
                <x-select name="is_active" label="Status">
                    <option value="1" @selected((string) old('is_active', $defaultRule?->is_active === false ? '0' : '1') === '1')>Ativa</option>
                    <option value="0" @selected((string) old('is_active', $defaultRule?->is_active === false ? '0' : '1') === '0')>Inativa</option>
                </x-select>
                <x-button type="submit">Salvar regra padrão</x-button>
            </form>
        </section>

        <section class="rounded-xl border border-ink-700 bg-ink-900 p-6">
            <h2 class="text-lg font-semibold text-white">Regra específica por barbeiro</h2>
            <p class="mt-1 text-sm text-zinc-400">Deixe o percentual em branco para não ter regra específica ativa (o barbeiro passa a usar a regra padrão).</p>

            @if ($barbers->isEmpty())
                <div class="mt-4">
                    <x-empty-state title="Nenhum barbeiro cadastrado" description="Cadastre barbeiros para configurar regras específicas." />
                </div>
            @else
                <div class="mt-4 space-y-3">
                    @foreach ($barbers as $barber)
                        @php
                            $rule = $barberRules->get($barber->id);
                        @endphp
                        <form method="POST" action="{{ route('commissions.rules.barber', $barber) }}"
                              class="grid gap-3 rounded-xl border border-ink-800 bg-ink-850 p-4 sm:grid-cols-4 sm:items-end" novalidate>
                            @csrf
                            @method('PUT')
                            <div class="sm:col-span-1">
                                <p class="text-sm font-medium text-zinc-100">{{ $barber->name }}</p>
                                <p class="text-xs text-zinc-500">{{ $barber->is_active ? 'Ativo' : 'Inativo' }}</p>
                            </div>
                            <x-input name="percentage" :id="'percentage-'.$barber->id" label="Percentual (%)" inputmode="decimal"
                                     :value="old('percentage', $rule ? number_format((float) $rule->percentage, 2, ',', '.') : '')"
                                     placeholder="Em branco = padrão" />
                            <x-select name="is_active" :id="'is-active-'.$barber->id" label="Status">
                                <option value="1" @selected((string) old('is_active', $rule?->is_active === false ? '0' : '1') === '1')>Ativa</option>
                                <option value="0" @selected((string) old('is_active', $rule?->is_active === false ? '0' : '1') === '0')>Inativa</option>
                            </x-select>
                            <x-button type="submit" variant="secondary">Salvar</x-button>
                        </form>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endsection
