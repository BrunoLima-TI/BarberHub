@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Paginação" class="flex flex-col items-center justify-between gap-3 border-t border-ink-800 px-4 py-3 sm:flex-row">
        <p class="text-xs text-zinc-400">
            Mostrando
            <span class="font-medium text-zinc-200">{{ $paginator->firstItem() }}</span>
            a
            <span class="font-medium text-zinc-200">{{ $paginator->lastItem() }}</span>
            de
            <span class="font-medium text-zinc-200">{{ $paginator->total() }}</span>
            resultados
        </p>

        <div class="flex flex-wrap items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="cursor-not-allowed rounded-md border border-ink-800 px-3 py-1.5 text-xs text-zinc-600" aria-disabled="true">Anterior</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="rounded-md border border-ink-700 px-3 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Anterior</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-2 text-xs text-zinc-500">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page" class="rounded-md bg-gold-400 px-3 py-1.5 text-xs font-semibold text-ink-950">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="rounded-md border border-ink-700 px-3 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="rounded-md border border-ink-700 px-3 py-1.5 text-xs text-zinc-300 transition hover:bg-ink-800 hover:text-white">Próximo</a>
            @else
                <span class="cursor-not-allowed rounded-md border border-ink-800 px-3 py-1.5 text-xs text-zinc-600" aria-disabled="true">Próximo</span>
            @endif
        </div>
    </nav>
@endif
