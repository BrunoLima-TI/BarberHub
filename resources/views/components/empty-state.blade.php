@props(['title', 'description' => null])

<div class="flex flex-col items-center justify-center rounded-xl border border-dashed border-ink-600 bg-ink-900/60 px-6 py-10 text-center">
    <div class="flex h-12 w-12 items-center justify-center rounded-full border border-gold-400/30 bg-gold-400/10 text-gold-300">
        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
            <path d="M12 5v14M5 12h14" stroke-linecap="round" />
        </svg>
    </div>
    <h3 class="mt-4 text-base font-semibold text-zinc-100">{{ $title }}</h3>
    @if ($description)
        <p class="mt-1 max-w-md text-sm text-zinc-400">{{ $description }}</p>
    @endif
    @if (isset($action))
        <div class="mt-5">{{ $action }}</div>
    @endif
</div>
