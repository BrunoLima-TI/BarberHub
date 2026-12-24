@props(['label' => 'Carregando...'])

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 text-sm text-zinc-400']) }} role="status">
    <svg class="h-4 w-4 animate-spin text-gold-400" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
        <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
    </svg>
    <span>{{ $label }}</span>
</span>
