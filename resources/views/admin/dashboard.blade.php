@extends('layouts.admin')

@section('title', 'Dashboard — Administração A. Pratas 925')

@section('content')
    <div class="mb-6">
        <h1 class="text-xl font-medium">Painel Administrativo</h1>
        <p class="text-sm text-[#52525B]">Conectado como {{ $user->name }} ({{ $user->role->label() }})</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded border border-[#E8E6E1] bg-white p-4">
            <p class="text-xs uppercase text-[#52525B]">Produtos</p>
            <p class="mt-1 text-2xl font-semibold">{{ $metrics['products']['total'] }}</p>
            <p class="mt-1 text-xs text-[#52525B]">
                Ativos: {{ $metrics['products']['active'] }} · Inativos: {{ $metrics['products']['inactive'] }} · Lixeira: {{ $metrics['products']['trashed'] }}
            </p>
        </div>

        <div class="rounded border border-[#E8E6E1] bg-white p-4">
            <p class="text-xs uppercase text-[#52525B]">Estoque Baixo (&le; {{ $metrics['variants']['low_stock_threshold'] }})</p>
            <p class="mt-1 text-2xl font-semibold">{{ $metrics['variants']['low_stock_count'] }}</p>
            <p class="mt-1 text-xs text-[#52525B]">
                Esgotadas: {{ $metrics['variants']['out_of_stock_count'] }} de {{ $metrics['variants']['total'] }} variações
            </p>
        </div>

        <div class="rounded border border-[#E8E6E1] bg-white p-4">
            <p class="text-xs uppercase text-[#52525B]">Vendas Confirmadas</p>
            <p class="mt-1 text-2xl font-semibold">
                R$ {{ number_format((float) $metrics['confirmed_sales']['total_revenue'], 2, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-[#52525B]">
                {{ $metrics['confirmed_sales']['orders_count'] }} pedido(s) pago(s)/enviado(s)/entregue(s)
            </p>
        </div>

        <div class="rounded border border-[#E8E6E1] bg-white p-4">
            <p class="text-xs uppercase text-[#52525B]">Aguardando WhatsApp</p>
            <p class="mt-1 text-2xl font-semibold">{{ $metrics['orders_by_status']['awaiting_whatsapp'] ?? 0 }}</p>
            <p class="mt-1 text-xs text-[#52525B]">
                Cancelados: {{ $metrics['orders_by_status']['cancelled'] ?? 0 }}
            </p>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded border border-[#E8E6E1] bg-white p-4">
            <h2 class="mb-3 text-sm font-medium uppercase text-[#52525B]">Pedidos por Status</h2>
            <ul class="divide-y divide-[#E8E6E1] text-sm">
                @foreach ($statusCases as $status)
                    <li class="flex items-center justify-between py-2">
                        <span>{{ $status->label() }}</span>
                        <span class="font-medium">{{ $metrics['orders_by_status'][$status->value] ?? 0 }}</span>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="rounded border border-[#E8E6E1] bg-white p-4">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-medium uppercase text-[#52525B]">Alertas de Estoque Baixo</h2>
                <a href="{{ route('admin.variants.index', ['stock' => 'low']) }}" class="text-xs underline">Ver todos</a>
            </div>
            @if ($metrics['low_stock_variants']->isEmpty())
                <p class="text-sm text-[#52525B]">Nenhuma variação com estoque baixo.</p>
            @else
                <ul class="divide-y divide-[#E8E6E1] text-sm">
                    @foreach ($metrics['low_stock_variants'] as $variant)
                        <li class="flex items-center justify-between py-2">
                            <div>
                                <a href="{{ route('admin.products.edit', $variant->product_id) }}" class="font-medium underline">
                                    {{ $variant->product?->name }} — {{ $variant->label }}
                                </a>
                                <p class="text-xs text-[#52525B]">SKU: {{ $variant->sku }}</p>
                            </div>
                            <span class="font-medium">{{ $variant->stock_quantity }} un.</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section class="mt-6 rounded border border-[#E8E6E1] bg-white p-4">
        <div class="mb-3 flex items-center justify-between">
            <h2 class="text-sm font-medium uppercase text-[#52525B]">Pedidos Recentes</h2>
            <a href="{{ route('admin.orders.index') }}" class="text-xs underline">Gerenciar pedidos</a>
        </div>
        @if ($metrics['recent_orders']->isEmpty())
            <p class="text-sm text-[#52525B]">Nenhum pedido registrado.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-[#E8E6E1] text-xs uppercase text-[#52525B]">
                            <th class="py-2">Código</th>
                            <th class="py-2">Cliente</th>
                            <th class="py-2">Status</th>
                            <th class="py-2">Total</th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E8E6E1]">
                        @foreach ($metrics['recent_orders'] as $order)
                            <tr>
                                <td class="py-2 font-medium">{{ $order->order_number }}</td>
                                <td class="py-2">{{ $order->customer_name }}</td>
                                <td class="py-2">{{ $order->status->label() }}</td>
                                <td class="py-2">R$ {{ number_format((float) $order->total_amount, 2, ',', '.') }}</td>
                                <td class="py-2 text-right">
                                    <a href="{{ route('admin.orders.show', $order) }}" class="underline">Detalhes</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
