@props([
    'variant' => 'silver',
])

@php
    $variantClasses = match ($variant) {
        'available' => 'border-status-available-border bg-status-available-bg text-status-available',
        'low-stock' => 'border-status-low-border bg-status-low-bg text-status-low',
        'sold-out' => 'border-status-soldout-border bg-status-soldout-bg text-status-soldout',
        'dark' => 'border-ink bg-ink text-surface',
        'neutral' => 'border-hairline bg-linen text-graphite',
        default => 'border-silver/70 bg-surface text-ink',
    };
@endphp

<span {{ $attributes->merge([
    'class' => "inline-flex max-w-full items-center gap-1.5 rounded-[2px] border px-2.5 py-1 text-[11px] font-medium uppercase tracking-[0.12em] leading-none {$variantClasses}",
]) }}>
    {{ $slot }}
</span>
