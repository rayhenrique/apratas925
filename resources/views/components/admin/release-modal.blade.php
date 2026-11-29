@props([
    'release' => null,
    'missedCount' => 0,
    'requireAcknowledge' => false,
    'autoOpen' => false,
    'closeHref' => null,
])

@php
    $acknowledgeUrl = route('admin.releases.acknowledge');
    $hasInitialRelease = is_array($release) && isset($release['version']);
@endphp

<div
    x-data="adminReleaseModal(@js([
        'initialRelease' => $release,
        'missedCount' => (int) $missedCount,
        'requireAcknowledge' => (bool) $requireAcknowledge,
        'autoOpen' => (bool) $autoOpen && $hasInitialRelease,
        'acknowledgeUrl' => $acknowledgeUrl,
    ]))"
    @open-release-modal.window="showModal($event.detail.release, { missedCount: $event.detail.missedCount ?? 0, requireAcknowledge: false })"
    @admin-ui-overlay-opening.window="if (open) hideModal({ restoreFocus: false })"
    @keydown.escape.window="handleEscape()"
>
    <div
        x-ref="releaseDialog"
        x-show="open"
        @if (! ($autoOpen && $hasInitialRelease)) x-cloak @endif
        :data-release-modal-open="open ? 'true' : 'false'"
        class="fixed inset-0 z-[65] flex items-center justify-center p-4 sm:p-6"
        role="dialog"
        aria-modal="true"
        aria-labelledby="admin-release-modal-title"
        aria-describedby="admin-release-modal-summary"
    >
        {{-- Backdrop --}}
        <div
            x-show="open"
            x-transition:enter="transition-opacity duration-200 ease-out motion-reduce:transition-none"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity duration-150 ease-out motion-reduce:transition-none"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="acknowledgeAndClose()"
            class="fixed inset-0 bg-ink/55 backdrop-blur-[2px]"
        ></div>

        {{-- Painel Editorial de Novidades --}}
        <div
            x-show="open"
            x-transition:enter="transition-[transform,opacity] duration-220 ease-[var(--ease-editorial)] motion-reduce:transition-none"
            x-transition:enter-start="opacity-0 translate-y-2 scale-[0.98]"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition-[transform,opacity] duration-150 ease-out motion-reduce:transition-none"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 translate-y-1 scale-[0.98]"
            class="relative z-10 flex max-h-[88dvh] w-full max-w-xl flex-col overflow-hidden rounded-[4px] border border-hairline bg-surface shadow-[var(--shadow-editorial-modal)]"
        >
            {{-- Faixa Superior Carvão --}}
            <div class="flex items-center justify-between gap-3 border-b border-surface/10 bg-ink px-6 py-4 text-surface">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="inline-flex items-center rounded-[2px] border border-surface/25 bg-surface/10 px-2 py-0.5 font-mono text-[11px] font-medium text-surface" x-text="release?.version || @js($release['version'] ?? '')">
                        {{ $release['version'] ?? '' }}
                    </span>
                    <span class="text-[11px] font-medium uppercase tracking-[0.18em] text-silver">
                        Novidades do Painel · <span x-text="release?.release_date_formatted || @js($release['release_date_formatted'] ?? '')">{{ $release['release_date_formatted'] ?? '' }}</span>
                    </span>
                </div>

                @if ($closeHref && ! $requireAcknowledge)
                    <a
                        href="{{ $closeHref }}"
                        @click.prevent="hideModal({ restoreFocus: true })"
                        aria-label="Fechar janela de novidades"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-[4px] text-silver transition-colors hover:bg-surface/10 hover:text-surface"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                            <path d="M18 6 6 18" />
                            <path d="m6 6 12 12" />
                        </svg>
                    </a>
                @else
                    <button
                        type="button"
                        @click="acknowledgeAndClose()"
                        aria-label="Fechar janela de novidades"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-[4px] text-silver transition-colors hover:bg-surface/10 hover:text-surface"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                            <path d="M18 6 6 18" />
                            <path d="m6 6 12 12" />
                        </svg>
                    </button>
                @endif
            </div>

            {{-- Conteúdo Rolável --}}
            <div class="space-y-5 overflow-y-auto overscroll-contain px-6 py-6">
                <div class="space-y-2">
                    <h2
                        id="admin-release-modal-title"
                        class="font-display text-2xl font-normal leading-snug text-ink"
                        x-text="release?.title || @js($release['title'] ?? '')"
                    >
                        {{ $release['title'] ?? '' }}
                    </h2>
                    <p
                        id="admin-release-modal-summary"
                        class="text-sm leading-relaxed text-graphite"
                        x-text="release?.summary || @js($release['summary'] ?? '')"
                    >
                        {{ $release['summary'] ?? '' }}
                    </p>
                </div>

                <div class="rounded-[4px] border border-hairline bg-linen/70 p-4 sm:p-5">
                    <p class="mb-3 text-[11px] font-medium uppercase tracking-[0.16em] text-ink">
                        O que mudou para sua gestão
                    </p>

                    {{-- Lista reativa Alpine (reabertura dinâmica) --}}
                    <template x-if="release && Array.isArray(release.highlights)">
                        <ul class="space-y-2.5 text-sm leading-relaxed text-ink">
                            <template x-for="(item, idx) in release.highlights" :key="idx">
                                <li class="flex items-start gap-2.5">
                                    <span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-ink" aria-hidden="true"></span>
                                    <span x-text="item"></span>
                                </li>
                            </template>
                        </ul>
                    </template>

                    {{-- Fallback SSR sem JavaScript --}}
                    @if ($hasInitialRelease)
                        <noscript>
                            <ul class="space-y-2.5 text-sm leading-relaxed text-ink">
                                @foreach ($release['highlights'] as $item)
                                    <li class="flex items-start gap-2.5">
                                        <span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-ink" aria-hidden="true"></span>
                                        <span>{{ $item }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </noscript>
                    @endif
                </div>

                <div
                    x-show="missedCount > 0"
                    @if ((int) $missedCount <= 0) x-cloak @endif
                    class="rounded-[4px] border border-hairline bg-alabaster px-4 py-3 text-xs leading-relaxed text-graphite"
                >
                    <span x-text="missedCount === 1 ? 'Há 1 atualização anterior disponível para consulta no histórico de versões.' : `Há ${missedCount} atualizações anteriores disponíveis para consulta no histórico de versões.`">
                        @if ((int) $missedCount === 1)
                            Há 1 atualização anterior disponível para consulta no histórico de versões.
                        @elseif ((int) $missedCount > 1)
                            Há {{ (int) $missedCount }} atualizações anteriores disponíveis para consulta no histórico de versões.
                        @endif
                    </span>
                </div>
            </div>

            {{-- Rodapé de Ações --}}
            <div class="flex flex-col-reverse gap-3 border-t border-divider bg-linen/50 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                <a
                    href="{{ route('admin.releases.index') }}"
                    class="inline-flex min-h-[44px] items-center justify-center text-xs font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 transition-colors hover:decoration-ink"
                >
                    Ver histórico de versões
                </a>

                @if ($requireAcknowledge && $hasInitialRelease)
                    <form
                        method="POST"
                        action="{{ $acknowledgeUrl }}"
                        @submit.prevent="acknowledgeAndClose()"
                    >
                        @csrf
                        <input type="hidden" name="version" :value="release?.version || @js($release['version'])" value="{{ $release['version'] }}">
                        <x-ui.button
                            type="submit"
                            variant="primary"
                            data-autofocus
                            ::disabled="submitting"
                        >
                            <span x-show="!submitting">Entendi, continuar</span>
                            <span x-show="submitting" x-cloak>Confirmando...</span>
                        </x-ui.button>
                    </form>
                @elseif ($closeHref)
                    <a
                        href="{{ $closeHref }}"
                        data-autofocus
                        @click.prevent="hideModal({ restoreFocus: true })"
                        class="editorial-press inline-flex min-h-[44px] items-center justify-center rounded-[4px] border border-ink bg-ink px-5 py-2.5 text-sm font-medium text-surface transition-colors hover:bg-[#262626] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                    >
                        Entendi, continuar
                    </a>
                @else
                    <x-ui.button
                        type="button"
                        variant="primary"
                        data-autofocus
                        @click="acknowledgeAndClose()"
                    >
                        Entendi, continuar
                    </x-ui.button>
                @endif
            </div>
        </div>
    </div>
</div>
