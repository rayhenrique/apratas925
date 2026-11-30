@props([
    'order',
    'whatsappUrl' => null,
    'whatsappMessage' => null,
    'whatsappError' => null,
    'isGuest' => false,
    'storeSettings' => null,
])

@php
    $status = $order->status;
    $isAwaitingWhatsApp = $status === \App\Enums\OrderStatus::AwaitingWhatsApp;
    $isPendingPayment = $status === \App\Enums\OrderStatus::PendingPayment;
    $isCancelled = $status === \App\Enums\OrderStatus::Cancelled;
    $isPaymentConfirmed = in_array($status, [
        \App\Enums\OrderStatus::Paid,
        \App\Enums\OrderStatus::Shipped,
        \App\Enums\OrderStatus::Delivered,
    ], true);

    $hasLiveReservation = $order->hasActiveStockReservation() && $order->reserved_until?->isFuture();
    $guestTtlDays = max(1, (int) config('store.orders.guest_token_ttl_days', 30));
    $shippingLabel = trim((string) ($storeSettings?->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));
@endphp

<article class="space-y-6 rounded-[4px] border border-hairline bg-surface p-5 sm:p-8 shadow-[var(--shadow-editorial-card)]">
    {{-- Cabeçalho do Pedido --}}
    <header class="flex flex-col gap-4 border-b border-divider pb-6 sm:flex-row sm:items-start sm:justify-between">
        <div class="space-y-2">
            <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
                {{ $order->checkout_channel->label() }} · {{ $shippingLabel }}
            </p>
            <h1 class="price-tabular font-display text-2xl sm:text-3xl font-normal text-ink break-words">
                Pedido {{ $order->order_number }}
            </h1>
            <p class="text-xs text-graphite">
                Registrado em {{ $order->created_at?->format('d/m/Y \à\s H:i') }}
                @if ($order->shipping_city && $order->shipping_state)
                    · Destino: {{ $order->shipping_city }}/{{ $order->shipping_state }}
                @endif
            </p>
        </div>

        <div class="shrink-0">
            <x-order.status-badge :status="$status" />
        </div>
    </header>

    {{-- Orientação de Status / Pagamento (nunca declara pago antes da confirmação real) --}}
    @if ($isAwaitingWhatsApp)
        <div class="rounded-[4px] border border-status-low-border bg-status-low-bg/70 p-4 sm:p-5 space-y-4">
            <div class="space-y-1.5">
                <p class="text-xs font-medium uppercase tracking-[0.16em] text-status-low">
                    Pagamento pendente de confirmação
                </p>
                <p class="text-sm leading-relaxed text-ink">
                    Seu pedido foi registrado. O pagamento ainda aguarda confirmação.
                    @if ($hasLiveReservation)
                        Suas joias estão reservadas até {{ $order->reserved_until->format('d/m/Y \à\s H:i') }}.
                    @else
                        A reserva não está ativa. Confirme a disponibilidade com a loja antes de pagar.
                    @endif
                </p>
            </div>

            @if (! empty($whatsappUrl))
                <div>
                    <x-ui.button
                        :href="$whatsappUrl"
                        data-cookie-priority
                        variant="primary"
                        size="lg"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="w-full sm:w-auto"
                    >
                        <span>Continuar pelo WhatsApp</span>
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z" />
                        </svg>
                    </x-ui.button>
                </div>
            @elseif (! empty($whatsappError))
                <x-ui.alert variant="warning">
                    {{ $whatsappError }}
                </x-ui.alert>
            @endif
            <details class="text-sm text-ink">
                <summary class="flex min-h-[44px] cursor-pointer items-center underline underline-offset-4">Se o WhatsApp não abrir</summary>
                <p>Use o <a class="underline" href="{{ route('legal.contato') }}">contato da loja</a> e informe o número {{ $order->order_number }}.</p>
                @if ($whatsappMessage)
                    <label for="manual-order-message" class="mt-3 block font-medium">Resumo para copiar</label>
                    <textarea id="manual-order-message" readonly rows="7" class="mt-1 w-full rounded-[4px] border border-divider bg-surface p-2 text-base text-ink">{{ $whatsappMessage }}</textarea>
                @endif
            </details>
        </div>
    @elseif ($isPendingPayment)
        <x-ui.alert variant="warning" title="Aguardando confirmação de pagamento">
            Este pedido ainda aguarda confirmação de pagamento.
            @if ($hasLiveReservation)
                Reserva válida até {{ $order->reserved_until->format('d/m/Y \à\s H:i') }}.
            @else
                A reserva não está ativa.
            @endif
        </x-ui.alert>
    @elseif ($isCancelled)
        <x-ui.alert variant="danger" title="Pedido cancelado">
            Este pedido foi cancelado{{ $order->cancelled_at ? " em {$order->cancelled_at->format('d/m/Y \\à\\s H:i')}" : '' }}.
            @if ($order->cancellation_reason)
                Motivo: {{ $order->cancellation_reason }}
            @endif
        </x-ui.alert>
    @elseif ($isPaymentConfirmed)
        <x-ui.alert variant="success" title="{{ $status->label() }}">
            Pagamento confirmado{{ $order->paid_at ? " em {$order->paid_at->format('d/m/Y \\à\\s H:i')}" : '' }}.
            @if ($order->shipped_at)
                Enviado em {{ $order->shipped_at->format('d/m/Y') }}.
            @endif
            @if ($order->delivered_at)
                Entregue em {{ $order->delivered_at->format('d/m/Y') }}.
            @endif
        </x-ui.alert>
    @endif

    {{-- Código de Rastreio + Link Privado Visitante --}}
    @if ($order->tracking_code || $isGuest)
        <div class="grid grid-cols-1 gap-4 {{ ($order->tracking_code && $isGuest) ? 'md:grid-cols-2' : '' }}">
            @if ($order->tracking_code)
                <div class="rounded-[4px] border border-hairline bg-linen p-4 space-y-2">
                    <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                        Código de Rastreamento
                    </p>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <strong class="price-tabular font-mono text-sm text-ink break-all">
                            {{ $order->tracking_code }}
                        </strong>
                        <div x-data="copyText(@js($order->tracking_code))">
                            <button
                                type="button"
                                @click="copy()"
                                class="editorial-press inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-3 text-xs font-medium uppercase tracking-[0.12em] text-ink hover:border-silver"
                            >
                                <span x-show="!copied">Copiar código</span>
                                <span x-show="copied" x-cloak class="text-status-available">Copiado</span>
                            </button>
                        </div>
                    </div>
                </div>
            @endif

            @if ($isGuest)
                <div class="rounded-[4px] border border-hairline bg-linen p-4 space-y-2">
                    <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                        Acompanhamento Visitante
                    </p>
                    <p class="text-xs leading-relaxed text-graphite">
                        Salve o link privado desta página (válido por {{ $guestTtlDays }} dias após o pedido) para acompanhar status e rastreio sem precisar criar conta.
                    </p>
                    <div x-data="copyText()">
                        <button
                            type="button"
                            @click="copy()"
                            class="editorial-press inline-flex min-h-[44px] items-center gap-2 rounded-[4px] border border-hairline bg-surface px-3.5 text-xs font-medium uppercase tracking-[0.12em] text-ink hover:border-silver"
                        >
                            <span x-show="!copied">Copiar link de acompanhamento</span>
                            <span x-show="copied" x-cloak class="text-status-available">Link copiado!</span>
                        </button>
                        <p x-show="failed" x-cloak class="mt-1.5 text-xs text-graphite">
                            Copie diretamente pela barra de endereços do navegador.
                        </p>
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- Lista de Itens do Pedido (snapshots persistidos) --}}
    <section aria-labelledby="order-items-heading" class="space-y-3">
        <h2 id="order-items-heading" class="text-xs font-medium uppercase tracking-[0.18em] text-graphite">
            Peças do Pedido
        </h2>

        <ul class="divide-y divide-divider border-y border-divider">
            @foreach ($order->items as $item)
                <li class="flex flex-col gap-2 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 space-y-0.5">
                        <p class="font-display text-base text-ink break-words">
                            {{ $item->product_name }}
                        </p>
                        <p class="text-xs text-graphite">
                            {{ $item->variant_label }}
                            @if ($item->sku)
                                · SKU {{ $item->sku }}
                            @endif
                            · Qtd: <span class="price-tabular">{{ $item->quantity }}</span>
                            · Unitário: R$ {{ number_format((float) $item->unit_price, 2, ',', '.') }}
                        </p>
                    </div>
                    <div class="shrink-0 sm:text-right">
                        <x-ui.price :amount="$item->line_total" size="sm" />
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Resumo Financeiro --}}
    <dl class="space-y-2 text-sm">
        <div class="flex items-center justify-between text-graphite">
            <dt>Subtotal</dt>
            <dd><x-ui.price :amount="$order->subtotal_amount" size="sm" /></dd>
        </div>
        <div class="flex items-center justify-between text-graphite">
            <dt>Frete Nacional</dt>
            <dd class="text-xs font-medium uppercase tracking-[0.12em] text-status-available">
                Grátis (R$ {{ number_format((float) $order->shipping_amount, 2, ',', '.') }})
            </dd>
        </div>
        <div class="flex items-center justify-between border-t border-divider pt-3 text-ink">
            <dt class="font-medium">Total do Pedido</dt>
            <dd><x-ui.price :amount="$order->total_amount" size="lg" /></dd>
        </div>
    </dl>
</article>
