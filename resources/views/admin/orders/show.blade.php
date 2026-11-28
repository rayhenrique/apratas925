@extends('layouts.admin')

@section('title', 'Pedido '.$order->order_number.' — Administração A. Pratas 925')

@section('content')
    <div class="mb-4 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-medium">Pedido {{ $order->order_number }}</h1>
            <p class="text-sm text-[#52525B]">
                Canal: {{ $order->checkout_channel->label() }} · Status: <strong>{{ $order->status->label() }}</strong>
            </p>
        </div>
        <a href="{{ route('admin.orders.index') }}" class="text-sm underline">Voltar aos pedidos</a>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded border border-[#E8E6E1] bg-white p-5 text-sm">
            <h2 class="mb-3 text-xs font-medium uppercase text-[#52525B]">Dados do Cliente e Entrega</h2>
            <p><strong>Nome:</strong> {{ $order->customer_name }}</p>
            <p><strong>E-mail:</strong> {{ $order->customer_email }}</p>
            <p><strong>Telefone:</strong> {{ $order->customer_phone }}</p>
            <p class="mt-2">
                <strong>Endereço:</strong>
                {{ $order->shipping_street }}, {{ $order->shipping_number }}
                @if ($order->shipping_complement)
                    — {{ $order->shipping_complement }}
                @endif
                · {{ $order->shipping_neighborhood }}
                · {{ $order->shipping_city }}/{{ $order->shipping_state }}
                · CEP {{ $order->shipping_zip }}
            </p>

            @if ($order->reserved_until)
                <p class="mt-2 text-xs text-[#52525B]">Reserva válida até: {{ $order->reserved_until->format('d/m/Y H:i') }}</p>
            @endif
            @if ($order->paid_at)
                <p class="mt-1 text-xs text-[#52525B]">Pago em: {{ $order->paid_at->format('d/m/Y H:i') }}</p>
            @endif
            @if ($order->cancelled_at)
                <p class="mt-1 text-xs text-red-700">Cancelado em {{ $order->cancelled_at->format('d/m/Y H:i') }}: {{ $order->cancellation_reason }}</p>
            @endif
        </section>

        <section class="rounded border border-[#E8E6E1] bg-white p-5 text-sm">
            <h2 class="mb-3 text-xs font-medium uppercase text-[#52525B]">Ações do Pedido</h2>

            <div class="flex flex-wrap gap-2">
                @if (in_array($order->status->value, ['awaiting_whatsapp', 'pending_payment'], true))
                    <form method="POST" action="{{ route('admin.orders.confirm-payment', $order) }}">
                        @csrf
                        <button type="submit" class="rounded bg-[#141414] px-3 py-1.5 text-white">Confirmar Pagamento</button>
                    </form>

                    <form method="POST" action="{{ route('admin.orders.cancel', $order) }}" class="flex items-center gap-2">
                        @csrf
                        <input type="text" name="reason" placeholder="Motivo do cancelamento" required class="rounded border border-[#E8E6E1] px-2.5 py-1">
                        <button type="submit" class="rounded border border-red-300 px-3 py-1.5 text-red-700">Cancelar Pedido</button>
                    </form>
                @endif

                @if ($order->status->value === 'paid')
                    <form method="POST" action="{{ route('admin.orders.mark-shipped', $order) }}" class="flex items-center gap-2">
                        @csrf
                        <input type="text" name="tracking_code" value="{{ $order->tracking_code }}" placeholder="Código de rastreio (opcional)" class="rounded border border-[#E8E6E1] px-2.5 py-1">
                        <button type="submit" class="rounded bg-[#141414] px-3 py-1.5 text-white">Marcar como Enviado</button>
                    </form>
                @endif

                @if ($order->status->value === 'shipped')
                    <form method="POST" action="{{ route('admin.orders.mark-delivered', $order) }}">
                        @csrf
                        <button type="submit" class="rounded bg-[#141414] px-3 py-1.5 text-white">Marcar como Entregue</button>
                    </form>
                @endif
            </div>

            @if (in_array($order->status->value, ['paid', 'shipped', 'delivered'], true))
                <form method="POST" action="{{ route('admin.orders.update-tracking', $order) }}" class="mt-4 flex items-center gap-2 border-t border-[#E8E6E1] pt-4">
                    @csrf
                    @method('PATCH')
                    <input type="text" name="tracking_code" value="{{ old('tracking_code', $order->tracking_code) }}" placeholder="Código de rastreio" class="rounded border border-[#E8E6E1] px-2.5 py-1">
                    <button type="submit" class="rounded border border-[#E8E6E1] px-3 py-1">Atualizar Rastreio</button>
                </form>
            @endif

            @if ($order->user_id === null && $order->guest_token_hash !== null)
                <div class="mt-4 border-t border-[#E8E6E1] pt-4">
                    <p class="text-xs text-[#52525B]">
                        Acesso visitante:
                        @if ($order->guest_token_revoked_at)
                            revogado em {{ $order->guest_token_revoked_at->format('d/m/Y H:i') }}.
                        @else
                            ativo até {{ $order->guest_token_expires_at?->format('d/m/Y H:i') }}.
                        @endif
                    </p>
                    @if ($order->guest_token_revoked_at === null)
                        <form method="POST" action="{{ route('admin.orders.revoke-guest-token', $order) }}" class="mt-2">
                            @csrf
                            <button type="submit" class="rounded border border-red-300 px-3 py-1 text-xs text-red-700">
                                Revogar Link de Acompanhamento Visitante
                            </button>
                        </form>
                    @endif
                </div>
            @endif
        </section>
    </div>

    <section class="mt-6 rounded border border-[#E8E6E1] bg-white p-5 text-sm">
        <h2 class="mb-3 text-xs font-medium uppercase text-[#52525B]">Itens do Snapshot</h2>
        <ul class="divide-y divide-[#E8E6E1]">
            @foreach ($order->items as $item)
                <li class="flex items-center justify-between py-2">
                    <span>{{ $item->product_name }} ({{ $item->variant_label }}) · SKU {{ $item->sku }} × {{ $item->quantity }}</span>
                    <span>R$ {{ number_format((float) $item->line_total, 2, ',', '.') }}</span>
                </li>
            @endforeach
        </ul>
        <div class="mt-3 border-t border-[#E8E6E1] pt-3">
            <p>Subtotal: R$ {{ number_format((float) $order->subtotal_amount, 2, ',', '.') }}</p>
            <p>Frete: Grátis (R$ {{ number_format((float) $order->shipping_amount, 2, ',', '.') }})</p>
            <p class="font-medium">Total: R$ {{ number_format((float) $order->total_amount, 2, ',', '.') }}</p>
        </div>
    </section>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded border border-[#E8E6E1] bg-white p-5 text-sm">
            <h2 class="mb-2 text-xs font-medium uppercase text-[#52525B]">Observações do Cliente (Somente Leitura)</h2>
            <p class="whitespace-pre-line text-[#141414]">{{ $order->notes ?: 'Nenhuma observação informada pelo cliente.' }}</p>
        </section>

        <section class="rounded border border-[#E8E6E1] bg-white p-5 text-sm">
            <h2 class="mb-2 text-xs font-medium uppercase text-[#52525B]">Notas Internas (Restritas à Administração)</h2>
            <form method="POST" action="{{ route('admin.orders.update-internal-notes', $order) }}" class="space-y-3">
                @csrf
                @method('PATCH')
                <textarea name="internal_notes" rows="3" class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">{{ old('internal_notes', $order->internal_notes) }}</textarea>
                <button type="submit" class="rounded border border-[#E8E6E1] px-3 py-1.5">Salvar Notas Internas</button>
            </form>
        </section>
    </div>
@endsection
