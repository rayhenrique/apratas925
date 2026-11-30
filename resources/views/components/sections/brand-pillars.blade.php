@props(['storeSettings' => null, 'mercadoPagoEnabled' => false, 'whatsappUrl' => null])

<section aria-labelledby="pillars-heading" class="border-b border-divider bg-secondary py-12 sm:py-16">
    <div class="editorial-container space-y-7">
        <x-ui.section-heading id="pillars-heading" title="Compre com confiança" data-anim="reveal-up" />

        <div data-anim="reveal-grid" class="grid gap-5 md:grid-cols-3 md:gap-8">
            <article data-anim-item class="border-t border-divider pt-4">
                <h3 class="flex items-center gap-2 font-display text-xl text-ink"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="shrink-0" aria-hidden="true"> <path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z" /> <path d="m9 12 2 2 4-4" /> </svg> <span class="min-w-0 wrap-anywhere">Prata 925 legítima</span></h3>
                <p class="mt-2 text-sm leading-relaxed text-graphite">Confira o material, as medidas e as variações na página de cada joia.</p>
            </article>
            <article data-anim-item class="border-t border-divider pt-4">
                <h3 class="flex items-center gap-2 font-display text-xl text-ink"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="shrink-0" aria-hidden="true"> <path d="M14 18V5a1 1 0 0 0-1-1H3a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h2m4 0h6m4 0h2a1 1 0 0 0 1-1v-3l-3.7-4.6a1 1 0 0 0-.8-.4H14" /> <circle cx="7" cy="18" r="2" /> <circle cx="17" cy="18" r="2" /> </svg> <span class="min-w-0 wrap-anywhere">{{ $storeSettings?->free_shipping_label ?: config('store.free_shipping_label') }}</span></h3>
                <p class="mt-2 text-sm leading-relaxed text-graphite">Você consulta as condições de envio antes de confirmar o pedido.</p>
            </article>
            @if ($whatsappUrl)
                <article data-anim-item class="border-t border-divider pt-4">
                    <h3 class="flex items-center gap-2 font-display text-xl text-ink"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="shrink-0" aria-hidden="true"> <path d="M7.9 20a9 9 0 1 0-3.9-3.9L2 22Z" /> </svg> <span class="min-w-0 wrap-anywhere">Finalização via WhatsApp</span></h3>
                    <p class="mt-2 text-sm leading-relaxed text-graphite">
                        @if ($mercadoPagoEnabled)
                            Confirme seu pedido com a equipe ou use as opções de pagamento disponíveis no checkout.
                        @else
                            Envie o pedido à equipe pelo WhatsApp para combinar o pagamento e receber orientação sobre a entrega.
                        @endif
                    </p>
                </article>
            @else
                <article data-anim-item class="border-t border-divider pt-4">
                    <h3 class="font-display text-xl text-ink">Estoque por variação</h3>
                    <p class="mt-2 text-sm leading-relaxed text-graphite">Veja no catálogo quais tamanhos e modelos estão disponíveis para compra.</p>
                </article>
            @endif
        </div>
    </div>
</section>
