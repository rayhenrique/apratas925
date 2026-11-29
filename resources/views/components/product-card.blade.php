@props([
    'product',
    'priority' => false,
])

@php
    $variants = $product->relationLoaded('variants') ? $product->getRelation('variants') : collect();
    $inStockVariants = $variants->filter(fn ($variant): bool => $variant->is_active && ! $variant->trashed() && $variant->stock_quantity > 0);
    $totalStock = (int) $inStockVariants->sum('stock_quantity');
    $isAvailable = $product->isAvailableForSale();
    $lowStockThreshold = max(1, (int) config('store.admin.low_stock_threshold', 3));

    $effectivePricesCents = $variants
        ->filter(fn ($variant): bool => $variant->is_active && ! $variant->trashed())
        ->map(function ($variant) use ($product): ?int {
            $raw = $variant->price_override !== null ? (string) $variant->price_override : (string) $product->base_price;

            try {
                return \App\Services\CartService::decimalToCents($raw);
            } catch (\InvalidArgumentException) {
                return null;
            }
        })
        ->filter(fn ($cents): bool => $cents !== null)
        ->unique()
        ->sort()
        ->values();

    $displayPrice = $effectivePricesCents->isNotEmpty()
        ? \App\Services\CartService::centsToDecimal((int) $effectivePricesCents->first())
        : (string) $product->base_price;
    $hasPriceRange = $effectivePricesCents->count() > 1;

    $imageSrc = $product->primaryImage?->publicUrl();
    $imageAlt = $product->primaryImage?->alt_text ?: "{$product->name} — Prata {$product->material_purity}";

    $topBadge = $isAvailable ? "Prata {$product->material_purity}" : 'Esgotado';
    $topBadgeVariant = $isAvailable ? 'silver' : 'sold-out';

    $variantsCount = $inStockVariants->count();
@endphp

<article {{ $attributes->merge([
    'class' => 'group editorial-card-hover flex min-w-0 flex-col rounded-[4px] border border-hairline bg-surface p-2.5 sm:p-3',
]) }}>
    <a
        href="{{ route('products.show', $product->slug) }}"
        class="block focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
        aria-label="Ver detalhes de {{ $product->name }}"
    >
        <x-ui.product-media
            :src="$imageSrc"
            :alt="$imageAlt"
            :badge="$topBadge"
            :badge-variant="$topBadgeVariant"
            :priority="$priority"
            class="[@media(hover:hover)_and_(pointer:fine)]:group-hover:[&_img]:scale-[1.02]"
        />
    </a>

    <div class="mt-3.5 flex flex-1 flex-col justify-between gap-3 px-0.5 pb-0.5">
        <div class="space-y-1.5">
            @if ($product->category)
                <p class="truncate text-[10px] font-medium uppercase tracking-[0.18em] text-graphite">
                    {{ $product->category->name }}
                </p>
            @endif

            <h3 class="line-clamp-2 font-display text-sm sm:text-[15px] font-normal leading-snug text-ink break-words">
                <a
                    href="{{ route('products.show', $product->slug) }}"
                    class="transition-colors duration-200 hover:text-graphite focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                >
                    {{ $product->name }}
                </a>
            </h3>

            @if ($isAvailable && $variantsCount > 0)
                <p class="truncate text-xs text-graphite">
                    @if ($variantsCount === 1)
                        {{ $inStockVariants->first()->label }}
                    @else
                        {{ $variantsCount }} variações disponíveis
                    @endif
                </p>
            @endif
        </div>

        <div class="space-y-2 border-t border-divider/70 pt-2.5">
            <div class="flex flex-wrap items-baseline gap-x-1.5 gap-y-0.5">
                @if ($hasPriceRange)
                    <span class="text-[11px] text-graphite">A partir de</span>
                @endif
                <x-ui.price :amount="$displayPrice" size="sm" />
            </div>

            <div class="flex items-center justify-between gap-2">
                @if (! $isAvailable)
                    <x-ui.badge variant="sold-out">Esgotado</x-ui.badge>
                @elseif ($totalStock <= $lowStockThreshold)
                    <x-ui.badge variant="low-stock">Últimas unidades</x-ui.badge>
                @else
                    <span class="text-[11px] font-medium uppercase tracking-[0.12em] text-status-available">
                        Disponível
                    </span>
                @endif

                <a
                    href="{{ route('products.show', $product->slug) }}"
                    class="inline-flex min-h-[44px] items-center text-[11px] font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 transition-colors duration-200 hover:decoration-ink"
                >
                    Ver peça
                </a>
            </div>
        </div>
    </div>
</article>
