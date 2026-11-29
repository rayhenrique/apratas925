@props([
    'variant' => 'info',
    'title' => null,
])

@php
    $styles = match ($variant) {
        'success' => [
            'wrapper' => 'border-status-available-border bg-status-available-bg text-status-available',
            'role' => 'status',
        ],
        'warning' => [
            'wrapper' => 'border-status-low-border bg-status-low-bg text-status-low',
            'role' => 'status',
        ],
        'error', 'danger' => [
            'wrapper' => 'border-status-soldout-border bg-status-soldout-bg text-status-soldout',
            'role' => 'alert',
        ],
        default => [
            'wrapper' => 'border-status-info-border bg-status-info-bg text-status-info',
            'role' => 'status',
        ],
    };
@endphp

<div
    role="{{ $styles['role'] }}"
    {{ $attributes->merge(['class' => "flex items-start gap-3 rounded-[4px] border px-4 py-3.5 text-sm {$styles['wrapper']}"]) }}
>
    <span class="mt-0.5 shrink-0" aria-hidden="true">
        @if ($variant === 'success')
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 6 9 17l-5-5" />
            </svg>
        @elseif ($variant === 'warning')
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" />
                <path d="M12 9v4" />
                <path d="M12 17h.01" />
            </svg>
        @elseif (in_array($variant, ['error', 'danger'], true))
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10" />
                <path d="m15 9-6 6" />
                <path d="m9 9 6 6" />
            </svg>
        @else
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10" />
                <path d="M12 16v-4" />
                <path d="M12 8h.01" />
            </svg>
        @endif
    </span>

    <div class="min-w-0 flex-1 space-y-1">
        @if ($title)
            <p class="font-medium leading-snug">{{ $title }}</p>
        @endif
        <div class="leading-relaxed break-words">
            {{ $slot }}
        </div>
    </div>
</div>
