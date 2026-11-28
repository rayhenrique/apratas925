@extends('layouts.admin')

@section('title', 'Variações e Estoque — Administração A. Pratas 925')

@section('content')
    <div class="mb-4 flex items-center justify-between">
        <h1 class="text-xl font-medium">Variações e Ajuste de Estoque</h1>
        <p class="text-xs text-[#52525B]">Alerta de estoque baixo: &le; {{ $lowStockThreshold }} unidade(s)</p>
    </div>

    <form method="GET" action="{{ route('admin.variants.index') }}" class="mb-4 flex flex-wrap gap-2 rounded border border-[#E8E6E1] bg-white p-3 text-sm">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="SKU, numeração ou produto..."
               class="rounded border border-[#E8E6E1] px-2.5 py-1">
        <select name="product_id" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="">Todos os produtos</option>
            @foreach ($products as $product)
                <option value="{{ $product->id }}" @selected((string) ($filters['product_id'] ?? '') === (string) $product->id)>
                    {{ $product->name }}
                </option>
            @endforeach
        </select>
        <select name="stock" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="">Todo estoque</option>
            <option value="low" @selected(($filters['stock'] ?? '') === 'low')>Estoque baixo</option>
            <option value="out" @selected(($filters['stock'] ?? '') === 'out')>Esgotado (0)</option>
            <option value="in_stock" @selected(($filters['stock'] ?? '') === 'in_stock')>Disponível (&gt; 0)</option>
        </select>
        <select name="trashed" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="without" @selected(($filters['trashed'] ?? 'without') === 'without')>Sem lixeira</option>
            <option value="with" @selected(($filters['trashed'] ?? '') === 'with')>Com lixeira</option>
            <option value="only" @selected(($filters['trashed'] ?? '') === 'only')>Somente lixeira</option>
        </select>
        <button type="submit" class="rounded border border-[#E8E6E1] px-3 py-1">Filtrar</button>
    </form>

    <div class="overflow-x-auto rounded border border-[#E8E6E1] bg-white">
        <table class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-[#E8E6E1] text-xs uppercase text-[#52525B]">
                    <th class="p-3">SKU</th>
                    <th class="p-3">Produto / Variação</th>
                    <th class="p-3">Preço Efetivo</th>
                    <th class="p-3">Disponível</th>
                    <th class="p-3 text-right">Ajuste Transacional</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E8E6E1]">
                @forelse ($variants as $variant)
                    <tr>
                        <td class="p-3 font-mono text-xs">{{ $variant->sku }}</td>
                        <td class="p-3">
                            <a href="{{ route('admin.products.edit', $variant->product_id) }}" class="font-medium underline">
                                {{ $variant->product?->name }} — {{ $variant->label }}
                            </a>
                            @if ($variant->trashed())
                                <span class="ml-1 text-xs text-red-700">(Lixeira)</span>
                            @endif
                        </td>
                        <td class="p-3">R$ {{ number_format((float) ($variant->effective_price ?? '0.00'), 2, ',', '.') }}</td>
                        <td class="p-3 font-medium">{{ $variant->stock_quantity }}</td>
                        <td class="p-3 text-right">
                            @if ($variant->trashed())
                                <form method="POST" action="{{ route('admin.products.variants.restore', [$variant->product_id, $variant->id]) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="underline">Restaurar</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.products.variants.adjust-stock', [$variant->product_id, $variant->id]) }}" class="inline-flex items-center gap-1.5">
                                    @csrf
                                    <select name="direction" class="rounded border border-[#E8E6E1] px-2 py-1 text-xs">
                                        <option value="increment">+ Entrada</option>
                                        <option value="decrement">- Saída</option>
                                    </select>
                                    <input type="number" name="quantity" value="1" min="1" class="w-20 rounded border border-[#E8E6E1] px-2 py-1 text-xs">
                                    <button type="submit" class="rounded bg-[#141414] px-2.5 py-1 text-xs text-white">Aplicar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="p-4 text-center text-[#52525B]">Nenhuma variação encontrada.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $variants->links() }}</div>
@endsection
