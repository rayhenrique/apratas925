@extends('layouts.admin')

@section('title', 'Variações e Estoque — Administração A. Pratas 925')

@php
    $hasFilters = ($filters['q'] ?? '') !== ''
        || ($filters['product_id'] ?? '') !== ''
        || ($filters['stock'] ?? '') !== ''
        || ($filters['trashed'] ?? 'without') !== 'without';
@endphp

@section('content')
    <x-admin.page-header
        eyebrow="Inventário"
        title="Variações e Ajuste de Estoque"
        subtitle="Saldo disponível para venda (excluindo unidades reservadas em pedidos pendentes). Alerta de estoque baixo: ≤ {{ $lowStockThreshold }} unidade(s)."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Variações & Estoque'],
        ]"
    />

    <x-admin.filter-bar
        :action="route('admin.variants.index')"
        :reset-href="route('admin.variants.index')"
        :has-filters="$hasFilters"
    >
        <div class="min-w-[200px] flex-1">
            <label for="var-filter-q" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Buscar</label>
            <input
                id="var-filter-q"
                type="search"
                name="q"
                value="{{ $filters['q'] ?? '' }}"
                placeholder="SKU, numeração ou produto..."
                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3 text-base sm:text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none"
            >
        </div>

        <div class="w-full sm:w-52">
            <label for="var-filter-product" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Produto</label>
            <select id="var-filter-product" name="product_id" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="">Todos os produtos</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected((string) ($filters['product_id'] ?? '') === (string) $product->id)>
                        {{ $product->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="w-full sm:w-44">
            <label for="var-filter-stock" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Saldo</label>
            <select id="var-filter-stock" name="stock" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="">Todo estoque</option>
                <option value="low" @selected(($filters['stock'] ?? '') === 'low')>Estoque baixo</option>
                <option value="out" @selected(($filters['stock'] ?? '') === 'out')>Esgotado (0)</option>
                <option value="in_stock" @selected(($filters['stock'] ?? '') === 'in_stock')>Disponível (&gt; 0)</option>
            </select>
        </div>

        <div class="w-full sm:w-44">
            <label for="var-filter-trashed" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Lixeira</label>
            <select id="var-filter-trashed" name="trashed" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="without" @selected(($filters['trashed'] ?? 'without') === 'without')>Sem lixeira</option>
                <option value="with" @selected(($filters['trashed'] ?? '') === 'with')>Com lixeira</option>
                <option value="only" @selected(($filters['trashed'] ?? '') === 'only')>Somente lixeira</option>
            </select>
        </div>
    </x-admin.filter-bar>

    <x-admin.table-card>
        @if ($variants->isEmpty())
            <x-admin.empty-state
                title="Nenhuma variação encontrada."
                description="Ajuste os filtros ou cadastre variações dentro da edição de um produto."
            />
        @else
            <table class="w-full min-w-[780px] text-left text-sm">
                <thead>
                    <tr class="border-b border-divider bg-linen/70 text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                        <th class="px-5 py-3">SKU</th>
                        <th class="px-5 py-3">Produto / Variação</th>
                        <th class="px-5 py-3">Preço Efetivo</th>
                        <th class="px-5 py-3">Disponível</th>
                        <th class="px-5 py-3 text-right">Ajuste Transacional (Delta)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-divider">
                    @foreach ($variants as $variant)
                        <tr class="hover:bg-alabaster/70">
                            <td class="px-5 py-3.5 font-mono text-xs text-graphite">{{ $variant->sku }}</td>
                            <td class="px-5 py-3.5">
                                <a
                                    href="{{ route('admin.products.edit', $variant->product_id) }}#variacoes-estoque"
                                    class="font-medium text-ink hover:underline break-words"
                                >
                                    {{ $variant->product?->name }} — {{ $variant->label }}
                                </a>
                                @if ($variant->trashed())
                                    <span class="ml-2"><x-ui.badge variant="sold-out">Lixeira</x-ui.badge></span>
                                @endif
                            </td>
                            <td class="price-tabular px-5 py-3.5 font-medium text-ink">
                                R$ {{ number_format((float) ($variant->effective_price ?? '0.00'), 2, ',', '.') }}
                            </td>
                            <td class="px-5 py-3.5">
                                @if ($variant->stock_quantity === 0)
                                    <x-ui.badge variant="sold-out"><span class="price-tabular">0 un.</span></x-ui.badge>
                                @elseif ($variant->stock_quantity <= $lowStockThreshold)
                                    <x-ui.badge variant="low-stock"><span class="price-tabular">{{ $variant->stock_quantity }} un.</span></x-ui.badge>
                                @else
                                    <x-ui.badge variant="available"><span class="price-tabular">{{ $variant->stock_quantity }} un.</span></x-ui.badge>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                @if ($variant->trashed())
                                    <form method="POST" action="{{ route('admin.products.variants.restore', [$variant->product_id, $variant->id]) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline">
                                            Restaurar
                                        </button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('admin.products.variants.adjust-stock', [$variant->product_id, $variant->id]) }}" class="inline-flex flex-wrap items-center justify-end gap-2">
                                        @csrf
                                        <select name="direction" aria-label="Tipo de ajuste" class="min-h-[44px] rounded-[4px] border border-hairline bg-surface px-2.5 text-xs font-medium text-ink">
                                            <option value="increment">+ Entrada</option>
                                            <option value="decrement">- Saída</option>
                                        </select>
                                        <input type="number" name="quantity" value="1" min="1" aria-label="Quantidade" inputmode="numeric" class="price-tabular min-h-[44px] w-20 rounded-[4px] border border-hairline bg-alabaster px-2.5 text-center text-xs font-medium text-ink">
                                        <x-ui.button type="submit" variant="primary" size="sm">
                                            Aplicar
                                        </x-ui.button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($variants->hasPages())
            <x-slot:footer>
                {{ $variants->links('vendor.pagination.editorial') }}
            </x-slot:footer>
        @endif
    </x-admin.table-card>
@endsection
