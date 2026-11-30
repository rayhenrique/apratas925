@props([
    'storeSettings' => null,
])

@php
    $shippingLabel = trim((string) ($storeSettings?->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));
@endphp

@if ($shippingLabel !== '')
<div class="bg-ink text-surface">
    <div class="editorial-container flex min-h-[38px] items-center justify-center py-2 text-center">
        <p class="flex flex-wrap items-center justify-center gap-x-2.5 gap-y-1 text-xs font-normal">
            <span>{{ $shippingLabel }}</span>
            <span class="text-silver" aria-hidden="true">·</span>
            <span class="text-silver">Prata 925 Legítima</span>
        </p>
    </div>
</div>
@endif
