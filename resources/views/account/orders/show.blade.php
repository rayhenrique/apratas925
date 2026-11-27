<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pedido {{ $order->order_number }} — A. Pratas 925</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#FAFAFA] text-[#141414] antialiased">
    <main class="mx-auto max-w-3xl px-4 py-10">
        <a href="{{ route('account.orders.index') }}" class="mb-4 inline-block text-sm underline">
            Voltar para meus pedidos
        </a>

        <section class="rounded border border-[#E8E6E1] bg-white p-6">
            <h1 class="text-xl font-medium">Pedido {{ $order->order_number }}</h1>
            <p class="mt-1 text-sm text-[#52525B]">
                Canal: {{ $order->checkout_channel->label() }} · Status: {{ $order->status->label() }}
            </p>
            <p class="mt-2 text-sm">
                Total: R$ {{ number_format((float) $order->total_amount, 2, ',', '.') }}
            </p>

            <ul class="mt-4 divide-y divide-[#E8E6E1]">
                @foreach ($order->items as $item)
                    <li class="py-2 text-sm">
                        {{ $item->product_name }} ({{ $item->variant_label }}) × {{ $item->quantity }}
                        — R$ {{ number_format((float) $item->line_total, 2, ',', '.') }}
                    </li>
                @endforeach
            </ul>
        </section>
    </main>
</body>
</html>
