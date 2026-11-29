@props([
    'src' => null,
    'alt' => 'Joia em Prata 925 — A. Pratas 925',
    'aspect' => 'aspect-[4/5]',
    'priority' => false,
    'badge' => null,
    'badgeVariant' => 'silver',
])

@php
    $normalizedSrc = is_string($src) ? trim($src) : '';
    $hasValidSrc = $normalizedSrc !== '' && ! str_contains($normalizedSrc, '..');
@endphp

<div
    @if ($hasValidSrc)
        x-data="{ failed: false }"
    @endif
    {{ $attributes->merge([
        'class' => "relative w-full overflow-hidden rounded-[4px] border border-hairline bg-media {$aspect}",
    ]) }}
>
    @if ($hasValidSrc)
        <img
            x-show="!failed"
            x-on:error="failed = true"
            src="{{ $normalizedSrc }}"
            alt="{{ $alt }}"
            @if ($priority)
                loading="eager"
                fetchpriority="high"
            @else
                loading="lazy"
                decoding="async"
            @endif
            class="h-full w-full object-cover object-center transition-transform duration-500 ease-[var(--ease-editorial)]"
        >
        <div
            x-show="failed"
            x-cloak
            class="flex h-full w-full flex-col items-center justify-center bg-linen px-4 text-center select-none"
            role="img"
            aria-label="{{ $alt }}"
        >
            <span class="font-display text-2xl sm:text-3xl font-normal tracking-[0.14em] text-ink/75">
                A.925
            </span>
            <span class="mt-2 h-px w-8 bg-silver" aria-hidden="true"></span>
            <span class="mt-2 text-[10px] font-medium uppercase tracking-[0.22em] text-graphite">
                Prata 925 Legítima
            </span>
        </div>
    @else
        <div
            class="flex h-full w-full flex-col items-center justify-center bg-linen px-4 text-center select-none"
            role="img"
            aria-label="{{ $alt }}"
        >
            <span class="font-display text-2xl sm:text-3xl font-normal tracking-[0.14em] text-ink/75">
                A.925
            </span>
            <span class="mt-2 h-px w-8 bg-silver" aria-hidden="true"></span>
            <span class="mt-2 text-[10px] font-medium uppercase tracking-[0.22em] text-graphite">
                Prata 925 Legítima
            </span>
        </div>
    @endif

    @if ($badge)
        <div class="pointer-events-none absolute top-2.5 left-2.5 max-w-[calc(100%-1.25rem)]">
            <x-ui.badge :variant="$badgeVariant">{{ $badge }}</x-ui.badge>
        </div>
    @endif
</div>
