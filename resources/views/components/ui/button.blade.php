@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
    'fullWidth' => false,
    'disabled' => false,
])

@php
    $baseClasses = 'inline-flex items-center justify-center gap-2 select-none font-sans font-medium tracking-[0.04em] rounded-[4px] border editorial-press focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink disabled:cursor-not-allowed disabled:opacity-45';

    $sizeClasses = match ($size) {
        'sm' => 'min-h-[44px] px-4 py-2 text-xs uppercase tracking-[0.12em]',
        'lg' => 'min-h-[48px] px-7 py-3 text-sm tracking-[0.06em]',
        default => 'min-h-[44px] px-5 py-2.5 text-sm',
    };

    $variantClasses = match ($variant) {
        'secondary' => 'border-ink bg-transparent text-ink hover:bg-linen',
        'subtle' => 'border-hairline bg-surface text-ink hover:border-silver hover:bg-linen',
        'ghost' => 'border-transparent bg-transparent text-ink hover:bg-linen',
        'inverse' => 'border-surface bg-surface text-ink hover:bg-linen',
        'danger' => 'border-status-soldout bg-status-soldout text-surface hover:opacity-90',
        default => 'border-ink bg-ink text-surface hover:bg-[#262626]',
    };

    $widthClasses = $fullWidth ? 'w-full' : '';
    $classes = trim("{$baseClasses} {$sizeClasses} {$variantClasses} {$widthClasses}");
@endphp

@if ($href && ! $disabled)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </a>
@else
    <button
        type="{{ $type }}"
        @disabled($disabled)
        {{ $attributes->merge(['class' => $classes]) }}
    >
        {{ $slot }}
    </button>
@endif
