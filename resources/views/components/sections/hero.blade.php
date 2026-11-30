@props(['heroProduct' => null, 'whatsappUrl' => null])

<section aria-labelledby="hero-heading" class="border-b border-divider bg-linen">
    <div class="editorial-container grid items-center gap-8 py-9 sm:gap-11 sm:py-14 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1fr)] lg:gap-16 lg:py-16">
        <div class="min-w-0 max-w-xl space-y-5 lg:space-y-6">
            <h1 id="hero-heading" data-anim="hero-lead" class="text-balance font-display text-[clamp(2.45rem,5.2vw,4.7rem)] leading-[1.04] tracking-[-0.04em] text-ink">
                Prata 925. Para todos os dias.
            </h1>

            <p data-anim="hero-support" class="max-w-md text-base leading-relaxed text-graphite sm:text-lg">
                Joias em prata legítima para você usar, presentear e guardar por muito tempo.
            </p>

            <div data-anim="hero-support" class="flex flex-wrap items-center gap-x-5 gap-y-3 sm:gap-x-6">
                <x-ui.button :href="route('products.index')" variant="primary" size="lg" data-cookie-priority>Conhecer as joias</x-ui.button>
                @if ($whatsappUrl)
                    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" data-cookie-priority class="inline-flex min-h-[44px] items-center text-sm font-medium text-ink underline decoration-silver underline-offset-4 hover:decoration-ink">
                        Falar pelo WhatsApp
                    </a>
                @endif
            </div>
        </div>

        <div data-anim="hero-media" class="min-w-0">
            @if ($heroProduct)
                <figure>
                    <a href="{{ route('products.show', $heroProduct->slug) }}" class="group relative block" aria-label="Ver detalhes de {{ $heroProduct->name }}">
                        <x-ui.product-media
                            :src="$heroProduct->primaryImage->storefrontUrl()"
                            :alt="$heroProduct->primaryImage->alt_text ?: $heroProduct->name"
                            aspect="aspect-[5/4] sm:aspect-[4/3]"
                            :priority="true"
                        />
                    </a>
                    <figcaption class="flex flex-wrap items-center justify-between gap-x-4 border-b border-divider pt-1 text-sm text-ink">
                        <span class="min-w-0 py-2 wrap-anywhere">{{ $heroProduct->name }}</span>
                        <a href="{{ route('products.show', $heroProduct->slug) }}" class="inline-flex min-h-[44px] items-center underline decoration-silver underline-offset-4 hover:decoration-ink">Ver detalhes</a>
                    </figcaption>
                </figure>
            @else
                <div class="relative grid aspect-[5/4] place-items-center bg-secondary p-8 sm:aspect-[4/3]" aria-hidden="true">
                    <span class="pointer-events-none absolute inset-4 border border-divider sm:inset-6"></span>
                    <x-ui.brand-mark variant="monogram" class="w-[34%] max-w-36 opacity-80" :decorative="true" />
                </div>
            @endif
        </div>
    </div>
</section>
