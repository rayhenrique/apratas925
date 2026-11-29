@extends('layouts.app')

@php
    $searchQuery = is_string($filters['q'] ?? null) ? trim($filters['q']) : '';
    $selectedCategorySlug = is_string($filters['categoria'] ?? null) ? trim($filters['categoria']) : '';
    $selectedSort = is_string($filters['ordenar'] ?? null) ? trim($filters['ordenar']) : 'destaque';
    $hasActiveFilters = $searchQuery !== '' || $selectedCategorySlug !== '' || $selectedSort !== 'destaque';

    $activeFiltersCount = ($searchQuery !== '' ? 1 : 0)
        + ($selectedCategorySlug !== '' ? 1 : 0)
        + ($selectedSort !== 'destaque' ? 1 : 0);

    $sortLabels = [
        'destaque' => 'Destaques',
        'recentes' => 'Mais recentes',
        'menor_preco' => 'Menor preço',
        'maior_preco' => 'Maior preço',
        'nome' => 'Nome (A-Z)',
    ];

    $pageTitle = match (true) {
        $activeCategory !== null => "{$activeCategory->name} em Prata 925 — Catálogo | A. Pratas 925",
        $searchQuery !== '' => "Busca: {$searchQuery} — Catálogo | A. Pratas 925",
        default => 'Catálogo em Prata 925 — A. Pratas 925',
    };

    $pageDescription = $activeCategory?->description
        ?: 'Explore anéis, correntes, brincos, pulseiras e pingentes em Prata 925 legítima com estoque real por variação e Frete Grátis para Todo o Brasil.';

    $shippingLabel = trim((string) ($storeSettings?->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));

    $shouldNoIndex = $searchQuery !== ''
        || $selectedSort !== 'destaque'
        || ($selectedCategorySlug !== '' && $activeCategory === null);

    $canonicalParams = array_filter([
        'categoria' => $activeCategory?->slug,
        'page' => (! $shouldNoIndex && $products->currentPage() > 1) ? $products->currentPage() : null,
    ]);
    $canonicalUrl = route('products.index', $canonicalParams);

    $breadcrumbItems = [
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

    if ($activeCategory !== null) {
        $breadcrumbItems[] = [
            '@type' => 'ListItem',
            'position' => 3,
            'name' => $activeCategory->name,
            'item' => route('products.index', ['categoria' => $activeCategory->slug]),
        ];
    }

    $catalogStructuredData = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => $breadcrumbItems,
    ];
@endphp

@section('title', $pageTitle)
@section('meta_description', $pageDescription)
@section('canonical', $canonicalUrl)
@if ($shouldNoIndex)
    @section('robots', 'noindex, follow')
@else
    @push('structured_data')
        <script type="application/ld+json">{!! json_encode($catalogStructuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endpush
@endif

@section('content')
    <div
        x-data="catalogFilters"
        @keydown.escape.window="close()"
    >
        {{-- Cabeçalho Editorial do Catálogo --}}
        <section aria-labelledby="catalog-heading" class="border-b border-divider bg-linen">
            <div class="editorial-container py-8 sm:py-12 lg:py-14">
                <nav aria-label="Breadcrumb" class="mb-4 flex flex-wrap items-center gap-2 text-xs text-graphite">
                    <a href="{{ route('home') }}" class="inline-flex min-h-[44px] items-center hover:text-ink">
                        Início
                    </a>
                    <span class="text-silver" aria-hidden="true">/</span>
                    @if ($activeCategory)
                        <a href="{{ route('products.index') }}" class="inline-flex min-h-[44px] items-center hover:text-ink">
                            Catálogo
                        </a>
                        <span class="text-silver" aria-hidden="true">/</span>
                        <span class="text-ink break-words" aria-current="page">{{ $activeCategory->name }}</span>
                    @else
                        <span class="text-ink" aria-current="page">Catálogo</span>
                    @endif
                </nav>

                <div class="flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
                    <div class="max-w-2xl space-y-2.5">
                        <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
                            Prata 925 Legítima · {{ $shippingLabel }}
                        </p>
                        <h1
                            id="catalog-heading"
                            class="font-display text-[2rem] leading-[1.14] font-normal tracking-[-0.015em] text-ink sm:text-4xl lg:text-[2.75rem] break-words"
                        >
                            @if ($activeCategory)
                                {{ $activeCategory->name }}
                            @elseif ($searchQuery !== '')
                                Resultados para "{{ $searchQuery }}"
                            @else
                                Catálogo Prata 925
                            @endif
                        </h1>
                        <p class="text-sm leading-relaxed text-graphite sm:text-base break-words">
                            {{ $pageDescription }}
                        </p>
                    </div>

                    <p class="price-tabular shrink-0 text-xs font-medium uppercase tracking-[0.16em] text-graphite">
                        {{ $products->total() }} {{ $products->total() === 1 ? 'peça encontrada' : 'peças encontradas' }}
                    </p>
                </div>

                {{-- Faixa horizontal de categorias (funciona 100% SSR via links GET) --}}
                @if ($categories->isNotEmpty())
                    <nav aria-label="Filtrar por coleção" class="no-scrollbar -mx-4 mt-7 flex snap-x items-center gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0">
                        <a
                            href="{{ route('products.index', array_filter(['q' => $searchQuery !== '' ? $searchQuery : null, 'ordenar' => $selectedSort !== 'destaque' ? $selectedSort : null])) }}"
                            class="inline-flex min-h-[44px] shrink-0 snap-start items-center rounded-[4px] border px-4 text-xs font-medium uppercase tracking-[0.14em] transition-colors duration-200 {{ $selectedCategorySlug === '' ? 'border-ink bg-ink text-surface' : 'border-hairline bg-surface text-ink hover:border-silver hover:bg-alabaster' }}"
                        >
                            Todas
                        </a>
                        @foreach ($categories as $category)
                            @php
                                $isCurrentCategory = $selectedCategorySlug === $category->slug;
                                $catParams = array_filter([
                                    'categoria' => $category->slug,
                                    'q' => $searchQuery !== '' ? $searchQuery : null,
                                    'ordenar' => $selectedSort !== 'destaque' ? $selectedSort : null,
                                ]);
                            @endphp
                            <a
                                href="{{ route('products.index', $catParams) }}"
                                class="inline-flex min-h-[44px] max-w-[260px] shrink-0 snap-start items-center truncate rounded-[4px] border px-4 text-xs font-medium uppercase tracking-[0.14em] transition-colors duration-200 {{ $isCurrentCategory ? 'border-ink bg-ink text-surface' : 'border-hairline bg-surface text-ink hover:border-silver hover:bg-alabaster' }}"
                            >
                                {{ $category->name }}
                            </a>
                        @endforeach
                    </nav>
                @endif
            </div>
        </section>

        {{-- Barra de Busca, Filtros e Grid de Produtos --}}
        <section aria-label="Listagem de peças" class="bg-alabaster py-8 sm:py-12 lg:py-14">
            <div class="editorial-container space-y-8">
                {{-- Controles Mobile (botão drawer + resumo SSR; sem JS usa <noscript>) --}}
                <div class="flex flex-wrap items-center justify-between gap-3 md:hidden">
                    <button
                        type="button"
                        @click="open()"
                        :aria-expanded="drawerOpen.toString()"
                        aria-controls="catalog-filters-drawer"
                        class="editorial-press inline-flex min-h-[44px] items-center gap-2 rounded-[4px] border border-hairline bg-surface px-4 text-xs font-medium uppercase tracking-[0.14em] text-ink hover:border-silver hover:bg-linen"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="4" x2="20" y1="6" y2="6" />
                            <line x1="7" x2="17" y1="12" y2="12" />
                            <line x1="10" x2="14" y1="18" y2="18" />
                        </svg>
                        <span>Buscar e filtrar</span>
                        @if ($activeFiltersCount > 0)
                            <span class="price-tabular inline-flex h-5 min-w-[20px] items-center justify-center rounded-full bg-ink px-1.5 text-[10px] text-surface">
                                {{ $activeFiltersCount }}
                            </span>
                        @endif
                    </button>

                    @if ($hasActiveFilters)
                        <a
                            href="{{ route('products.index') }}"
                            class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-graphite underline decoration-silver underline-offset-4 hover:text-ink"
                        >
                            Limpar filtros
                        </a>
                    @endif
                </div>

                {{-- Fallback sem JS no mobile para busca e ordenação inline --}}
                <noscript>
                    <form method="GET" action="{{ route('products.index') }}" class="space-y-3 rounded-[4px] border border-hairline bg-surface p-4 md:hidden">
                        <div class="space-y-1">
                            <label for="noscript-catalog-q" class="block text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">Buscar</label>
                            <input
                                id="noscript-catalog-q"
                                type="search"
                                name="q"
                                value="{{ $searchQuery }}"
                                placeholder="Nome, categoria ou SKU"
                                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3 text-base text-ink"
                            >
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label for="noscript-catalog-category" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">Categoria</label>
                                <select id="noscript-catalog-category" name="categoria" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base text-ink">
                                    <option value="">Todas as categorias</option>
                                    @foreach ($categories as $category)
                                        <option value="{{ $category->slug }}" @selected($selectedCategorySlug === $category->slug)>
                                            {{ $category->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="noscript-catalog-sort" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">Ordenar</label>
                                <select id="noscript-catalog-sort" name="ordenar" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base text-ink">
                                    @foreach ($sortLabels as $sortValue => $sortText)
                                        <option value="{{ $sortValue }}" @selected($selectedSort === $sortValue)>{{ $sortText }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <x-ui.button type="submit" variant="primary" :full-width="true">
                            Aplicar filtros
                        </x-ui.button>
                    </form>
                </noscript>

                {{-- Barra de filtros Desktop / Tablet (GET SSR) --}}
                <form
                    method="GET"
                    action="{{ route('products.index') }}"
                    class="hidden items-end gap-3 rounded-[4px] border border-hairline bg-surface p-4 md:grid md:grid-cols-12"
                >
                    <div class="md:col-span-5">
                        <label for="catalog-search-desktop" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                            Buscar no catálogo
                        </label>
                        <input
                            id="catalog-search-desktop"
                            type="search"
                            name="q"
                            value="{{ $searchQuery }}"
                            placeholder="Nome da joia, categoria ou SKU..."
                            enterkeyhint="search"
                            class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3.5 text-sm text-ink placeholder:text-graphite/65 focus:border-ink focus:bg-surface focus:outline-none"
                        >
                    </div>

                    <div class="md:col-span-3">
                        <label for="catalog-category-desktop" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                            Categoria
                        </label>
                        <select
                            id="catalog-category-desktop"
                            name="categoria"
                            class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-sm text-ink focus:border-ink focus:outline-none"
                        >
                            <option value="">Todas as categorias</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->slug }}" @selected($selectedCategorySlug === $category->slug)>
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label for="catalog-sort-desktop" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                            Ordenação
                        </label>
                        <select
                            id="catalog-sort-desktop"
                            name="ordenar"
                            class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-sm text-ink focus:border-ink focus:outline-none"
                        >
                            @foreach ($sortLabels as $sortValue => $sortText)
                                <option value="{{ $sortValue }}" @selected($selectedSort === $sortValue)>
                                    {{ $sortText }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-center gap-2 md:col-span-2">
                        <x-ui.button type="submit" variant="primary" :full-width="true">
                            Filtrar
                        </x-ui.button>
                    </div>
                </form>

                {{-- Resumo discreto de filtros ativos --}}
                @if ($hasActiveFilters)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-divider pb-4 text-xs text-graphite">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="uppercase tracking-[0.14em]">Filtros ativos:</span>
                            @if ($searchQuery !== '')
                                <x-ui.badge variant="neutral">Busca: {{ $searchQuery }}</x-ui.badge>
                            @endif
                            @if ($activeCategory)
                                <x-ui.badge variant="neutral">{{ $activeCategory->name }}</x-ui.badge>
                            @elseif ($selectedCategorySlug !== '')
                                <x-ui.badge variant="neutral">Categoria: {{ $selectedCategorySlug }}</x-ui.badge>
                            @endif
                            @if ($selectedSort !== 'destaque')
                                <x-ui.badge variant="neutral">{{ $sortLabels[$selectedSort] ?? $selectedSort }}</x-ui.badge>
                            @endif
                        </div>

                        <a
                            href="{{ route('products.index') }}"
                            class="hidden min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink md:inline-flex"
                        >
                            Limpar todos os filtros
                        </a>
                    </div>
                @endif

                {{-- Grid de Produtos / Estado Vazio --}}
                @if ($products->isEmpty())
                    <div class="rounded-[4px] border border-hairline bg-surface px-6 py-12 text-center sm:px-10 sm:py-16">
                        <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
                            Catálogo A. Pratas 925
                        </p>
                        <h2 class="mt-2 font-display text-2xl font-normal text-ink">
                            Nenhum produto encontrado para os filtros informados.
                        </h2>
                        <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-graphite">
                            Tente ajustar os termos de busca, escolher outra coleção ou explorar todo o acervo disponível em Prata 925.
                        </p>
                        <div class="mt-6 flex flex-col items-center justify-center gap-3 sm:flex-row">
                            <x-ui.button :href="route('products.index')" variant="primary">
                                Ver todo o catálogo
                            </x-ui.button>
                            @if ($whatsappConciergeUrl)
                                <x-ui.button :href="$whatsappConciergeUrl" target="_blank" rel="noopener noreferrer" variant="secondary">
                                    Consultar pelo WhatsApp
                                </x-ui.button>
                            @endif
                        </div>
                    </div>
                @else
                    <div
                        data-anim="reveal-grid"
                        class="grid grid-cols-2 gap-x-3.5 gap-y-8 sm:gap-x-6 sm:gap-y-10 md:grid-cols-3 lg:grid-cols-4 lg:gap-x-7 lg:gap-y-12"
                    >
                        @foreach ($products as $index => $product)
                            <div data-anim-item class="min-w-0">
                                <x-product-card :product="$product" :priority="$index < 2" />
                            </div>
                        @endforeach
                    </div>

                    <div>
                        {{ $products->links('vendor.pagination.editorial') }}
                    </div>
                @endif
            </div>
        </section>

        {{-- Drawer Mobile de Busca, Categoria e Ordenação (Alpine.js UI-only) --}}
        <div
            id="catalog-filters-drawer"
            x-show="drawerOpen"
            x-cloak
            class="fixed inset-0 z-50 flex justify-end md:hidden"
            role="dialog"
            aria-modal="true"
            aria-label="Filtros e ordenação do catálogo"
        >
            <div
                x-show="drawerOpen"
                x-transition:enter="transition-opacity duration-200 ease-out"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition-opacity duration-180 ease-out"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click="close()"
                class="fixed inset-0 bg-ink/40"
            ></div>

            <aside
                x-show="drawerOpen"
                x-transition:enter="transition-transform duration-300 ease-[var(--ease-drawer)]"
                x-transition:enter-start="translate-x-full"
                x-transition:enter-end="translate-x-0"
                x-transition:leave="transition-transform duration-240 ease-[var(--ease-drawer)]"
                x-transition:leave-start="translate-x-0"
                x-transition:leave-end="translate-x-full"
                class="relative z-10 flex h-dvh w-full max-w-sm flex-col justify-between overscroll-contain bg-surface shadow-[var(--shadow-editorial-drawer)]"
            >
                <div class="flex items-center justify-between border-b border-divider px-5 py-4">
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-[0.18em] text-graphite">Catálogo</p>
                        <h2 class="font-display text-xl font-normal text-ink">Filtrar e ordenar</h2>
                    </div>
                    <button
                        type="button"
                        data-autofocus
                        @click="close()"
                        aria-label="Fechar filtros"
                        class="touch-target editorial-press inline-flex items-center justify-center rounded-[4px] text-ink hover:bg-linen"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 6 6 18" />
                            <path d="m6 6 12 12" />
                        </svg>
                    </button>
                </div>

                <form method="GET" action="{{ route('products.index') }}" class="flex flex-1 flex-col justify-between overflow-y-auto overscroll-contain">
                    <div class="space-y-5 px-5 py-6">
                        <div>
                            <label for="catalog-search-mobile" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                                Buscar por nome ou SKU
                            </label>
                            <input
                                id="catalog-search-mobile"
                                type="search"
                                name="q"
                                value="{{ $searchQuery }}"
                                placeholder="Ex.: anel solitário, AP-AN..."
                                enterkeyhint="search"
                                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3.5 text-base text-ink placeholder:text-graphite/65 focus:border-ink focus:bg-surface focus:outline-none"
                            >
                        </div>

                        <div>
                            <label for="catalog-category-mobile" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                                Categoria
                            </label>
                            <select
                                id="catalog-category-mobile"
                                name="categoria"
                                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3.5 text-base text-ink focus:border-ink focus:outline-none"
                            >
                                <option value="">Todas as categorias</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->slug }}" @selected($selectedCategorySlug === $category->slug)>
                                        {{ $category->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="catalog-sort-mobile" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                                Ordenação
                            </label>
                            <select
                                id="catalog-sort-mobile"
                                name="ordenar"
                                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3.5 text-base text-ink focus:border-ink focus:outline-none"
                            >
                                @foreach ($sortLabels as $sortValue => $sortText)
                                    <option value="{{ $sortValue }}" @selected($selectedSort === $sortValue)>
                                        {{ $sortText }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="space-y-2.5 border-t border-divider bg-linen p-5">
                        <x-ui.button type="submit" variant="primary" size="lg" :full-width="true">
                            Aplicar filtros
                        </x-ui.button>
                        <x-ui.button :href="route('products.index')" variant="secondary" :full-width="true">
                            Limpar filtros
                        </x-ui.button>
                    </div>
                </form>
            </aside>
        </div>
    </div>
@endsection
