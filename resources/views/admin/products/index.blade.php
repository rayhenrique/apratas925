@extends('layouts.admin')

@section('title', 'Produtos — Administração A. Pratas 925')

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-medium">Produtos</h1>
        <a href="{{ route('admin.products.create') }}" class="rounded bg-[#141414] px-3 py-1.5 text-sm text-white">
            Novo Produto
        </a>
    </div>

    <form method="GET" action="{{ route('admin.products.index') }}" class="mb-4 flex flex-wrap gap-2 rounded border border-[#E8E6E1] bg-white p-3 text-sm">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nome, slug ou SKU..."
               class="rounded border border-[#E8E6E1] px-2.5 py-1">
        <select name="category_id" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="">Todas as categorias</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>
                    {{ $category->name }}
                </option>
            @endforeach
        </select>
        <select name="status" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="">Todos os status</option>
            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Ativos</option>
            <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inativos</option>
        </select>
        <select name="featured" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="">Destaque: todos</option>
            <option value="1" @selected(($filters['featured'] ?? '') === '1')>Em destaque</option>
            <option value="0" @selected(($filters['featured'] ?? '') === '0')>Sem destaque</option>
        </select>
        <select name="trashed" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="without" @selected(($filters['trashed'] ?? 'without') === 'without')>Sem lixeira</option>
            <option value="with" @selected(($filters['trashed'] ?? '') === 'with')>Com lixeira</option>
            <option value="only" @selected(($filters['trashed'] ?? '') === 'only')>Somente lixeira</option>
        </select>
        <select name="ordenar" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="recent" @selected(($filters['ordenar'] ?? 'recent') === 'recent')>Mais recentes</option>
            <option value="name_asc" @selected(($filters['ordenar'] ?? '') === 'name_asc')>Nome A-Z</option>
            <option value="price_asc" @selected(($filters['ordenar'] ?? '') === 'price_asc')>Menor preço</option>
            <option value="price_desc" @selected(($filters['ordenar'] ?? '') === 'price_desc')>Maior preço</option>
        </select>
        <button type="submit" class="rounded border border-[#E8E6E1] px-3 py-1">Filtrar</button>
    </form>

    <div class="overflow-x-auto rounded border border-[#E8E6E1] bg-white">
        <table class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-[#E8E6E1] text-xs uppercase text-[#52525B]">
                    <th class="p-3">Produto</th>
                    <th class="p-3">Categoria</th>
                    <th class="p-3">Preço Base</th>
                    <th class="p-3">Variações / Estoque</th>
                    <th class="p-3">Status</th>
                    <th class="p-3 text-right">Ações</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E8E6E1]">
                @forelse ($products as $product)
                    <tr>
                        <td class="p-3">
                            <p class="font-medium">{{ $product->name }}</p>
                            <p class="text-xs text-[#52525B]">{{ $product->slug }}</p>
                        </td>
                        <td class="p-3">{{ $product->category?->name ?? '—' }}</td>
                        <td class="p-3">R$ {{ number_format((float) $product->base_price, 2, ',', '.') }}</td>
                        <td class="p-3">{{ $product->variants_count }} var. · {{ (int) ($product->total_stock ?? 0) }} un.</td>
                        <td class="p-3">
                            @if ($product->trashed())
                                <span class="text-xs text-red-700">Na lixeira</span>
                            @elseif ($product->is_active)
                                <span class="text-xs text-emerald-700">Ativo{{ $product->is_featured ? ' · Destaque' : '' }}</span>
                            @else
                                <span class="text-xs text-amber-700">Inativo</span>
                            @endif
                        </td>
                        <td class="p-3 text-right">
                            @if ($product->trashed())
                                <form method="POST" action="{{ route('admin.products.restore', $product->id) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="underline">Restaurar</button>
                                </form>
                            @else
                                <a href="{{ route('admin.products.edit', $product) }}" class="mr-2 underline">Editar</a>
                                <form method="POST" action="{{ route('admin.products.toggle-status', $product) }}" class="mr-2 inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="underline">
                                        {{ $product->is_active ? 'Desativar' : 'Ativar' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.products.destroy', $product) }}" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-700 underline">Excluir</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="p-4 text-center text-[#52525B]">Nenhum produto encontrado.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $products->links() }}</div>
@endsection
