@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Paginação do catálogo" class="flex flex-col gap-4 border-t border-divider pt-8 sm:flex-row sm:items-center sm:justify-between">
        <p class="price-tabular text-xs text-graphite">
            Mostrando <span class="font-medium text-ink">{{ $paginator->firstItem() }}</span>
            a <span class="font-medium text-ink">{{ $paginator->lastItem() }}</span>
            de <span class="font-medium text-ink">{{ $paginator->total() }}</span>
            {{ $paginator->total() === 1 ? 'peça' : 'peças' }}
        </p>

        {{-- Mobile: Anterior / Página atual / Próxima --}}
        <div class="flex items-center justify-between gap-3 sm:hidden">
            @if ($paginator->onFirstPage())
                <span class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline px-4 text-xs font-medium uppercase tracking-[0.14em] text-silver select-none">
                    Anterior
                </span>
            @else
                <a
                    href="{{ $paginator->previousPageUrl() }}"
                    rel="prev"
                    class="editorial-press inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-4 text-xs font-medium uppercase tracking-[0.14em] text-ink hover:border-silver hover:bg-linen"
                >
                    Anterior
                </a>
            @endif

            <span class="price-tabular text-xs text-graphite">
                Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}
            </span>

            @if ($paginator->hasMorePages())
                <a
                    href="{{ $paginator->nextPageUrl() }}"
                    rel="next"
                    class="editorial-press inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-4 text-xs font-medium uppercase tracking-[0.14em] text-ink hover:border-silver hover:bg-linen"
                >
                    Próxima
                </a>
            @else
                <span class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline px-4 text-xs font-medium uppercase tracking-[0.14em] text-silver select-none">
                    Próxima
                </span>
            @endif
        </div>

        {{-- Desktop: Paginação numerada --}}
        <div class="hidden items-center gap-1.5 sm:inline-flex">
            @if ($paginator->onFirstPage())
                <span class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline px-3.5 text-xs font-medium uppercase tracking-[0.14em] text-silver select-none" aria-disabled="true">
                    Anterior
                </span>
            @else
                <a
                    href="{{ $paginator->previousPageUrl() }}"
                    rel="prev"
                    class="editorial-press inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-3.5 text-xs font-medium uppercase tracking-[0.14em] text-ink hover:border-silver hover:bg-linen"
                >
                    Anterior
                </a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="inline-flex min-h-[44px] min-w-[36px] items-center justify-center text-xs text-graphite select-none">
                        {{ $element }}
                    </span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page === $paginator->currentPage())
                            <span
                                aria-current="page"
                                class="price-tabular inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-[4px] border border-ink bg-ink px-3 text-xs font-medium text-surface"
                            >
                                {{ $page }}
                            </span>
                        @else
                            <a
                                href="{{ $url }}"
                                aria-label="Ir para página {{ $page }}"
                                class="price-tabular editorial-press inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-[4px] border border-hairline bg-surface px-3 text-xs text-ink hover:border-silver hover:bg-linen"
                            >
                                {{ $page }}
                            </a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a
                    href="{{ $paginator->nextPageUrl() }}"
                    rel="next"
                    class="editorial-press inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-3.5 text-xs font-medium uppercase tracking-[0.14em] text-ink hover:border-silver hover:bg-linen"
                >
                    Próxima
                </a>
            @else
                <span class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline px-3.5 text-xs font-medium uppercase tracking-[0.14em] text-silver select-none" aria-disabled="true">
                    Próxima
                </span>
            @endif
        </div>
    </nav>
@endif
