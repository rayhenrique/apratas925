@extends('layouts.app')

@php
    $brandName = $organizationData['name'] ?? 'A. Pratas 925';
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
                ...$organizationData,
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
            <li class="flex items-center justify-center gap-2">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="shrink-0" aria-hidden="true">
                    <path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z" />
                    <path d="m9 12 2 2 4-4" />
                </svg>
                <span>Prata 925 legítima</span>
            </li>
            <li class="flex items-center justify-center gap-2">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="shrink-0" aria-hidden="true">
                    <path d="M14 18V5a1 1 0 0 0-1-1H3a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h2m4 0h6m4 0h2a1 1 0 0 0 1-1v-3l-3.7-4.6a1 1 0 0 0-.8-.4H14" />
                    <circle cx="7" cy="18" r="2" />
                    <circle cx="17" cy="18" r="2" />
                </svg>
                <span class="min-w-0 wrap-anywhere">{{ $storeSettings?->free_shipping_label ?: config('store.free_shipping_label') }}</span>
            </li>
            @if ($whatsappConciergeUrl)
                <li class="flex items-center justify-center gap-2">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="shrink-0" aria-hidden="true">
                        <path d="M7.9 20a9 9 0 1 0-3.9-3.9L2 22Z" />
                    </svg>
                    <span>Atendimento pelo WhatsApp</span>
                </li>
            @endif
            <li class="flex items-center justify-center gap-2">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="shrink-0" aria-hidden="true">
                    <path d="M22 13V7a2 2 0 0 0-1-1.73l-8-4a2 2 0 0 0-2 0l-8 4A2 2 0 0 0 2 7v10a2 2 0 0 0 1 1.73l8 4a2 2 0 0 0 2 0l1-.5M12 22.8V11.1M2.3 6l9.7 5.1L21.7 6M7 3.3l10 5.2" />
                    <path d="m16 19 2 2 4-4" />
                </svg>
                <span>Estoque atualizado</span>
            </li>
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
