@extends('layouts.store')

@section('title', 'Finalizar Pedido — A. Pratas 925')

@section('content')
    <h1 class="mb-6 text-xl font-medium">Finalizar Pedido pelo WhatsApp</h1>

    <div class="grid gap-6 md:grid-cols-2">
        <section class="rounded border border-[#E8E6E1] bg-white p-6">
            <h2 class="mb-4 text-base font-medium">Resumo do Pedido</h2>

            <ul class="divide-y divide-[#E8E6E1] text-sm">
                @foreach ($cartSummary['items'] as $item)
                    <li class="flex items-center justify-between py-2">
                        <span>{{ $item['product_name'] }} ({{ $item['variant_label'] }}) × {{ $item['quantity'] }}</span>
                        <span>R$ {{ str_replace('.', ',', $item['line_total']) }}</span>
                    </li>
                @endforeach
            </ul>

            <div class="mt-4 border-t border-[#E8E6E1] pt-3 text-sm">
                <p>Subtotal: <strong>R$ {{ str_replace('.', ',', $cartSummary['subtotal_amount']) }}</strong></p>
                <p>Frete: <strong>Grátis (R$ 0,00)</strong></p>
                <p class="mt-1 text-base">Total: <strong>R$ {{ str_replace('.', ',', $cartSummary['total_amount']) }}</strong></p>
            </div>
        </section>

        <section class="rounded border border-[#E8E6E1] bg-white p-6">
            <h2 class="mb-4 text-base font-medium">Dados de Entrega</h2>

            <form method="POST" action="{{ route('checkout.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="checkout_key" value="{{ $checkoutKey }}">
                <input type="hidden" name="price_snapshot_hash" value="{{ $priceSnapshotHash }}">

                <div>
                    <label for="customer_name" class="mb-1 block text-sm font-medium">Nome completo</label>
                    <input id="customer_name" name="customer_name" type="text" required
                           value="{{ old('customer_name', $user?->name) }}"
                           class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
                </div>

                <div>
                    <label for="customer_email" class="mb-1 block text-sm font-medium">E-mail</label>
                    <input id="customer_email" name="customer_email" type="email" required
                           value="{{ old('customer_email', $user?->email) }}"
                           class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
                </div>

                <div>
                    <label for="customer_phone" class="mb-1 block text-sm font-medium">WhatsApp / Telefone com DDD</label>
                    <input id="customer_phone" name="customer_phone" type="text" required
                           value="{{ old('customer_phone', $user?->phone) }}"
                           placeholder="(11) 98888-7777"
                           class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="shipping_zip" class="mb-1 block text-sm font-medium">CEP</label>
                        <input id="shipping_zip" name="shipping_zip" type="text" required
                               value="{{ old('shipping_zip') }}"
                               placeholder="01310-100"
                               class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label for="shipping_state" class="mb-1 block text-sm font-medium">UF</label>
                        <input id="shipping_state" name="shipping_state" type="text" maxlength="2" required
                               value="{{ old('shipping_state') }}"
                               placeholder="SP"
                               class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm uppercase">
                    </div>
                </div>

                <div>
                    <label for="shipping_city" class="mb-1 block text-sm font-medium">Cidade</label>
                    <input id="shipping_city" name="shipping_city" type="text" required
                           value="{{ old('shipping_city') }}"
                           class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
                </div>

                <div>
                    <label for="shipping_neighborhood" class="mb-1 block text-sm font-medium">Bairro</label>
                    <input id="shipping_neighborhood" name="shipping_neighborhood" type="text" required
                           value="{{ old('shipping_neighborhood') }}"
                           class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div class="col-span-2">
                        <label for="shipping_street" class="mb-1 block text-sm font-medium">Logradouro</label>
                        <input id="shipping_street" name="shipping_street" type="text" required
                               value="{{ old('shipping_street') }}"
                               class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label for="shipping_number" class="mb-1 block text-sm font-medium">Número</label>
                        <input id="shipping_number" name="shipping_number" type="text" required
                               value="{{ old('shipping_number') }}"
                               class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
                    </div>
                </div>

                <div>
                    <label for="shipping_complement" class="mb-1 block text-sm font-medium">Complemento (opcional)</label>
                    <input id="shipping_complement" name="shipping_complement" type="text"
                           value="{{ old('shipping_complement') }}"
                           class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
                </div>

                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="confirm_prices" value="1" required class="mt-1 rounded border-[#E8E6E1]">
                    <span>Confirmo os itens, numerações e valores exibidos no resumo acima.</span>
                </label>

                <button type="submit" class="w-full rounded bg-[#141414] px-4 py-2.5 text-sm font-medium text-white">
                    Finalizar pelo WhatsApp
                </button>
            </form>
        </section>
    </div>
@endsection
