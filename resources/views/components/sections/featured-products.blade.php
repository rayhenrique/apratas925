@props([
    'products' => collect(),
])

<section
    id="destaques"
    aria-labelledby="featured-heading"
    class="border-b border-divider bg-alabaster py-12 sm:py-16 lg:py-20"
>
    <div class="editorial-container space-y-8 sm:space-y-10">
        <div
            data-anim="reveal-up"
            class="flex flex-wrap items-end justify-between gap-4"
        >
            <x-ui.section-heading
                id="featured-heading"
                eyebrow="Curadoria em Destaque"
                title="Peças selecionadas em Prata 925"
                subtitle="Modelagem minimalista, acabamento polido e estoque verificado por numeração para entrega com frete grátis."
            />

            <a
                href="{{ route('products.index') }}"
                class="group inline-flex min-h-[44px] items-center gap-1.5 text-xs font-medium uppercase tracking-[0.16em] text-ink underline decoration-silver underline-offset-4 transition-colors duration-200 hover:decoration-ink"
            >
                <span>Explorar catálogo</span>
                <svg
                    class="h-4 w-4 transition-transform duration-200 [@media(hover:hover)_and_(pointer:fine)]:group-hover:translate-x-0.5"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.25"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M5 12h14" />
                    <path d="m12 5 7 7-7 7" />
                </svg>
            </a>
        </div>

        @if ($products->isEmpty())
            <div class="rounded-[4px] border border-hairline bg-surface px-6 py-12 text-center sm:px-10 sm:py-14">
                <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
                    Curadoria
                </p>
                <h3 class="mt-2 font-display text-2xl font-normal text-ink">
                    Novas peças em preparação
                </h3>
                <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-graphite">
                    No momento não há joias em destaque publicadas. Explore o catálogo completo para conferir as peças disponíveis em Prata 925.
                </p>
                <div class="mt-6">
                    <x-ui.button :href="route('products.index')" variant="primary">
                        Ver catálogo completo
                    </x-ui.button>
                </div>
            </div>
        @else
            <div
                data-anim="reveal-grid"
                class="grid grid-cols-2 gap-x-3.5 gap-y-7 sm:gap-x-6 sm:gap-y-10 md:grid-cols-3 lg:grid-cols-4 lg:gap-x-7 lg:gap-y-12"
            >
                @foreach ($products as $product)
                    <div data-anim-item class="min-w-0">
                        <x-product-card :product="$product" />
                    </div>
                @endforeach
            </div>

            <div class="pt-4 text-center sm:pt-6">
                <x-ui.button :href="route('products.index')" variant="secondary" size="lg">
                    Ver todas as peças
                </x-ui.button>
            </div>
        @endif
    </div>
</section>
