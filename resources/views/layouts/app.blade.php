<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F8F7F5">
    <x-ui.brand-icons />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if (\App\Services\StorefrontAudience::enabled() && isset(\App\Services\StorefrontAudience::PAGES[request()->route()?->getName()]) && auth()->user()?->isAdmin() !== true)
        <meta name="storefront-audience" content="{{ route('audience.whatsapp', absolute: false) }}">
    @endif
    @hasSection('sensitive')
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
    @else
        <meta name="robots" content="@yield('robots', 'index, follow')">
        <meta name="description" content="@yield('meta_description', 'A. Pratas 925 — Joias em Prata 925 legítima com estoque real por numeração e Frete Grátis para Todo o Brasil.')">
        <link rel="canonical" href="@yield('canonical', url()->current())">
        <meta property="og:title" content="@yield('title', 'A. Pratas 925 — Prata 925 Legítima')">
        <meta property="og:description" content="@yield('meta_description', 'Joias autorais e atemporais em Prata 925 legítima com Frete Grátis para Todo o Brasil.')">
        <meta property="og:url" content="@yield('canonical', url()->current())">
        <meta property="og:site_name" content="A. Pratas 925">
        <meta property="og:type" content="@yield('og_type', 'website')">
        <meta property="og:locale" content="pt_BR">
        @if (request()->routeIs('home') && preg_match('/^[A-Za-z0-9_-]+$/D', (string) config('legal.search_console_verification')))
            <meta name="google-site-verification" content="{{ config('legal.search_console_verification') }}">
        @endif
        @hasSection('og_image')
            <meta property="og:image" content="@yield('og_image')">
        @elseif (request()->routeIs('home'))
            <meta property="og:image" content="{{ asset('images/brand/compartilhamento.jpg') }}">
            <meta property="og:image:alt" content="A. Pratas 925">
        @endif
        @stack('structured_data')
    @endif
    <title>@yield('title', 'A. Pratas 925 — Prata 925 Legítima')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    x-data="storeUi"
    @keydown.escape.window="closeAll()"
    class="flex min-h-dvh flex-col bg-alabaster text-ink antialiased"
>
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:rounded-[4px] focus:bg-ink focus:px-4 focus:py-2.5 focus:text-xs focus:font-medium focus:uppercase focus:tracking-[0.14em] focus:text-surface"
    >
        Pular para o conteúdo principal
    </a>

    <x-sections.announcement-bar :store-settings="$storeSettings ?? null" />

    <x-sections.header
        :categories="$categories ?? collect()"
        :cart-summary="$cartSummary ?? []"
        :whatsapp-url="$whatsappConciergeUrl ?? null"
    />

    <x-legal.cookie-notice />

    <main id="main-content" class="flex-1" tabindex="-1">
        @if (session('status'))
            <div class="editorial-container pt-6">
                <x-ui.alert variant="success">
                    {{ session('status') }}
                </x-ui.alert>
            </div>
        @endif

        @if ($errors->any())
            <div class="editorial-container pt-6">
                <x-ui.validation-summary />
            </div>
        @endif

        @yield('content')
    </main>

    <x-sections.footer
        :categories="$categories ?? collect()"
        :store-settings="$storeSettings ?? null"
        :whatsapp-url="$whatsappConciergeUrl ?? null"
        :mercado-pago-enabled="$mercadoPagoEnabled ?? false"
    />
</body>
</html>
