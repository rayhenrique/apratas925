@extends('layouts.store')

@section('title', 'Catálogo — A. Pratas 925')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-xl font-medium">Catálogo Prata 925</h1>

        <form method="GET" action="{{ route('products.index') }}" class="flex flex-wrap gap-2">
            @if ($filters['q'])
                <input type="hidden" name="q" value="{{ $filters['q'] }}">
            @endif

            <select name="categoria" class="rounded border border-[#E8E6E1] bg-white px-3 py-1.5 text-sm">
                <option value="">Todas as categorias</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->slug }}" @selected($filters['categoria'] === $category->slug)>
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>

            <select name="ordenar" class="rounded border border-[#E8E6E1] bg-white px-3 py-1.5 text-sm">
                <option value="destaque" @selected($filters['ordenar'] === 'destaque')>Destaques</option>
                <option value="recentes" @selected($filters['ordenar'] === 'recentes')>Mais recentes</option>
                <option value="menor_preco" @selected($filters['ordenar'] === 'menor_preco')>Menor preço</option>
                <option value="maior_preco" @selected($filters['ordenar'] === 'maior_preco')>Maior preço</option>
                <option value="nome" @selected($filters['ordenar'] === 'nome')>Nome (A-Z)</option>
            </select>

            <button type="submit" class="rounded bg-[#141414] px-3 py-1.5 text-sm text-white">Filtrar</button>
        </form>
    </div>

    <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">
        @forelse ($products as $product)
            <article class="rounded border border-[#E8E6E1] bg-white p-4">
                <p class="text-xs text-[#52525B]">{{ $product->category?->name }}</p>
                <h2 class="mt-1 font-medium">
                    <a href="{{ route('products.show', $product->slug) }}" class="underline">{{ $product->name }}</a>
                </h2>
                <p class="mt-1 text-sm">R$ {{ number_format((float) $product->base_price, 2, ',', '.') }}</p>
                <p class="mt-1 text-xs {{ $product->isAvailableForSale() ? 'text-emerald-700' : 'text-red-700' }}">
                    {{ $product->isAvailableForSale() ? 'Disponível' : 'Esgotado' }}
                </p>
            </article>
        @empty
            <p class="col-span-full rounded border border-[#E8E6E1] bg-white p-4 text-sm text-[#52525B]">
                Nenhum produto encontrado para os filtros informados.
            </p>
        @endforelse
    </div>

    <div class="mt-6">
        {{ $products->links() }}
    </div>
@endsection
