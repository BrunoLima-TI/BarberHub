@props([
    'name',
    'label',
    'value' => null,
    'required' => false,
    'rows' => 4,
    'placeholder' => null,
])

@php
    $id = $attributes->get('id', $name);
    $hasError = $errors->has($name);
@endphp

<div class="space-y-1.5">
    <label for="{{ $id }}" class="block text-sm font-medium text-zinc-300">
        {{ $label }}
        @if ($required)
            <span class="text-gold-400" aria-hidden="true">*</span>
        @endif
    </label>

    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @if ($placeholder) placeholder="{{ $placeholder }}" @endif
        @if ($required) required @endif
        @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror
        {{ $attributes->merge([
            'class' => 'block w-full rounded-lg border bg-ink-900 px-3.5 py-2.5 text-sm text-zinc-100 placeholder:text-zinc-500 transition focus:outline-none focus:ring-2 focus:ring-gold-400/60 '
                . ($hasError ? 'border-red-500/70' : 'border-ink-600 hover:border-ink-600/80'),
        ]) }}
    >{{ old($name, $value) }}</textarea>

    @error($name)
        <p id="{{ $id }}-error" class="text-sm text-red-400">{{ $message }}</p>
    @enderror
</div>
