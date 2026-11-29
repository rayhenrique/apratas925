@extends('layouts.admin')

@php
    $searchQuery = is_string($filters['q'] ?? null) ? trim($filters['q']) : '';
    $selectedTopic = is_string($filters['assunto'] ?? null) ? trim($filters['assunto']) : '';
    $hasActiveFilter = $searchQuery !== '' || $selectedTopic !== '';
@endphp

@section('title', 'Central de Ajuda — Administração A. Pratas 925')

@section('content')
    <x-admin.page-header
        eyebrow="Suporte Operacional"
        title="Central de Ajuda do Painel"
        subtitle="Respostas diretas para dúvidas frequentes da rotina administrativa, com atalhos para cada módulo e para o Manual do Sistema."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Central de Ajuda'],
        ]"
    >
        <x-slot:actions>
            <x-ui.button :href="route('admin.manual.index')" variant="primary" size="sm">
                Abrir Manual Completo
            </x-ui.button>
            <x-ui.button :href="route('admin.releases.index')" variant="secondary" size="sm">
                Histórico de Versões
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="space-y-6">
        {{-- Barra de Busca por Assunto --}}
        <x-admin.filter-bar :action="route('admin.help.index')" :reset-href="$hasActiveFilter ? route('admin.help.index') : null">
            <div class="sm:col-span-7">
                <label for="admin-help-q" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                    Buscar dúvida ou funcionalidade
                </label>
                <input
                    id="admin-help-q"
                    type="search"
                    name="q"
                    value="{{ $searchQuery }}"
                    maxlength="120"
                    placeholder="Ex.: estoque, foto principal, confirmar pagamento, WhatsApp..."
                    class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3.5 text-base sm:text-sm text-ink placeholder:text-graphite/65 focus:border-ink focus:bg-surface focus:outline-none"
                >
            </div>

            <div class="sm:col-span-5">
                <label for="admin-help-topic" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                    Assunto
                </label>
                <select
                    id="admin-help-topic"
                    name="assunto"
                    class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none"
                >
                    <option value="">Todos os assuntos</option>
                    @foreach ($topics as $topic)
                        <option value="{{ $topic['slug'] }}" @selected($selectedTopic === $topic['slug'])>
                            {{ $topic['title'] }} ({{ $topic['count'] }})
                        </option>
                    @endforeach
                </select>
            </div>
        </x-admin.filter-bar>

        {{-- Atalhos Contextuais Rápidos --}}
        <div class="flex flex-wrap items-center gap-2 rounded-[4px] border border-hairline bg-linen px-4 py-3">
            <span class="mr-1 text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">Ir direto para:</span>
            <a href="{{ route('admin.products.index') }}" class="inline-flex min-h-[40px] items-center rounded-[4px] border border-hairline bg-surface px-3 text-xs font-medium text-ink hover:border-silver">
                Produtos &amp; Fotos
            </a>
            <a href="{{ route('admin.variants.index') }}" class="inline-flex min-h-[40px] items-center rounded-[4px] border border-hairline bg-surface px-3 text-xs font-medium text-ink hover:border-silver">
                Variações &amp; Estoque
            </a>
            <a href="{{ route('admin.orders.index') }}" class="inline-flex min-h-[40px] items-center rounded-[4px] border border-hairline bg-surface px-3 text-xs font-medium text-ink hover:border-silver">
                Pedidos &amp; Rastreio
            </a>
            <a href="{{ route('admin.settings.edit') }}" class="inline-flex min-h-[40px] items-center rounded-[4px] border border-hairline bg-surface px-3 text-xs font-medium text-ink hover:border-silver">
                WhatsApp &amp; Frete
            </a>
        </div>

        @if ($sections->isEmpty())
            <x-admin.empty-state
                title="Nenhuma orientação encontrada para os filtros selecionados."
                description="Limpe os termos de busca ou consulte o Manual do Sistema com o passo a passo completo de cada tela."
            >
                <div class="mt-4 flex flex-wrap items-center justify-center gap-3">
                    <x-ui.button :href="route('admin.help.index')" variant="primary" size="sm">
                        Ver todas as perguntas
                    </x-ui.button>
                    <x-ui.button :href="route('admin.manual.index')" variant="secondary" size="sm">
                        Abrir Manual do Sistema
                    </x-ui.button>
                </div>
            </x-admin.empty-state>
        @else
            <div class="space-y-6">
                @foreach ($sections as $section)
                    <x-admin.section-card
                        eyebrow="Assunto"
                        :title="$section['title']"
                        :subtitle="$section['description']"
                    >
                        <div class="divide-y divide-divider">
                            @foreach ($section['items'] as $index => $item)
                                <details class="group py-1" @if ($searchQuery !== '' || $index === 0) open @endif>
                                    <summary class="flex min-h-[52px] cursor-pointer list-none items-center justify-between gap-4 py-3 text-left text-sm sm:text-base font-medium text-ink hover:text-graphite">
                                        <span class="break-words">{{ $item['question'] }}</span>
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center text-graphite transition-transform duration-200 group-open:rotate-45" aria-hidden="true">
                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
                                                <path d="M12 5v14" />
                                                <path d="M5 12h14" />
                                            </svg>
                                        </span>
                                    </summary>

                                    <div class="space-y-3 pb-4 text-sm leading-relaxed text-graphite">
                                        <p>{{ $item['answer'] }}</p>

                                        <div class="flex flex-wrap items-center gap-3 pt-1 text-xs">
                                            <a
                                                href="{{ route($item['module_route']) }}"
                                                class="inline-flex min-h-[38px] items-center rounded-[4px] border border-hairline bg-linen px-3 font-medium text-ink hover:border-silver"
                                            >
                                                Abrir: {{ $item['module_label'] }}
                                            </a>
                                            <a
                                                href="{{ route('admin.manual.index') }}#{{ $item['manual_chapter_id'] }}"
                                                class="inline-flex min-h-[38px] items-center font-medium uppercase tracking-[0.12em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                                            >
                                                Ver no manual ({{ $item['manual_chapter_label'] }})
                                            </a>
                                        </div>
                                    </div>
                                </details>
                            @endforeach
                        </div>
                    </x-admin.section-card>
                @endforeach
            </div>
        @endif
    </div>

    <div class="mt-6 border-t border-divider">
        <x-ui.development-credit />
    </div>
@endsection
