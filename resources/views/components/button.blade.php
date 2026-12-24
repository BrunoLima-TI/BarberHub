@props(['type' => 'submit', 'variant' => 'primary'])

@php
    $variants = [
        'primary' => 'bg-gold-400 text-ink-950 hover:bg-gold-300 focus-visible:ring-gold-300',
        'secondary' => 'border border-ink-600 bg-ink-800 text-zinc-100 hover:bg-ink-700 focus-visible:ring-gold-400/60',
        'ghost' => 'text-zinc-300 hover:bg-ink-800 hover:text-white focus-visible:ring-gold-400/60',
    ];
@endphp

<button
    type="{{ $type }}"
    {{ $attributes->merge([
        'class' => 'inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 disabled:cursor-not-allowed disabled:opacity-60 '
            . ($variants[$variant] ?? $variants['primary']),
    ]) }}
>
    {{ $slot }}
</button>
