@props([
    'categories' => collect(),
])

@if ($categories->isNotEmpty())
    <section aria-labelledby="categories-heading" class="border-b border-divider bg-alabaster py-14 sm:py-18 lg:py-22">
        <div class="editorial-container space-y-9">
            <div class="flex flex-wrap items-end justify-between gap-4" data-anim="reveal-up">
                <x-ui.section-heading
                    id="categories-heading"
                    eyebrow="Coleções"
                    title="Navegue por Categoria"
                    subtitle="Peças desenhadas para uso solo ou sobreposição em Prata 925 legítima."
                />

                <a
                    href="{{ route('products.index') }}"
                    class="inline-flex min-h-[44px] items-center gap-1.5 text-xs font-medium uppercase tracking-[0.16em] text-ink underline decoration-silver underline-offset-4 transition-colors duration-200 hover:decoration-ink"
                >
                    <span>Ver catálogo</span>
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12h14" />
                        <path d="m12 5 7 7-7 7" />
                    </svg>
                </a>
            </div>

            {{-- Mobile: carrossel horizontal nativo com snap; Desktop: vitrine equilibrada em colunas --}}
            <div
                data-anim="reveal-grid"
                class="no-scrollbar -mx-4 flex snap-x snap-mandatory gap-3.5 overflow-x-auto px-4 pb-2 md:mx-0 md:grid md:grid-cols-3 md:gap-5 md:overflow-visible md:px-0 lg:grid-cols-5"
            >
                @foreach ($categories as $index => $category)
                    <a
                        data-anim-item
                        href="{{ route('products.index', ['categoria' => $category->slug]) }}"
                        class="group flex min-h-[148px] min-w-[216px] shrink-0 snap-start flex-col justify-between border-t-2 border-ink/20 bg-surface p-5 shadow-[var(--shadow-editorial-card)] transition-colors duration-200 [@media(hover:hover)_and_(pointer:fine)]:hover:border-ink [@media(hover:hover)_and_(pointer:fine)]:hover:bg-linen/50 md:min-h-[176px] md:min-w-0"
                    >
                        <div class="flex items-center justify-between text-[11px] font-medium uppercase tracking-[0.18em] text-graphite">
                            <span class="price-tabular">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                            <svg class="h-4 w-4 text-graphite transition-transform duration-200 [@media(hover:hover)_and_(pointer:fine)]:group-hover:translate-x-0.5 [@media(hover:hover)_and_(pointer:fine)]:group-hover:text-ink" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M7 17 17 7" />
                                <path d="M7 7h10v10" />
                            </svg>
                        </div>

                        <div class="mt-6 space-y-1.5">
                            <h3 class="font-display text-xl font-normal text-ink break-words">
                                {{ $category->name }}
                            </h3>
                            @if ($category->description)
                                <p class="line-clamp-2 text-xs leading-relaxed text-graphite">
                                    {{ $category->description }}
                                </p>
                            @endif
                            @if (isset($category->products_count))
                                <p class="price-tabular pt-1 text-[11px] font-medium uppercase tracking-[0.14em] text-ink/75">
                                    {{ $category->products_count }} {{ (int) $category->products_count === 1 ? 'peça' : 'peças' }}
                                </p>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
