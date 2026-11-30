@props(['products' => collect()])

<section id="destaques" aria-labelledby="featured-heading" class="border-b border-divider bg-alabaster py-12 sm:py-16">
    <div class="editorial-container space-y-7">
        <div data-anim="reveal-up" class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
            <x-ui.section-heading id="featured-heading" title="Joias em destaque" />
            <a href="{{ route('products.index') }}" class="inline-flex min-h-[44px] items-center text-sm text-ink underline decoration-silver underline-offset-4 hover:decoration-ink">
                Ver todas as joias
            </a>
        </div>

        @if ($products->isEmpty())
            <p class="border-t border-divider pt-4 text-sm text-graphite">No momento, não há outras joias em destaque.</p>
        @else
            <div data-anim="reveal-grid" @class([
                'grid grid-cols-2 gap-x-3.5 gap-y-7 sm:gap-x-6 sm:gap-y-9',
                'sm:grid-cols-3' => $products->count() >= 3,
                'lg:grid-cols-4' => $products->count() >= 4,
                'max-w-md' => $products->count() === 1,
                'max-w-3xl' => $products->count() === 2,
                'max-w-5xl' => $products->count() === 3,
            ])>
                @foreach ($products as $product)
                    <div data-anim-item @class(['min-w-0', 'col-span-2 w-full max-w-xs' => $products->count() === 1])>
                        <x-product-card :product="$product" />
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>
