@props([
    'title' => null,
])

<section {{ $attributes->merge([
    'class' => 'overflow-hidden rounded-[4px] border border-hairline bg-surface shadow-[var(--shadow-editorial-card)]',
]) }}>
    @if ($title || isset($headerActions))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-divider px-5 py-4">
            @if ($title)
                <h2 class="font-display text-lg font-normal text-ink">{{ $title }}</h2>
            @endif
            @if (isset($headerActions))
                <div class="flex flex-wrap items-center gap-2">
                    {{ $headerActions }}
                </div>
            @endif
        </div>
    @endif

    <div class="overflow-x-auto">
        {{ $slot }}
    </div>

    @if (isset($footer))
        <div class="border-t border-divider px-5 py-4">
            {{ $footer }}
        </div>
    @endif
</section>
