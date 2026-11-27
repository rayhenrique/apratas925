<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Meus Pedidos — A. Pratas 925</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#FAFAFA] text-[#141414] antialiased">
    <main class="mx-auto max-w-3xl px-4 py-10">
        <div class="mb-6 flex items-center justify-between">
            <h1 class="text-xl font-medium">Meus Pedidos</h1>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="rounded border border-[#E8E6E1] bg-white px-3 py-1.5 text-sm">
                    Sair
                </button>
            </form>
        </div>

        @forelse ($orders as $order)
            <article class="mb-3 flex items-center justify-between rounded border border-[#E8E6E1] bg-white p-4">
                <div>
                    <p class="font-medium">Pedido {{ $order->order_number }}</p>
                    <p class="text-sm text-[#52525B]">
                        {{ $order->status->label() }} · R$ {{ number_format((float) $order->total_amount, 2, ',', '.') }}
                    </p>
                </div>
                <a href="{{ route('account.orders.show', $order) }}" class="text-sm underline">Ver detalhes</a>
            </article>
        @empty
            <p class="rounded border border-[#E8E6E1] bg-white p-4 text-sm text-[#52525B]">
                Você ainda não possui pedidos registrados.
            </p>
        @endforelse
    </main>
</body>
</html>
