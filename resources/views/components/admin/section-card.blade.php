@props([
    'title' => null,
    'eyebrow' => null,
    'subtitle' => null,
])

<section {{ $attributes->merge([
    'class' => 'rounded-[4px] border border-hairline bg-surface p-5 sm:p-6 shadow-[var(--shadow-editorial-card)]',
]) }}>
    @if ($title || $eyebrow || isset($actions))
        <div class="mb-5 flex flex-wrap items-start justify-between gap-3 border-b border-divider pb-4">
            <div class="min-w-0 space-y-1">
                @if ($eyebrow)
                    <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-graphite">
                        {{ $eyebrow }}
                    </p>
                @endif
                @if ($title)
                    <h2 class="font-display text-xl font-normal text-ink break-words">
                        {{ $title }}
                    </h2>
                @endif
                @if ($subtitle)
                    <p class="text-xs leading-relaxed text-graphite break-words">
                        {{ $subtitle }}
                    </p>
                @endif
            </div>

            @if (isset($actions))
                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    {{ $actions }}
                </div>
            @endif
        </div>
    @endif

    {{ $slot }}
</section>
