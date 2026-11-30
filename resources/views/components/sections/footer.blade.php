@props([
    'categories' => collect(),
    'storeSettings' => null,
    'whatsappUrl' => null,
    'mercadoPagoEnabled' => false,
])

@php
    $shippingLabel = trim((string) ($storeSettings?->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));
    $footerCategories = $categories->take(6);
@endphp

<footer class="border-t border-divider bg-surface text-ink">
    <div class="editorial-container py-14 sm:py-16 lg:py-20">
        <div class="grid grid-cols-1 gap-10 sm:grid-cols-2 lg:grid-cols-12 lg:gap-8">
            {{-- Coluna 1: Marca --}}
            <div class="lg:col-span-4">
                <a
                    href="{{ route('home') }}"
                    class="inline-flex min-h-[44px] items-center font-display text-lg tracking-[0.16em] text-ink uppercase"
                >
                    <x-ui.brand-mark class="w-40" />
                </a>
                <p class="mt-3 max-w-sm text-sm leading-relaxed text-graphite">
                    Joias em prata 925 legítima, com atendimento próximo e entrega em todo o Brasil.
                </p>
            </div>

            {{-- Coluna 2: Categorias --}}
            <div class="lg:col-span-3">
                <h2 class="text-xs font-medium uppercase tracking-[0.18em] text-ink">
                    Coleções
                </h2>
                <ul class="mt-3 space-y-0.5">
                    <li>
                        <a
                            href="{{ route('products.index') }}"
                            class="inline-flex min-h-[44px] items-center text-sm text-graphite transition-colors duration-200 hover:text-ink"
                        >
                            Todas as joias
                        </a>
                    </li>
                    @foreach ($footerCategories as $category)
                        <li>
                            <a
                                href="{{ route('products.index', ['categoria' => $category->slug]) }}"
                                class="inline-flex min-h-[44px] items-center text-sm text-graphite transition-colors duration-200 hover:text-ink break-words"
                            >
                                {{ $category->name }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- Coluna 3: Compra e Conta --}}
            <div class="lg:col-span-2">
                <h2 class="text-xs font-medium uppercase tracking-[0.18em] text-ink">
                    Navegação
                </h2>
                <ul class="mt-3 space-y-0.5">
                    <li>
                        <a
                            href="{{ route('help.index') }}"
                            class="inline-flex min-h-[44px] items-center text-sm text-graphite transition-colors duration-200 hover:text-ink"
                        >
                            Central de Ajuda
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('cart.index') }}"
                            class="inline-flex min-h-[44px] items-center text-sm text-graphite transition-colors duration-200 hover:text-ink"
                        >
                            Sacola
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('checkout.index') }}"
                            class="inline-flex min-h-[44px] items-center text-sm text-graphite transition-colors duration-200 hover:text-ink"
                        >
                            Checkout
                        </a>
                    </li>
                    @auth
                        <li>
                            <a
                                href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('account.orders.index') }}"
                                class="inline-flex min-h-[44px] items-center text-sm text-graphite transition-colors duration-200 hover:text-ink"
                            >
                                {{ auth()->user()->isAdmin() ? 'Painel Admin' : 'Minha conta' }}
                            </a>
                        </li>
                    @else
                        <li>
                            <a
                                href="{{ route('login') }}"
                                class="inline-flex min-h-[44px] items-center text-sm text-graphite transition-colors duration-200 hover:text-ink"
                            >
                                Entrar
                            </a>
                        </li>
                        <li>
                            <a
                                href="{{ route('register') }}"
                                class="inline-flex min-h-[44px] items-center text-sm text-graphite transition-colors duration-200 hover:text-ink"
                            >
                                Criar conta
                            </a>
                        </li>
                    @endauth
                </ul>
            </div>

            {{-- Coluna 4: Atendimento e Pedido --}}
            <div class="lg:col-span-3">
                <h2 class="text-xs font-medium uppercase tracking-[0.18em] text-ink">
                    Atendimento
                </h2>
                <p class="mt-4 text-sm leading-relaxed text-graphite">
                    @if ($mercadoPagoEnabled)
                        Pedidos com reserva automática de estoque e atendimento direto pelo WhatsApp ou checkout online habilitado.
                    @else
                        Pedidos com reserva de estoque pelo site e finalização assistida diretamente pelo WhatsApp.
                    @endif
                </p>

                @if ($whatsappUrl)
                    <div class="mt-3">
                        <a
                            href="{{ $whatsappUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-[44px] items-center gap-2 text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 transition-colors duration-200 hover:decoration-ink"
                        >
                            <span>WhatsApp de atendimento</span>
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M7 17 17 7" />
                                <path d="M7 7h10v10" />
                            </svg>
                        </a>
                    </div>
                @endif
            </div>
        </div>

        <div class="mt-8 grid gap-5 border-t border-divider pt-5 text-sm text-graphite md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <nav aria-label="Institucional e políticas">
                <ul class="flex flex-wrap gap-x-5">
                    @foreach (\App\Services\LegalDocuments::PAGES as $slug => [$label])
                        <li><a href="{{ route('legal.'.$slug) }}" class="inline-flex min-h-[44px] items-center underline decoration-silver underline-offset-4 hover:text-ink focus-visible:outline-2">{{ $label }}</a></li>
                    @endforeach
                </ul>
            </nav>
            <div class="space-y-1">
                @if ($supplier = \App\Services\LegalDocuments::supplier($storeSettings))
                    <x-legal.supplier :supplier="$supplier" />
                @endif
            </div>
        </div>

        <div class="mt-12 flex flex-col gap-3 border-t border-divider pt-6 text-xs text-graphite sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p>&copy; {{ now()->year }} A. Pratas 925. Todos os direitos reservados.</p>
                <x-ui.development-credit />
            </div>
            <p class="tracking-[0.08em] uppercase break-words">
                Prata 925 Legítima · {{ $shippingLabel }}
            </p>
        </div>
    </div>
</footer>
