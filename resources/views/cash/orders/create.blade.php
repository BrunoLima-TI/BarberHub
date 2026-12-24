@extends('layouts.app')

@section('title', 'REGISTRAR GANHO')
@section('subtitle', ($activeCompany?->name ?? 'Barbearia') . ' · Fluxo rápido de balcão')

@section('content')
    @php
        $generalErrors = collect($errors->getBag('default')->messages())
            ->except(['barber_id', 'customer_id', 'notes'])
            ->flatten();
        $split = (bool) old('split_payment');
        $oldServices = array_map('intval', (array) old('services', []));
        $oldMethod = (string) old('payments.0.method', '');
        $oldMethodIsCard = in_array($oldMethod, ['credit_card', 'debit_card'], true);
        $oldPaymentKind = $oldMethod === 'pix' ? 'pix' : ($oldMethod === 'cash' ? 'cash' : ($oldMethodIsCard ? 'card' : ''));
        $oldCardType = $oldMethodIsCard ? $oldMethod : 'credit_card';
        $fixedTotal = $appointment ? (float) $appointment->price : null;
        $defaultSingleAmount = $appointment ? number_format((float) $appointment->price, 2, ',', '.') : '';
        $singleAmount = old('payments.0.amount', $defaultSingleAmount);
        $idempotencyKey = old('idempotency_key', (string) \Illuminate\Support\Str::uuid());
        $initialTotal = $fixedTotal ?? 0;
        $initialCount = $appointment ? 1 : 0;
        $initialPaymentLabel = $oldPaymentKind === 'pix'
            ? 'Pix'
            : ($oldPaymentKind === 'cash'
                ? 'Dinheiro'
                : ($oldPaymentKind === 'card'
                    ? ($oldCardType === 'debit_card' ? 'Cartão de débito' : 'Cartão de crédito')
                    : 'Não selecionado'));
    @endphp

    <div class="space-y-6">
        <a href="{{ $appointment ? route('appointments.show', $appointment) : route('cash.index') }}" class="text-sm text-zinc-400 transition hover:text-gold-300">
            ← {{ $appointment ? 'Voltar para o agendamento' : 'Voltar para o caixa' }}
        </a>

        @if ($generalErrors->isNotEmpty())
            <x-alert type="error">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($generalErrors as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </x-alert>
        @endif

        @if (! $appointment && $availableAppointments->isNotEmpty())
            <form method="GET" action="{{ route('cash.orders.create') }}" class="flex flex-col gap-3 rounded-xl border border-ink-700 bg-ink-900 p-4 sm:flex-row sm:items-end">
                <div class="flex-1">
                    <label for="link-appointment" class="block text-sm font-medium text-zinc-300">Vincular agendamento existente (opcional)</label>
                    <select id="link-appointment" name="appointment_id"
                            class="mt-1.5 block w-full rounded-lg border border-ink-600 bg-ink-900 px-3.5 py-2.5 text-sm text-zinc-100 focus:outline-none focus:ring-2 focus:ring-gold-400/60">
                        <option value="">Selecione um agendamento futuro...</option>
                        @foreach ($availableAppointments as $available)
                            <option value="{{ $available->id }}">
                                {{ $available->starts_at?->format('d/m H:i') }} · {{ $available->customer?->name ?? 'Cliente' }} · {{ $available->barber?->name ?? 'Barbeiro' }} · {{ $available->service?->name ?? 'Serviço' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="inline-flex items-center justify-center rounded-lg border border-ink-600 bg-ink-800 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:bg-ink-700">
                    Carregar agendamento
                </button>
            </form>
        @endif

        <form method="POST"
              action="{{ $appointment ? route('cash.appointments.conclude', $appointment) : route('cash.orders.store') }}"
              class="space-y-6"
              data-pdv-form
              data-fixed-total="{{ $fixedTotal !== null ? number_format($fixedTotal, 2, '.', '') : '' }}"
              data-fixed-count="{{ $appointment ? '1' : '' }}"
              data-fixed-name="{{ $appointment?->service?->name ?? '' }}"
              novalidate>
            @csrf
            @if (! $appointment)
                <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
            @endif

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="space-y-5 lg:col-span-2">
                    @if ($appointment)
                        <section class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-widest text-gold-400/80">Agendamento vinculado</p>
                                    <h2 class="mt-1 text-lg font-semibold text-white">Concluir agendamento</h2>
                                    <p class="mt-1 text-sm text-zinc-400">
                                        {{ $appointment->starts_at?->format('d/m/Y H:i') }} – {{ $appointment->ends_at?->format('H:i') }}
                                    </p>
                                </div>
                                <x-badge variant="gold">{{ $appointment->status->label() }}</x-badge>
                            </div>

                            <dl class="mt-5 grid gap-4 border-t border-ink-800 pt-5 sm:grid-cols-2">
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Cliente</dt>
                                    <dd class="mt-1 text-sm text-zinc-100">{{ $appointment->customer?->name ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Barbeiro</dt>
                                    <dd class="mt-1 text-sm text-zinc-100">{{ $appointment->barber?->name ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Serviço</dt>
                                    <dd class="mt-1 text-sm text-zinc-100">{{ $appointment->service?->name ?? '—' }} · {{ $appointment->duration_minutes }} min</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Valor contratado</dt>
                                    <dd class="mt-1 text-lg font-semibold text-gold-300">R$ {{ number_format((float) $appointment->price, 2, ',', '.') }}</dd>
                                </div>
                            </dl>
                        </section>
                    @else
                        <section class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                            <p class="text-xs font-semibold uppercase tracking-widest text-gold-400/80">Novo atendimento</p>
                            <h2 class="mt-1 text-lg font-semibold text-white">Quem atendeu</h2>

                            @if ($isBarber)
                                <div class="mt-4 flex items-center justify-between gap-3 rounded-xl border border-gold-400/40 bg-gold-400/10 px-4 py-3">
                                    <div>
                                        <p class="text-sm font-semibold text-white">{{ $ownBarber?->name }}</p>
                                        <p class="text-xs text-zinc-400">Atendimento registrado automaticamente para você.</p>
                                    </div>
                                    <x-badge variant="gold">Você</x-badge>
                                </div>
                            @else
                                @if ($barbers->isEmpty())
                                    <div class="mt-4 space-y-2">
                                        <x-alert type="warning">Nenhum barbeiro ativo cadastrado.</x-alert>
                                        <p class="text-sm text-zinc-400">
                                            @if ($hasInactiveBarbers ?? false)
                                                Existem barbeiros inativos na empresa. Ative um profissional para que ele apareça aqui.
                                            @else
                                                Cadastre um profissional para que ele apareça aqui.
                                            @endif
                                            <a href="{{ route('barbers.index') }}" class="font-medium text-gold-300 underline hover:text-gold-200">Ir para Barbeiros</a>
                                        </p>
                                    </div>
                                @else
                                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                                        @foreach ($barbers as $barber)
                                            <label class="cursor-pointer">
                                                <input type="radio" name="barber_id" value="{{ $barber->id }}" class="peer sr-only" @checked((string) old('barber_id') === (string) $barber->id) required>
                                                <span class="flex items-center justify-between gap-3 rounded-xl border border-ink-700 bg-ink-850 px-4 py-3 text-sm font-medium text-zinc-200 transition hover:border-gold-400/50 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-400/70 peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-ink-900 peer-checked:border-gold-400 peer-checked:bg-gold-400/10 peer-checked:text-gold-300">
                                                    {{ $barber->name }}
                                                    <span class="text-xs text-zinc-500 peer-checked:text-gold-300">Selecionar</span>
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                @endif
                                @error('barber_id')
                                    <p class="mt-2 text-sm text-red-400">{{ $message }}</p>
                                @enderror
                            @endif
                        </section>

                        <section class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                            <h2 class="text-lg font-semibold text-white">Cliente</h2>
                            <p class="mt-1 text-sm text-zinc-400">Opcional — deixe em branco para atendimento sem cadastro.</p>
                            <div class="mt-4">
                                <x-select name="customer_id" label="Cliente (opcional)">
                                    <option value="">Sem cliente</option>
                                    @foreach ($customers as $customer)
                                        <option value="{{ $customer->id }}" @selected((string) old('customer_id') === (string) $customer->id)>{{ $customer->name }} — {{ $customer->phone }}</option>
                                    @endforeach
                                </x-select>
                            </div>
                        </section>

                        <section class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                            <h2 class="text-lg font-semibold text-white">Serviços</h2>
                            <p class="mt-1 text-sm text-zinc-400">Toque em um ou mais serviços para adicionar ao atendimento.</p>

                            @if ($services->isEmpty())
                                <div class="mt-4">
                                    <x-alert type="warning">Nenhum serviço ativo disponível para registro no momento.</x-alert>
                                </div>
                            @else
                                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                                    @foreach ($services as $service)
                                        <label class="cursor-pointer">
                                            <input type="checkbox" name="services[]" value="{{ $service->id }}"
                                                   class="peer sr-only"
                                                   data-service-checkbox
                                                   data-price="{{ number_format((float) $service->price, 2, '.', '') }}"
                                                   data-name="{{ $service->name }}"
                                                   @checked(in_array($service->id, $oldServices, true))>
                                            <span class="flex items-center justify-between gap-3 rounded-xl border border-ink-700 bg-ink-850 px-4 py-3 text-sm transition hover:border-gold-400/50 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-400/70 peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-ink-900 peer-checked:border-gold-400 peer-checked:bg-gold-400/10">
                                                <span class="font-medium text-zinc-100">+ {{ $service->name }}</span>
                                                <span class="whitespace-nowrap font-semibold text-gold-300">R$ {{ number_format((float) $service->price, 2, ',', '.') }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                        </section>
                    @endif

                    <section class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                        <h2 class="text-lg font-semibold text-white">Pagamento</h2>
                        <p class="mt-1 text-sm text-zinc-400">Escolha a forma de pagamento e confirme o atendimento.</p>

                        <label class="mt-4 flex items-center gap-2 text-sm text-zinc-300">
                            <input type="checkbox" name="split_payment" value="1" data-split-toggle @checked($split)
                                   class="h-4 w-4 rounded border-ink-600 bg-ink-900 text-gold-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-400/70 focus-visible:ring-offset-2 focus-visible:ring-offset-ink-900">
                            Dividir pagamento
                        </label>

                        <div class="{{ $split ? 'hidden' : '' }} mt-4 space-y-4" data-single-payment>
                            <div class="grid gap-3 sm:grid-cols-3">
                                @foreach (['pix' => 'Pix', 'cash' => 'Dinheiro', 'card' => 'Cartão'] as $kindValue => $kindLabel)
                                    <label class="cursor-pointer">
                                        <input type="radio" name="payment_kind" value="{{ $kindValue }}" class="peer sr-only" data-payment-kind @checked($oldPaymentKind === $kindValue) @disabled($split)>
                                        <span class="flex items-center justify-center rounded-xl border border-ink-700 bg-ink-850 px-4 py-3 text-sm font-medium text-zinc-200 transition hover:border-gold-400/50 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-400/70 peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-ink-900 peer-checked:border-gold-400 peer-checked:bg-gold-400/10 peer-checked:text-gold-300">
                                            {{ $kindLabel }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>

                            <div class="{{ $oldPaymentKind === 'card' ? '' : 'hidden' }} grid gap-3 sm:grid-cols-2" data-card-types>
                                <label class="cursor-pointer">
                                    <input type="radio" name="card_type" value="credit_card" class="peer sr-only" data-card-type @checked($oldCardType === 'credit_card') @disabled($split)>
                                    <span class="flex items-center justify-center rounded-xl border border-ink-700 bg-ink-850 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:border-gold-400/50 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-400/70 peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-ink-900 peer-checked:border-gold-400 peer-checked:bg-gold-400/10 peer-checked:text-gold-300">
                                        Cartão de crédito
                                    </span>
                                </label>
                                <label class="cursor-pointer">
                                    <input type="radio" name="card_type" value="debit_card" class="peer sr-only" data-card-type @checked($oldCardType === 'debit_card') @disabled($split)>
                                    <span class="flex items-center justify-center rounded-xl border border-ink-700 bg-ink-850 px-4 py-2.5 text-sm font-medium text-zinc-200 transition hover:border-gold-400/50 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-400/70 peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-ink-900 peer-checked:border-gold-400 peer-checked:bg-gold-400/10 peer-checked:text-gold-300">
                                        Cartão de débito
                                    </span>
                                </label>
                            </div>

                            <input type="hidden" name="payments[0][method]" value="{{ $oldMethod }}" data-single-method @disabled($split)>

                            <div>
                                <label for="single-amount" class="block text-sm font-medium text-zinc-300">Valor (calculado automaticamente)</label>
                                <input id="single-amount" name="payments[0][amount]" type="text" readonly data-single-amount
                                       value="{{ $singleAmount }}" @disabled($split)
                                       placeholder="Selecione os serviços"
                                       class="mt-1.5 block w-full cursor-not-allowed rounded-lg border border-ink-700 bg-ink-850 px-3.5 py-2.5 text-sm text-zinc-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-400/70">
                            </div>
                        </div>

                        <div class="{{ $split ? '' : 'hidden' }} mt-4 space-y-3" data-split-payments>
                            <p class="text-xs text-zinc-500">Informe uma ou mais formas de pagamento. A soma deve ser igual ao total do atendimento.</p>
                            @for ($i = 0; $i < 4; $i++)
                                @php
                                    $splitMethod = old("payments.{$i}.method", '');
                                    $splitAmount = old("payments.{$i}.amount", '');
                                @endphp
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <label class="sr-only" for="payment-method-{{ $i }}">Forma de pagamento {{ $i + 1 }}</label>
                                    <select id="payment-method-{{ $i }}" name="payments[{{ $i }}][method]" @disabled(! $split)
                                            class="block w-full rounded-lg border border-ink-600 bg-ink-900 px-3.5 py-2.5 text-sm text-zinc-100 focus:outline-none focus:ring-2 focus:ring-gold-400/60">
                                        <option value="">Forma de pagamento</option>
                                        @foreach ($paymentMethods as $method)
                                            <option value="{{ $method->value }}" @selected($splitMethod === $method->value)>{{ $method->label() }}</option>
                                        @endforeach
                                    </select>
                                    <label class="sr-only" for="payment-amount-{{ $i }}">Valor {{ $i + 1 }}</label>
                                    <input id="payment-amount-{{ $i }}" name="payments[{{ $i }}][amount]" type="text" inputmode="decimal" value="{{ $splitAmount }}" @disabled(! $split) placeholder="Valor (ex.: 45,00)"
                                           class="block w-full rounded-lg border border-ink-600 bg-ink-900 px-3.5 py-2.5 text-sm text-zinc-100 placeholder:text-zinc-500 focus:outline-none focus:ring-2 focus:ring-gold-400/60">
                                </div>
                            @endfor
                        </div>
                    </section>

                    @if (! $appointment)
                        <section class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                            <h2 class="text-lg font-semibold text-white">Serviços selecionados</h2>
                            <div class="mt-3 space-y-2" data-selected-services>
                                <p class="text-sm text-zinc-500">Nenhum serviço selecionado.</p>
                            </div>
                        </section>
                    @endif

                    <section class="rounded-xl border border-ink-700 bg-ink-900 p-5">
                        <x-textarea name="notes" label="Observações (opcional)" placeholder="Informações adicionais sobre o atendimento" />
                    </section>
                </div>

                <aside class="lg:col-span-1">
                    <div class="space-y-4 rounded-xl border border-ink-700 bg-ink-900 p-5 lg:sticky lg:top-24">
                        <div>
                            <h2 class="text-base font-semibold text-white">Resumo financeiro</h2>
                            <p class="mt-1 text-xs text-zinc-500">O valor final é recalculado e validado no servidor.</p>
                        </div>

                        <dl class="space-y-2.5 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-zinc-400">Serviços selecionados</dt>
                                <dd class="font-medium text-zinc-100" data-summary-count>{{ $initialCount }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-zinc-400">Subtotal</dt>
                                <dd class="font-medium text-zinc-100" data-summary-subtotal>R$ {{ number_format($initialTotal, 2, ',', '.') }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-zinc-400">Forma de pagamento</dt>
                                <dd class="font-medium text-zinc-100" data-summary-payment>{{ $initialPaymentLabel }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 border-t border-ink-800 pt-3 text-base">
                                <dt class="font-semibold text-white">Total</dt>
                                <dd class="font-semibold text-gold-300" data-summary-total>R$ {{ number_format($initialTotal, 2, ',', '.') }}</dd>
                            </div>
                        </dl>

                        <p class="text-xs text-zinc-500">Descontos e comissões não estão disponíveis nesta etapa.</p>

                        <x-button type="submit" class="w-full" data-pdv-submit>Confirmar atendimento</x-button>
                    </div>
                </aside>
            </div>
        </form>
    </div>
@endsection
