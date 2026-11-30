<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F8F7F5">
    <x-ui.brand-icons />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title', 'Finalizar Pedido — A. Pratas 925')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-dvh flex-col bg-alabaster text-ink antialiased">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:rounded-[4px] focus:bg-ink focus:px-4 focus:py-2.5 focus:text-xs focus:font-medium focus:uppercase focus:tracking-[0.14em] focus:text-surface"
    >
        Pular para o conteúdo principal
    </a>

    <header class="border-b border-hairline bg-surface">
        <div class="editorial-container flex min-h-[68px] items-center justify-between gap-4 py-2">
            <div class="flex items-center gap-3">
                @hasSection('header_action')
                    @yield('header_action')
                @else
                    <a
                        href="{{ route('cart.index') }}"
                        class="inline-flex min-h-[44px] items-center gap-1.5 text-xs font-medium uppercase tracking-[0.14em] text-graphite transition-colors duration-200 hover:text-ink"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M19 12H5" />
                            <path d="m12 19-7-7 7-7" />
                        </svg>
                        <span class="hidden sm:inline">Voltar para a sacola</span>
                        <span class="sm:hidden">Sacola</span>
                    </a>
                @endif
            </div>

            <a
                href="{{ route('home') }}"
                class="inline-flex min-h-[44px] items-center font-display text-lg sm:text-xl font-normal tracking-[0.14em] text-ink uppercase whitespace-nowrap"
            >
                <x-ui.brand-mark variant="compact" class="w-28 sm:w-36" />
            </a>

            <div class="hidden items-center justify-end sm:flex">
                <span class="text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                    Prata 925 · Frete Grátis
                </span>
            </div>
        </div>
    </header>

    <x-legal.cookie-notice />

    <main id="main-content" class="flex-1 py-8 sm:py-12" tabindex="-1">
        <div class="editorial-container space-y-6">
            @if (session('status'))
                <x-ui.alert variant="success">
                    {{ session('status') }}
                </x-ui.alert>
            @endif

            @if ($errors->any())
                <x-ui.validation-summary />
            @endif

            @yield('content')
        </div>
    </main>

    @php
        $shippingLabel = trim((string) ($storeSettings?->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));
    @endphp
    <footer class="border-t border-divider bg-surface">
        <div class="editorial-container flex flex-col gap-3 py-6 text-xs text-graphite sm:flex-row sm:items-center sm:justify-between">
            <p>&copy; {{ now()->year }} A. Pratas 925 · {{ $shippingLabel }}</p>

            @if (! empty($whatsappConciergeUrl))
                <a
                    href="{{ $whatsappConciergeUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                >
                    Precisa de ajuda? WhatsApp
                </a>
            @endif
            <x-ui.development-credit />
        </div>
    </footer>
</body>
</html>
