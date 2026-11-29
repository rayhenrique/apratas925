@props([
    'label',
    'value',
    'detail' => null,
    'href' => null,
    'tone' => 'default',
])

@php
    $valueToneClass = match ($tone) {
        'warning' => 'text-status-low',
        'danger' => 'text-status-soldout',
        'success' => 'text-status-available',
        default => 'text-ink',
    };
@endphp

<div {{ $attributes->merge([
    'class' => 'flex flex-col justify-between rounded-[4px] border border-hairline bg-surface p-5 shadow-[var(--shadow-editorial-card)]',
]) }}>
    <div class="space-y-1.5">
        <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
            {{ $label }}
        </p>
        <p class="price-tabular font-display text-2xl sm:text-[1.75rem] font-normal leading-tight {{ $valueToneClass }} break-words">
            {{ $value }}
        </p>
        @if ($detail)
            <p class="text-xs leading-relaxed text-graphite">
                {{ $detail }}
            </p>
        @endif
    </div>

    @if ($href)
        <div class="mt-4 border-t border-divider/60 pt-2.5">
            <a
                href="{{ $href }}"
                class="inline-flex min-h-[44px] items-center gap-1 text-[11px] font-medium uppercase tracking-[0.14em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
            >
                <span>Ver detalhes</span>
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M5 12h14" />
                    <path d="m12 5 7 7-7 7" />
                </svg>
            </a>
        </div>
    @endif
</div>
