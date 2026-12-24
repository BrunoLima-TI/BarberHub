@props(['variant' => 'neutral'])

@php
    $variants = [
        'neutral' => 'border-ink-600 bg-ink-800 text-zinc-300',
        'gold' => 'border-gold-400/40 bg-gold-400/10 text-gold-300',
        'success' => 'border-emerald-500/40 bg-emerald-500/10 text-emerald-300',
        'muted' => 'border-ink-700 bg-ink-900 text-zinc-500',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-medium ' . ($variants[$variant] ?? $variants['neutral'])]) }}>
    {{ $slot }}
</span>
