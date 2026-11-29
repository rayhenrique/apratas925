@extends('layouts.app')

@section('title', 'Sacola de Compras — A. Pratas 925')
@section('sensitive', true)

@php
    $items = is_array($cartSummary['items'] ?? null) ? $cartSummary['items'] : [];
    $warnings = is_array($cartSummary['warnings'] ?? null) ? $cartSummary['warnings'] : [];
    $distinctCount = (int) ($cartSummary['distinct_items_count'] ?? 0);
    $validUnitsCount = (int) ($cartSummary['items_count'] ?? 0);
    $hasBlockingIssues = (bool) ($cartSummary['has_blocking_issues'] ?? false);
    $canCheckout = (bool) ($cartSummary['can_checkout'] ?? false);
    $subtotalAmount = (string) ($cartSummary['subtotal_amount'] ?? '0.00');
    $shippingAmount = (string) ($cartSummary['shipping_amount'] ?? '0.00');
    $totalAmount = (string) ($cartSummary['total_amount'] ?? '0.00');
    $resolvedStoreSettings = $storeSettings ?? null;
    $shippingLabel = trim((string) ($resolvedStoreSettings?->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));
@endphp

@section('content')
    <section aria-labelledby="cart-heading" class="border-b border-divider bg-linen">
        <div class="editorial-container py-8 sm:py-10">
            <nav aria-label="Breadcrumb" class="mb-4 flex flex-wrap items-center gap-2 text-xs text-graphite">
                <a href="{{ route('home') }}" class="inline-flex min-h-[44px] items-center hover:text-ink">
                    Início
                </a>
                <span class="text-silver" aria-hidden="true">/</span>
                <span class="text-ink" aria-current="page">Sacola</span>
            </nav>

            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
                        Prata 925 Legítima · {{ $shippingLabel }}
                    </p>
                    <h1
                        id="cart-heading"
                        class="mt-2 font-display text-[2rem] leading-[1.14] font-normal tracking-[-0.015em] text-ink sm:text-4xl"
                    >
                        Sua Sacola
                    </h1>
                </div>

                @if ($distinctCount > 0)
                    <form method="POST" action="{{ route('cart.clear') }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" variant="subtle" size="sm">
                            Limpar sacola
                        </x-ui.button>
                    </form>
                @endif
            </div>
        </div>
    </section>

    <section aria-label="Itens e resumo da sacola" class="bg-alabaster py-8 sm:py-12 lg:py-14">
        <div class="editorial-container space-y-6">
            @if ($warnings !== [])
                <x-ui.alert variant="warning" title="Atenção aos itens da sacola">
                    <ul class="list-disc space-y-1 pl-4 text-sm">
                        @foreach ($warnings as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                </x-ui.alert>
            @endif

            @if ($items === [])
                <div class="rounded-[4px] border border-hairline bg-surface px-6 py-14 text-center sm:px-10 sm:py-16">
                    <span class="font-display text-3xl tracking-[0.14em] text-ink/50 select-none">A.925</span>
                    <h2 class="mt-4 font-display text-2xl font-normal text-ink">
                        Seu carrinho está vazio.
                    </h2>
                    <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-graphite">
                        Explore nossa curadoria em Prata 925 legítima com estoque verificado por numeração e {{ mb_strtolower($shippingLabel, 'UTF-8') }}.
                    </p>
                    <div class="mt-6 flex flex-col items-center justify-center gap-3 sm:flex-row">
                        <x-ui.button :href="route('products.index')" variant="primary" size="lg">
                            Explorar catálogo
                        </x-ui.button>
                        <x-ui.button :href="route('home')" variant="secondary">
                            Voltar para a loja
                        </x-ui.button>
                    </div>
                </div>
            @else
                <div class="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:gap-10">
                    {{-- Coluna Esquerda: Itens da Sacola --}}
                    <div class="space-y-4 lg:col-span-8">
                        @foreach ($items as $item)
                            @php
                                $statusBadge = match ($item['status'] ?? 'available') {
                                    'available' => ['variant' => 'available', 'label' => 'Disponível'],
                                    'insufficient_stock' => ['variant' => 'low-stock', 'label' => 'Estoque insuficiente'],
                                    'out_of_stock' => ['variant' => 'sold-out', 'label' => 'Esgotado'],
                                    'limit_exceeded' => ['variant' => 'sold-out', 'label' => 'Limite excedido'],
                                    default => ['variant' => 'sold-out', 'label' => 'Indisponível'],
                                };
                                $isHardBlocked = in_array($item['status'] ?? 'available', ['unavailable', 'out_of_stock'], true);
                            @endphp

                            <article class="rounded-[4px] border {{ $item['is_available'] ? 'border-hairline bg-surface' : 'border-status-soldout-border bg-surface' }} p-4 sm:p-5">
                                <div class="flex gap-4">
                                    <div class="w-20 shrink-0 sm:w-24">
                                        @if (! empty($item['product_slug']))
                                            <a
                                                href="{{ route('products.show', $item['product_slug']) }}"
                                                class="block rounded-[4px] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                                                aria-label="Ver {{ $item['product_name'] }}"
                                            >
                                                <x-ui.product-media
                                                    :src="$item['image_url'] ?? null"
                                                    :alt="$item['product_name']"
                                                />
                                            </a>
                                        @else
                                            <x-ui.product-media
                                                :src="$item['image_url'] ?? null"
                                                :alt="$item['product_name']"
                                            />
                                        @endif
                                    </div>

                                    <div class="flex min-w-0 flex-1 flex-col justify-between gap-4">
                                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                            <div class="min-w-0 space-y-1">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <x-ui.badge :variant="$statusBadge['variant']">
                                                        {{ $statusBadge['label'] }}
                                                    </x-ui.badge>

                                                    @if (! empty($item['price_changed']))
                                                        <x-ui.badge variant="low-stock">Preço atualizado</x-ui.badge>
                                                    @endif
                                                </div>

                                                <h2 class="font-display text-base sm:text-lg font-normal leading-snug text-ink break-words">
                                                    @if (! empty($item['product_slug']))
                                                        <a
                                                            href="{{ route('products.show', $item['product_slug']) }}"
                                                            class="hover:text-graphite hover:underline"
                                                        >
                                                            {{ $item['product_name'] }}
                                                        </a>
                                                    @else
                                                        {{ $item['product_name'] }}
                                                    @endif
                                                </h2>

                                                <p class="text-xs text-graphite break-words">
                                                    Numeração / Variação: <span class="font-medium text-ink">{{ $item['variant_label'] }}</span>
                                                    @if (! empty($item['sku']))
                                                        · SKU {{ $item['sku'] }}
                                                    @endif
                                                </p>

                                                <div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5 text-xs text-graphite">
                                                    <span>Unitário:</span>
                                                    <x-ui.price :amount="$item['unit_price']" size="sm" />

                                                    @if (! empty($item['price_changed']) && $item['previous_unit_price'] !== null)
                                                        <span class="price-tabular line-through text-graphite">
                                                            R$ {{ str_replace('.', ',', $item['previous_unit_price']) }}
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="shrink-0 sm:text-right">
                                                @if ($item['is_available'])
                                                    <p class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                                                        Subtotal do item
                                                    </p>
                                                    <x-ui.price :amount="$item['line_total']" size="md" />
                                                @else
                                                    <span class="inline-block text-[11px] font-medium uppercase tracking-[0.12em] text-status-soldout">
                                                        Não incluído no total
                                                    </span>
                                                @endif
                                            </div>
                                        </div>

                                        @if (! empty($item['issue_message']))
                                            <p class="rounded-[4px] border border-status-soldout-border bg-status-soldout-bg px-3 py-2 text-xs leading-relaxed text-status-soldout">
                                                {{ $item['issue_message'] }}
                                            </p>
                                        @endif

                                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-divider/60 pt-3">
                                            <div class="flex flex-wrap items-center gap-2">
                                                @if (! $isHardBlocked)
                                                    <form method="POST" action="{{ route('cart.items.update', $item['variant_id']) }}" class="flex items-center gap-2">
                                                        @csrf
                                                        @method('PATCH')
                                                        <label for="cart-qty-{{ $item['variant_id'] }}" class="sr-only">
                                                            Quantidade de {{ $item['product_name'] }}
                                                        </label>
                                                        <input
                                                            id="cart-qty-{{ $item['variant_id'] }}"
                                                            type="number"
                                                            name="quantity"
                                                            value="{{ $item['quantity'] }}"
                                                            min="0"
                                                            max="99"
                                                            inputmode="numeric"
                                                            class="price-tabular min-h-[44px] w-20 rounded-[4px] border border-hairline bg-alabaster px-2.5 text-center text-base sm:text-sm font-medium text-ink focus:border-ink focus:bg-surface focus:outline-none"
                                                        >
                                                        <x-ui.button type="submit" variant="subtle" size="sm">
                                                            Atualizar
                                                        </x-ui.button>
                                                    </form>
                                                @endif

                                                @if (($item['status'] ?? null) === 'insufficient_stock' && (int) ($item['stock_quantity'] ?? 0) > 0)
                                                    <form method="POST" action="{{ route('cart.items.update', $item['variant_id']) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="quantity" value="{{ $item['stock_quantity'] }}">
                                                        <x-ui.button type="submit" variant="secondary" size="sm">
                                                            Ajustar para {{ $item['stock_quantity'] }}
                                                        </x-ui.button>
                                                    </form>
                                                @endif
                                            </div>

                                            <form method="POST" action="{{ route('cart.items.destroy', $item['variant_id']) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button
                                                    type="submit"
                                                    class="inline-flex min-h-[44px] items-center px-2 text-xs font-medium uppercase tracking-[0.14em] text-status-soldout underline decoration-status-soldout/40 underline-offset-4 transition-colors hover:decoration-status-soldout"
                                                >
                                                    Remover
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    {{-- Coluna Direita: Resumo da Sacola (sem apresentar subtotal parcial como total final) --}}
                    <aside class="lg:col-span-4">
                        <div class="space-y-5 rounded-[4px] border border-hairline bg-surface p-6 lg:sticky lg:top-24 shadow-[var(--shadow-editorial-card)]">
                            <h2 class="font-display text-xl font-normal text-ink">
                                Resumo da Sacola
                            </h2>

                            @if ($hasBlockingIssues)
                                <x-ui.alert variant="danger" title="Ajuste necessário">
                                    Remova ou ajuste os itens bloqueados antes de fechar o pedido. O valor parcial abaixo exclui itens indisponíveis e não representa um total final válido para compra.
                                </x-ui.alert>

                                <dl class="space-y-2.5 border-t border-divider pt-4 text-sm">
                                    <div class="flex items-center justify-between gap-2 text-graphite">
                                        <dt>Subtotal parcial (itens válidos)</dt>
                                        <dd><x-ui.price :amount="$subtotalAmount" size="sm" /></dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 text-graphite">
                                        <dt>Frete Nacional</dt>
                                        <dd class="text-xs font-medium uppercase tracking-[0.12em] text-status-available">Grátis (R$ 0,00)</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 border-t border-divider pt-3 text-ink">
                                        <dt class="font-medium">Total final</dt>
                                        <dd class="text-xs font-medium uppercase tracking-[0.12em] text-status-soldout">
                                            Aguardando ajuste
                                        </dd>
                                    </div>
                                </dl>

                                <div class="space-y-2.5 pt-1">
                                    <x-ui.button type="button" variant="primary" size="lg" :full-width="true" :disabled="true">
                                        Ajuste os itens para continuar
                                    </x-ui.button>
                                    <x-ui.button :href="route('products.index')" variant="secondary" :full-width="true">
                                        Continuar comprando
                                    </x-ui.button>
                                </div>
                            @else
                                <dl class="space-y-2.5 border-t border-divider pt-4 text-sm">
                                    <div class="flex items-center justify-between gap-2 text-graphite">
                                        <dt>Subtotal ({{ $validUnitsCount }} {{ $validUnitsCount === 1 ? 'peça' : 'peças' }})</dt>
                                        <dd><x-ui.price :amount="$subtotalAmount" size="sm" /></dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 text-graphite">
                                        <dt>Frete</dt>
                                        <dd class="text-xs font-medium uppercase tracking-[0.12em] text-status-available">
                                            Frete Grátis (R$ {{ str_replace('.', ',', $shippingAmount) }})
                                        </dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 border-t border-divider pt-3 text-ink">
                                        <dt class="font-medium">Total</dt>
                                        <dd><x-ui.price :amount="$totalAmount" size="lg" /></dd>
                                    </div>
                                </dl>

                                <div class="space-y-2.5 pt-1">
                                    @if ($canCheckout)
                                        <x-ui.button :href="route('checkout.index')" variant="primary" size="lg" :full-width="true">
                                            Ir para o Checkout
                                        </x-ui.button>
                                    @else
                                        <x-ui.alert variant="warning">
                                            A finalização de pedidos está temporariamente indisponível. Tente novamente em instantes.
                                        </x-ui.alert>
                                    @endif

                                    <x-ui.button :href="route('products.index')" variant="secondary" :full-width="true">
                                        Continuar comprando
                                    </x-ui.button>
                                </div>
                            @endif

                            <p class="border-t border-divider pt-4 text-xs leading-relaxed text-graphite">
                                Estoque e valores são confirmados no servidor antes de registrar o pedido. A sacola não reserva unidades antecipadamente.
                            </p>
                        </div>
                    </aside>
                </div>
            @endif
        </div>
    </section>
@endsection
