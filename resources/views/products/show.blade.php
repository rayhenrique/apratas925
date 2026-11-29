@extends('layouts.app')

@php
    $isAvailable = $product->isAvailableForSale();
    $initialVariant = $defaultVariantId !== null
        ? $variantOptions->firstWhere('id', $defaultVariantId)
        : $variantOptions->first();

    $initialPriceFormatted = $initialVariant['price_formatted']
        ?? ('R$ '.number_format((float) $product->base_price, 2, ',', '.'));

    $initialMaxQuantity = max(1, (int) ($initialVariant['max_quantity'] ?? 1));
    $shippingLabel = trim((string) ($storeSettings?->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));

    $pageMetaDescription = trim((string) ($product->short_description ?: $product->description))
        ?: "{$product->name} em Prata {$product->material_purity} legítima na A. Pratas 925 com {$shippingLabel}.";

    $canonicalUrl = route('products.show', $product->slug);
    $brandName = 'A. Pratas 925';

    $freeShippingSchema = [
        '@type' => 'OfferShippingDetails',
        'shippingRate' => [
            '@type' => 'MonetaryAmount',
            'value' => '0.00',
            'currency' => 'BRL',
        ],
        'shippingDestination' => [
            '@type' => 'DefinedRegion',
            'addressCountry' => 'BR',
        ],
    ];

    $schemaOffers = $variantOptions
        ->map(fn (array $variant): array => [
            '@type' => 'Offer',
            'sku' => $variant['sku'],
            'name' => "{$product->name} — {$variant['label']}",
            'priceCurrency' => 'BRL',
            'price' => $variant['price'],
            'availability' => 'https://schema.org/'.($variant['in_stock'] ? 'InStock' : 'OutOfStock'),
            'itemCondition' => 'https://schema.org/NewCondition',
            'url' => $canonicalUrl,
            'shippingDetails' => $freeShippingSchema,
        ])
        ->values()
        ->all();

    if ($schemaOffers === []) {
        $schemaOffers = [[
            '@type' => 'Offer',
            'sku' => $product->slug,
            'name' => $product->name,
            'priceCurrency' => 'BRL',
            'price' => number_format((float) $product->base_price, 2, '.', ''),
            'availability' => 'https://schema.org/OutOfStock',
            'itemCondition' => 'https://schema.org/NewCondition',
            'url' => $canonicalUrl,
            'shippingDetails' => $freeShippingSchema,
        ]];
    }

    $productSchema = [
        '@type' => 'Product',
        '@id' => $canonicalUrl.'#product',
        'name' => $product->name,
        'description' => $pageMetaDescription,
        'sku' => $initialVariant['sku'] ?? $product->slug,
        'material' => "Prata {$product->material_purity}",
        'brand' => [
            '@type' => 'Brand',
            'name' => $brandName,
        ],
        'url' => $canonicalUrl,
        'offers' => count($schemaOffers) === 1 ? $schemaOffers[0] : $schemaOffers,
    ];

    if ($product->category !== null) {
        $productSchema['category'] = $product->category->name;
    }

    if ($galleryImages->isNotEmpty()) {
        $productSchema['image'] = $galleryImages
            ->map(fn (array $img): string => url($img['url']))
            ->values()
            ->all();
    }

    $breadcrumbSchemaItems = [
        [
            '@type' => 'ListItem',
            'position' => 1,
            'name' => 'Início',
            'item' => route('home'),
        ],
        [
            '@type' => 'ListItem',
            'position' => 2,
            'name' => 'Catálogo',
            'item' => route('products.index'),
        ],
    ];

    if ($product->category !== null) {
        $breadcrumbSchemaItems[] = [
            '@type' => 'ListItem',
            'position' => 3,
            'name' => $product->category->name,
            'item' => route('products.index', ['categoria' => $product->category->slug]),
        ];
    }

    $breadcrumbSchemaItems[] = [
        '@type' => 'ListItem',
        'position' => count($breadcrumbSchemaItems) + 1,
        'name' => $product->name,
        'item' => $canonicalUrl,
    ];

    $pdpStructuredData = [
        '@context' => 'https://schema.org',
        '@graph' => [
            $productSchema,
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => $breadcrumbSchemaItems,
            ],
        ],
    ];
@endphp

@section('title', "{$product->name} — A. Pratas 925")
@section('meta_description', $pageMetaDescription)
@section('canonical', $canonicalUrl)
@section('og_type', 'product')
@if ($galleryImages->isNotEmpty())
    @section('og_image', url($galleryImages->first()['url']))
@endif

@push('structured_data')
    <script type="application/ld+json">{!! json_encode($pdpStructuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
    <div
        x-data="productDetail(@js([
            'images' => $galleryImages->values()->all(),
            'variants' => $variantOptions->values()->all(),
            'defaultVariantId' => $defaultVariantId,
        ]))"
        class="{{ $isAvailable ? 'pb-24 lg:pb-0' : '' }}"
    >
        {{-- Breadcrumb + Ficha Principal da Joia --}}
        <section aria-labelledby="product-title" class="border-b border-divider bg-alabaster">
            <div class="editorial-container py-6 sm:py-10 lg:py-14">
                <nav aria-label="Breadcrumb" class="mb-6 flex flex-wrap items-center gap-2 text-xs text-graphite">
                    <a href="{{ route('home') }}" class="inline-flex min-h-[44px] items-center hover:text-ink">
                        Início
                    </a>
                    <span class="text-silver" aria-hidden="true">/</span>
                    <a href="{{ route('products.index') }}" class="inline-flex min-h-[44px] items-center hover:text-ink">
                        Catálogo
                    </a>
                    @if ($product->category)
                        <span class="text-silver" aria-hidden="true">/</span>
                        <a
                            href="{{ route('products.index', ['categoria' => $product->category->slug]) }}"
                            class="inline-flex min-h-[44px] items-center hover:text-ink break-words"
                        >
                            {{ $product->category->name }}
                        </a>
                    @endif
                    <span class="text-silver" aria-hidden="true">/</span>
                    <span class="min-w-0 truncate text-ink" aria-current="page">{{ $product->name }}</span>
                </nav>

                <div class="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:gap-12">
                    {{-- Coluna Esquerda: Galeria Responsiva 4:5 --}}
                    <div class="space-y-3.5 lg:col-span-7">
                        <div class="relative aspect-[4/5] w-full overflow-hidden rounded-[4px] border border-hairline bg-media">
                            @if ($galleryImages->isNotEmpty())
                                @php $firstImage = $galleryImages->first(); @endphp
                                <img
                                    x-show="!failedImages[activeImageIndex]"
                                    x-on:error="markImageFailed(activeImageIndex)"
                                    :src="activeImage?.url || '{{ $firstImage['url'] }}'"
                                    :alt="activeImage?.alt || '{{ $firstImage['alt'] }}'"
                                    src="{{ $firstImage['url'] }}"
                                    alt="{{ $firstImage['alt'] }}"
                                    width="800"
                                    height="1000"
                                    loading="eager"
                                    fetchpriority="high"
                                    class="h-full w-full object-cover object-center transition-opacity duration-300"
                                >

                                <div
                                    x-show="failedImages[activeImageIndex]"
                                    x-cloak
                                    class="flex h-full w-full flex-col items-center justify-center bg-linen px-6 text-center select-none"
                                    role="img"
                                    aria-label="{{ $product->name }} — Prata {{ $product->material_purity }}"
                                >
                                    <span class="font-display text-3xl sm:text-4xl font-normal tracking-[0.14em] text-ink/75">
                                        A.925
                                    </span>
                                    <span class="mt-2.5 h-px w-10 bg-silver" aria-hidden="true"></span>
                                    <span class="mt-2.5 text-[11px] font-medium uppercase tracking-[0.22em] text-graphite">
                                        Prata {{ $product->material_purity }} Legítima
                                    </span>
                                </div>
                            @else
                                <div
                                    class="flex h-full w-full flex-col items-center justify-center bg-linen px-6 text-center select-none"
                                    role="img"
                                    aria-label="{{ $product->name }} — Prata {{ $product->material_purity }}"
                                >
                                    <span class="font-display text-3xl sm:text-4xl font-normal tracking-[0.14em] text-ink/75">
                                        A.925
                                    </span>
                                    <span class="mt-2.5 h-px w-10 bg-silver" aria-hidden="true"></span>
                                    <span class="mt-2.5 text-[11px] font-medium uppercase tracking-[0.22em] text-graphite">
                                        Prata {{ $product->material_purity }} Legítima
                                    </span>
                                </div>
                            @endif

                            @if (! $isAvailable)
                                <div class="pointer-events-none absolute top-3 left-3">
                                    <x-ui.badge variant="sold-out">Esgotado</x-ui.badge>
                                </div>
                            @endif
                        </div>

                        @if ($galleryImages->count() > 1)
                            <div class="no-scrollbar flex gap-2.5 overflow-x-auto pb-1 sm:grid sm:grid-cols-5 sm:overflow-visible" role="group" aria-label="Miniaturas da galeria">
                                @foreach ($galleryImages as $index => $image)
                                    <button
                                        type="button"
                                        @click="selectImage({{ $index }})"
                                        :aria-pressed="(activeImageIndex === {{ $index }}).toString()"
                                        :class="activeImageIndex === {{ $index }} ? 'border-ink ring-1 ring-ink' : 'border-hairline hover:border-silver opacity-80 hover:opacity-100'"
                                        aria-label="Ver imagem {{ $index + 1 }} de {{ $galleryImages->count() }}"
                                        class="relative aspect-[4/5] min-h-[44px] w-20 shrink-0 overflow-hidden rounded-[4px] border bg-media transition-[border-color,opacity] duration-200 sm:w-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                                    >
                                        <img
                                            src="{{ $image['url'] }}"
                                            alt="{{ $image['alt'] }}"
                                            width="160"
                                            height="200"
                                            loading="lazy"
                                            decoding="async"
                                            x-on:error="markImageFailed({{ $index }})"
                                            x-show="!failedImages[{{ $index }}]"
                                            class="h-full w-full object-cover object-center"
                                        >
                                        <span
                                            x-show="failedImages[{{ $index }}]"
                                            x-cloak
                                            class="flex h-full w-full items-center justify-center bg-linen font-display text-xs tracking-[0.12em] text-ink/70"
                                        >
                                            A.925
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    {{-- Coluna Direita: Detalhes, Variações, Preço e Sacola --}}
                    <div class="lg:col-span-5">
                        <div class="space-y-6 lg:sticky lg:top-24">
                            <header class="space-y-3 border-b border-divider pb-6">
                                <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
                                    {{ $product->category?->name }} · Prata {{ $product->material_purity }}
                                </p>

                                <h1
                                    id="product-title"
                                    class="font-display text-[1.85rem] leading-[1.15] font-normal tracking-[-0.015em] text-ink sm:text-4xl break-words"
                                >
                                    {{ $product->name }}
                                </h1>

                                @if ($product->short_description)
                                    <p class="text-sm leading-relaxed text-graphite sm:text-base break-words">
                                        {{ $product->short_description }}
                                    </p>
                                @endif

                                <div class="pt-2 space-y-2">
                                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                        <span
                                            class="price-tabular text-2xl font-medium text-ink sm:text-[1.75rem]"
                                            x-text="selectedVariant ? selectedVariant.price_formatted : '{{ $initialPriceFormatted }}'"
                                        >
                                            {{ $initialPriceFormatted }}
                                        </span>

                                        <span class="text-[11px] font-medium uppercase tracking-[0.12em] text-status-available">
                                            {{ $shippingLabel }}
                                        </span>
                                    </div>

                                    {{-- Status real de estoque e SKU da variação ativa --}}
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-graphite">
                                        <span
                                            x-show="selectedVariant && selectedVariant.in_stock && selectedVariant.low_stock"
                                            @if (! ($initialVariant['low_stock'] ?? false)) x-cloak @endif
                                            class="font-medium uppercase tracking-[0.12em] text-status-low"
                                            x-text="selectedVariant ? `Últimas ${selectedVariant.stock_quantity} ${selectedVariant.stock_quantity === 1 ? 'unidade' : 'unidades'}` : ''"
                                        >
                                            @if ($initialVariant && $initialVariant['low_stock'])
                                                Últimas {{ $initialVariant['stock_quantity'] }} {{ $initialVariant['stock_quantity'] === 1 ? 'unidade' : 'unidades' }}
                                            @endif
                                        </span>

                                        <span
                                            x-show="selectedVariant && selectedVariant.in_stock && !selectedVariant.low_stock"
                                            @if (! ($initialVariant && $initialVariant['in_stock'] && ! $initialVariant['low_stock'])) x-cloak @endif
                                            class="font-medium uppercase tracking-[0.12em] text-status-available"
                                            x-text="selectedVariant ? `Disponível (${selectedVariant.stock_quantity} em estoque)` : ''"
                                        >
                                            @if ($initialVariant && $initialVariant['in_stock'] && ! $initialVariant['low_stock'])
                                                Disponível ({{ $initialVariant['stock_quantity'] }} em estoque)
                                            @endif
                                        </span>

                                        @if (! $isAvailable)
                                            <span class="font-medium uppercase tracking-[0.12em] text-status-soldout">
                                                Indisponível no momento
                                            </span>
                                        @endif

                                        @if ($initialVariant)
                                            <span
                                                class="price-tabular text-graphite"
                                                x-text="selectedVariant ? `SKU ${selectedVariant.sku}` : 'SKU {{ $initialVariant['sku'] }}'"
                                            >
                                                SKU {{ $initialVariant['sku'] }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </header>

                            @if (! $isAvailable)
                                <x-ui.alert variant="danger" title="Indisponível">
                                    Produto esgotado no momento.
                                </x-ui.alert>
                            @endif

                            {{-- Formulário SSR de adição à sacola (100% funcional sem JavaScript) --}}
                            <form
                                id="add-to-cart-form"
                                method="POST"
                                action="{{ route('cart.items.store') }}"
                                @submit="handleSubmit()"
                                class="space-y-6"
                            >
                                @csrf

                                <fieldset class="space-y-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <legend class="text-xs font-medium uppercase tracking-[0.16em] text-ink">
                                            Selecione a numeração / variação
                                        </legend>
                                        @if ($variantOptions->isNotEmpty())
                                            <span
                                                class="text-xs text-graphite truncate max-w-[180px]"
                                                x-text="selectedVariant ? selectedVariant.label : '{{ $initialVariant['label'] ?? '' }}'"
                                            >
                                                {{ $initialVariant['label'] ?? '' }}
                                            </span>
                                        @endif
                                    </div>

                                    @if ($variantOptions->isEmpty())
                                        <p class="rounded-[4px] border border-hairline bg-surface p-4 text-sm text-graphite">
                                            Nenhuma variação ativa cadastrada.
                                        </p>
                                    @else
                                        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                                            @foreach ($variantOptions as $variant)
                                                @php
                                                    $isChecked = $defaultVariantId !== null && $variant['id'] === $defaultVariantId;
                                                    $inputId = "variant-option-{$variant['id']}";
                                                @endphp
                                                <div class="relative min-w-0">
                                                    <input
                                                        id="{{ $inputId }}"
                                                        type="radio"
                                                        name="product_variant_id"
                                                        value="{{ $variant['id'] }}"
                                                        @checked($isChecked)
                                                        @disabled(! $variant['in_stock'])
                                                        @if (! $variant['in_stock']) aria-disabled="true" @endif
                                                        @change="selectVariant({{ $variant['id'] }})"
                                                        class="peer sr-only"
                                                    >
                                                    <label
                                                        for="{{ $inputId }}"
                                                        class="flex min-h-[52px] w-full flex-col items-start justify-center rounded-[4px] border px-3.5 py-2 transition-colors duration-200 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ink {{ $variant['in_stock'] ? 'cursor-pointer border-hairline bg-surface text-ink hover:border-silver hover:bg-linen peer-checked:border-ink peer-checked:bg-ink peer-checked:text-surface' : 'cursor-not-allowed border-hairline/70 bg-linen/70 text-graphite/60' }}"
                                                    >
                                                        <span class="w-full truncate text-xs font-medium tracking-[0.06em] {{ $variant['in_stock'] ? '' : 'line-through' }}">
                                                            {{ $variant['label'] }}
                                                        </span>
                                                        <span class="mt-0.5 price-tabular text-[11px] {{ $variant['in_stock'] ? 'opacity-80' : 'text-status-soldout' }}">
                                                            {{ $variant['in_stock'] ? $variant['price_formatted'] : 'Esgotado' }}
                                                        </span>
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </fieldset>

                                @if ($isAvailable && $variantOptions->isNotEmpty())
                                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                                        <div class="shrink-0">
                                            <label for="product-quantity-input" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                                                Quantidade
                                            </label>
                                            <div class="inline-flex items-center rounded-[4px] border border-hairline bg-surface">
                                                <button
                                                    type="button"
                                                    @click="decrement()"
                                                    :disabled="quantity <= 1"
                                                    aria-label="Diminuir quantidade"
                                                    class="touch-target editorial-press inline-flex items-center justify-center text-ink hover:bg-linen disabled:cursor-not-allowed disabled:opacity-40"
                                                >
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                                                        <path d="M5 12h14" />
                                                    </svg>
                                                </button>

                                                <input
                                                    id="product-quantity-input"
                                                    type="number"
                                                    name="quantity"
                                                    value="1"
                                                    min="1"
                                                    max="{{ $initialMaxQuantity }}"
                                                    :max="selectedMax"
                                                    x-model.number="quantity"
                                                    @change="clampQuantity()"
                                                    inputmode="numeric"
                                                    class="price-tabular min-h-[44px] w-16 border-x border-hairline bg-transparent px-2 text-center text-base sm:text-sm font-medium text-ink focus:outline-none"
                                                >

                                                <button
                                                    type="button"
                                                    @click="increment()"
                                                    :disabled="quantity >= selectedMax"
                                                    aria-label="Aumentar quantidade"
                                                    class="touch-target editorial-press inline-flex items-center justify-center text-ink hover:bg-linen disabled:cursor-not-allowed disabled:opacity-40"
                                                >
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                                                        <path d="M12 5v14" />
                                                        <path d="M5 12h14" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </div>

                                        <div class="flex-1" x-ref="primaryCta">
                                            <x-ui.button
                                                type="submit"
                                                variant="primary"
                                                size="lg"
                                                :full-width="true"
                                                ::disabled="submitting"
                                            >
                                                <span x-show="!submitting">Adicionar à sacola</span>
                                                <span x-show="submitting" x-cloak>Adicionando à sacola...</span>
                                            </x-ui.button>
                                        </div>
                                    </div>
                                @else
                                    <x-ui.button
                                        type="button"
                                        variant="primary"
                                        size="lg"
                                        :full-width="true"
                                        :disabled="true"
                                    >
                                        Produto esgotado
                                    </x-ui.button>
                                @endif
                            </form>

                            {{-- Informações reais de envio, pureza e atendimento WhatsApp --}}
                            <div class="space-y-3 rounded-[4px] border border-hairline bg-surface p-5 text-sm">
                                <div class="flex items-start gap-3">
                                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-ink" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z" />
                                        <path d="M12 22V12" />
                                        <path d="m3.3 7 7.703 4.734a2 2 0 0 0 1.994 0L20.7 7" />
                                    </svg>
                                    <div>
                                        <p class="font-medium text-ink">{{ $shippingLabel }}</p>
                                        <p class="mt-0.5 text-xs leading-relaxed text-graphite">
                                            Frete R$ 0,00 aplicado automaticamente na sacola e no pedido.
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-start gap-3 border-t border-divider/60 pt-3">
                                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-ink" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M6 3h12l4 6-10 13L2 9Z" />
                                        <path d="M11 3 8 9l4 13 4-13-3-6" />
                                        <path d="M2 9h20" />
                                    </svg>
                                    <div>
                                        <p class="font-medium text-ink">Prata {{ $product->material_purity }} legítima</p>
                                        <p class="mt-0.5 text-xs leading-relaxed text-graphite">
                                            @if ($mercadoPagoEnabled)
                                                Estoque validado no servidor por variação com finalização assistida pelo WhatsApp ou pagamento online habilitado.
                                            @else
                                                Estoque validado no servidor por variação com reserva no pedido e finalização assistida pelo WhatsApp.
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                @if ($whatsappProductUrl)
                                    <div class="border-t border-divider/60 pt-3">
                                        <a
                                            href="{{ $whatsappProductUrl }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex min-h-[44px] items-center gap-2 text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                                        >
                                            <span>Tirar dúvidas sobre esta peça no WhatsApp</span>
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M7 17 17 7" />
                                                <path d="M7 7h10v10" />
                                            </svg>
                                        </a>
                                    </div>
                                @endif
                            </div>

                            {{-- Descrição completa da joia --}}
                            @if (is_string($product->description) && trim($product->description) !== '')
                                <div class="space-y-2 border-t border-divider pt-5">
                                    <h2 class="text-xs font-medium uppercase tracking-[0.18em] text-ink">
                                        Detalhes da peça
                                    </h2>
                                    <p class="whitespace-pre-line text-sm leading-relaxed text-graphite break-words">
                                        {{ trim($product->description) }}
                                    </p>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Peças relacionadas da mesma categoria --}}
        @if ($relatedProducts->isNotEmpty())
            <section aria-labelledby="related-products-heading" class="bg-linen py-12 sm:py-16">
                <div class="editorial-container space-y-8">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <x-ui.section-heading
                            id="related-products-heading"
                            eyebrow="Complemente sua escolha"
                            title="Outras peças em {{ $product->category?->name ?? 'Prata 925' }}"
                        />

                        @if ($product->category)
                            <a
                                href="{{ route('products.index', ['categoria' => $product->category->slug]) }}"
                                class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                            >
                                Ver categoria completa
                            </a>
                        @endif
                    </div>

                    <div class="grid grid-cols-2 gap-x-3.5 gap-y-8 sm:gap-x-6 sm:gap-y-10 md:grid-cols-3 lg:grid-cols-4 lg:gap-x-7">
                        @foreach ($relatedProducts as $relatedProduct)
                            <div class="min-w-0">
                                <x-product-card :product="$relatedProduct" />
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        {{-- Barra fixa mobile (aparece ao rolar quando o CTA principal está fora da tela) --}}
        @if ($isAvailable && $variantOptions->isNotEmpty())
            <div
                x-show="showStickyCta"
                x-cloak
                x-transition:enter="transition duration-200 ease-[var(--ease-editorial)]"
                x-transition:enter-start="translate-y-full opacity-0"
                x-transition:enter-end="translate-y-0 opacity-100"
                x-transition:leave="transition duration-150 ease-out"
                x-transition:leave-start="translate-y-0 opacity-100"
                x-transition:leave-end="translate-y-full opacity-0"
                class="fixed inset-x-0 bottom-0 z-20 border-t border-hairline bg-surface/95 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] shadow-[var(--shadow-editorial-drawer)] lg:hidden"
            >
                <div class="mx-auto flex max-w-lg items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p
                            class="truncate text-[11px] font-medium uppercase tracking-[0.12em] text-graphite"
                            x-text="selectedVariant ? selectedVariant.label : '{{ $initialVariant['label'] ?? '' }}'"
                        >
                            {{ $initialVariant['label'] ?? '' }}
                        </p>
                        <p
                            class="price-tabular text-base font-medium text-ink"
                            x-text="selectedVariant ? selectedVariant.price_formatted : '{{ $initialPriceFormatted }}'"
                        >
                            {{ $initialPriceFormatted }}
                        </p>
                    </div>

                    <x-ui.button
                        type="submit"
                        form="add-to-cart-form"
                        variant="primary"
                        size="md"
                        class="shrink-0"
                        ::disabled="submitting"
                    >
                        <span x-show="!submitting">Adicionar à sacola</span>
                        <span x-show="submitting" x-cloak>Adicionando...</span>
                    </x-ui.button>
                </div>
            </div>
        @endif
    </div>
@endsection
