@props([
    'amount',
    'compareAt' => null,
    'size' => 'md',
    'showFreeShipping' => false,
    'freeShippingLabel' => 'Frete Grátis',
])

@php
    $formatBrl = static function (string|int|float $raw): string {
        $normalized = str_replace(',', '.', trim((string) $raw));
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $normalized) !== 1) {
            return 'R$ 0,00';
        }

        $isNegative = str_starts_with($normalized, '-');
        $unsigned = ltrim($normalized, '-');
        [$intPart, $decPart] = array_pad(explode('.', $unsigned, 2), 2, '00');
        $decPart = substr(str_pad($decPart, 2, '0', STR_PAD_RIGHT), 0, 2);

        $intFormatted = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', ltrim($intPart, '0') ?: '0');

        return ($isNegative ? '- ' : '')."R$ {$intFormatted},{$decPart}";
    };

    $sizeClasses = match ($size) {
        'sm' => 'text-sm font-medium',
        'lg' => 'text-xl sm:text-2xl font-medium',
        default => 'text-base font-medium',
    };
@endphp

<div {{ $attributes->merge(['class' => 'inline-flex flex-wrap items-baseline gap-x-2.5 gap-y-1']) }}>
    <span class="price-tabular text-ink {{ $sizeClasses }}">
        {{ $formatBrl($amount) }}
    </span>

    @if ($compareAt !== null && trim((string) $compareAt) !== '')
        <span class="price-tabular text-xs text-graphite line-through">
            {{ $formatBrl($compareAt) }}
        </span>
    @endif

    @if ($showFreeShipping)
        <span class="text-[11px] font-medium uppercase tracking-[0.12em] text-status-available">
            {{ $freeShippingLabel }}
        </span>
    @endif
</div>
