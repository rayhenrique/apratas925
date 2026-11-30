@props(['storeSettings' => null, 'mercadoPagoEnabled' => false, 'whatsappUrl' => null])

<section aria-labelledby="pillars-heading" class="border-b border-divider bg-secondary py-12 sm:py-16">
    <div class="editorial-container space-y-7">
        <x-ui.section-heading id="pillars-heading" title="Compre com confiança" data-anim="reveal-up" />

        <div data-anim="reveal-grid" class="grid gap-5 md:grid-cols-3 md:gap-8">
            <article data-anim-item class="border-t border-divider pt-4">
                <h3 class="font-display text-xl text-ink">Prata 925 legítima</h3>
                <p class="mt-2 text-sm leading-relaxed text-graphite">Confira o material, as medidas e as variações na página de cada joia.</p>
            </article>
            <article data-anim-item class="border-t border-divider pt-4">
                <h3 class="font-display text-xl text-ink wrap-anywhere">{{ $storeSettings?->free_shipping_label ?: config('store.free_shipping_label') }}</h3>
                <p class="mt-2 text-sm leading-relaxed text-graphite">Você consulta as condições de envio antes de confirmar o pedido.</p>
            </article>
            @if ($whatsappUrl)
                <article data-anim-item class="border-t border-divider pt-4">
                    <h3 class="font-display text-xl text-ink">Finalização via WhatsApp</h3>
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
