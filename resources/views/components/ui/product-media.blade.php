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
            width="800"
            height="1000"
            @if ($priority)
                loading="eager"
                fetchpriority="high"
            @else
                loading="lazy"
                decoding="async"
            @endif
            class="h-full w-full object-cover object-center transition-transform duration-500 ease-[var(--ease-editorial)]"
        >
    @endif

    <div @if ($hasValidSrc) x-show="failed" x-cloak @endif
        class="relative grid h-full w-full place-items-center bg-linen px-4 select-none"
        role="img" aria-label="{{ $alt }}">
        <span class="pointer-events-none absolute inset-2.5 border border-hairline" aria-hidden="true"></span>
        <x-ui.brand-mark variant="monogram" class="w-[34%] max-w-20 opacity-65" :decorative="true" loading="lazy" />
        <span class="sr-only" aria-hidden="true">A.925</span>
    </div>

    @if ($badge)
        <div class="pointer-events-none absolute top-2.5 left-2.5 max-w-[calc(100%-1.25rem)]">
            <x-ui.badge :variant="$badgeVariant">{{ $badge }}</x-ui.badge>
        </div>
    @endif
</div>
