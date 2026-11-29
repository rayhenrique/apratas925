@extends('layouts.app')

@section('title', 'A. Pratas 925 — Joias em Prata 925 Legítima')
@section('meta_description', 'A. Pratas 925 — Curadoria minimalista de joias em Prata 925 legítima com estoque real por numeração e Frete Grátis para Todo o Brasil.')

@section('content')
    <x-sections.hero
        :hero-product="$heroProduct ?? null"
        :whatsapp-url="$whatsappConciergeUrl ?? null"
        :store-settings="$storeSettings ?? null"
    />

    <x-sections.categories-showcase
        :categories="$categories ?? collect()"
    />

    <x-sections.featured-products
        :products="$featuredProducts ?? collect()"
    />

    <x-sections.brand-pillars
        :store-settings="$storeSettings ?? null"
        :mercado-pago-enabled="$mercadoPagoEnabled ?? false"
    />

    <x-sections.concierge-whatsapp
        :whatsapp-url="$whatsappConciergeUrl ?? null"
    />
@endsection
