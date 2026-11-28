@extends('layouts.store')

@section('title', $product->name.' — A. Pratas 925')

@section('content')
    <div class="rounded border border-[#E8E6E1] bg-white p-6">
        <p class="text-xs text-[#52525B]">{{ $product->category?->name }} · Prata {{ $product->material_purity }}</p>
        <h1 class="mt-1 text-2xl font-medium">{{ $product->name }}</h1>
        <p class="mt-2 text-sm text-[#52525B]">{{ $product->short_description }}</p>
        <p class="mt-2 text-lg font-medium">Base: R$ {{ number_format((float) $product->base_price, 2, ',', '.') }}</p>

        @if (! $product->isAvailableForSale())
            <p class="mt-3 rounded border border-red-200 bg-red-50 p-3 text-sm text-red-900">
                Produto esgotado no momento.
            </p>
        @endif

        <h2 class="mt-6 mb-3 text-sm font-medium uppercase tracking-wider text-[#52525B]">Variações / Numerações</h2>
        <div class="space-y-3">
            @forelse ($product->variants as $variant)
                @php
                    $variantPrice = $variant->price_override ?? $product->base_price;
                @endphp
                <div class="flex flex-wrap items-center justify-between gap-3 rounded border border-[#E8E6E1] p-3">
                    <div>
                        <p class="font-medium">{{ $variant->label }} <span class="text-xs text-[#52525B]">({{ $variant->sku }})</span></p>
                        <p class="text-sm">R$ {{ number_format((float) $variantPrice, 2, ',', '.') }}</p>
                    </div>

                    @if ($variant->hasStock())
                        <form method="POST" action="{{ route('cart.items.store') }}" class="flex items-center gap-2">
                            @csrf
                            <input type="hidden" name="product_variant_id" value="{{ $variant->id }}">
                            <input type="number" name="quantity" value="1" min="1" max="{{ $variant->stock_quantity }}"
                                   class="w-20 rounded border border-[#E8E6E1] px-2 py-1 text-sm">
                            <button type="submit" class="rounded bg-[#141414] px-3 py-1.5 text-sm text-white">
                                Adicionar ao carrinho
                            </button>
                        </form>
                    @else
                        <span class="text-xs font-medium text-red-700">Esgotado</span>
                    @endif
                </div>
            @empty
                <p class="text-sm text-[#52525B]">Nenhuma variação ativa cadastrada.</p>
            @endforelse
        </div>
    </div>
@endsection
