@props([
    'title',
    'eyebrow' => null,
    'subtitle' => null,
    'breadcrumbs' => [],
])

<header class="mb-6 flex flex-col gap-4 border-b border-divider pb-5 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0 space-y-1.5">
        @if ($breadcrumbs !== [])
            <nav aria-label="Breadcrumb" class="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-graphite">
                @foreach ($breadcrumbs as $index => $crumb)
                    @if ($index > 0)
                        <span class="text-silver" aria-hidden="true">/</span>
                    @endif
                    @if (! empty($crumb['href']))
                        <a href="{{ $crumb['href'] }}" class="inline-flex min-h-[36px] items-center hover:text-ink">
                            {{ $crumb['label'] }}
                        </a>
                    @else
                        <span class="text-ink break-words" aria-current="page">{{ $crumb['label'] }}</span>
                    @endif
                @endforeach
            </nav>
        @endif

        @if ($eyebrow)
            <p class="text-[11px] font-medium uppercase tracking-[0.18em] text-graphite">
                {{ $eyebrow }}
            </p>
        @endif

        <h1 class="font-display text-2xl leading-tight font-normal tracking-[-0.015em] text-ink sm:text-3xl break-words">
            {{ $title }}
        </h1>

        @if ($subtitle)
            <p class="max-w-2xl text-sm leading-relaxed text-graphite break-words">
                {{ $subtitle }}
            </p>
        @endif
    </div>

    @if (isset($actions))
        <div class="flex shrink-0 flex-wrap items-center gap-2.5">
            {{ $actions }}
        </div>
    @endif
</header>
