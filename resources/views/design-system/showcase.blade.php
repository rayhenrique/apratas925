<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Design System Showcase — A. Pratas 925 (Ambiente Local)</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    x-data="dsShowcase"
    @keydown.escape.window="closeOverlays()"
    class="bg-alabaster text-ink antialiased"
>
    {{-- Faixa superior editorial --}}
    <div class="bg-ink text-surface">
        <div class="editorial-container flex min-h-[38px] flex-wrap items-center justify-between gap-2 py-2 text-[11px] uppercase tracking-[0.16em]">
            <span>Frete Grátis para Todo o Brasil · Prata 925 Legítima</span>
            <span class="text-silver">Showcase Local · Fase 5A</span>
        </div>
    </div>

    {{-- Header minimalista do showcase --}}
    <header class="sticky top-0 z-30 border-b border-hairline bg-surface/95">
        <div class="editorial-container flex min-h-[64px] items-center justify-between gap-3 py-2">
            <a href="{{ route('design-system.showcase') }}" class="touch-target inline-flex items-center font-display text-lg tracking-[0.06em] text-ink">
                A. Pratas 925
            </a>

            <nav aria-label="Seções do Design System" class="hidden items-center gap-5 text-xs uppercase tracking-[0.14em] text-graphite md:flex">
                <a href="#cores" class="hover:text-ink">Cores</a>
                <a href="#tipografia" class="hover:text-ink">Tipografia</a>
                <a href="#botoes" class="hover:text-ink">Botões</a>
                <a href="#formularios" class="hover:text-ink">Formulários</a>
                <a href="#catalogo" class="hover:text-ink">Catálogo &amp; Stress</a>
                <a href="#interacoes" class="hover:text-ink">Motion &amp; Alpine</a>
            </nav>

            <div class="flex items-center gap-2">
                <x-ui.button variant="subtle" size="sm" @click="stressMode = !stressMode">
                    <span x-text="stressMode ? 'Dados Normais' : 'Stress Test'">Stress Test</span>
                </x-ui.button>
            </div>
        </div>
    </header>

    <main>
        {{-- Hero editorial do Design System --}}
        <section class="border-b border-divider bg-linen py-12 sm:py-16">
            <div class="editorial-container grid gap-8 lg:grid-cols-12 lg:items-center">
                <div class="space-y-4 lg:col-span-7">
                    <p data-anim="hero-stagger" class="text-xs font-medium uppercase tracking-[0.2em] text-graphite">
                        Fundação Visual · Luxo Editorial Minimalista
                    </p>
                    <h1 data-anim="hero-stagger" class="font-display text-3xl sm:text-5xl font-normal leading-[1.12] tracking-[-0.015em] text-ink">
                        O brilho da prata 925 sobre superfícies silenciosas.
                    </h1>
                    <p data-anim="hero-stagger" class="max-w-xl text-sm sm:text-base leading-relaxed text-graphite">
                        Tokens centralizados em Tailwind CSS v4, tipografia Playfair Display + Inter, componentes Blade SSR acessíveis com alvos de toque mínimos de 44px, Alpine.js exclusivo para estado de UI e GSAP com respeito integral a <code class="rounded-[2px] bg-surface px-1.5 py-0.5 text-xs text-ink">prefers-reduced-motion</code>.
                    </p>
                    <div data-anim="hero-stagger" class="flex flex-wrap gap-3 pt-2">
                        <x-ui.button href="#catalogo" variant="primary" size="lg">
                            Explorar Componentes
                        </x-ui.button>
                        <x-ui.button variant="secondary" size="lg" @click="demoDrawerOpen = true">
                            Testar Gaveta Alpine
                        </x-ui.button>
                    </div>
                    <noscript>
                        <p class="text-xs text-graphite">
                            JavaScript desativado: todos os componentes SSR, formulários e links essenciais permanecem visíveis e funcionais.
                        </p>
                    </noscript>
                </div>

                <div class="lg:col-span-5" data-anim="hero-media">
                    <x-ui.product-media
                        alt="Fallback editorial do monograma A.925"
                        badge="Prata 925"
                        badge-variant="silver"
                        :priority="true"
                        class="mx-auto max-w-sm shadow-[var(--shadow-editorial-card)]"
                    />
                </div>
            </div>
        </section>

        {{-- 1. Paleta de Cores --}}
        <section id="cores" class="border-b border-divider py-12 sm:py-16">
            <div class="editorial-container space-y-8">
                <x-ui.section-heading
                    eyebrow="01 · Tokens de Cor"
                    title="Paleta Editorial Aprovada"
                    subtitle="Superfícies claras em alabastro e linho com alto contraste tipográfico em preto carvão e grafite."
                    data-anim="reveal-up"
                />

                <div data-anim="reveal-grid" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    @foreach ($palette as $swatch)
                        <article data-anim-item class="overflow-hidden rounded-[4px] border border-hairline bg-surface">
                            <div
                                class="flex h-24 items-end justify-between border-b border-hairline p-3"
                                style="background-color: {{ $swatch['hex'] }};"
                            >
                                <span class="text-[11px] font-medium uppercase tracking-[0.12em] {{ $swatch['dark'] ? 'text-surface' : 'text-ink' }}">
                                    {{ $swatch['hex'] }}
                                </span>
                            </div>
                            <div class="space-y-1 p-3">
                                <p class="text-sm font-medium text-ink">{{ $swatch['name'] }}</p>
                                <p class="truncate font-mono text-[11px] text-graphite">{{ $swatch['token'] }}</p>
                                <p class="text-xs leading-snug text-graphite">{{ $swatch['usage'] }}</p>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 2. Tipografia & Preços --}}
        <section id="tipografia" class="border-b border-divider bg-linen py-12 sm:py-16">
            <div class="editorial-container space-y-8">
                <x-ui.section-heading
                    eyebrow="02 · Tipografia & Valores"
                    title="Playfair Display + Inter"
                    subtitle="Hierarquia serifada para narrativa de marca e sans-serif neutra com tabular-nums para leitura precisa de preços."
                    data-anim="reveal-up"
                />

                <div class="grid gap-6 lg:grid-cols-12">
                    <div class="space-y-5 rounded-[4px] border border-hairline bg-surface p-6 lg:col-span-7">
                        <div class="border-b border-divider pb-4">
                            <p class="text-[11px] uppercase tracking-[0.18em] text-graphite">Display XL · Playfair Display</p>
                            <p class="mt-2 font-display text-3xl sm:text-[2.75rem] leading-[1.12] text-ink">
                                Joias atemporais em Prata 925
                            </p>
                        </div>
                        <div class="border-b border-divider pb-4">
                            <p class="text-[11px] uppercase tracking-[0.18em] text-graphite">Display MD · Títulos de Seção</p>
                            <p class="mt-2 font-display text-2xl leading-snug text-ink">
                                Destaques &amp; Mais Desejados
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] uppercase tracking-[0.18em] text-graphite">Body · Inter 400 / 500</p>
                            <p class="mt-2 text-sm sm:text-base leading-relaxed text-graphite">
                                Cada peça possui acabamento polido, estoque real validado por numeração no servidor e envio com Frete Grátis para todo o Brasil.
                            </p>
                        </div>
                    </div>

                    <div class="space-y-4 rounded-[4px] border border-hairline bg-surface p-6 lg:col-span-5">
                        <p class="text-[11px] font-medium uppercase tracking-[0.18em] text-graphite">Preços (`tabular-nums`)</p>
                        <div class="space-y-3 border-b border-divider pb-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs text-graphite">Padrão</span>
                                <x-ui.price amount="189.90" size="md" />
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs text-graphite">Com comparativo + frete</span>
                                <x-ui.price amount="249.90" compare-at="289.90" size="md" :show-free-shipping="true" />
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs text-graphite">Destaque PDP</span>
                                <x-ui.price amount="1249.00" size="lg" />
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs text-graphite">Valor zero (brinde)</span>
                                <x-ui.price amount="0.00" size="sm" />
                            </div>
                        </div>

                        <p class="text-[11px] font-medium uppercase tracking-[0.18em] text-graphite">Badges de Disponibilidade</p>
                        <div class="flex flex-wrap gap-2">
                            <x-ui.badge variant="silver">Prata 925</x-ui.badge>
                            <x-ui.badge variant="available">Disponível</x-ui.badge>
                            <x-ui.badge variant="low-stock">Últimas 2 unidades</x-ui.badge>
                            <x-ui.badge variant="sold-out">Esgotado</x-ui.badge>
                            <x-ui.badge variant="dark">Frete Grátis</x-ui.badge>
                            <x-ui.badge variant="neutral">Aro 16</x-ui.badge>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- 3. Botões e Alvos de Toque --}}
        <section id="botoes" class="border-b border-divider py-12 sm:py-16">
            <div class="editorial-container space-y-8">
                <x-ui.section-heading
                    eyebrow="03 · Ações & Ergonomia Mobile"
                    title="Botões e Estados Interativos"
                    subtitle="Todos os controles respeitam altura mínima de 44px, focus-visible nítido e micro-resposta tátil de 160ms."
                    data-anim="reveal-up"
                />

                <div class="grid gap-6 md:grid-cols-2">
                    <div class="space-y-4 rounded-[4px] border border-hairline bg-surface p-6">
                        <p class="text-xs font-medium uppercase tracking-[0.16em] text-graphite">Variantes sobre fundo claro</p>
                        <div class="flex flex-wrap gap-3">
                            <x-ui.button variant="primary">Finalizar pelo WhatsApp</x-ui.button>
                            <x-ui.button variant="secondary">Explorar Coleções</x-ui.button>
                            <x-ui.button variant="subtle">Filtrar</x-ui.button>
                            <x-ui.button variant="ghost">Ver detalhes</x-ui.button>
                            <x-ui.button variant="danger">Cancelar</x-ui.button>
                            <x-ui.button variant="primary" :disabled="true">Esgotado</x-ui.button>
                        </div>
                    </div>

                    <div class="space-y-4 rounded-[4px] border border-ink bg-ink p-6 text-surface">
                        <p class="text-xs font-medium uppercase tracking-[0.16em] text-silver">Contraste sobre bloco Concierge (#141414)</p>
                        <p class="font-display text-xl font-normal">Dúvidas sobre a numeração do seu anel?</p>
                        <div class="flex flex-wrap gap-3">
                            <x-ui.button variant="inverse" size="lg">Falar no WhatsApp</x-ui.button>
                            <x-ui.button variant="secondary" class="border-silver text-surface hover:bg-surface/10">
                                Guia de Medidas
                            </x-ui.button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- 4. Formulários, Alertas e Validação --}}
        <section id="formularios" class="border-b border-divider bg-linen py-12 sm:py-16">
            <div class="editorial-container space-y-8">
                <x-ui.section-heading
                    eyebrow="04 · Entrada de Dados & Feedback"
                    title="Inputs, Selects, Alertas e Validação"
                    subtitle="Fonte 16px no mobile (evita zoom automático no iOS), atributos aria-invalid/aria-describedby e alertas acessíveis."
                    data-anim="reveal-up"
                />

                <div class="grid gap-6 lg:grid-cols-2">
                    <div class="space-y-4 rounded-[4px] border border-hairline bg-surface p-6">
                        <x-ui.input
                            name="demo_name"
                            label="Nome completo"
                            placeholder="Ex.: Beatriz Oliveira"
                            hint="Como consta no documento para envio."
                            :required="true"
                        />

                        <x-ui.input
                            name="demo_phone"
                            label="WhatsApp com DDD"
                            value="1199"
                            error="Informe um telefone ou WhatsApp brasileiro válido com DDD."
                            :required="true"
                        />

                        <x-ui.select
                            name="demo_variant"
                            label="Numeração / Variação"
                            placeholder="Selecione a numeração..."
                            :options="['14' => 'Aro 14 — Disponível', '16' => 'Aro 16 — Últimas 2 unidades', '18' => 'Aro 18 — Disponível']"
                            selected="16"
                        />

                        <x-ui.input
                            name="demo_disabled"
                            label="Frete Nacional (MVP)"
                            value="Frete Grátis — R$ 0,00"
                            :disabled="true"
                        />
                    </div>

                    <div class="space-y-3">
                        <x-ui.alert variant="success" title="Item adicionado ao carrinho">
                            Anel Solitário Prata 925 (Aro 16) reservado na sua sacola. Frete Grátis para todo o Brasil.
                        </x-ui.alert>

                        <x-ui.alert variant="warning" title="Atualização de disponibilidade">
                            Restam apenas 2 unidades disponíveis para a numeração selecionada.
                        </x-ui.alert>

                        <x-ui.alert variant="info" title="Atendimento direto no WhatsApp">
                            Ao finalizar, registramos seu pedido com código único e abrimos o resumo no WhatsApp oficial da loja.
                        </x-ui.alert>

                        <x-ui.validation-summary :messages="[
                            'Informe um CEP brasileiro válido (ex.: 01310-100).',
                            'Confirme os itens e valores exibidos antes de concluir o pedido.',
                        ]" />
                    </div>
                </div>
            </div>
        </section>

        {{-- 5. Grid, Carrossel Mobile e Stress Test (break-ui) --}}
        <section id="catalogo" class="border-b border-divider py-12 sm:py-16">
            <div class="editorial-container space-y-8">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <x-ui.section-heading
                        eyebrow="05 · Grid, Carrossel & Stress Test"
                        title="Superfícies de Produto e Dados Extremos"
                        subtitle="Alternância entre catálogo real e worst-case (nomes longos, SKUs sem espaço, preços altos e fallback A.925)."
                    />

                    <x-ui.button variant="secondary" size="sm" @click="stressMode = !stressMode">
                        <span x-text="stressMode ? 'Voltar para Dados Normais' : 'Ativar Dados Extremos (break-ui)'">
                            Ativar Dados Extremos (break-ui)
                        </span>
                    </x-ui.button>
                </div>

                {{-- Carrossel horizontal nativo no mobile (snap-x) -> grid no desktop --}}
                <div class="space-y-3">
                    <p class="text-xs font-medium uppercase tracking-[0.16em] text-graphite">
                        Carrossel de Categorias (Mobile Snap / Desktop Grid)
                    </p>
                    <div class="no-scrollbar flex snap-x snap-mandatory gap-3 overflow-x-auto pb-2 md:grid md:grid-cols-5 md:overflow-visible">
                        @foreach (['Anéis', 'Correntes', 'Brincos', 'Pulseiras', 'Pingentes'] as $cat)
                            <a
                                href="#catalogo"
                                class="touch-target editorial-card-hover flex min-w-[140px] shrink-0 snap-start items-center justify-center rounded-[4px] border border-hairline bg-surface px-4 py-3 text-xs font-medium uppercase tracking-[0.14em] text-ink md:min-w-0"
                            >
                                {{ $cat }}
                            </a>
                        @endforeach
                    </div>
                </div>

                {{-- Grid de produtos (normal) --}}
                <div x-show="!stressMode" data-anim="reveal-grid" class="grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 lg:grid-cols-4">
                    @foreach ($sampleCards as $card)
                        <article data-anim-item class="editorial-card-hover flex min-w-0 flex-col rounded-[4px] border border-hairline bg-surface p-2.5 sm:p-3">
                            <x-ui.product-media
                                :alt="$card['name']"
                                :badge="$card['badge']"
                                :badge-variant="$card['badgeVariant']"
                            />
                            <div class="mt-3 flex flex-1 flex-col justify-between space-y-2">
                                <div class="space-y-1">
                                    <p class="truncate text-[11px] uppercase tracking-[0.14em] text-graphite">{{ $card['category'] }}</p>
                                    <h3 class="line-clamp-2 font-display text-sm sm:text-base font-normal leading-snug text-ink break-words">
                                        {{ $card['name'] }}
                                    </h3>
                                    <p class="truncate text-xs text-graphite">{{ $card['meta'] }}</p>
                                </div>
                                <div class="space-y-2 pt-1">
                                    <x-ui.price :amount="$card['price']" :compare-at="$card['compareAt']" size="sm" />
                                    <div>
                                        <x-ui.badge :variant="$card['availabilityVariant']">{{ $card['availability'] }}</x-ui.badge>
                                    </div>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>

                {{-- Grid de produtos (stress test / break-ui) --}}
                <div x-show="stressMode" x-cloak class="grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 lg:grid-cols-4">
                    @foreach ($stressCards as $card)
                        <article class="editorial-card-hover flex min-w-0 flex-col rounded-[4px] border border-hairline bg-surface p-2.5 sm:p-3">
                            <x-ui.product-media
                                :alt="$card['name']"
                                :badge="$card['badge']"
                                :badge-variant="$card['badgeVariant']"
                            />
                            <div class="mt-3 flex flex-1 flex-col justify-between space-y-2">
                                <div class="space-y-1">
                                    <p class="truncate text-[11px] uppercase tracking-[0.14em] text-graphite">{{ $card['category'] }}</p>
                                    <h3 class="line-clamp-3 font-display text-sm sm:text-base font-normal leading-snug text-ink break-words">
                                        {{ $card['name'] }}
                                    </h3>
                                    <p class="break-all text-xs text-graphite">{{ $card['meta'] }}</p>
                                </div>
                                <div class="space-y-2 pt-1">
                                    <x-ui.price :amount="$card['price']" :compare-at="$card['compareAt']" size="sm" />
                                    <div>
                                        <x-ui.badge :variant="$card['availabilityVariant']">{{ $card['availability'] }}</x-ui.badge>
                                    </div>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 6. Motion & Alpine.js UI-Only --}}
        <section id="interacoes" class="bg-linen py-12 sm:py-16">
            <div class="editorial-container space-y-6">
                <x-ui.section-heading
                    eyebrow="06 · Alpine.js & GSAP"
                    title="Overlays de UI e Motion Contido"
                    subtitle="Alpine.js controla somente estado visual de gavetas e modais; GSAP anima apenas transform e opacity sem scroll-jacking."
                    data-anim="reveal-up"
                />

                <div class="flex flex-wrap gap-3">
                    <x-ui.button variant="primary" @click="demoDrawerOpen = true">
                        Abrir Gaveta Lateral (Drawer)
                    </x-ui.button>
                    <x-ui.button variant="secondary" @click="demoModalOpen = true">
                        Abrir Modal de Busca Rápida
                    </x-ui.button>
                </div>

                <p class="text-xs text-graphite">
                    Feature flag ativa: Checkout WhatsApp habilitado · Mercado Pago: {{ $mercadoPagoEnabled ? 'Ativo' : 'Desativado nesta etapa' }}.
                </p>
            </div>
        </section>
    </main>

    {{-- Demo Drawer Alpine.js --}}
    <div
        x-show="demoDrawerOpen"
        x-cloak
        class="fixed inset-0 z-50 flex justify-end"
        role="dialog"
        aria-modal="true"
        aria-label="Demonstração de gaveta lateral"
    >
        <div
            x-show="demoDrawerOpen"
            x-transition:enter="transition-opacity duration-200 ease-out"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity duration-150 ease-in"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="demoDrawerOpen = false"
            class="fixed inset-0 bg-ink/35"
        ></div>

        <aside
            x-show="demoDrawerOpen"
            x-transition:enter="transition-transform duration-250 ease-[var(--ease-editorial)]"
            x-transition:enter-start="translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="transition-transform duration-200 ease-in"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="translate-x-full"
            class="relative z-10 flex h-dvh w-full max-w-sm flex-col justify-between overscroll-contain bg-surface p-6 shadow-[var(--shadow-editorial-drawer)]"
        >
            <div class="space-y-4">
                <div class="flex items-center justify-between border-b border-divider pb-3">
                    <h2 class="font-display text-xl text-ink">Sua Sacola (Demo UI)</h2>
                    <x-ui.button variant="ghost" size="sm" @click="demoDrawerOpen = false" aria-label="Fechar gaveta">
                        Fechar
                    </x-ui.button>
                </div>
                <p class="text-sm leading-relaxed text-graphite">
                    A gaveta usa Alpine.js apenas para abrir e fechar. Itens, estoque e subtotal real vêm sempre do <code class="text-xs text-ink">CartService</code> no servidor.
                </p>
            </div>

            <div class="border-t border-divider pt-4">
                <x-ui.button variant="primary" :full-width="true" @click="demoDrawerOpen = false">
                    Entendido
                </x-ui.button>
            </div>
        </aside>
    </div>

    {{-- Demo Modal Alpine.js --}}
    <div
        x-show="demoModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-start justify-center px-4 pt-16 sm:pt-24"
        role="dialog"
        aria-modal="true"
        aria-label="Demonstração de busca rápida"
    >
        <div
            x-show="demoModalOpen"
            x-transition:enter="transition-opacity duration-200 ease-out"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity duration-150 ease-in"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="demoModalOpen = false"
            class="fixed inset-0 bg-ink/40"
        ></div>

        <div
            x-show="demoModalOpen"
            x-transition:enter="transition duration-200 ease-[var(--ease-editorial)]"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition duration-150 ease-in"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            class="relative z-10 w-full max-w-lg rounded-[4px] border border-hairline bg-surface p-5 shadow-[var(--shadow-editorial-modal)]"
        >
            <div class="mb-4 flex items-center justify-between">
                <h2 class="font-display text-lg text-ink">Busca Rápida</h2>
                <x-ui.button variant="ghost" size="sm" @click="demoModalOpen = false">Fechar</x-ui.button>
            </div>
            <form method="GET" action="{{ route('products.index') }}" class="flex flex-col gap-3 sm:flex-row">
                <x-ui.input name="q" placeholder="Busque por anel, corrente, aro 16..." />
                <x-ui.button type="submit" variant="primary" class="shrink-0">Buscar</x-ui.button>
            </form>
        </div>
    </div>
</body>
</html>
