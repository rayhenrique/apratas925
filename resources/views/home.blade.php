@extends('layouts.store')

@section('title', 'A. Pratas 925 — Prata 925 Legítima')

@section('content')
    <section class="mb-6 rounded border border-[#E8E6E1] bg-white p-6">
        <p class="text-xs uppercase tracking-wider text-[#52525B]">{{ $storeSettings->free_shipping_label }}</p>
        <h1 class="mt-2 text-2xl font-medium">A. Pratas 925</h1>
        <p class="mt-1 text-sm text-[#52525B]">Joias em Prata 925 legítima.</p>
    </section>

    <section class="mb-8">
        <h2 class="mb-3 text-lg font-medium">Categorias</h2>
        <div class="flex flex-wrap gap-2">
            @foreach ($categories as $category)
                <a href="{{ route('products.index', ['categoria' => $category->slug]) }}"
                   class="rounded border border-[#E8E6E1] bg-white px-3 py-1.5 text-sm">
                    {{ $category->name }}
                </a>
            @endforeach
        </div>
    </section>

    <section>
        <h2 class="mb-3 text-lg font-medium">Destaques</h2>
        <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
            @forelse ($featuredProducts as $product)
                <article class="rounded border border-[#E8E6E1] bg-white p-4">
                    <p class="text-xs text-[#52525B]">{{ $product->category?->name }}</p>
                    <h3 class="mt-1 font-medium">
                        <a href="{{ route('products.show', $product->slug) }}" class="underline">{{ $product->name }}</a>
                    </h3>
                    <p class="mt-1 text-sm">R$ {{ number_format((float) $product->base_price, 2, ',', '.') }}</p>
                    <p class="mt-1 text-xs {{ $product->isAvailableForSale() ? 'text-emerald-700' : 'text-red-700' }}">
                        {{ $product->isAvailableForSale() ? 'Disponível' : 'Esgotado' }}
                    </p>
                </article>
            @empty
                <p class="text-sm text-[#52525B]">Nenhum produto em destaque no momento.</p>
            @endforelse
        </div>
    </section>
@endsection
