@extends('layouts.store')

@section('title', 'Carrinho — A. Pratas 925')

@section('content')
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-medium">Carrinho</h1>
        @if ($cartSummary['distinct_items_count'] > 0)
            <form method="POST" action="{{ route('cart.clear') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="rounded border border-[#E8E6E1] bg-white px-3 py-1.5 text-sm">
                    Limpar carrinho
                </button>
            </form>
        @endif
    </div>

    @if ($cartSummary['warnings'] !== [])
        <div class="mb-4 rounded border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <ul class="list-disc pl-4">
                @foreach ($cartSummary['warnings'] as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @forelse ($cartSummary['items'] as $item)
        <article class="mb-3 flex flex-wrap items-center justify-between gap-4 rounded border border-[#E8E6E1] bg-white p-4">
            <div>
                <p class="font-medium">{{ $item['product_name'] }} — {{ $item['variant_label'] }}</p>
                <p class="text-sm text-[#52525B]">
                    Unitário: R$ {{ str_replace('.', ',', $item['unit_price']) }}
                    @if ($item['price_changed'] && $item['previous_unit_price'] !== null)
                        <span class="text-amber-700">(anterior: R$ {{ str_replace('.', ',', $item['previous_unit_price']) }})</span>
                    @endif
                </p>
                @if ($item['issue_message'])
                    <p class="mt-1 text-xs text-red-700">{{ $item['issue_message'] }}</p>
                @endif
            </div>

            <div class="flex items-center gap-3">
                <form method="POST" action="{{ route('cart.items.update', $item['variant_id']) }}" class="flex items-center gap-2">
                    @csrf
                    @method('PATCH')
                    <input type="number" name="quantity" value="{{ $item['quantity'] }}" min="0" max="99"
                           class="w-20 rounded border border-[#E8E6E1] px-2 py-1 text-sm">
                    <button type="submit" class="rounded border border-[#E8E6E1] px-3 py-1 text-sm">Atualizar</button>
                </form>

                <form method="POST" action="{{ route('cart.items.destroy', $item['variant_id']) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm text-red-700 underline">Remover</button>
                </form>
            </div>
        </article>
    @empty
        <p class="rounded border border-[#E8E6E1] bg-white p-4 text-sm text-[#52525B]">
            Seu carrinho está vazio.
        </p>
    @endforelse

    <section class="mt-6 rounded border border-[#E8E6E1] bg-white p-4 text-sm">
        <p>Subtotal: <strong>R$ {{ str_replace('.', ',', $cartSummary['subtotal_amount']) }}</strong></p>
        <p>Frete: <strong>R$ {{ str_replace('.', ',', $cartSummary['shipping_amount']) }}</strong> (Frete Grátis)</p>
        <p class="mt-1 text-base">Total: <strong>R$ {{ str_replace('.', ',', $cartSummary['total_amount']) }}</strong></p>

        @if ($cartSummary['can_checkout'])
            <div class="mt-4">
                <a href="{{ route('checkout.index') }}"
                   class="inline-block rounded bg-[#141414] px-4 py-2 text-sm font-medium text-white">
                    Ir para o Checkout
                </a>
            </div>
        @endif
    </section>
@endsection
