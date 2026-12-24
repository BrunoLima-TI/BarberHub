@props(['label', 'value', 'hint' => null])

<div class="rounded-xl border border-ink-700 bg-ink-900 p-5">
    <p class="text-sm font-medium text-zinc-400">{{ $label }}</p>
    <p class="mt-2 text-2xl font-semibold tracking-tight text-white">{{ $value }}</p>
    @if ($hint)
        <p class="mt-1 text-xs text-zinc-500">{{ $hint }}</p>
    @endif
</div>
