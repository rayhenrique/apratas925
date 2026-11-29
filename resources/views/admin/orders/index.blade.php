@extends('layouts.admin')

@section('title', 'Pedidos — Administração A. Pratas 925')

@php
    $hasFilters = ($filters['q'] ?? '') !== ''
        || ($filters['status'] ?? '') !== ''
        || ($filters['channel'] ?? '') !== '';
@endphp

@section('content')
    <x-admin.page-header
        eyebrow="Operação"
        title="Pedidos"
        subtitle="Acompanhe reservas, confirme pagamentos manuais, atualize rastreios e gerencie notas internas."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Pedidos'],
        ]"
    />

    <x-admin.filter-bar
        :action="route('admin.orders.index')"
        :reset-href="route('admin.orders.index')"
        :has-filters="$hasFilters"
    >
        <div class="min-w-[220px] flex-1">
            <label for="ord-filter-q" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Buscar</label>
            <input
                id="ord-filter-q"
                type="search"
                name="q"
                value="{{ $filters['q'] ?? '' }}"
                placeholder="Código, cliente, e-mail ou rastreio..."
                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3 text-base sm:text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none"
            >
        </div>

        <div class="w-full sm:w-48">
            <label for="ord-filter-status" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Status</label>
            <select id="ord-filter-status" name="status" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="">Todos os status</option>
                @foreach ($statusCases as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>
                        {{ $status->label() }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="w-full sm:w-44">
            <label for="ord-filter-channel" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Canal</label>
            <select id="ord-filter-channel" name="channel" class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none">
                <option value="">Todos os canais</option>
                @foreach ($channelCases as $channel)
                    <option value="{{ $channel->value }}" @selected(($filters['channel'] ?? '') === $channel->value)>
                        {{ $channel->label() }}
                    </option>
                @endforeach
            </select>
        </div>
    </x-admin.filter-bar>

    <x-admin.table-card>
        @if ($orders->isEmpty())
            <x-admin.empty-state
                title="Nenhum pedido encontrado."
                description="Ajuste os filtros aplicados ou aguarde novos pedidos registrados na loja."
            />
        @else
            <table class="w-full min-w-[780px] text-left text-sm">
                <thead>
                    <tr class="border-b border-divider bg-linen/70 text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                        <th class="px-5 py-3">Código</th>
                        <th class="px-5 py-3">Cliente</th>
                        <th class="px-5 py-3">Canal</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3">Total</th>
                        <th class="px-5 py-3">Itens</th>
                        <th class="px-5 py-3 text-right">Ações</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-divider">
                    @foreach ($orders as $order)
                        <tr class="hover:bg-alabaster/70">
                            <td class="price-tabular px-5 py-3.5 font-medium text-ink">
                                {{ $order->order_number }}
                                <p class="text-[11px] font-normal text-graphite">{{ $order->created_at?->format('d/m/Y H:i') }}</p>
                            </td>
                            <td class="px-5 py-3.5">
                                <p class="font-medium text-ink break-words">{{ $order->customer_name }}</p>
                                <p class="text-xs text-graphite break-all">{{ $order->customer_email }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-graphite">{{ $order->checkout_channel->label() }}</td>
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-order.status-badge :status="$order->status" />
                                    @if (in_array($order->status->value, ['awaiting_whatsapp', 'pending_payment'], true) && $order->reserved_until && $order->reserved_until->isPast())
                                        <x-ui.badge variant="sold-out">Reserva vencida</x-ui.badge>
                                    @endif
                                </div>
                            </td>
                            <td class="price-tabular px-5 py-3.5 font-medium text-ink">
                                R$ {{ number_format((float) $order->total_amount, 2, ',', '.') }}
                            </td>
                            <td class="price-tabular px-5 py-3.5 text-graphite">{{ $order->items_count }}</td>
                            <td class="px-5 py-3.5 text-right">
                                <x-ui.button :href="route('admin.orders.show', $order)" variant="secondary" size="sm">
                                    Gerenciar
                                </x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($orders->hasPages())
            <x-slot:footer>
                {{ $orders->links('vendor.pagination.editorial') }}
            </x-slot:footer>
        @endif
    </x-admin.table-card>
@endsection
