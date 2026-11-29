@extends('layouts.admin')

@section('title', 'Histórico de Versões — Administração A. Pratas 925')

@section('content')
    <x-admin.page-header
        eyebrow="Evolução da Plataforma"
        title="Histórico de Versões"
        subtitle="Registro cronológico das entregas e melhorias práticas disponibilizadas para a gestão da A. Pratas 925."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Histórico de Versões'],
        ]"
    >
        <x-slot:actions>
            <x-ui.button :href="route('admin.help.index')" variant="secondary" size="sm">
                Central de Ajuda
            </x-ui.button>
            <x-ui.button :href="route('admin.manual.index')" variant="secondary" size="sm">
                Manual do Sistema
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="space-y-6">
        {{-- Destaque da Versão Vigente --}}
        <section aria-label="Versão atual instalada" class="rounded-[4px] border border-ink bg-ink p-6 text-surface sm:p-7">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="rounded-[2px] bg-surface px-2.5 py-0.5 font-mono text-xs font-medium text-ink">
                            {{ $currentRelease['version'] }}
                        </span>
                        <span class="text-[11px] font-medium uppercase tracking-[0.18em] text-silver">
                            Versão Atual · Publicada em {{ $currentRelease['release_date_formatted'] }}
                        </span>
                    </div>
                    <h2 class="font-display text-2xl font-normal text-surface">
                        {{ $currentRelease['title'] }}
                    </h2>
                    <p class="max-w-3xl text-sm leading-relaxed text-silver">
                        {{ $currentRelease['summary'] }}
                    </p>
                </div>

                <div class="shrink-0">
                    <a
                        href="{{ route('admin.releases.index', ['rever' => $currentRelease['version']]) }}"
                        @click.prevent="$dispatch('open-release-modal', { release: @js($currentRelease), missedCount: 0 })"
                        class="editorial-press inline-flex min-h-[44px] items-center justify-center rounded-[4px] border border-surface/30 bg-surface/10 px-4 py-2 text-xs font-medium uppercase tracking-[0.14em] text-surface transition-colors hover:bg-surface hover:text-ink"
                    >
                        Rever destaques atuais
                    </a>
                </div>
            </div>
        </section>

        {{-- Linha do Tempo Completa Ordenada por SemVer --}}
        <div class="space-y-5">
            @foreach ($releases as $release)
                @php
                    $isAcknowledged = isset($acknowledgedVersions[$release['version']]);
                @endphp
                <article id="versao-{{ $release['version'] }}" class="rounded-[4px] border border-hairline bg-surface p-6 shadow-[var(--shadow-editorial-card)]">
                    <div class="flex flex-col gap-4 border-b border-divider pb-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-[2px] border border-hairline bg-linen px-2.5 py-0.5 font-mono text-xs font-medium text-ink">
                                    {{ $release['version'] }}
                                </span>
                                <span class="price-tabular text-xs text-graphite">
                                    {{ $release['release_date_formatted'] }}
                                </span>
                                @if ($release['is_current'])
                                    <x-ui.badge variant="dark">Versão em uso</x-ui.badge>
                                @endif
                                @if ($isAcknowledged)
                                    <x-ui.badge variant="available">Lida por você</x-ui.badge>
                                @elseif (! $release['show_modal'])
                                    <x-ui.badge variant="neutral">Melhoria interna</x-ui.badge>
                                @endif
                            </div>

                            <h2 class="font-display text-xl sm:text-2xl font-normal text-ink">
                                {{ $release['title'] }}
                            </h2>
                            <p class="text-sm leading-relaxed text-graphite">
                                {{ $release['summary'] }}
                            </p>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            <a
                                href="{{ route('admin.releases.index', ['rever' => $release['version']]) }}"
                                @click.prevent="$dispatch('open-release-modal', { release: @js($release), missedCount: 0 })"
                                class="inline-flex min-h-[40px] items-center rounded-[4px] border border-hairline bg-alabaster px-3.5 text-xs font-medium uppercase tracking-[0.12em] text-ink transition-colors hover:border-silver hover:bg-linen"
                            >
                                Rever novidades
                            </a>

                            @if (! $isAcknowledged)
                                <form method="POST" action="{{ route('admin.releases.acknowledge') }}">
                                    @csrf
                                    <input type="hidden" name="version" value="{{ $release['version'] }}">
                                    <x-ui.button type="submit" variant="secondary" size="sm">
                                        Marcar como lida
                                    </x-ui.button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <ul class="mt-4 space-y-2.5 text-sm leading-relaxed text-ink">
                        @foreach ($release['highlights'] as $highlight)
                            <li class="flex items-start gap-2.5">
                                <span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-ink" aria-hidden="true"></span>
                                <span>{{ $highlight }}</span>
                            </li>
                        @endforeach
                    </ul>
                </article>
            @endforeach
        </div>
    </div>

    {{-- Modal Reutilizável para Reabertura Manual (funciona via Alpine e via ?rever=... sem JS) --}}
    <x-admin.release-modal
        :release="$reopenedRelease"
        :missed-count="0"
        :require-acknowledge="false"
        :auto-open="$reopenedRelease !== null"
        :close-href="route('admin.releases.index')"
    />
@endsection
