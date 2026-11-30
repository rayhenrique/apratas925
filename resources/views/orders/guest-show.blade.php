@extends('layouts.checkout')

@section('title', "Pedido {$order->order_number} — A. Pratas 925")

@section('header_action')
    <a
        href="{{ route('products.index') }}"
        class="inline-flex min-h-[44px] items-center gap-1.5 text-xs font-medium uppercase tracking-[0.14em] text-graphite transition-colors duration-200 hover:text-ink"
    >
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M19 12H5" />
            <path d="m12 19-7-7 7-7" />
        </svg>
        <span class="hidden sm:inline">Explorar catálogo</span>
        <span class="sm:hidden">Catálogo</span>
    </a>
@endsection

@section('content')
    <div class="mx-auto max-w-3xl">
        <x-order.detail-card
            :order="$order"
            :whatsapp-url="$whatsappUrl"
            :whatsapp-message="$whatsappMessage"
            :whatsapp-error="$whatsappError"
            :is-guest="true"
            :store-settings="$storeSettings ?? null"
        />
    </div>
@endsection
