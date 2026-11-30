@extends('layouts.app')

@php
    $searchQuery = is_string($filters['q'] ?? null) ? trim($filters['q']) : '';
    $selectedTopic = is_string($filters['assunto'] ?? null) ? trim($filters['assunto']) : '';
    $hasActiveFilter = $searchQuery !== '' || $selectedTopic !== '';
    $shippingLabel = trim((string) ($storeSettings?->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));

    $faqEntities = [];
    if (! $hasActiveFilter) {
        foreach ($sections as $section) {
            foreach ($section['items'] as $faqItem) {
                $faqEntities[] = [
                    '@type' => 'Question',
                    'name' => $faqItem['question'],
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => $faqItem['answer'],
                    ],
                ];
            }
        }
    }

    $helpStructuredData = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => $faqEntities,
    ];
@endphp

@section('title', 'Central de Ajuda — A. Pratas 925')
@section('meta_description', 'Tire suas dúvidas sobre compra, escolha de numeração, sacola, fechamento pelo WhatsApp, acompanhamento de pedidos, frete grátis e conservação da Prata 925.')
@section('canonical', route('help.index'))
@if ($hasActiveFilter)
    @section('robots', 'noindex, follow')
@else
    @push('structured_data')
        <script type="application/ld+json">{!! json_encode($helpStructuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endpush
@endif

@section('content')
    {{-- Cabeçalho Editorial da Central de Ajuda --}}
    <section aria-labelledby="help-heading" class="border-b border-divider bg-linen">
        <div class="editorial-container py-10 sm:py-14 lg:py-16">
            <nav aria-label="Breadcrumb" class="mb-4 flex flex-wrap items-center gap-2 text-xs text-graphite">
                <a href="{{ route('home') }}" class="inline-flex min-h-[44px] items-center hover:text-ink">
                    Início
                </a>
                <span class="text-silver" aria-hidden="true">/</span>
                <span class="text-ink" aria-current="page">Central de Ajuda</span>
            </nav>

            <div class="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:items-end">
                <div class="space-y-3 lg:col-span-7">
                    <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
                        Atendimento &amp; Orientações · {{ $shippingLabel }}
                    </p>
                    <h1
                        id="help-heading"
                        class="font-display text-[2rem] leading-[1.14] font-normal tracking-[-0.015em] text-ink sm:text-4xl lg:text-[2.75rem]"
                    >
                        Central de Ajuda
                    </h1>
                    <p class="max-w-2xl text-sm leading-relaxed text-graphite sm:text-base">
                        Respostas claras sobre numerações, funcionamento da sacola e reserva de estoque, fechamento pelo WhatsApp, acompanhamento do seu pedido e cuidados com joias em Prata 925.
                    </p>
                </div>

                {{-- Busca SSR por palavra-chave --}}
                <div class="lg:col-span-5">
                    <form method="GET" action="{{ route('help.index') }}" class="rounded-[4px] border border-hairline bg-surface p-4 shadow-[var(--shadow-editorial-card)]">
                        @if ($selectedTopic !== '')
                            <input type="hidden" name="assunto" value="{{ $selectedTopic }}">
                        @endif
                        <label for="help-search-input" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                            Buscar dúvida ou assunto
                        </label>
                        <div class="flex flex-col gap-2.5 sm:flex-row">
                            <input
                                id="help-search-input"
                                type="search"
                                name="q"
                                value="{{ $searchQuery }}"
                                maxlength="120"
                                enterkeyhint="search"
                                placeholder="Ex.: numeração, reserva, rastreio, prata 925..."
                                class="min-h-[44px] flex-1 rounded-[4px] border border-hairline bg-alabaster px-3.5 text-base sm:text-sm text-ink placeholder:text-graphite/65 focus:border-ink focus:bg-surface focus:outline-none"
                            >
                            <x-ui.button type="submit" variant="primary" class="shrink-0">
                                Buscar
                            </x-ui.button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Navegação rápida por assunto --}}
            <nav aria-label="Filtrar dúvidas por assunto" class="no-scrollbar -mx-4 mt-8 flex snap-x items-center gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0">
                <a
                    href="{{ route('help.index', array_filter(['q' => $searchQuery !== '' ? $searchQuery : null])) }}"
                    @if ($selectedTopic === '') aria-current="page" @endif
                    class="inline-flex min-h-[44px] shrink-0 snap-start items-center rounded-[4px] border px-4 text-xs font-medium uppercase tracking-[0.14em] transition-colors duration-200 {{ $selectedTopic === '' ? 'border-ink bg-ink text-surface' : 'border-hairline bg-surface text-ink hover:border-silver hover:bg-alabaster' }}"
                >
                    Todos os assuntos
                </a>
                @foreach ($topics as $topic)
                    @php
                        $isCurrentTopic = $selectedTopic === $topic['slug'];
                        $topicParams = array_filter([
                            'assunto' => $topic['slug'],
                            'q' => $searchQuery !== '' ? $searchQuery : null,
                        ]);
                    @endphp
                    <a
                        href="{{ route('help.index', $topicParams) }}"
                        @if ($isCurrentTopic) aria-current="page" @endif
                        class="inline-flex min-h-[44px] shrink-0 snap-start items-center gap-2 rounded-[4px] border px-4 text-xs font-medium uppercase tracking-[0.14em] transition-colors duration-200 {{ $isCurrentTopic ? 'border-ink bg-ink text-surface' : 'border-hairline bg-surface text-ink hover:border-silver hover:bg-alabaster' }}"
                    >
                        <span>{{ $topic['title'] }}</span>
                        <span class="price-tabular text-[10px] opacity-75">({{ $topic['count'] }})</span>
                    </a>
                @endforeach
            </nav>
        </div>
    </section>

    {{-- Listagem de Perguntas Frequentes por Assunto --}}
    <section aria-label="Perguntas frequentes" class="bg-alabaster py-10 sm:py-14 lg:py-16">
        <div class="editorial-container space-y-10">
            @if ($hasActiveFilter)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-divider pb-4 text-xs text-graphite">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="price-tabular font-medium uppercase tracking-[0.14em] text-ink">
                            {{ $totalQuestions }} {{ $totalQuestions === 1 ? 'resposta encontrada' : 'respostas encontradas' }}
                        </span>
                        @if ($searchQuery !== '')
                            <x-ui.badge variant="neutral">Busca: {{ $searchQuery }}</x-ui.badge>
                        @endif
                        @if ($selectedTopic !== '')
                            @php $activeTopicMeta = $topics->firstWhere('slug', $selectedTopic); @endphp
                            @if ($activeTopicMeta)
                                <x-ui.badge variant="neutral">{{ $activeTopicMeta['title'] }}</x-ui.badge>
                            @endif
                        @endif
                    </div>

                    <a
                        href="{{ route('help.index') }}"
                        class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                    >
                        Limpar busca e filtros
                    </a>
                </div>
            @endif

            @if ($sections->isEmpty())
                <div class="rounded-[4px] border border-hairline bg-surface px-6 py-12 text-center sm:px-10 sm:py-16">
                    <span class="font-display text-3xl tracking-[0.14em] text-ink/45 select-none">A.925</span>
                    <h2 class="mt-4 font-display text-2xl font-normal text-ink">
                        Nenhuma pergunta encontrada para os termos informados.
                    </h2>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-graphite">
                        Tente pesquisar por palavras mais gerais, explorar todos os tópicos da página ou falar diretamente com nosso atendimento.
                    </p>
                    <div class="mt-6 flex flex-col items-center justify-center gap-3 sm:flex-row">
                        <x-ui.button :href="route('help.index')" variant="primary">
                            Ver todas as perguntas
                        </x-ui.button>
                        @if ($whatsappHelpUrl)
                            <x-ui.button :href="$whatsappHelpUrl" target="_blank" rel="noopener noreferrer" variant="secondary">
                                Falar pelo WhatsApp
                            </x-ui.button>
                        @endif
                    </div>
                </div>
            @else
                <div class="space-y-12">
                    @foreach ($sections as $section)
                        <section id="{{ $section['slug'] }}" aria-labelledby="heading-{{ $section['slug'] }}" class="scroll-mt-24">
                            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:gap-10">
                                <div class="lg:col-span-4">
                                    <h2 id="heading-{{ $section['slug'] }}" class="font-display text-2xl font-normal text-ink">
                                        {{ $section['title'] }}
                                    </h2>
                                    <p class="mt-2 text-sm leading-relaxed text-graphite">
                                        {{ $section['description'] }}
                                    </p>
                                </div>

                                <div class="divide-y divide-divider rounded-[4px] border border-hairline bg-surface lg:col-span-8 shadow-[var(--shadow-editorial-card)]">
                                    @foreach ($section['items'] as $faqIndex => $item)
                                        <details class="group" @if ($searchQuery !== '' || $faqIndex === 0) open @endif>
                                            <summary class="flex min-h-[56px] cursor-pointer list-none items-center justify-between gap-4 px-5 py-4 text-left text-sm sm:text-base font-medium text-ink transition-colors hover:bg-linen/60 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-ink">
                                                <span class="break-words">{{ $item['question'] }}</span>
                                                <span class="flex h-6 w-6 shrink-0 items-center justify-center text-graphite transition-transform duration-200 group-open:rotate-45" aria-hidden="true">
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
                                                        <path d="M12 5v14" />
                                                        <path d="M5 12h14" />
                                                    </svg>
                                                </span>
                                            </summary>
                                            <div class="border-t border-divider/60 bg-alabaster/40 px-5 py-4 text-sm leading-relaxed text-graphite">
                                                <p class="break-words">{{ $item['answer'] }}</p>
                                            </div>
                                        </details>
                                    @endforeach
                                </div>
                            </div>
                        </section>
                    @endforeach
                </div>
            @endif

            {{-- Bloco Editorial de Apoio Direto e Atalhos Úteis --}}
            <section aria-labelledby="help-contact-heading" class="rounded-[4px] border border-hairline bg-ink px-6 py-10 text-surface sm:px-10 sm:py-12">
                <div class="flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                    <div class="max-w-xl space-y-2">
                        <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-silver">
                            Atendimento Personalizado
                        </p>
                        <h2 id="help-contact-heading" class="font-display text-2xl sm:text-3xl font-normal text-surface">
                            Ainda precisa de ajuda com sua escolha ou pedido?
                        </h2>
                        <p class="text-sm leading-relaxed text-silver">
                            @if ($whatsappHelpUrl)
                                Nossa equipe auxilia na conferência de medidas de anéis, comprimentos de correntes e dúvidas sobre pedidos em andamento diretamente pelo WhatsApp.
                            @else
                                Explore nosso catálogo completo para conferir disponibilidade por numeração ou acompanhe seus pedidos registrados pela sua conta.
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                        @if ($whatsappHelpUrl)
                            <x-ui.button
                                :href="$whatsappHelpUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                variant="inverse"
                                size="lg"
                            >
                                Conversar no WhatsApp
                            </x-ui.button>
                        @endif
                        <x-ui.button :href="route('products.index')" variant="ghost" size="lg" class="border border-surface/25 text-surface hover:bg-surface/10 hover:text-surface">
                            Explorar catálogo
                        </x-ui.button>
                        <a class="inline-flex min-h-[44px] items-center text-sm text-surface underline underline-offset-4" href="{{ route('legal.trocas-e-devolucoes') }}">Trocas e devoluções</a>
                        <a class="inline-flex min-h-[44px] items-center text-sm text-surface underline underline-offset-4" href="{{ route('legal.contato') }}#privacidade">Contato e privacidade</a>
                    </div>
                </div>
            </section>
        </div>
    </section>
@endsection
