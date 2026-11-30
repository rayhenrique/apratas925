@props(['variant' => 'wordmark', 'light' => false, 'decorative' => false])

@php
    [$name, $width, $height] = match ($variant) {
        'compact' => $light ? ['logo-claro.webp', 560, 128] : ['logo-compacto.webp', 320, 73],
        'monogram' => [$light ? 'monograma-claro.webp' : 'monograma-escuro.webp', 360, 359],
        'symbol' => ['simbolo-a.webp', 420, 306],
        default => [$light ? 'logo-claro.webp' : 'logo-escuro.webp', 560, 128],
    };
@endphp

<img src="{{ asset('images/brand/'.$name) }}" width="{{ $width }}" height="{{ $height }}"
    alt="{{ $decorative ? '' : 'A. Pratas 925' }}" decoding="async" {{ $attributes->class('block h-auto max-w-full') }}>
