@props(['class' => 'h-8 w-8'])

<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <rect x="1.5" y="1.5" width="29" height="29" rx="8" stroke="currentColor" stroke-width="1.5" />
    <path d="M10 21.5L21.5 10M10 10l11.5 11.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
    <circle cx="9" cy="23" r="2.4" stroke="currentColor" stroke-width="1.6" />
    <circle cx="9" cy="9" r="2.4" stroke="currentColor" stroke-width="1.6" />
</svg>
