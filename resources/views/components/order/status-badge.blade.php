@props([
    'status',
])

@php
    $variant = match ($status) {
        \App\Enums\OrderStatus::Paid,
        \App\Enums\OrderStatus::Shipped,
        \App\Enums\OrderStatus::Delivered => 'available',
        \App\Enums\OrderStatus::Cancelled => 'sold-out',
        default => 'low-stock',
    };
@endphp

<x-ui.badge :variant="$variant" {{ $attributes }}>
    {{ $status->label() }}
</x-ui.badge>
