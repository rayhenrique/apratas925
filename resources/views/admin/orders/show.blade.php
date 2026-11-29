@extends('layouts.admin')

@section('title', 'Pedido '.$order->order_number.' — Administração A. Pratas 925')

@php
    $statusValue = $order->status->value;
    $isPendingConfirmation = in_array($statusValue, ['awaiting_whatsapp', 'pending_payment'], true);
    $isReservationExpired = $isPendingConfirmation && $order->reserved_until !== null && $order->reserved_until->isPast();
    $isGuestTokenRevoked = $order->guest_token_revoked_at !== null;
    $isGuestTokenExpired = ! $isGuestTokenRevoked && $order->guest_token_expires_at !== null && $order->guest_token_expires_at->isPast();
    $canShip = $statusValue === 'paid';
    $canDeliver = $statusValue === 'shipped';
    $canUpdateTracking = in_array($statusValue, ['paid', 'shipped', 'delivered'], true);
    $isTerminal = in_array($statusValue, ['delivered', 'cancelled'], true);
@endphp

@section('content')
    <x-admin.page-header
        eyebrow="Operação · {{ $order->checkout_channel->label() }}"
        title="Pedido {{ $order->order_number }}"
        subtitle="Registrado em {{ $order->created_at?->format('d/m/Y \à\s H:i') }} · {{ $order->user_id ? 'Cliente autenticado' : 'Compra visitante' }}."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Pedidos', 'href' => route('admin.orders.index')],
            ['label' => $order->order_number],
        ]"
    >
        <x-slot:actions>
            <x-order.status-badge :status="$order->status" />
            <x-ui.button :href="route('admin.orders.index')" variant="secondary" size="sm">
                Voltar aos pedidos
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="space-y-6">
        {{-- Card de Próxima Ação Permitida + Operações Autorizadas --}}
        <x-admin.section-card
            eyebrow="Fluxo do Pedido"
            title="Próxima Ação Permitida"
            subtitle="Exibe exclusivamente as transições autorizadas para o status atual ({{ $order->status->label() }})."
        >
            @if ($isPendingConfirmation)
                @if ($isReservationExpired)
                    <div class="mb-4">
                        <x-ui.alert variant="danger" title="Reserva de estoque vencida">
                            A reserva deste pedido expirou em {{ $order->reserved_until->format('d/m/Y \à\s H:i') }}. Pelo contrato transacional da loja, não é permitido confirmar pagamento após o vencimento — cancele o pedido para liberar imediatamente o saldo reservado (ou aguarde a rotina agendada de expiração).
                        </x-ui.alert>
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                    <div class="flex flex-col justify-between gap-4 rounded-[4px] border border-ink/20 bg-linen p-4 sm:p-5">
                        <div class="space-y-1">
                            <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-ink">Avançar pedido</p>
                            <p class="text-sm leading-relaxed text-graphite">
                                @if ($isReservationExpired)
                                    Confirmação indisponível porque o prazo de reserva venceu em {{ $order->reserved_until->format('d/m/Y H:i') }}.
                                @else
                                    Confirme o pagamento apenas após validar o recebimento. O estoque já foi reservado na criação do pedido e não sofrerá nova baixa.
                                @endif
                            </p>
                        </div>

                        @if ($isReservationExpired)
                            <div>
                                <x-ui.button type="button" variant="primary" size="lg" :disabled="true">
                                    Reserva vencida — confirmação bloqueada
                                </x-ui.button>
                            </div>
                        @else
                            <form
                                method="POST"
                                action="{{ route('admin.orders.confirm-payment', $order) }}"
                                @submit.prevent="requestConfirm($event.target, {
                                    title: 'Confirmar pagamento do pedido?',
                                    message: 'O pedido {{ $order->order_number }} será marcado como Pago. Confirme somente após recebimento efetivo.',
                                    actionLabel: 'Confirmar Pagamento',
                                    danger: false
                                })"
                            >
                                @csrf
                                <x-ui.button type="submit" variant="primary" size="lg">
                                    Confirmar Pagamento
                                </x-ui.button>
                            </form>
                        @endif
                    </div>

                    <div class="flex flex-col justify-between gap-4 rounded-[4px] border border-status-soldout-border bg-status-soldout-bg/40 p-4 sm:p-5">
                        <div class="space-y-1">
                            <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-status-soldout">Operação irreversível</p>
                            <p class="text-sm leading-relaxed text-graphite">
                                Cancelar o pedido restaura automaticamente o estoque reservado uma única vez. Pedidos cancelados não podem ser reabertos.
                            </p>
                        </div>

                        <form
                            method="POST"
                            action="{{ route('admin.orders.cancel', $order) }}"
                            @submit.prevent="requestConfirm($event.target, {
                                title: 'Cancelar pedido {{ $order->order_number }}?',
                                message: 'O pedido será cancelado permanentemente e o estoque reservado será restaurado.',
                                actionLabel: 'Confirmar Cancelamento',
                                danger: true
                            })"
                            class="flex flex-col gap-2.5 sm:flex-row sm:items-end"
                        >
                            @csrf
                            <div class="flex-1">
                                <label for="cancel-reason" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.12em] text-graphite">
                                    Motivo do cancelamento *
                                </label>
                                <input
                                    id="cancel-reason"
                                    type="text"
                                    name="reason"
                                    value="{{ old('reason') }}"
                                    placeholder="Ex.: Desistência do cliente"
                                    required
                                    class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none"
                                >
                            </div>
                            <x-ui.button type="submit" variant="danger">
                                Cancelar Pedido
                            </x-ui.button>
                        </form>
                    </div>
                </div>
            @elseif ($canShip)
                <form method="POST" action="{{ route('admin.orders.mark-shipped', $order) }}" class="flex flex-col gap-3 rounded-[4px] border border-hairline bg-linen p-4 sm:flex-row sm:items-end">
                    @csrf
                    <div class="flex-1">
                        <label for="ship-tracking-code" class="mb-1 block text-xs font-medium uppercase tracking-[0.12em] text-graphite">
                            Código de rastreio (opcional)
                        </label>
                        <input
                            id="ship-tracking-code"
                            type="text"
                            name="tracking_code"
                            value="{{ old('tracking_code', $order->tracking_code) }}"
                            placeholder="Ex.: BR123456789SP"
                            class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 font-mono text-sm text-ink focus:border-ink focus:outline-none"
                        >
                    </div>
                    <x-ui.button type="submit" variant="primary" size="lg">
                        Marcar como Enviado
                    </x-ui.button>
                </form>
            @elseif ($canDeliver)
                <div class="flex flex-wrap items-center justify-between gap-4 rounded-[4px] border border-hairline bg-linen p-4">
                    <p class="text-sm text-graphite">
                        Confirme a entrega ao cliente quando a encomenda for recebida no destino.
                    </p>
                    <form
                        method="POST"
                        action="{{ route('admin.orders.mark-delivered', $order) }}"
                        @submit.prevent="requestConfirm($event.target, {
                            title: 'Marcar pedido como entregue?',
                            message: 'O pedido {{ $order->order_number }} será concluído como Entregue.',
                            actionLabel: 'Marcar como Entregue',
                            danger: false
                        })"
                    >
                        @csrf
                        <x-ui.button type="submit" variant="primary" size="lg">
                            Marcar como Entregue
                        </x-ui.button>
                    </form>
                </div>
            @elseif ($isTerminal)
                <p class="text-sm text-graphite">
                    Este pedido está em estado final (<strong>{{ $order->status->label() }}</strong>). Não há novas transições de status disponíveis.
                </p>
            @endif

            {{-- Rastreio e Revogação de Acesso Visitante --}}
            @if ($canUpdateTracking || ($order->user_id === null && $order->guest_token_hash !== null))
                <div class="mt-5 grid grid-cols-1 gap-4 border-t border-divider pt-5 lg:grid-cols-2">
                    @if ($canUpdateTracking)
                        <form method="POST" action="{{ route('admin.orders.update-tracking', $order) }}" class="flex flex-col gap-2.5 sm:flex-row sm:items-end">
                            @csrf
                            @method('PATCH')
                            <div class="flex-1">
                                <label for="update-tracking-code" class="mb-1 block text-xs font-medium uppercase tracking-[0.12em] text-graphite">
                                    Atualizar código de rastreio
                                </label>
                                <input
                                    id="update-tracking-code"
                                    type="text"
                                    name="tracking_code"
                                    value="{{ old('tracking_code', $order->tracking_code) }}"
                                    placeholder="Código de rastreio"
                                    class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3 font-mono text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none"
                                >
                            </div>
                            <x-ui.button type="submit" variant="secondary">
                                Atualizar Rastreio
                            </x-ui.button>
                        </form>
                    @endif

                    @if ($order->user_id === null && $order->guest_token_hash !== null)
                        <div class="flex flex-col justify-between gap-2 rounded-[4px] border border-hairline bg-alabaster p-4">
                            <div class="space-y-1.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                                        Link de Acompanhamento Visitante
                                    </p>
                                    @if ($isGuestTokenRevoked)
                                        <x-ui.badge variant="sold-out">Revogado</x-ui.badge>
                                    @elseif ($isGuestTokenExpired)
                                        <x-ui.badge variant="low-stock">Expirado</x-ui.badge>
                                    @else
                                        <x-ui.badge variant="available">Ativo</x-ui.badge>
                                    @endif
                                </div>
                                <p class="text-xs text-graphite">
                                    @if ($isGuestTokenRevoked)
                                        Acesso revogado em <strong class="text-ink">{{ $order->guest_token_revoked_at->format('d/m/Y H:i') }}</strong>.
                                    @elseif ($isGuestTokenExpired)
                                        Token visitante expirado em <strong class="text-status-soldout">{{ $order->guest_token_expires_at->format('d/m/Y H:i') }}</strong> (consulta pública já retorna 404).
                                    @else
                                        Acesso ativo até <strong class="text-ink">{{ $order->guest_token_expires_at?->format('d/m/Y H:i') }}</strong> (token privado não armazenado em texto plano).
                                    @endif
                                </p>
                            </div>

                            @if (! $isGuestTokenRevoked && ! $isGuestTokenExpired)
                                <form
                                    method="POST"
                                    action="{{ route('admin.orders.revoke-guest-token', $order) }}"
                                    @submit.prevent="requestConfirm($event.target, {
                                        title: 'Revogar link visitante?',
                                        message: 'O link atual de acompanhamento visitante deixará de funcionar imediatamente (retornará 404).',
                                        actionLabel: 'Revogar Link',
                                        danger: true
                                    })"
                                    class="pt-1"
                                >
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-[44px] items-center rounded-[4px] border border-status-soldout-border bg-status-soldout-bg px-3.5 text-xs font-medium text-status-soldout hover:opacity-90">
                                        Revogar Link de Acompanhamento Visitante
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </x-admin.section-card>

        {{-- Cliente / Entrega + Itens do Pedido --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <div class="lg:col-span-5">
                <x-admin.section-card eyebrow="Destinatário" title="Dados do Cliente e Entrega">
                    <dl class="space-y-3 text-sm">
                        <div>
                            <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Nome</dt>
                            <dd class="mt-0.5 font-medium text-ink break-words">{{ $order->customer_name }}</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">E-mail</dt>
                            <dd class="mt-0.5 text-ink break-all">{{ $order->customer_email }}</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Telefone / WhatsApp</dt>
                            <dd class="price-tabular mt-0.5 text-ink">{{ $order->customer_phone }}</dd>
                        </div>
                        <div class="border-t border-divider pt-3">
                            <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Endereço</dt>
                            <dd class="mt-0.5 leading-relaxed text-ink break-words">
                                {{ $order->shipping_street }}, {{ $order->shipping_number }}
                                @if ($order->shipping_complement)
                                    — {{ $order->shipping_complement }}
                                @endif
                                <br>
                                {{ $order->shipping_neighborhood }} · {{ $order->shipping_city }}/{{ $order->shipping_state }}
                                <br>
                                <span class="price-tabular text-xs text-graphite">CEP {{ $order->shipping_zip }}</span>
                            </dd>
                        </div>

                        <div class="space-y-1 border-t border-divider pt-3 text-xs text-graphite">
                            @if ($order->reserved_until)
                                @if ($isReservationExpired)
                                    <p class="font-medium text-status-soldout">Reserva vencida em: <strong>{{ $order->reserved_until->format('d/m/Y H:i') }}</strong></p>
                                @else
                                    <p>Reserva válida até: <strong class="text-ink">{{ $order->reserved_until->format('d/m/Y H:i') }}</strong></p>
                                @endif
                            @endif
                            @if ($order->paid_at)
                                <p>Pago em: <strong class="text-ink">{{ $order->paid_at->format('d/m/Y H:i') }}</strong></p>
                            @endif
                            @if ($order->shipped_at)
                                <p>Enviado em: <strong class="text-ink">{{ $order->shipped_at->format('d/m/Y H:i') }}</strong></p>
                            @endif
                            @if ($order->delivered_at)
                                <p>Entregue em: <strong class="text-ink">{{ $order->delivered_at->format('d/m/Y H:i') }}</strong></p>
                            @endif
                            @if ($order->tracking_code)
                                <p>Rastreio: <strong class="font-mono text-ink">{{ $order->tracking_code }}</strong></p>
                            @endif
                            @if ($order->cancelled_at)
                                <p class="text-status-soldout">
                                    Cancelado em {{ $order->cancelled_at->format('d/m/Y H:i') }}: {{ $order->cancellation_reason }}
                                </p>
                            @endif
                        </div>
                    </dl>
                </x-admin.section-card>
            </div>

            <div class="lg:col-span-7">
                <x-admin.section-card eyebrow="Snapshot Imutável" title="Itens e Valores do Pedido">
                    <ul class="divide-y divide-divider text-sm">
                        @foreach ($order->items as $item)
                            <li class="flex flex-col gap-1.5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <p class="font-medium text-ink break-words">{{ $item->product_name }}</p>
                                    <p class="text-xs text-graphite">
                                        {{ $item->variant_label }} · SKU <span class="font-mono">{{ $item->sku }}</span>
                                        · Qtd: <span class="price-tabular">{{ $item->quantity }}</span>
                                        · Unitário: R$ {{ number_format((float) $item->unit_price, 2, ',', '.') }}
                                    </p>
                                </div>
                                <span class="price-tabular shrink-0 font-medium text-ink">
                                    R$ {{ number_format((float) $item->line_total, 2, ',', '.') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>

                    <dl class="mt-4 space-y-2 border-t border-divider pt-4 text-sm">
                        <div class="flex items-center justify-between text-graphite">
                            <dt>Subtotal</dt>
                            <dd class="price-tabular">R$ {{ number_format((float) $order->subtotal_amount, 2, ',', '.') }}</dd>
                        </div>
                        <div class="flex items-center justify-between text-graphite">
                            <dt>Frete</dt>
                            <dd class="text-xs font-medium uppercase tracking-[0.12em] text-status-available">
                                Grátis (R$ {{ number_format((float) $order->shipping_amount, 2, ',', '.') }})
                            </dd>
                        </div>
                        <div class="flex items-center justify-between border-t border-divider pt-3 text-base font-medium text-ink">
                            <dt>Total</dt>
                            <dd class="price-tabular">R$ {{ number_format((float) $order->total_amount, 2, ',', '.') }}</dd>
                        </div>
                    </dl>
                </x-admin.section-card>
            </div>
        </div>

        {{-- Separação Clara: Observações do Cliente vs Notas Internas --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <section class="rounded-[4px] border border-hairline bg-linen p-5 sm:p-6">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-display text-lg font-normal text-ink">Observações do Cliente (Somente Leitura)</h2>
                    <x-ui.badge variant="neutral">Informado no checkout</x-ui.badge>
                </div>
                <p class="whitespace-pre-line text-sm leading-relaxed text-ink break-words">
                    {{ $order->notes ?: 'Nenhuma observação informada pelo cliente.' }}
                </p>
            </section>

            <x-admin.section-card title="Notas Internas (Restritas à Administração)">
                <x-slot:actions>
                    <x-ui.badge variant="dark">Uso interno</x-ui.badge>
                </x-slot:actions>

                <p class="mb-3 text-xs text-graphite">
                    Anotações operacionais da equipe. Nunca são exibidas nas telas do cliente ou na página visitante.
                </p>

                <form method="POST" action="{{ route('admin.orders.update-internal-notes', $order) }}" class="space-y-3">
                    @csrf
                    @method('PATCH')
                    <label for="internal_notes" class="sr-only">Notas internas da administração</label>
                    <textarea
                        id="internal_notes"
                        name="internal_notes"
                        rows="3"
                        class="block w-full rounded-[4px] border border-hairline bg-alabaster px-3.5 py-2.5 text-base sm:text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                    >{{ old('internal_notes', $order->internal_notes) }}</textarea>
                    <x-ui.button type="submit" variant="secondary" size="sm">
                        Salvar Notas Internas
                    </x-ui.button>
                </form>
            </x-admin.section-card>
        </div>
    </div>
@endsection
