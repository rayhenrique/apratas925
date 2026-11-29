@props([
    'heroProduct' => null,
    'whatsappUrl' => null,
    'storeSettings' => null,
])

@php
    $heroImagePath = trim((string) ($heroProduct?->primaryImage?->path ?? ''));
    $heroImageSrc = ($heroImagePath !== '' && ! str_contains($heroImagePath, '..'))
        ? $heroProduct?->primaryImage?->publicUrl()
        : null;
    $heroImageAlt = $heroProduct?->primaryImage?->alt_text
        ?: ($heroProduct ? "{$heroProduct->name} em Prata {$heroProduct->material_purity} — A. Pratas 925" : 'A. Pratas 925 — Joias em Prata 925 Legítima');
    $shippingLabel = trim((string) ($storeSettings?->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));
@endphp

<section aria-labelledby="hero-heading" class="border-b border-divider bg-linen">
    <div class="editorial-container py-10 sm:py-16 lg:py-24">
        <div class="grid grid-cols-1 items-center gap-10 lg:grid-cols-12 lg:gap-16">
            {{-- Narrativa Editorial --}}
            <div class="min-w-0 space-y-6 lg:col-span-7">
                <div data-anim="hero-eyebrow" class="flex items-center gap-3">
                    <span class="h-px w-8 bg-ink/40" aria-hidden="true"></span>
                    <p class="text-[11px] font-medium uppercase tracking-[0.24em] text-graphite">
                        A. Pratas 925 · Curadoria Autoral
                    </p>
                </div>

                <h1
                    id="hero-heading"
                    data-anim="hero-lead"
                    class="max-w-2xl font-display text-[2.2rem] leading-[1.08] font-normal tracking-[-0.02em] text-ink sm:text-5xl lg:text-[3.65rem]"
                >
                    A luz silenciosa da prata 925 feita para acompanhar todos os dias.
                </h1>

                <p data-anim="hero-support" class="max-w-xl text-sm leading-relaxed text-graphite sm:text-base sm:leading-relaxed">
                    Anéis, correntes, brincos e pulseiras em Prata 925 legítima com estoque verificado por numeração, atendimento próximo e {{ mb_strtolower($shippingLabel, 'UTF-8') }}.
                </p>

                <div data-anim="hero-support" class="flex flex-col gap-3 pt-1 sm:flex-row sm:flex-wrap sm:items-center">
                    <x-ui.button :href="route('products.index')" variant="primary" size="lg" class="w-full sm:w-auto">
                        Explorar Coleções
                    </x-ui.button>

                    @if ($whatsappUrl)
                        <x-ui.button
                            :href="$whatsappUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            variant="secondary"
                            size="lg"
                            class="w-full sm:w-auto"
                        >
                            Falar no WhatsApp
                        </x-ui.button>
                    @endif
                </div>

                <dl data-anim="hero-support" class="grid grid-cols-3 divide-x divide-divider border-t border-divider pt-7 text-left">
                    <div class="pr-3 sm:pr-6">
                        <dt class="text-[10px] font-medium uppercase tracking-[0.18em] text-graphite">Pureza</dt>
                        <dd class="mt-1 font-display text-sm sm:text-lg text-ink">Prata 925</dd>
                    </div>
                    <div class="px-3 sm:px-6">
                        <dt class="text-[10px] font-medium uppercase tracking-[0.18em] text-graphite">Envio</dt>
                        <dd class="mt-1 font-display text-sm sm:text-lg text-ink">Frete Grátis</dd>
                    </div>
                    <div class="pl-3 sm:pl-6">
                        <dt class="text-[10px] font-medium uppercase tracking-[0.18em] text-graphite">Estoque</dt>
                        <dd class="mt-1 font-display text-sm sm:text-lg text-ink">Por Numeração</dd>
                    </div>
                </dl>
            </div>

            {{-- Composição Fotográfica 4:5 (estilo galeria editorial, sem excesso de molduras aninhadas) --}}
            <div class="min-w-0 lg:col-span-5" data-anim="hero-media">
                <figure class="mx-auto w-full max-w-md">
                    @if ($heroProduct)
                        <a
                            href="{{ route('products.show', $heroProduct->slug) }}"
                            class="group block rounded-[4px] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                            aria-label="Conhecer {{ $heroProduct->name }}"
                        >
                            <x-ui.product-media
                                :src="$heroImageSrc"
                                :alt="$heroImageAlt"
                                :priority="true"
                                class="shadow-[var(--shadow-editorial-hover)] [@media(hover:hover)_and_(pointer:fine)]:group-hover:[&_img]:scale-[1.02]"
                            />
                        </a>

                        <figcaption class="mt-4 flex items-baseline justify-between gap-4 border-b border-divider pb-3">
                            <div class="min-w-0">
                                @if ($heroProduct->category)
                                    <p class="truncate text-[10px] font-medium uppercase tracking-[0.2em] text-graphite">
                                        {{ $heroProduct->category->name }} · Peça em Destaque
                                    </p>
                                @endif
                                <p class="mt-0.5 truncate font-display text-base sm:text-lg text-ink">
                                    <a href="{{ route('products.show', $heroProduct->slug) }}" class="hover:text-graphite">
                                        {{ $heroProduct->name }}
                                    </a>
                                </p>
                            </div>
                            <x-ui.price :amount="$heroProduct->base_price" size="sm" class="shrink-0" />
                        </figcaption>
                    @else
                        <x-ui.product-media
                            :alt="$heroImageAlt"
                            :priority="true"
                            class="shadow-[var(--shadow-editorial-hover)]"
                        />
                    @endif
                </figure>
            </div>
        </div>
    </div>
</section>
