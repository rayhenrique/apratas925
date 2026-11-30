@props(['categories' => collect()])

@if ($categories->isNotEmpty())
    <section aria-labelledby="categories-heading" class="border-b border-divider bg-alabaster py-12 sm:py-16">
        <div class="editorial-container space-y-6">
            <x-ui.section-heading id="categories-heading" title="Explore nossas coleções" data-anim="reveal-up" />
            <ul data-anim="reveal-grid" class="grid grid-cols-2 gap-x-3 gap-y-5 sm:grid-cols-3 sm:gap-5 lg:grid-cols-5">
                @foreach ($categories as $category)
                    @php $cover = $category->storefrontCoverUrl(); @endphp
                    <li data-anim-item class="min-w-0">
                        <a href="{{ route('products.index', ['categoria' => $category->slug]) }}" class="group flex h-full min-h-[44px] flex-col border-b border-divider text-ink hover:border-ink">
                            <div @if ($cover) x-data="{ failed: false }" @endif class="relative grid aspect-[5/4] place-items-center bg-linen" aria-hidden="true">
                                <x-ui.brand-mark variant="symbol" class="w-8 opacity-50 sm:w-11" :decorative="true" loading="lazy" />
                                @if ($cover)
                                    <img src="{{ $cover }}" alt="" x-show="!failed" x-on:error="failed = true" class="absolute inset-0 h-full w-full bg-media object-cover" loading="lazy" decoding="async">
                                @endif
                            </div>
                            <span class="flex min-h-[52px] items-center justify-between gap-2 py-2 font-display text-lg leading-tight sm:text-xl">
                                <span class="min-w-0 wrap-anywhere">{{ $category->name }}</span>
                                <svg class="size-4 shrink-0 text-graphite" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M5 12h14m-7-7 7 7-7 7" />
                                </svg>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
