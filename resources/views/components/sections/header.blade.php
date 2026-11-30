@props([
    'categories' => collect(),
    'cartSummary' => [],
    'whatsappUrl' => null,
])

@php
    $itemsCount = (int) ($cartSummary['items_count'] ?? 0);
    $distinctItemsCount = (int) ($cartSummary['distinct_items_count'] ?? 0);
    $cartItems = is_array($cartSummary['items'] ?? null) ? $cartSummary['items'] : [];
    $cartWarnings = is_array($cartSummary['warnings'] ?? null) ? $cartSummary['warnings'] : [];
    $hasBlockingIssues = (bool) ($cartSummary['has_blocking_issues'] ?? false);
    $canCheckout = (bool) ($cartSummary['can_checkout'] ?? false);
    $subtotalAmount = (string) ($cartSummary['subtotal_amount'] ?? '0.00');
    $totalAmount = (string) ($cartSummary['total_amount'] ?? '0.00');
    $desktopCategories = $categories->take(6);
    $accountRoute = auth()->check()
        ? (auth()->user()->isAdmin() ? route('admin.dashboard') : route('account.orders.index'))
        : route('login');
    $accountLabel = auth()->check()
        ? (auth()->user()->isAdmin() ? 'Painel Admin' : 'Meus Pedidos')
        : 'Entrar';
    $currentCategorySlug = is_string(request('categoria')) ? trim(request('categoria')) : '';
    $isCatalogAllActive = request()->routeIs('products.index') && $currentCategorySlug === '';
@endphp

<header class="sticky top-0 z-30 border-b border-hairline bg-surface">
    <div class="editorial-container grid min-h-[62px] grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-1 py-1 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] sm:gap-4 lg:min-h-[69px]">
        {{-- Menu mobile --}}
        <div class="flex min-w-0 items-center gap-2">
            <button
                type="button"
                @click="openMobileMenu()"
                :aria-expanded="mobileMenuOpen.toString()"
                aria-controls="mobile-navigation-drawer"
                aria-label="Abrir menu de navegação"
                class="touch-target editorial-press inline-flex items-center justify-center rounded-[4px] text-ink hover:bg-linen lg:hidden"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="4" x2="20" y1="7" y2="7" />
                    <line x1="4" x2="20" y1="12" y2="12" />
                    <line x1="4" x2="15" y1="17" y2="17" />
                </svg>
            </button>

        </div>

        {{-- Centro: Marca Editorial --}}
        <div class="flex justify-center">
            <a
                href="{{ route('home') }}"
                class="inline-flex min-h-[44px] flex-col items-center justify-center text-ink whitespace-nowrap"
            >
                <x-ui.brand-mark variant="compact" class="w-24 min-[360px]:w-28 sm:w-40" />
            </a>
        </div>

        {{-- Direita: Busca, Conta e Carrinho --}}
        <div class="flex min-w-0 items-center justify-end gap-0 min-[360px]:gap-0.5 sm:gap-2">
            <a
                href="{{ route('products.index') }}"
                @click.prevent="openSearch()"
                :aria-expanded="searchOpen.toString()"
                aria-controls="quick-search-modal"
                aria-label="Buscar joias"
                class="touch-target editorial-press inline-flex items-center justify-center rounded-[4px] text-ink hover:bg-linen focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="7.5" />
                    <path d="m20 20-3.5-3.5" />
                </svg>
            </a>

            <a
                href="{{ $accountRoute }}"
                aria-label="{{ $accountLabel }}"
                class="touch-target editorial-press inline-flex items-center justify-center rounded-[4px] text-ink hover:bg-linen focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
            >
                <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="8" r="4" />
                    <path d="M20 21a8 8 0 0 0-16 0" />
                </svg>
            </a>

            <a
                href="{{ route('cart.index') }}"
                @click.prevent="openCartDrawer()"
                :aria-expanded="cartDrawerOpen.toString()"
                aria-controls="cart-drawer"
                aria-label="Abrir sacola ({{ $itemsCount }} {{ $itemsCount === 1 ? 'item' : 'itens' }})"
                class="touch-target editorial-press relative inline-flex items-center justify-center gap-1.5 rounded-[4px] px-0 text-ink hover:bg-linen focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink sm:px-2"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z" />
                    <path d="M3 6h18" />
                    <path d="M16 10a4 4 0 0 1-8 0" />
                </svg>
                <span class="price-tabular absolute top-1.5 right-0 inline-flex min-w-[16px] items-center justify-center rounded-full bg-ink px-1 py-0.5 text-[10px] font-medium leading-none text-surface ring-2 ring-surface sm:static sm:min-w-[20px] sm:px-1.5 sm:ring-0">
                    {{ $itemsCount }}
                </span>
            </a>
        </div>
    </div>

    <nav aria-label="Navegação principal" class="hidden border-t border-divider lg:block">
        <div class="editorial-container flex flex-wrap justify-center gap-x-6 xl:gap-x-9">
            <a href="{{ route('products.index') }}" @if ($isCatalogAllActive) aria-current="page" @endif
                class="inline-flex min-h-[44px] items-center text-sm font-medium text-ink hover:underline aria-[current=page]:underline underline-offset-6">Todas as joias</a>
            @foreach ($desktopCategories as $category)
                <a href="{{ route('products.index', ['categoria' => $category->slug]) }}" @if (request()->routeIs('products.index') && $currentCategorySlug === $category->slug) aria-current="page" @endif
                    class="inline-flex min-h-[44px] max-w-44 items-center text-sm text-ink hover:underline aria-[current=page]:underline underline-offset-6">
                    <span class="min-w-0 truncate">{{ $category->name }}</span>
                </a>
            @endforeach
            @if ($categories->count() > $desktopCategories->count())
                <details class="relative text-sm text-ink">
                    <summary class="flex min-h-[44px] cursor-pointer items-center gap-1 font-medium underline-offset-4 hover:underline focus-visible:outline-2">
                        Mais coleções <span aria-hidden="true">▾</span>
                    </summary>
                    <ul class="absolute right-0 z-40 max-h-72 w-60 overflow-y-auto border border-divider bg-surface p-2">
                        @foreach ($categories->slice($desktopCategories->count()) as $category)
                            <li>
                                <a href="{{ route('products.index', ['categoria' => $category->slug]) }}" @if (request()->routeIs('products.index') && $currentCategorySlug === $category->slug) aria-current="page" @endif
                                    class="flex min-h-[44px] items-center px-2 hover:bg-linen aria-[current=page]:underline wrap-anywhere">{{ $category->name }}</a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    </nav>

    {{-- Navegação de fallback sem JavaScript no mobile --}}
    <noscript>
        <nav aria-label="Navegação essencial sem JavaScript" class="border-t border-divider bg-linen py-2 lg:hidden">
            <div class="editorial-container flex flex-wrap items-center justify-center gap-x-5 gap-y-1 text-xs uppercase tracking-[0.14em] text-ink">
                <a href="{{ route('products.index') }}" class="py-1 underline">Todas as joias</a>
                <a href="{{ route('cart.index') }}" class="py-1 underline">Sacola ({{ $itemsCount }})</a>
                <a href="{{ $accountRoute }}" class="py-1 underline">{{ $accountLabel }}</a>
            </div>
        </nav>
    </noscript>
</header>

{{-- Menu Mobile Drawer (Alpine.js UI-only) --}}
<div
    id="mobile-navigation-drawer"
    x-show="mobileMenuOpen"
    x-cloak
    class="fixed inset-0 z-50 flex justify-start"
    role="dialog"
    aria-modal="true"
    aria-label="Menu de navegação"
>
    <div
        x-show="mobileMenuOpen"
        x-transition:enter="transition-opacity duration-200 ease-out"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity duration-180 ease-out"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click="closeAll()"
        class="fixed inset-0 bg-ink/40"
    ></div>

    <aside
        x-show="mobileMenuOpen"
        x-transition:enter="transition-transform duration-300 ease-[var(--ease-drawer)]"
        x-transition:enter-start="-translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition-transform duration-240 ease-[var(--ease-drawer)]"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="-translate-x-full"
        class="relative z-10 flex h-dvh w-full max-w-xs flex-col justify-between overscroll-contain bg-surface shadow-[var(--shadow-editorial-drawer)]"
    >
        <div class="flex items-center justify-between border-b border-divider px-5 py-4">
            <x-ui.brand-mark variant="compact" class="w-32" />
            <button
                type="button"
                data-autofocus
                @click="closeAll()"
                aria-label="Fechar menu"
                class="touch-target editorial-press inline-flex items-center justify-center rounded-[4px] text-ink hover:bg-linen"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>
        </div>

        <nav aria-label="Menu mobile" class="flex-1 overflow-y-auto overscroll-contain px-5 py-6">
            <div class="space-y-1">
                <a
                    href="{{ route('home') }}"
                    @click="mobileMenuOpen = false"
                    class="flex min-h-[44px] items-center justify-between border-b border-divider/60 text-sm font-medium uppercase tracking-[0.14em] text-ink"
                >
                    <span>Início</span>
                </a>
                <a
                    href="{{ route('products.index') }}"
                    @click="mobileMenuOpen = false"
                    class="flex min-h-[44px] items-center justify-between border-b border-divider/60 text-sm font-medium uppercase tracking-[0.14em] text-ink"
                >
                    <span>Todas as joias</span>
                </a>
            </div>

            @if ($categories->isNotEmpty())
                <div class="mt-6 space-y-2">
                    <p class="text-[11px] font-medium uppercase tracking-[0.18em] text-graphite">Categorias</p>
                    <ul class="divide-y divide-divider/60">
                        @foreach ($categories as $category)
                            <li>
                                <a
                                    href="{{ route('products.index', ['categoria' => $category->slug]) }}"
                                    @click="mobileMenuOpen = false"
                                    class="flex min-h-[44px] items-center justify-between text-sm text-ink hover:text-graphite"
                                >
                                    <span>{{ $category->name }}</span>
                                    <svg class="h-4 w-4 text-graphite" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="m9 18 6-6-6-6" />
                                    </svg>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </nav>

        <div class="space-y-2.5 border-t border-divider bg-linen p-5">
            <x-ui.button :href="$accountRoute" variant="secondary" :full-width="true">
                {{ $accountLabel }}
            </x-ui.button>
            @if ($whatsappUrl)
                <x-ui.button :href="$whatsappUrl" target="_blank" rel="noopener noreferrer" variant="primary" :full-width="true">
                    Atendimento WhatsApp
                </x-ui.button>
            @endif
        </div>
    </aside>
</div>

{{-- Modal de Busca Rápida (Alpine.js UI-only -> GET /produtos?q=...) --}}
<div
    id="quick-search-modal"
    x-show="searchOpen"
    x-cloak
    class="fixed inset-0 z-50 flex items-start justify-center px-4 pt-14 sm:pt-24"
    role="dialog"
    aria-modal="true"
    aria-label="Busca rápida no catálogo"
>
    <div
        x-show="searchOpen"
        x-transition:enter="transition-opacity duration-200 ease-out"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity duration-160 ease-out"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click="closeAll()"
        class="fixed inset-0 bg-ink/45"
    ></div>

    <div
        x-show="searchOpen"
        x-transition:enter="transition-[transform,opacity] duration-220 ease-[var(--ease-editorial)]"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition-[transform,opacity] duration-160 ease-[var(--ease-editorial)]"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95"
        class="relative z-10 w-full max-w-xl rounded-[4px] border border-hairline bg-surface p-5 sm:p-6 shadow-[var(--shadow-editorial-modal)]"
    >
        <div class="mb-4 flex items-center justify-between gap-3">
            <div>
                <p class="text-[11px] font-medium uppercase tracking-[0.18em] text-graphite">Busca Rápida</p>
                <h2 class="font-display text-xl font-normal text-ink">Encontre sua joia em Prata 925</h2>
            </div>
            <button
                type="button"
                @click="closeAll()"
                aria-label="Fechar busca"
                class="touch-target editorial-press inline-flex items-center justify-center rounded-[4px] text-ink hover:bg-linen"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>
        </div>

        <form method="GET" action="{{ route('products.index') }}" class="flex flex-col gap-3 sm:flex-row">
            <label for="quick-search-field" class="sr-only">Buscar joias por nome, categoria ou SKU</label>
            <input
                id="quick-search-field"
                x-ref="quickSearchInput"
                type="search"
                name="q"
                value="{{ is_string(request('q')) ? request('q') : '' }}"
                placeholder="Ex.: anel solitário, corrente veneziana, argola..."
                enterkeyhint="search"
                class="min-h-[44px] flex-1 rounded-[4px] border border-hairline bg-alabaster px-3.5 py-2.5 text-base sm:text-sm text-ink placeholder:text-graphite/65 focus:border-ink focus:bg-surface focus:outline-none"
            >
            <x-ui.button type="submit" variant="primary" class="shrink-0">
                Buscar
            </x-ui.button>
        </form>

        @if ($categories->isNotEmpty())
            <div class="mt-5 border-t border-divider pt-4">
                <p class="mb-2.5 text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">Explorar por categoria</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($categories as $category)
                        <a
                            href="{{ route('products.index', ['categoria' => $category->slug]) }}"
                        class="inline-flex min-h-[44px] max-w-full items-center rounded-[4px] border border-hairline bg-alabaster px-3.5 text-sm text-ink transition-colors duration-200 hover:border-silver hover:bg-linen wrap-anywhere"
                        >
                            {{ $category->name }}
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>

{{-- Gaveta Lateral do Carrinho (Alpine.js UI-only, dados 100% do CartService) --}}
<div
    id="cart-drawer"
    x-show="cartDrawerOpen"
    x-cloak
    class="fixed inset-0 z-50 flex justify-end"
    role="dialog"
    aria-modal="true"
    aria-label="Sacola de compras"
>
    <div
        x-show="cartDrawerOpen"
        x-transition:enter="transition-opacity duration-200 ease-out"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity duration-180 ease-out"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click="closeAll()"
        class="fixed inset-0 bg-ink/40"
    ></div>

    <aside
        x-show="cartDrawerOpen"
        x-transition:enter="transition-transform duration-300 ease-[var(--ease-drawer)]"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition-transform duration-240 ease-[var(--ease-drawer)]"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="relative z-10 flex h-dvh w-full max-w-md flex-col justify-between overscroll-contain bg-surface shadow-[var(--shadow-editorial-drawer)]"
    >
        <div class="flex items-center justify-between border-b border-divider px-5 py-4">
            <div>
                <h2 class="font-display text-xl font-normal text-ink">Sua Sacola</h2>
                <p class="price-tabular text-xs text-graphite">
                    {{ $itemsCount }} {{ $itemsCount === 1 ? 'peça selecionada' : 'peças selecionadas' }}
                </p>
            </div>
            <button
                type="button"
                data-autofocus
                @click="closeAll()"
                aria-label="Fechar sacola"
                class="touch-target editorial-press inline-flex items-center justify-center rounded-[4px] text-ink hover:bg-linen"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto overscroll-contain px-5 py-5">
            @if ($cartWarnings !== [])
                <x-ui.alert variant="warning" class="mb-4">
                    <ul class="list-disc space-y-1 pl-4 text-xs">
                        @foreach ($cartWarnings as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                </x-ui.alert>
            @endif

            @forelse ($cartItems as $item)
                <article class="flex items-start justify-between gap-3 border-b border-divider py-4 first:pt-0">
                    <div class="flex min-w-0 flex-1 items-start gap-3">
                        <div class="w-12 shrink-0">
                            <x-ui.product-media
                                :src="$item['image_url'] ?? null"
                                :alt="$item['product_name']"
                            />
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <p class="font-display text-sm text-ink break-words">{{ $item['product_name'] }}</p>
                            <p class="text-xs text-graphite">
                                {{ $item['variant_label'] }} · Qtd: <span class="price-tabular">{{ $item['quantity'] }}</span>
                            </p>
                            @if (! empty($item['issue_message']))
                                <p class="text-xs text-status-soldout">{{ $item['issue_message'] }}</p>
                            @endif
                        </div>
                    </div>

                    <div class="shrink-0 text-right">
                        @if ($item['is_available'])
                            <x-ui.price :amount="$item['line_total']" size="sm" />
                        @else
                            <span class="text-[11px] font-medium uppercase tracking-[0.1em] text-status-soldout">
                                Indisponível
                            </span>
                        @endif
                        <form method="POST" action="{{ route('cart.items.destroy', $item['variant_id']) }}" class="mt-1">
                            @csrf
                            @method('DELETE')
                            <button
                                type="submit"
                                class="inline-flex min-h-[44px] items-center text-[11px] uppercase tracking-[0.12em] text-graphite underline hover:text-status-soldout"
                            >
                                Remover
                            </button>
                        </form>
                    </div>
                </article>
            @empty
                <div class="flex h-full flex-col items-center justify-center py-12 text-center">
                    <span class="font-display text-2xl tracking-[0.14em] text-ink/40">A.925</span>
                    <p class="mt-3 font-display text-lg text-ink">Sua sacola está vazia</p>
                    <p class="mt-1 max-w-xs text-sm text-graphite">
                        Explore nossa curadoria em Prata 925 legítima com Frete Grátis para todo o Brasil.
                    </p>
                    <div class="mt-5">
                        <x-ui.button :href="route('products.index')" variant="secondary" @click="cartDrawerOpen = false">
                            Explorar Catálogo
                        </x-ui.button>
                    </div>
                </div>
            @endforelse
        </div>

        <div class="space-y-3 border-t border-divider bg-linen p-5">
            @if ($hasBlockingIssues && $distinctItemsCount > 0)
                <div class="space-y-1.5 text-sm">
                    <div class="flex items-center justify-between text-graphite">
                        <span>Subtotal parcial (itens disponíveis)</span>
                        <x-ui.price :amount="$subtotalAmount" size="sm" />
                    </div>
                    <div class="flex items-center justify-between border-t border-divider pt-2 text-ink">
                        <span class="font-medium">Total final</span>
                        <span class="text-xs font-medium uppercase tracking-[0.12em] text-status-soldout">
                            Aguardando ajuste
                        </span>
                    </div>
                </div>
            @else
                <div class="space-y-1.5 text-sm">
                    <div class="flex items-center justify-between text-graphite">
                        <span>Subtotal</span>
                        <x-ui.price :amount="$subtotalAmount" size="sm" />
                    </div>
                    <div class="flex items-center justify-between text-graphite">
                        <span>Frete Nacional</span>
                        <span class="text-xs font-medium uppercase tracking-[0.12em] text-status-available">Grátis (R$ 0,00)</span>
                    </div>
                    <div class="flex items-center justify-between border-t border-divider pt-2 text-ink">
                        <span class="font-medium">Total</span>
                        <x-ui.price :amount="$totalAmount" size="md" />
                    </div>
                </div>
            @endif

            <div class="grid gap-2 pt-1">
                @if ($canCheckout)
                    <x-ui.button :href="route('checkout.index')" variant="primary" :full-width="true" size="lg">
                        Finalizar Pedido
                    </x-ui.button>
                @endif
                <x-ui.button :href="route('cart.index')" variant="secondary" :full-width="true">
                    Ver Sacola Completa
                </x-ui.button>
            </div>
        </div>
    </aside>
</div>
