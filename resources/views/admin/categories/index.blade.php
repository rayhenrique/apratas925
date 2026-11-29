@extends('layouts.admin')

@section('title', 'Categorias — Administração A. Pratas 925')

@php
    $hasFilters = ($filters['q'] ?? '') !== ''
        || ($filters['status'] ?? '') !== ''
        || ($filters['trashed'] ?? 'without') !== 'without'
        || ($filters['ordenar'] ?? 'sort_order') !== 'sort_order';
@endphp

@section('content')
    <x-admin.page-header
        eyebrow="Catálogo"
        title="Categorias"
        subtitle="Organize as coleções exibidas na vitrine e na navegação da loja."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Categorias'],
        ]"
    >
        <x-slot:actions>
            <x-ui.button :href="route('admin.categories.create')" variant="primary" size="sm">
                Nova Categoria
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.filter-bar
        :action="route('admin.categories.index')"
        :reset-href="route('admin.categories.index')"
        :has-filters="$hasFilters"
    >
        <div class="min-w-[200px] flex-1">
            <label for="cat-filter-q" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Buscar</label>
            <input
                id="cat-filter-q"
                type="search"
                name="q"
                value="{{ $filters['q'] ?? '' }}"
                placeholder="Nome ou slug..."
                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3 text-base sm:text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none"
            >
        </div>

        <div class="w-full sm:w-40">
            <label for="cat-filter-status" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Status</label>
            <select id="cat-filter-status" name="status" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="">Todos os status</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Ativas</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inativas</option>
            </select>
        </div>

        <div class="w-full sm:w-44">
            <label for="cat-filter-trashed" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Lixeira</label>
            <select id="cat-filter-trashed" name="trashed" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="without" @selected(($filters['trashed'] ?? 'without') === 'without')>Sem lixeira</option>
                <option value="with" @selected(($filters['trashed'] ?? '') === 'with')>Com lixeira</option>
                <option value="only" @selected(($filters['trashed'] ?? '') === 'only')>Somente lixeira</option>
            </select>
        </div>

        <div class="w-full sm:w-44">
            <label for="cat-filter-sort" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Ordenar</label>
            <select id="cat-filter-sort" name="ordenar" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="sort_order" @selected(($filters['ordenar'] ?? 'sort_order') === 'sort_order')>Ordem manual</option>
                <option value="name_asc" @selected(($filters['ordenar'] ?? '') === 'name_asc')>Nome A-Z</option>
                <option value="recent" @selected(($filters['ordenar'] ?? '') === 'recent')>Mais recentes</option>
            </select>
        </div>
    </x-admin.filter-bar>

    <x-admin.table-card>
        @if ($categories->isEmpty())
            <x-admin.empty-state
                title="Nenhuma categoria encontrada."
                description="Ajuste os filtros ou cadastre uma nova categoria para organizar suas joias."
            >
                <x-ui.button :href="route('admin.categories.create')" variant="primary" size="sm">
                    Nova Categoria
                </x-ui.button>
            </x-admin.empty-state>
        @else
            <table class="w-full min-w-[700px] text-left text-sm">
                <thead>
                    <tr class="border-b border-divider bg-linen/70 text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                        <th class="px-5 py-3">Ordem</th>
                        <th class="px-5 py-3">Categoria</th>
                        <th class="px-5 py-3">Produtos</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Ações</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-divider">
                    @foreach ($categories as $category)
                        <tr class="hover:bg-alabaster/70">
                            <td class="price-tabular px-5 py-3.5 text-graphite">{{ $category->sort_order }}</td>
                            <td class="px-5 py-3.5">
                                <p class="font-medium text-ink break-words">{{ $category->name }}</p>
                                <p class="font-mono text-xs text-graphite">{{ $category->slug }}</p>
                            </td>
                            <td class="price-tabular px-5 py-3.5 text-ink">{{ $category->products_count }}</td>
                            <td class="px-5 py-3.5">
                                <x-admin.status-pill :trashed="$category->trashed()" :active="$category->is_active" />
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-3">
                                    @if ($category->trashed())
                                        <form method="POST" action="{{ route('admin.categories.restore', $category->id) }}">
                                            @csrf
                                            <button type="submit" class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink">
                                                Restaurar
                                            </button>
                                        </form>
                                    @else
                                        <a
                                            href="{{ route('admin.categories.edit', $category) }}"
                                            class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                                        >
                                            Editar
                                        </a>
                                        <form method="POST" action="{{ route('admin.categories.toggle-status', $category) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-graphite underline decoration-silver underline-offset-4 hover:text-ink">
                                                {{ $category->is_active ? 'Desativar' : 'Ativar' }}
                                            </button>
                                        </form>
                                        <form
                                            method="POST"
                                            action="{{ route('admin.categories.destroy', $category) }}"
                                            @submit.prevent="requestConfirm($event.target, {
                                                title: 'Mover categoria para a lixeira?',
                                                message: 'A categoria será ocultada da loja sem apagar o histórico de pedidos. Você poderá restaurá-la depois.',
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

        @if ($categories->hasPages())
            <x-slot:footer>
                {{ $categories->links('vendor.pagination.editorial') }}
            </x-slot:footer>
        @endif
    </x-admin.table-card>
@endsection
