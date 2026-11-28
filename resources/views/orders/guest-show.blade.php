<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Pedido {{ $order->order_number }} — A. Pratas 925</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#FAFAFA] text-[#141414] antialiased">
    <main class="mx-auto max-w-3xl px-4 py-10">
        @if (session('status'))
            <div class="mb-4 rounded border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">
                {{ session('status') }}
            </div>
        @endif

        <section class="rounded border border-[#E8E6E1] bg-white p-6">
            <h1 class="text-xl font-medium">Pedido {{ $order->order_number }}</h1>
            <p class="mt-1 text-sm text-[#52525B]">
                Canal: {{ $order->checkout_channel->label() }} · Status: {{ $order->status->label() }}
            </p>
            <p class="mt-1 text-sm text-[#52525B]">
                Destino: {{ $order->shipping_city }}/{{ $order->shipping_state }}
            </p>

            @if ($order->tracking_code)
                <p class="mt-2 text-sm">
                    Código de rastreio: <strong>{{ $order->tracking_code }}</strong>
                </p>
            @endif

            <ul class="mt-4 divide-y divide-[#E8E6E1]">
                @foreach ($order->items as $item)
                    <li class="py-2 text-sm">
                        {{ $item->product_name }} ({{ $item->variant_label }}) × {{ $item->quantity }}
                        — R$ {{ number_format((float) $item->line_total, 2, ',', '.') }}
                    </li>
                @endforeach
            </ul>

            <div class="mt-4 border-t border-[#E8E6E1] pt-3 text-sm">
                <p>Subtotal: R$ {{ number_format((float) $order->subtotal_amount, 2, ',', '.') }}</p>
                <p>Frete: Grátis (R$ {{ number_format((float) $order->shipping_amount, 2, ',', '.') }})</p>
                <p class="mt-1 font-medium">Total: R$ {{ number_format((float) $order->total_amount, 2, ',', '.') }}</p>
            </div>

            @if ($whatsappUrl)
                <div class="mt-6">
                    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer"
                       class="inline-block rounded bg-[#141414] px-4 py-2.5 text-sm font-medium text-white">
                        Abrir / Reabrir Pedido no WhatsApp
                    </a>
                    <p class="mt-2 text-xs text-[#52525B]">
                        Salve o link desta página para acompanhar o andamento do seu pedido.
                    </p>
                </div>
            @elseif ($whatsappError)
                <p class="mt-4 text-sm text-amber-800">{{ $whatsappError }}</p>
            @endif
        </section>
    </main>
</body>
</html>
