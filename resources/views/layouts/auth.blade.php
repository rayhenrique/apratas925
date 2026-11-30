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
    <title>@yield('title', 'A. Pratas 925')</title>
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
        <div class="editorial-container flex min-h-[64px] items-center justify-between gap-4 py-2">
            <a
                href="{{ route('home') }}"
                class="inline-flex min-h-[44px] items-center gap-1.5 text-xs font-medium uppercase tracking-[0.14em] text-graphite transition-colors duration-200 hover:text-ink"
            >
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M19 12H5" />
                    <path d="m12 19-7-7 7-7" />
                </svg>
                <span>Voltar para a loja</span>
            </a>

            <a
                href="{{ route('home') }}"
                class="inline-flex min-h-[44px] items-center font-display text-lg font-normal tracking-[0.14em] text-ink uppercase"
            >
                <x-ui.brand-mark variant="compact" class="w-28 sm:w-36" />
            </a>

            <span class="hidden w-32 sm:block" aria-hidden="true"></span>
        </div>
    </header>

    <x-legal.cookie-notice />

    <main id="main-content" class="flex flex-1 flex-col justify-center px-4 py-10 sm:py-14" tabindex="-1">
        <div class="mx-auto w-full max-w-md space-y-5">
            @if (session('status'))
                <x-ui.alert variant="success">
                    {{ session('status') }}
                </x-ui.alert>
            @endif

            @if ($errors->any())
                <x-ui.validation-summary />
            @endif

            <section class="rounded-[4px] border border-hairline bg-surface p-6 sm:p-8 shadow-[var(--shadow-editorial-card)]">
                @yield('content')
            </section>
        </div>
    </main>

    <footer class="border-t border-divider bg-surface">
        <div class="editorial-container flex flex-col items-center justify-between gap-2 py-5 text-xs text-graphite sm:flex-row">
            <p>&copy; {{ now()->year }} A. Pratas 925</p>
            <p class="uppercase tracking-[0.12em]">Prata 925 Legítima · Frete Grátis</p>
            <x-ui.development-credit />
        </div>
    </footer>
</body>
</html>
