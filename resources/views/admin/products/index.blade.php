@extends('layouts.admin')

@section('title', 'Produtos — Administração A. Pratas 925')

@php
    $bulkPublishing = ($filters['curated'] ?? null) === '1';
    $hasFilters = ($filters['q'] ?? '') !== ''
        || ($filters['category_id'] ?? '') !== ''
        || ($filters['status'] ?? '') !== ''
        || ($filters['featured'] ?? '') !== ''
        || ($filters['trashed'] ?? 'without') !== 'without'
        || ($filters['ordenar'] ?? 'recent') !== 'recent';
@endphp

@section('content')
    <x-admin.page-header
        eyebrow="Catálogo"
        title="Produtos"
        subtitle="Gerencie informações comerciais, preços, fotografias, variações e visibilidade das peças em Prata 925."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Produtos'],
        ]"
    >
        <x-slot:actions>
            @if ($bulkPublishing)
                <x-ui.button :href="route('admin.products.index')" variant="secondary" size="sm">
                    Todos os produtos
                </x-ui.button>
            @else
                <x-ui.button :href="route('admin.products.index', ['curated' => '1'])" variant="secondary" size="sm">
                    Publicação em lote
                </x-ui.button>
            @endif
            <x-ui.button :href="route('admin.products.create')" variant="primary" size="sm">
                Novo Produto
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.filter-bar
        :action="route('admin.products.index')"
        :reset-href="route('admin.products.index', $bulkPublishing ? ['curated' => '1'] : [])"
        :has-filters="$hasFilters"
    >
        @if ($bulkPublishing)
            <input type="hidden" name="curated" value="1">
        @endif
        <div class="min-w-[200px] flex-1">
            <label for="prod-filter-q" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Buscar</label>
            <input
                id="prod-filter-q"
                type="search"
                name="q"
                value="{{ $filters['q'] ?? '' }}"
                placeholder="Nome, slug ou SKU..."
                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3 text-base sm:text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none"
            >
        </div>

        <div class="w-full sm:w-44">
            <label for="prod-filter-category" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Categoria</label>
            <select id="prod-filter-category" name="category_id" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="">Todas as categorias</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>
        </div>

        @unless ($bulkPublishing)
        <div class="w-full sm:w-36">
            <label for="prod-filter-status" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Status</label>
            <select id="prod-filter-status" name="status" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="">Todos</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Ativos</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inativos</option>
            </select>
        </div>
        @endunless

        <div class="w-full sm:w-36">
            <label for="prod-filter-featured" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Destaque</label>
            <select id="prod-filter-featured" name="featured" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="">Todos</option>
                <option value="1" @selected(($filters['featured'] ?? '') === '1')>Em destaque</option>
                <option value="0" @selected(($filters['featured'] ?? '') === '0')>Sem destaque</option>
            </select>
        </div>

        @unless ($bulkPublishing)
        <div class="w-full sm:w-40">
            <label for="prod-filter-trashed" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Lixeira</label>
            <select id="prod-filter-trashed" name="trashed" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="without" @selected(($filters['trashed'] ?? 'without') === 'without')>Sem lixeira</option>
                <option value="with" @selected(($filters['trashed'] ?? '') === 'with')>Com lixeira</option>
                <option value="only" @selected(($filters['trashed'] ?? '') === 'only')>Somente lixeira</option>
            </select>
        </div>
        @endunless

        <div class="w-full sm:w-40">
            <label for="prod-filter-sort" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Ordenar</label>
            <select id="prod-filter-sort" name="ordenar" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="recent" @selected(($filters['ordenar'] ?? 'recent') === 'recent')>Mais recentes</option>
                <option value="name_asc" @selected(($filters['ordenar'] ?? '') === 'name_asc')>Nome A-Z</option>
                <option value="price_asc" @selected(($filters['ordenar'] ?? '') === 'price_asc')>Menor preço</option>
                <option value="price_desc" @selected(($filters['ordenar'] ?? '') === 'price_desc')>Maior preço</option>
            </select>
        </div>
    </x-admin.filter-bar>

    @if ($bulkPublishing)
        @if (session('bulk_publication_failures'))
            <section class="mb-5 rounded-[4px] border border-hairline bg-linen p-4 text-sm" aria-labelledby="bulk-pending">
                <h2 id="bulk-pending" class="font-medium text-ink">Joias que precisam de revisão</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-graphite">
                    @foreach (session('bulk_publication_failures') as $id => $reason)
                        <li>Produto #{{ $id }} · {{ $reason }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
        @unless ($products->isEmpty())
            <form method="POST" id="bulk-publish-products" action="{{ $bulkPublishUrl }}"
                  class="mb-5 flex flex-wrap items-end justify-between gap-3 rounded-[4px] border border-hairline bg-surface p-4"
                  aria-labelledby="bulk-publish-title" novalidate>
                @csrf
                <div>
                    <h2 id="bulk-publish-title" class="font-medium text-ink">Publicar joias revisadas</h2>
                    <p id="bulk-selection-help" class="mt-1 text-sm text-graphite">Marque as joias desta página que já conferiu. As aprovadas ficarão visíveis na loja.</p>
                    @if ($errors->has('product_ids') || $errors->has('product_ids.*'))
                        <p class="mt-1 text-sm text-status-soldout" role="alert">{{ $errors->first('product_ids') ?: $errors->first('product_ids.*') }}</p>
                    @endif
                    <label class="mt-2 flex min-h-[44px] cursor-pointer items-center gap-2 text-sm text-ink">
                        <input type="checkbox" name="confirm_publication" value="1" required
                               class="size-5 accent-ink focus-visible:outline-2 focus-visible:outline-offset-2"
                               @error('confirm_publication') aria-invalid="true" aria-describedby="bulk-confirm-error" @enderror>
                        Revisei as joias marcadas e confirmo a publicação.
                    </label>
                    @error('confirm_publication')
                        <p id="bulk-confirm-error" class="text-sm text-status-soldout" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <x-ui.button type="submit" variant="primary" size="sm">Publicar joias selecionadas</x-ui.button>
            </form>
        @endunless
    @endif

    <x-admin.table-card>
        @if ($products->isEmpty())
            <x-admin.empty-state
                :title="$bulkPublishing ? 'Nenhuma joia selecionada aguarda publicação.' : 'Nenhum produto encontrado.'"
                :description="$bulkPublishing ? 'Ajuste os filtros ou conclua a importação da seleção WooCommerce.' : 'Tente alterar os filtros ou cadastre um novo produto em Prata 925.'"
            >
                <x-ui.button :href="route('admin.products.create')" variant="primary" size="sm">
                    Novo Produto
                </x-ui.button>
            </x-admin.empty-state>
        @else
            <table class="w-full min-w-[780px] text-left text-sm">
                <thead>
                    <tr class="border-b border-divider bg-linen/70 text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                        @if ($bulkPublishing)
                            <th scope="col" class="px-4 py-3">Selecionar</th>
                        @endif
                        <th class="px-5 py-3">Produto</th>
                        <th class="px-5 py-3">Categoria</th>
                        <th class="px-5 py-3">Preço Base</th>
                        <th class="px-5 py-3">Variações / Estoque</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Ações</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-divider">
                    @foreach ($products as $product)
                        <tr class="hover:bg-alabaster/70">
                            @if ($bulkPublishing)
                                <td class="px-4">
                                    <label class="flex size-11 cursor-pointer items-center justify-center">
                                        <input type="checkbox" name="product_ids[]" value="{{ $product->id }}" form="bulk-publish-products"
                                               class="size-5 accent-ink focus-visible:outline-2 focus-visible:outline-offset-2"
                                               aria-label="Selecionar {{ $product->name }}" aria-describedby="bulk-selection-help"
                                               @checked(in_array((string) $product->id, (array) old('product_ids'), true))>
                                    </label>
                                </td>
                            @endif
                            <td class="px-5 py-3.5">
                                <p class="font-medium text-ink break-words">{{ $product->name }}</p>
                                <p class="font-mono text-xs text-graphite">{{ $product->slug }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-graphite">{{ $product->category?->name ?? '—' }}</td>
                            <td class="price-tabular px-5 py-3.5 font-medium text-ink">
                                R$ {{ number_format((float) $product->base_price, 2, ',', '.') }}
                            </td>
                            <td class="price-tabular px-5 py-3.5 text-graphite">
                                {{ $product->variants_count }} var. · <span class="font-medium text-ink">{{ (int) ($product->total_stock ?? 0) }} un.</span>
                            </td>
                            <td class="px-5 py-3.5">
                                <x-admin.status-pill
                                    :trashed="$product->trashed()"
                                    :active="$product->is_active"
                                    :featured="$product->is_featured"
                                />
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-3">
                                    @if ($product->trashed())
                                        <form method="POST" action="{{ route('admin.products.restore', $product->id) }}">
                                            @csrf
                                            <button type="submit" class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink">
                                                Restaurar
                                            </button>
                                        </form>
                                    @else
                                        <a
                                            href="{{ route('admin.products.edit', $product) }}"
                                            class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                                        >
                                            Editar
                                        </a>
                                        <form method="POST" action="{{ route('admin.products.toggle-status', $product) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-graphite underline decoration-silver underline-offset-4 hover:text-ink">
                                                {{ $product->is_active ? 'Desativar' : 'Ativar' }}
                                            </button>
                                        </form>
                                        <form
                                            method="POST"
                                            action="{{ route('admin.products.destroy', $product) }}"
                                            @submit.prevent="requestConfirm($event.target, {
                                                title: 'Mover produto para a lixeira?',
                                                message: 'O produto deixará de aparecer na loja. O histórico de pedidos anteriores será preservado.',
                                                actionLabel: 'Mover para lixeira',
                                                danger: true
                                            })"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-status-soldout underline decoration-status-soldout/40 underline-offset-4 hover:decoration-status-soldout">
                                                Excluir
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($products->hasPages())
            <x-slot:footer>
                {{ $products->links('vendor.pagination.editorial') }}
            </x-slot:footer>
        @endif
    </x-admin.table-card>
@endsection
