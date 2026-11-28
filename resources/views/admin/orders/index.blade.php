@extends('layouts.admin')

@section('title', 'Pedidos — Administração A. Pratas 925')

@section('content')
    <div class="mb-4 flex items-center justify-between">
        <h1 class="text-xl font-medium">Pedidos</h1>
    </div>

    <form method="GET" action="{{ route('admin.orders.index') }}" class="mb-4 flex flex-wrap gap-2 rounded border border-[#E8E6E1] bg-white p-3 text-sm">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Código, cliente, e-mail ou rastreio..."
               class="rounded border border-[#E8E6E1] px-2.5 py-1">
        <select name="status" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="">Todos os status</option>
            @foreach ($statusCases as $status)
                <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>
                    {{ $status->label() }}
                </option>
            @endforeach
        </select>
        <select name="channel" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            <option value="">Todos os canais</option>
            @foreach ($channelCases as $channel)
                <option value="{{ $channel->value }}" @selected(($filters['channel'] ?? '') === $channel->value)>
                    {{ $channel->label() }}
                </option>
            @endforeach
        </select>
        <button type="submit" class="rounded border border-[#E8E6E1] px-3 py-1">Filtrar</button>
    </form>

    <div class="overflow-x-auto rounded border border-[#E8E6E1] bg-white">
        <table class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-[#E8E6E1] text-xs uppercase text-[#52525B]">
                    <th class="p-3">Código</th>
                    <th class="p-3">Cliente</th>
                    <th class="p-3">Canal</th>
                    <th class="p-3">Status</th>
                    <th class="p-3">Total</th>
                    <th class="p-3">Itens</th>
                    <th class="p-3 text-right">Ações</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E8E6E1]">
                @forelse ($orders as $order)
                    <tr>
                        <td class="p-3 font-medium">{{ $order->order_number }}</td>
                        <td class="p-3">
                            <p>{{ $order->customer_name }}</p>
                            <p class="text-xs text-[#52525B]">{{ $order->customer_email }}</p>
                        </td>
                        <td class="p-3">{{ $order->checkout_channel->label() }}</td>
                        <td class="p-3">{{ $order->status->label() }}</td>
                        <td class="p-3">R$ {{ number_format((float) $order->total_amount, 2, ',', '.') }}</td>
                        <td class="p-3">{{ $order->items_count }}</td>
                        <td class="p-3 text-right">
                            <a href="{{ route('admin.orders.show', $order) }}" class="underline">Gerenciar</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="p-4 text-center text-[#52525B]">Nenhum pedido encontrado.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $orders->links() }}</div>
@endsection
