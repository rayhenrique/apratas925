@props([
    'categories' => collect(),
])

@if ($categories->isNotEmpty())
    <section aria-labelledby="categories-heading" class="border-b border-divider bg-alabaster py-12 sm:py-16 lg:py-20">
        <div class="editorial-container space-y-8">
            <div class="flex flex-wrap items-end justify-between gap-4" data-anim="reveal-up">
                <x-ui.section-heading
                    id="categories-heading"
                    eyebrow="Coleções"
                    title="Navegue por Categoria"
                    subtitle="Escolha sua peça pelo estilo e encontre a numeração ideal."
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

            {{-- Mobile: carrossel horizontal nativo com snap; Desktop: grid 4–5 colunas --}}
            <div
                data-anim="reveal-grid"
                class="no-scrollbar -mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 pb-2 md:mx-0 md:grid md:grid-cols-3 md:gap-4 md:overflow-visible md:px-0 lg:grid-cols-5"
            >
                @foreach ($categories as $index => $category)
                    <a
                        data-anim-item
                        href="{{ route('products.index', ['categoria' => $category->slug]) }}"
                        class="group editorial-card-hover flex min-h-[124px] min-w-[200px] shrink-0 snap-start flex-col justify-between rounded-[4px] border border-hairline bg-surface p-5 md:min-h-[144px] md:min-w-0"
                    >
                        <div class="flex items-center justify-between text-[11px] font-medium uppercase tracking-[0.18em] text-graphite">
                            <span class="price-tabular">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                            <svg class="h-4 w-4 text-graphite transition-transform duration-200 [@media(hover:hover)_and_(pointer:fine)]:group-hover:translate-x-0.5 [@media(hover:hover)_and_(pointer:fine)]:group-hover:text-ink" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M7 17 17 7" />
                                <path d="M7 7h10v10" />
                            </svg>
                        </div>

                        <div class="mt-5 space-y-1">
                            <h3 class="font-display text-lg font-normal text-ink break-words">
                                {{ $category->name }}
                            </h3>
                            @if (isset($category->products_count))
                                <p class="price-tabular text-xs text-graphite">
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
