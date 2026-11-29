@props([
    'eyebrow' => null,
    'title',
    'subtitle' => null,
    'align' => 'left',
])

@php
    $alignClasses = $align === 'center' ? 'text-center mx-auto max-w-2xl' : 'max-w-2xl';
@endphp

<header {{ $attributes->merge(['class' => "space-y-2 {$alignClasses}"]) }}>
    @if ($eyebrow)
        <p class="text-xs font-medium uppercase tracking-[0.18em] text-graphite">
            {{ $eyebrow }}
        </p>
    @endif

    <h2 class="font-display text-2xl sm:text-3xl font-normal tracking-[-0.01em] text-ink">
        {{ $title }}
    </h2>

    @if ($subtitle)
        <p class="text-sm sm:text-base leading-relaxed text-graphite">
            {{ $subtitle }}
        </p>
    @endif
</header>
