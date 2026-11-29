@extends('layouts.admin')

@section('title', 'Manual do Sistema — Administração A. Pratas 925')

@section('content')
    <x-admin.page-header
        eyebrow="Guia Operacional do Proprietário"
        title="Manual do Sistema"
        subtitle="Instruções objetivas para operar o catálogo em Prata 925, fotos, variações, controle de estoque, pedidos e atendimento via WhatsApp."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Central de Ajuda', 'href' => route('admin.help.index')],
            ['label' => 'Manual do Sistema'],
        ]"
    >
        <x-slot:actions>
            <x-ui.button :href="route('admin.help.index')" variant="secondary" size="sm">
                Perguntas Frequentes
            </x-ui.button>
            <x-ui.button :href="route('admin.releases.index')" variant="secondary" size="sm">
                Histórico de Versões
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-12">
        {{-- Sumário Navegável de Capítulos --}}
        <aside aria-label="Capítulos do manual" class="lg:col-span-4">
            <div class="rounded-[4px] border border-hairline bg-surface p-5 lg:sticky lg:top-24 shadow-[var(--shadow-editorial-card)]">
                <p class="text-[11px] font-medium uppercase tracking-[0.18em] text-graphite">
                    Capítulos ({{ count($chapters) }})
                </p>
                <nav class="mt-3 divide-y divide-divider/70">
                    @foreach ($chapters as $chapter)
                        <a
                            href="#{{ $chapter['id'] }}"
                            class="flex min-h-[44px] items-center gap-3 py-2 text-sm text-ink transition-colors hover:text-graphite"
                        >
                            <span class="price-tabular font-mono text-xs text-graphite">{{ $chapter['number'] }}</span>
                            <span class="leading-snug">{{ $chapter['title'] }}</span>
                        </a>
                    @endforeach
                </nav>
            </div>
        </aside>

        {{-- Conteúdo dos Capítulos --}}
        <div class="space-y-6 lg:col-span-8">
            @foreach ($chapters as $chapter)
                <section id="{{ $chapter['id'] }}" aria-labelledby="chapter-title-{{ $chapter['id'] }}" class="scroll-mt-24">
                    <x-admin.section-card
                        :eyebrow="'Capítulo '.$chapter['number']"
                        :title="$chapter['title']"
                        :subtitle="$chapter['summary']"
                    >
                        <x-slot:actions>
                            <a
                                href="{{ route($chapter['shortcut_route']) }}"
                                class="inline-flex min-h-[40px] items-center rounded-[4px] border border-hairline bg-linen px-3 text-xs font-medium text-ink hover:border-silver"
                            >
                                {{ $chapter['shortcut_label'] }}
                            </a>
                        </x-slot:actions>

                        <ol class="space-y-3 text-sm leading-relaxed text-ink">
                            @foreach ($chapter['steps'] as $stepIndex => $step)
                                <li class="flex items-start gap-3">
                                    <span class="price-tabular mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-ink text-[11px] font-medium text-surface">
                                        {{ $stepIndex + 1 }}
                                    </span>
                                    <span>{{ $step }}</span>
                                </li>
                            @endforeach
                        </ol>

                        <div class="mt-5 rounded-[4px] border border-hairline bg-linen/80 px-4 py-3 text-xs leading-relaxed text-graphite">
                            <strong class="font-medium uppercase tracking-[0.12em] text-ink">Importante:</strong>
                            {{ $chapter['attention'] }}
                        </div>
                    </x-admin.section-card>
                </section>
            @endforeach
        </div>
    </div>

    <div class="mt-6 border-t border-divider">
        <x-ui.development-credit />
    </div>
@endsection
