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
                'description' => 'Joias em Prata 925 legítima, com estoque por variação e entrega em todo o Brasil.',
                'logo' => asset('images/brand/compartilhamento.jpg'),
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
@section('meta_description', 'Joias em Prata 925 legítima para usar e presentear, com estoque por variação e entrega em todo o Brasil.')
@section('canonical', route('home'))

@push('structured_data')
    <script type="application/ld+json">{!! json_encode($homeStructuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
    <x-sections.hero
        :hero-product="$heroProduct ?? null"
        :whatsapp-url="$whatsappConciergeUrl ?? null"
    />

    <section aria-label="Benefícios da loja" class="border-b border-divider bg-surface">
        <ul class="editorial-container grid grid-cols-2 gap-x-4 gap-y-3 py-5 text-center text-xs font-medium leading-snug text-ink sm:flex sm:flex-wrap sm:justify-center sm:gap-x-10 sm:text-sm">
            <li>Prata 925 legítima</li>
            <li class="wrap-anywhere">{{ $storeSettings?->free_shipping_label ?: config('store.free_shipping_label') }}</li>
            @if ($whatsappConciergeUrl)
                <li>Atendimento pelo WhatsApp</li>
            @endif
            <li>Estoque atualizado</li>
        </ul>
    </section>

    <x-sections.categories-showcase
        :categories="$categories ?? collect()"
    />

    <x-sections.featured-products
        :products="$featuredProducts ?? collect()"
    />

    <x-sections.brand-pillars
        :store-settings="$storeSettings ?? null"
        :mercado-pago-enabled="$mercadoPagoEnabled ?? false"
        :whatsapp-url="$whatsappConciergeUrl ?? null"
    />

    <x-sections.concierge-whatsapp
        :whatsapp-url="$whatsappConciergeUrl ?? null"
    />
@endsection
