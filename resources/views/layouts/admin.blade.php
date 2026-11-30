<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#171717">
    <x-ui.brand-icons />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title', 'Administração — A. Pratas 925')</title>
    @vite(['resources/css/app.css', 'resources/js/admin.js'])
</head>
@php
    $navItems = [
        [
            'label' => 'Dashboard',
            'href' => route('admin.dashboard'),
            'active' => request()->routeIs('admin.dashboard'),
            'icon' => 'grid',
        ],
        [
            'label' => 'Categorias',
            'href' => route('admin.categories.index'),
            'active' => request()->routeIs('admin.categories.*'),
            'icon' => 'layers',
        ],
        [
            'label' => 'Produtos',
            'href' => route('admin.products.index'),
            'active' => request()->routeIs('admin.products.*'),
            'icon' => 'gem',
        ],
        [
            'label' => 'Variações & Estoque',
            'href' => route('admin.variants.index'),
            'active' => request()->routeIs('admin.variants.*'),
            'icon' => 'boxes',
        ],
        [
            'label' => 'Pedidos',
            'href' => route('admin.orders.index'),
            'active' => request()->routeIs('admin.orders.*'),
            'icon' => 'receipt',
        ],
        [
            'label' => 'Usuários',
            'href' => route('admin.users.index'),
            'active' => request()->routeIs('admin.users.*'),
            'icon' => 'users',
        ],
        [
            'label' => 'Configurações',
            'href' => route('admin.settings.edit'),
            'active' => request()->routeIs('admin.settings.*'),
            'icon' => 'sliders',
        ],
    ];

    $supportNavItems = [
        [
            'label' => 'Central de Ajuda',
            'href' => route('admin.help.index'),
            'active' => request()->routeIs('admin.help.*'),
        ],
        [
            'label' => 'Manual do Sistema',
            'href' => route('admin.manual.index'),
            'active' => request()->routeIs('admin.manual.*'),
        ],
        [
            'label' => 'Histórico de Versões',
            'href' => route('admin.releases.index'),
            'active' => request()->routeIs('admin.releases.*'),
        ],
    ];

    $activeNav = collect(array_merge($navItems, $supportNavItems))->firstWhere('active', true);
    $displayedVersion = $currentAppVersion ?? 'v0.2.0';
@endphp
<body
    x-data="adminUi"
    @keydown.escape.window="closeAll({ fromEscape: true })"
    @admin-release-modal-opening.window="closeAll({ restoreFocus: false })"
    :class="hasOverlayOpen ? 'overflow-hidden' : ''"
    class="min-h-dvh bg-alabaster text-ink antialiased"
>
    <a
        href="#admin-main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[70] focus:rounded-[4px] focus:bg-ink focus:px-4 focus:py-2.5 focus:text-xs focus:font-medium focus:uppercase focus:tracking-[0.14em] focus:text-surface"
    >
        Pular para o conteúdo administrativo
    </a>

    {{-- Sidebar Desktop Fixa (#141414) --}}
    <aside aria-label="Menu administrativo" class="hidden lg:fixed lg:inset-y-0 lg:left-0 lg:z-30 lg:flex lg:w-64 lg:flex-col lg:justify-between bg-ink text-surface">
        <div class="flex flex-col">
            <div class="flex min-h-[68px] items-center justify-between border-b border-surface/10 px-6">
                <a href="{{ route('admin.dashboard') }}" class="flex flex-col py-2">
                    <x-ui.brand-mark variant="compact" :light="true" class="w-32" />
                    <span class="text-[10px] font-medium uppercase tracking-[0.2em] text-silver">Administração</span>
                </a>
            </div>

            <nav aria-label="Navegação administrativa" class="space-y-5 overflow-y-auto px-3 py-5">
                <div class="space-y-1">
                    @foreach ($navItems as $item)
                        <a
                            href="{{ $item['href'] }}"
                            @if ($item['active']) aria-current="page" @endif
                            class="flex min-h-[44px] items-center gap-3 rounded-[4px] px-3.5 text-sm transition-colors duration-150 {{ $item['active'] ? 'bg-surface/12 font-medium text-surface' : 'text-silver hover:bg-surface/8 hover:text-surface' }}"
                        >
                            <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $item['active'] ? 'bg-surface' : 'bg-surface/25' }}" aria-hidden="true"></span>
                            <span class="truncate">{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </div>

                <div class="border-t border-surface/10 pt-4">
                    <p class="mb-2 px-3.5 text-[10px] font-medium uppercase tracking-[0.2em] text-silver/70">
                        Suporte
                    </p>
                    <div class="space-y-1">
                        @foreach ($supportNavItems as $item)
                            <a
                                href="{{ $item['href'] }}"
                                @if ($item['active']) aria-current="page" @endif
                                class="flex min-h-[44px] items-center gap-3 rounded-[4px] px-3.5 text-sm transition-colors duration-150 {{ $item['active'] ? 'bg-surface/12 font-medium text-surface' : 'text-silver hover:bg-surface/8 hover:text-surface' }}"
                            >
                                <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $item['active'] ? 'bg-surface' : 'bg-surface/25' }}" aria-hidden="true"></span>
                                <span class="truncate">{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </nav>
        </div>

        <div class="space-y-2 border-t border-surface/10 p-4">
            <a
                href="{{ route('home') }}"
                class="flex min-h-[44px] items-center justify-between rounded-[4px] border border-surface/15 px-3.5 text-xs font-medium uppercase tracking-[0.14em] text-silver transition-colors hover:border-surface/35 hover:text-surface"
            >
                <span>Ver loja</span>
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M7 17 17 7" />
                    <path d="M7 7h10v10" />
                </svg>
            </a>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button
                    type="submit"
                    class="flex min-h-[44px] w-full items-center justify-center rounded-[4px] bg-surface/10 px-3.5 text-xs font-medium uppercase tracking-[0.14em] text-surface transition-colors hover:bg-surface/18"
                >
                    Sair da conta
                </button>
            </form>

            <div class="pt-1 text-center">
                <a
                    href="{{ route('admin.releases.index') }}"
                    class="inline-flex min-h-[28px] items-center font-mono text-[11px] text-silver/65 transition-colors hover:text-surface"
                >
                    Versão {{ $displayedVersion }}
                </a>
            </div>
        </div>
    </aside>

    {{-- Sidebar Drawer Mobile --}}
    <div
        id="admin-mobile-sidebar"
        x-show="sidebarOpen"
        x-cloak
        class="fixed inset-0 z-50 flex lg:hidden"
        role="dialog"
        aria-modal="true"
        aria-label="Menu administrativo mobile"
    >
        <div
            x-show="sidebarOpen"
            x-transition:enter="transition-opacity duration-200 ease-out"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity duration-160 ease-out"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="closeSidebar()"
            class="fixed inset-0 bg-ink/55"
        ></div>

        <aside
            x-show="sidebarOpen"
            x-transition:enter="transition-transform duration-280 ease-[var(--ease-drawer)]"
            x-transition:enter-start="-translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="transition-transform duration-220 ease-[var(--ease-drawer)]"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="-translate-x-full"
            class="relative z-10 flex h-dvh w-full max-w-xs flex-col justify-between overscroll-contain bg-ink text-surface shadow-[var(--shadow-editorial-drawer)]"
        >
            <div>
                <div class="flex min-h-[64px] items-center justify-between border-b border-surface/10 px-5">
                    <x-ui.brand-mark variant="compact" :light="true" class="w-32" />
                    <button
                        type="button"
                        @click="closeSidebar()"
                        aria-label="Fechar menu administrativo"
                        class="touch-target inline-flex items-center justify-center rounded-[4px] text-silver hover:bg-surface/10 hover:text-surface"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 6 6 18" />
                            <path d="m6 6 12 12" />
                        </svg>
                    </button>
                </div>

                <nav aria-label="Navegação administrativa mobile" class="space-y-4 overflow-y-auto px-3 py-4">
                    <div class="space-y-1">
                        @foreach ($navItems as $item)
                            <a
                                href="{{ $item['href'] }}"
                                @click="closeSidebar()"
                                @if ($item['active']) aria-current="page" @endif
                                class="flex min-h-[44px] items-center gap-3 rounded-[4px] px-3.5 text-sm {{ $item['active'] ? 'bg-surface/12 font-medium text-surface' : 'text-silver hover:bg-surface/8 hover:text-surface' }}"
                            >
                                <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $item['active'] ? 'bg-surface' : 'bg-surface/25' }}" aria-hidden="true"></span>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>

                    <div class="border-t border-surface/10 pt-3">
                        <p class="mb-1.5 px-3.5 text-[10px] font-medium uppercase tracking-[0.2em] text-silver/70">
                            Suporte
                        </p>
                        <div class="space-y-1">
                            @foreach ($supportNavItems as $item)
                                <a
                                    href="{{ $item['href'] }}"
                                    @click="closeSidebar()"
                                    @if ($item['active']) aria-current="page" @endif
                                    class="flex min-h-[44px] items-center gap-3 rounded-[4px] px-3.5 text-sm {{ $item['active'] ? 'bg-surface/12 font-medium text-surface' : 'text-silver hover:bg-surface/8 hover:text-surface' }}"
                                >
                                    <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $item['active'] ? 'bg-surface' : 'bg-surface/25' }}" aria-hidden="true"></span>
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </nav>
            </div>

            <div class="space-y-2 border-t border-surface/10 p-4">
                <a
                    href="{{ route('home') }}"
                    class="flex min-h-[44px] items-center justify-center rounded-[4px] border border-surface/20 px-4 text-xs font-medium uppercase tracking-[0.14em] text-silver hover:text-surface"
                >
                    Ver loja
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button
                        type="submit"
                        class="flex min-h-[44px] w-full items-center justify-center rounded-[4px] bg-surface/10 px-4 text-xs font-medium uppercase tracking-[0.14em] text-surface hover:bg-surface/20"
                    >
                        Sair da conta
                    </button>
                </form>
                <div class="pt-1 text-center">
                    <a
                        href="{{ route('admin.releases.index') }}"
                        class="inline-flex min-h-[28px] items-center font-mono text-[11px] text-silver/65 hover:text-surface"
                    >
                        Versão {{ $displayedVersion }}
                    </a>
                </div>
            </div>
        </aside>
    </div>

    {{-- Coluna Principal --}}
    <div class="flex min-h-dvh flex-col lg:pl-64">
        <header class="sticky top-0 z-20 border-b border-hairline bg-surface/95">
            <div class="mx-auto flex min-h-[64px] max-w-7xl items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
                <div class="flex min-w-0 items-center gap-3">
                    <button
                        type="button"
                        @click="openSidebar()"
                        :aria-expanded="sidebarOpen.toString()"
                        aria-controls="admin-mobile-sidebar"
                        aria-label="Abrir menu administrativo"
                        class="touch-target inline-flex items-center justify-center rounded-[4px] text-ink hover:bg-linen lg:hidden"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="4" x2="20" y1="7" y2="7" />
                            <line x1="4" x2="20" y1="12" y2="12" />
                            <line x1="4" x2="15" y1="17" y2="17" />
                        </svg>
                    </button>

                    <div class="min-w-0">
                        <p class="truncate text-xs font-medium uppercase tracking-[0.16em] text-graphite">
                            {{ $activeNav['label'] ?? 'Administração' }}
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                    @auth
                        <span class="hidden max-w-[200px] truncate text-xs text-graphite sm:inline">
                            {{ auth()->user()->name }}
                        </span>
                    @endauth

                    <a
                        href="{{ route('home') }}"
                        class="inline-flex min-h-[44px] items-center rounded-[4px] px-2.5 text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                    >
                        Ver loja
                    </a>

                    <form method="POST" action="{{ route('logout') }}" class="lg:hidden">
                        @csrf
                        <button
                            type="submit"
                            class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-3 text-xs font-medium uppercase tracking-[0.12em] text-ink hover:bg-linen"
                        >
                            Sair
                        </button>
                    </form>
                </div>
            </div>

            {{-- Navegação de fallback sem JavaScript no mobile --}}
            <noscript>
                <nav aria-label="Navegação administrativa sem JavaScript" class="border-t border-divider bg-ink px-4 py-2 text-surface lg:hidden">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs uppercase tracking-[0.12em]">
                        @foreach (array_merge($navItems, $supportNavItems) as $item)
                            <a href="{{ $item['href'] }}" class="py-1 {{ $item['active'] ? 'font-medium text-surface underline' : 'text-silver' }}">
                                {{ $item['label'] }}
                            </a>
                        @endforeach
                    </div>
                </nav>
            </noscript>
        </header>

        <main id="admin-main-content" class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            @if (session('status'))
                <div class="mb-5">
                    <x-ui.alert variant="success">
                        {{ session('status') }}
                    </x-ui.alert>
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-5">
                    <x-ui.validation-summary />
                </div>
            @endif

            @yield('content')
        </main>
        <footer class="border-t border-divider bg-surface">
            <div class="mx-auto flex w-full max-w-7xl px-4 sm:px-6 lg:px-8">
                <x-ui.development-credit />
            </div>
        </footer>
    </div>

    {{-- Diálogo Acessível de Confirmação de Operações Críticas (SSR funciona sem JS) --}}
    <div
        id="admin-confirm-dialog"
        x-show="confirmOpen"
        x-cloak
        class="fixed inset-0 z-[60] flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="admin-confirm-title"
        aria-describedby="admin-confirm-message"
    >
        <div
            x-show="confirmOpen"
            x-transition:enter="transition-opacity duration-150 ease-out"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity duration-120 ease-out"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="cancelConfirm()"
            class="fixed inset-0 bg-ink/50"
        ></div>

        <div
            x-show="confirmOpen"
            x-transition:enter="transition-[transform,opacity] duration-180 ease-[var(--ease-editorial)]"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition-[transform,opacity] duration-120 ease-out"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            class="relative z-10 w-full max-w-md rounded-[4px] border border-hairline bg-surface p-6 shadow-[var(--shadow-editorial-modal)]"
        >
            <h2 id="admin-confirm-title" class="font-display text-xl font-normal text-ink" x-text="confirmTitle"></h2>
            <p id="admin-confirm-message" class="mt-2 text-sm leading-relaxed text-graphite" x-text="confirmMessage"></p>

            <div class="mt-6 flex flex-col-reverse gap-2.5 sm:flex-row sm:justify-end">
                <x-ui.button type="button" variant="secondary" data-autofocus @click="cancelConfirm()">
                    Cancelar
                </x-ui.button>
                <button
                    type="button"
                    @click="proceedConfirm()"
                    :class="confirmDanger ? 'border-status-soldout bg-status-soldout text-surface hover:opacity-90' : 'border-ink bg-ink text-surface hover:bg-[#262626]'"
                    class="editorial-press inline-flex min-h-[44px] items-center justify-center rounded-[4px] border px-5 py-2.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                    x-text="confirmActionLabel"
                ></button>
            </div>
        </div>
    </div>
</body>
</html>
