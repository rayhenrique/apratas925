@extends('layouts.app')

@section('title', 'Meus Pedidos — A. Pratas 925')
@section('sensitive', true)

@section('content')
    <section aria-labelledby="account-orders-heading" class="border-b border-divider bg-linen">
        <div class="editorial-container py-8 sm:py-10">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
                        Conta do Cliente
                    </p>
                    <h1
                        id="account-orders-heading"
                        class="mt-2 font-display text-[2rem] leading-[1.14] font-normal tracking-[-0.015em] text-ink sm:text-4xl"
                    >
                        Meus Pedidos
                    </h1>
                    <p class="mt-2 text-sm text-graphite">
                        Acompanhe o status, a reserva de estoque e o rastreamento das suas compras em Prata 925.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <x-ui.button :href="route('products.index')" variant="secondary" size="sm">
                        Explorar catálogo
                    </x-ui.button>
                    @if (auth()->user()->isCustomer())
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <x-ui.button type="submit" variant="subtle" size="sm">
                            Sair
                        </x-ui.button>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <section aria-label="Histórico de pedidos" class="bg-alabaster py-8 sm:py-12">
        <div class="editorial-container max-w-4xl space-y-4">
            @forelse ($orders as $order)
                <article class="flex flex-col gap-4 rounded-[4px] border border-hairline bg-surface p-5 sm:flex-row sm:items-center sm:justify-between shadow-[var(--shadow-editorial-card)]">
                    <div class="min-w-0 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h2 class="price-tabular font-display text-lg font-normal text-ink">
                                Pedido {{ $order->order_number }}
                            </h2>
                            <x-order.status-badge :status="$order->status" />
                        </div>
                        <p class="text-xs text-graphite">
                            {{ $order->created_at?->format('d/m/Y \à\s H:i') }}
                            · {{ $order->checkout_channel->label() }}
                            @if ($order->tracking_code)
                                · Rastreio: <span class="font-mono text-ink">{{ $order->tracking_code }}</span>
                            @endif
                        </p>
                    </div>

                    <div class="flex items-center justify-between gap-4 border-t border-divider/60 pt-3 sm:border-t-0 sm:pt-0">
                        <x-ui.price :amount="$order->total_amount" size="md" />
                        <x-ui.button :href="route('account.orders.show', $order)" variant="secondary" size="sm">
                            Ver detalhes
                        </x-ui.button>
                    </div>
                </article>
            @empty
                <div class="rounded-[4px] border border-hairline bg-surface px-6 py-12 text-center sm:px-10 sm:py-14">
                    <span class="font-display text-3xl tracking-[0.14em] text-ink/45 select-none">A.925</span>
                    <h2 class="mt-4 font-display text-2xl font-normal text-ink">
                        Você ainda não possui pedidos registrados.
                    </h2>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-graphite">
                        Quando você concluir um pedido, ele ficará disponível aqui com todos os itens, valores e atualizações.
                    </p>
                    <div class="mt-6">
                        <x-ui.button :href="route('products.index')" variant="primary">
                            Explorar catálogo
                        </x-ui.button>
                    </div>
                </div>
            @endforelse

            @if ($orders->hasPages())
                <div class="pt-4">
                    {{ $orders->links('vendor.pagination.editorial') }}
                </div>
            @endif
        </div>
    </section>
@endsection
