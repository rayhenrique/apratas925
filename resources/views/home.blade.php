@extends('layouts.app')

@php
    $brandName = 'A. Pratas 925';
    $homeStructuredData = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'OnlineStore',
                '@id' => route('home').'#organization',
                'name' => $brandName,
                'url' => route('home'),
                'description' => 'Curadoria minimalista de joias em Prata 925 legítima com estoque real por numeração e Frete Grátis para Todo o Brasil.',
                'currenciesAccepted' => 'BRL',
                'areaServed' => [
                    '@type' => 'Country',
                    'name' => 'BR',
                ],
            ],
            [
                '@type' => 'WebSite',
                '@id' => route('home').'#website',
                'url' => route('home'),
                'name' => $brandName,
                'inLanguage' => 'pt-BR',
                'publisher' => [
                    '@id' => route('home').'#organization',
                ],
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => [
                        '@type' => 'EntryPoint',
                        'urlTemplate' => route('products.index').'?q={search_term_string}',
                    ],
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ],
    ];
@endphp

@section('title', 'A. Pratas 925 — Joias em Prata 925 Legítima')
@section('meta_description', 'A. Pratas 925 — Curadoria minimalista de joias em Prata 925 legítima com estoque real por numeração e Frete Grátis para Todo o Brasil.')
@section('canonical', route('home'))

@push('structured_data')
    <script type="application/ld+json">{!! json_encode($homeStructuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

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
