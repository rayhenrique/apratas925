@extends('layouts.admin')

@section('title', 'Categorias — Administração A. Pratas 925')

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-medium">Categorias</h1>
        <a href="{{ route('admin.categories.create') }}" class="rounded bg-[#141414] px-3 py-1.5 text-sm text-white">
            Nova Categoria
        </a>
    </div>

    <form method="GET" action="{{ route('admin.categories.index') }}" class="mb-4 flex flex-wrap gap-2 rounded border border-[#E8E6E1] bg-white p-3 text-sm">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Buscar nome ou slug..."
               class="rounded border border-[#E8E6E1] px-2.5 py-1">
        <select name="status" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="">Todos os status</option>
            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Ativas</option>
            <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inativas</option>
        </select>
        <select name="trashed" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="without" @selected(($filters['trashed'] ?? 'without') === 'without')>Sem lixeira</option>
            <option value="with" @selected(($filters['trashed'] ?? '') === 'with')>Com lixeira</option>
            <option value="only" @selected(($filters['trashed'] ?? '') === 'only')>Somente lixeira</option>
        </select>
        <select name="ordenar" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="sort_order" @selected(($filters['ordenar'] ?? 'sort_order') === 'sort_order')>Ordem manual</option>
            <option value="name_asc" @selected(($filters['ordenar'] ?? '') === 'name_asc')>Nome A-Z</option>
            <option value="recent" @selected(($filters['ordenar'] ?? '') === 'recent')>Mais recentes</option>
        </select>
        <button type="submit" class="rounded border border-[#E8E6E1] px-3 py-1">Filtrar</button>
    </form>

    <div class="overflow-x-auto rounded border border-[#E8E6E1] bg-white">
        <table class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-[#E8E6E1] text-xs uppercase text-[#52525B]">
                    <th class="p-3">Ordem</th>
                    <th class="p-3">Nome</th>
                    <th class="p-3">Slug</th>
                    <th class="p-3">Produtos</th>
                    <th class="p-3">Status</th>
                    <th class="p-3 text-right">Ações</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E8E6E1]">
                @forelse ($categories as $category)
                    <tr>
                        <td class="p-3">{{ $category->sort_order }}</td>
                        <td class="p-3 font-medium">{{ $category->name }}</td>
                        <td class="p-3 text-xs text-[#52525B]">{{ $category->slug }}</td>
                        <td class="p-3">{{ $category->products_count }}</td>
                        <td class="p-3">
                            @if ($category->trashed())
                                <span class="text-xs text-red-700">Na lixeira</span>
                            @elseif ($category->is_active)
                                <span class="text-xs text-emerald-700">Ativa</span>
                            @else
                                <span class="text-xs text-amber-700">Inativa</span>
                            @endif
                        </td>
                        <td class="p-3 text-right">
                            @if ($category->trashed())
                                <form method="POST" action="{{ route('admin.categories.restore', $category->id) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="underline">Restaurar</button>
                                </form>
                            @else
                                <a href="{{ route('admin.categories.edit', $category) }}" class="mr-2 underline">Editar</a>
                                <form method="POST" action="{{ route('admin.categories.toggle-status', $category) }}" class="mr-2 inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="underline">
                                        {{ $category->is_active ? 'Desativar' : 'Ativar' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.categories.destroy', $category) }}" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-700 underline">Excluir</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="p-4 text-center text-[#52525B]">Nenhuma categoria encontrada.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $categories->links() }}</div>
@endsection
