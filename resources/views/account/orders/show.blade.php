@extends('layouts.app')

@section('title', "Pedido {$order->order_number} — Meus Pedidos | A. Pratas 925")
@section('sensitive', true)

@section('content')
    <section aria-label="Detalhes do pedido" class="bg-alabaster py-8 sm:py-12">
        <div class="editorial-container max-w-3xl space-y-6">
            <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-xs text-graphite">
                <a href="{{ route('home') }}" class="inline-flex min-h-[44px] items-center hover:text-ink">
                    Início
                </a>
                <span class="text-silver" aria-hidden="true">/</span>
                <a href="{{ route('account.orders.index') }}" class="inline-flex min-h-[44px] items-center hover:text-ink">
                    Voltar para meus pedidos
                </a>
                <span class="text-silver" aria-hidden="true">/</span>
                <span class="price-tabular text-ink" aria-current="page">{{ $order->order_number }}</span>
            </nav>

            <x-order.detail-card
                :order="$order"
                :whatsapp-url="$whatsappUrl"
                :whatsapp-message="$whatsappMessage"
                :whatsapp-error="$whatsappError"
                :is-guest="false"
                :store-settings="$storeSettings ?? null"
            />
        </div>
    </section>
@endsection
