@props([
    'heroProduct' => null,
    'whatsappUrl' => null,
    'storeSettings' => null,
])

@php
    $heroImageSrc = $heroProduct?->primaryImage?->publicUrl();
    $heroImageAlt = $heroProduct?->primaryImage?->alt_text
        ?: ($heroProduct ? "{$heroProduct->name} em Prata {$heroProduct->material_purity} — A. Pratas 925" : 'A. Pratas 925 — Joias em Prata 925 Legítima');
    $shippingLabel = trim((string) ($storeSettings?->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));
@endphp

<section aria-labelledby="hero-heading" class="border-b border-divider bg-linen">
    <div class="editorial-container py-10 sm:py-14 lg:py-20">
        <div class="grid items-center gap-8 lg:grid-cols-12 lg:gap-12">
            {{-- Narrativa Editorial --}}
            <div class="space-y-5 lg:col-span-7 lg:pr-6">
                <p data-anim="hero-eyebrow" class="text-[11px] font-medium uppercase tracking-[0.22em] text-graphite">
                    Prata 925 Legítima · Curadoria Editorial
                </p>

                <h1 id="hero-heading" data-anim="hero-lead" class="font-display text-[2rem] leading-[1.12] font-normal tracking-[-0.015em] text-ink sm:text-5xl lg:text-[3.5rem]">
                    A luz silenciosa da prata 925 feita para acompanhar todos os dias.
                </h1>

                <p data-anim="hero-support" class="max-w-xl text-sm leading-relaxed text-graphite sm:text-base">
                    Anéis, correntes, brincos e pulseiras em Prata 925 autêntica com numerações em estoque real, atendimento próximo e {{ mb_strtolower($shippingLabel) }}.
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

                <dl data-anim="hero-support" class="grid grid-cols-3 gap-4 border-t border-divider pt-6 text-left">
                    <div class="space-y-1">
                        <dt class="text-[10px] font-medium uppercase tracking-[0.16em] text-graphite">Pureza</dt>
                        <dd class="font-display text-sm sm:text-base text-ink">Prata 925</dd>
                    </div>
                    <div class="space-y-1">
                        <dt class="text-[10px] font-medium uppercase tracking-[0.16em] text-graphite">Envio</dt>
                        <dd class="font-display text-sm sm:text-base text-ink">Frete Grátis</dd>
                    </div>
                    <div class="space-y-1">
                        <dt class="text-[10px] font-medium uppercase tracking-[0.16em] text-graphite">Estoque</dt>
                        <dd class="font-display text-sm sm:text-base text-ink">Por Numeração</dd>
                    </div>
                </dl>
            </div>

            {{-- Moldura Editorial 4:5 (acima da dobra no mobile e destaque vertical no desktop) --}}
            <div class="lg:col-span-5" data-anim="hero-media">
                <div class="mx-auto max-w-md rounded-[4px] border border-hairline bg-surface p-3 sm:p-4 shadow-[var(--shadow-editorial-card)]">
                    @if ($heroProduct)
                        <a
                            href="{{ route('products.show', $heroProduct->slug) }}"
                            class="block focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                            aria-label="Conhecer {{ $heroProduct->name }}"
                        >
                            <x-ui.product-media
                                :src="$heroImageSrc"
                                :alt="$heroImageAlt"
                                badge="Peça em Destaque"
                                badge-variant="dark"
                                :priority="true"
                            />
                        </a>

                        <div class="mt-3.5 flex items-end justify-between gap-3 px-1">
                            <div class="min-w-0 space-y-0.5">
                                @if ($heroProduct->category)
                                    <p class="truncate text-[10px] font-medium uppercase tracking-[0.18em] text-graphite">
                                        {{ $heroProduct->category->name }}
                                    </p>
                                @endif
                                <p class="truncate font-display text-base text-ink">
                                    <a href="{{ route('products.show', $heroProduct->slug) }}" class="hover:text-graphite">
                                        {{ $heroProduct->name }}
                                    </a>
                                </p>
                            </div>
                            <x-ui.price :amount="$heroProduct->base_price" size="sm" class="shrink-0" />
                        </div>
                    @else
                        <x-ui.product-media
                            :alt="$heroImageAlt"
                            badge="Prata 925"
                            badge-variant="silver"
                            :priority="true"
                        />
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
