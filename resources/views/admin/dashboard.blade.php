@extends('layouts.admin')

@section('title', 'Dashboard — Administração A. Pratas 925')

@section('content')
    <x-admin.page-header
        eyebrow="Visão Operacional"
        title="Painel Administrativo"
        subtitle="Conectado como {{ $user->name }} ({{ $user->role->label() }}). Indicadores em tempo real da operação."
        :breadcrumbs="[['label' => 'Dashboard']]"
    >
        <x-slot:actions>
            <x-ui.button :href="route('admin.products.create')" variant="primary" size="sm">
                Novo Produto
            </x-ui.button>
            <x-ui.button :href="route('admin.categories.create')" variant="secondary" size="sm">
                Nova Categoria
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Indicadores Reais (AdminDashboardService) --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.metric-card
            label="Produtos"
            :value="$metrics['products']['total']"
            detail="Ativos: {{ $metrics['products']['active'] }} · Inativos: {{ $metrics['products']['inactive'] }} · Lixeira: {{ $metrics['products']['trashed'] }}"
            :href="route('admin.products.index')"
        />

        <x-admin.metric-card
            label="Estoque Baixo (≤ {{ $metrics['variants']['low_stock_threshold'] }})"
            :value="$metrics['variants']['low_stock_count']"
            detail="Esgotadas: {{ $metrics['variants']['out_of_stock_count'] }} de {{ $metrics['variants']['total'] }} variações"
            :href="route('admin.variants.index', ['stock' => 'low'])"
            :tone="$metrics['variants']['low_stock_count'] > 0 ? 'warning' : 'default'"
        />

        <x-admin.metric-card
            label="Vendas Confirmadas"
            :value="'R$ '.number_format((float) $metrics['confirmed_sales']['total_revenue'], 2, ',', '.')"
            detail="{{ $metrics['confirmed_sales']['orders_count'] }} pedido(s) pago(s)/enviado(s)/entregue(s)"
            :href="route('admin.orders.index')"
            tone="success"
        />

        <x-admin.metric-card
            label="Aguardando WhatsApp"
            :value="$metrics['orders_by_status']['awaiting_whatsapp'] ?? 0"
            detail="Cancelados: {{ $metrics['orders_by_status']['cancelled'] ?? 0 }}"
            :href="route('admin.orders.index', ['status' => 'awaiting_whatsapp'])"
            :tone="($metrics['orders_by_status']['awaiting_whatsapp'] ?? 0) > 0 ? 'warning' : 'default'"
        />
    </div>

    {{-- Atalhos para Operações Frequentes --}}
    <div class="mt-6 flex flex-wrap items-center gap-2 rounded-[4px] border border-hairline bg-linen px-4 py-3">
        <span class="mr-2 text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">Atalhos rápidos:</span>
        <a href="{{ route('admin.orders.index', ['status' => 'awaiting_whatsapp']) }}" class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-3 text-xs font-medium text-ink hover:border-silver">
            Pedidos pendentes
        </a>
        <a href="{{ route('admin.variants.index', ['stock' => 'low']) }}" class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-3 text-xs font-medium text-ink hover:border-silver">
            Ajustar estoque baixo
        </a>
        <a href="{{ route('admin.products.create') }}" class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-3 text-xs font-medium text-ink hover:border-silver">
            Cadastrar joia
        </a>
        <a href="{{ route('admin.settings.edit') }}" class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-3 text-xs font-medium text-ink hover:border-silver">
            WhatsApp &amp; Frete
        </a>
    </div>

    @include('admin.partials.audience', ['stats' => $audience])

    {{-- Pedidos por Status + Alertas de Estoque Baixo --}}
    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-admin.section-card eyebrow="Resumo" title="Pedidos por Status">
            <ul class="divide-y divide-divider text-sm">
                @foreach ($statusCases as $status)
                    <li class="flex items-center justify-between gap-3 py-2.5">
                        <a
                            href="{{ route('admin.orders.index', ['status' => $status->value]) }}"
                            class="inline-flex min-h-[40px] items-center gap-2.5 text-ink hover:underline"
                        >
                            <x-order.status-badge :status="$status" />
                        </a>
                        <span class="price-tabular text-base font-medium text-ink">
                            {{ $metrics['orders_by_status'][$status->value] ?? 0 }}
                        </span>
                    </li>
                @endforeach
            </ul>
        </x-admin.section-card>

        <x-admin.section-card eyebrow="Inventário" title="Alertas de Estoque Baixo">
            <x-slot:actions>
                <a
                    href="{{ route('admin.variants.index', ['stock' => 'low']) }}"
                    class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                >
                    Ver todos
                </a>
            </x-slot:actions>

            @if ($metrics['low_stock_variants']->isEmpty())
                <x-admin.empty-state
                    title="Estoque saudável"
                    description="Nenhuma variação com estoque baixo no momento."
                />
            @else
                <ul class="divide-y divide-divider text-sm">
                    @foreach ($metrics['low_stock_variants'] as $variant)
                        <li class="flex items-center justify-between gap-3 py-3">
                            <div class="min-w-0">
                                <a
                                    href="{{ route('admin.products.edit', $variant->product_id) }}#variacoes-estoque"
                                    class="inline-flex min-h-[40px] items-center font-medium text-ink hover:underline break-words"
                                >
                                    {{ $variant->product?->name }} — {{ $variant->label }}
                                </a>
                                <p class="font-mono text-xs text-graphite">SKU: {{ $variant->sku }}</p>
                            </div>
                            <x-ui.badge :variant="$variant->stock_quantity === 0 ? 'sold-out' : 'low-stock'" class="shrink-0">
                                <span class="price-tabular">{{ $variant->stock_quantity }} un.</span>
                            </x-ui.badge>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.section-card>
    </div>

    {{-- Pedidos Recentes --}}
    <div class="mt-6">
        <x-admin.table-card title="Pedidos Recentes">
            <x-slot:headerActions>
                <a
                    href="{{ route('admin.orders.index') }}"
                    class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                >
                    Gerenciar pedidos
                </a>
            </x-slot:headerActions>

            @if ($metrics['recent_orders']->isEmpty())
                <x-admin.empty-state
                    title="Nenhum pedido registrado."
                    description="Os pedidos concluídos pelos clientes aparecerão aqui."
                />
            @else
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-divider bg-linen/70 text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                            <th class="px-5 py-3">Código</th>
                            <th class="px-5 py-3">Cliente</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3">Total</th>
                            <th class="px-5 py-3 text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-divider">
                        @foreach ($metrics['recent_orders'] as $order)
                            <tr class="hover:bg-alabaster/70">
                                <td class="price-tabular px-5 py-3.5 font-medium text-ink">{{ $order->order_number }}</td>
                                <td class="px-5 py-3.5 text-ink break-words">{{ $order->customer_name }}</td>
                                <td class="px-5 py-3.5"><x-order.status-badge :status="$order->status" /></td>
                                <td class="price-tabular px-5 py-3.5 font-medium text-ink">
                                    R$ {{ number_format((float) $order->total_amount, 2, ',', '.') }}
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <a
                                        href="{{ route('admin.orders.show', $order) }}"
                                        class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                                    >
                                        Detalhes
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-admin.table-card>
    </div>

    @if (! empty($pendingReleaseModal['release']))
        <x-admin.release-modal
            :release="$pendingReleaseModal['release']"
            :missed-count="$pendingReleaseModal['missed_count'] ?? 0"
            :require-acknowledge="true"
            :auto-open="true"
        />
    @endif
@endsection
