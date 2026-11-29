@props([
    'storeSettings' => null,
    'mercadoPagoEnabled' => false,
])

@php
    $shippingLabel = trim((string) ($storeSettings?->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));
@endphp

<section
    aria-labelledby="pillars-heading"
    class="border-b border-divider bg-linen py-16 sm:py-20 lg:py-24"
>
    <div class="editorial-container space-y-12">
        <div data-anim="reveal-up">
            <x-ui.section-heading
                id="pillars-heading"
                eyebrow="Compromisso da Marca"
                title="Essencial no desenho, transparente em cada etapa"
            />
        </div>

        <div
            data-anim="reveal-grid"
            class="grid grid-cols-1 divide-y divide-divider border-y border-divider md:grid-cols-3 md:divide-x md:divide-y-0"
        >
            {{-- Pilar 1: Prata 925 --}}
            <article data-anim-item class="py-8 md:py-10 md:pr-8 lg:pr-10">
                <div class="mb-5 flex items-center gap-3 text-ink">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M6 3h12l4 6-10 13L2 9Z" />
                        <path d="M11 3 8 9l4 13 4-13-3-6" />
                        <path d="M2 9h20" />
                    </svg>
                    <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">Autenticidade</p>
                </div>
                <h3 class="font-display text-xl font-normal leading-snug text-ink">
                    Prata 925 Legítima
                </h3>
                <p class="mt-3 text-sm leading-relaxed text-graphite">
                    Peças selecionadas em Prata 925 de alto acabamento, pensadas para uso cotidiano e permanência atemporal.
                </p>
            </article>

            {{-- Pilar 2: Frete Grátis Nacional --}}
            <article data-anim-item class="py-8 md:px-8 md:py-10 lg:px-10">
                <div class="mb-5 flex items-center gap-3 text-ink">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z" />
                        <path d="M12 22V12" />
                        <path d="m3.3 7 7.703 4.734a2 2 0 0 0 1.994 0L20.7 7" />
                        <path d="m7.5 4.27 9 5.15" />
                    </svg>
                    <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">Envio sem surpresas</p>
                </div>
                <h3 class="font-display text-xl font-normal leading-snug text-ink break-words">
                    {{ $shippingLabel }}
                </h3>
                <p class="mt-3 text-sm leading-relaxed text-graphite">
                    Frete fixo de R$ 0,00 calculado diretamente no pedido, sem cobrança adicional na etapa final da compra.
                </p>
            </article>

            {{-- Pilar 3: Atendimento e Checkout pelo WhatsApp --}}
            <article data-anim-item class="py-8 md:py-10 md:pl-8 lg:pl-10">
                <div class="mb-5 flex items-center gap-3 text-ink">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z" />
                        <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3" />
                        <path d="M12 17h.01" />
                    </svg>
                    <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">Compra assistida</p>
                </div>
                <h3 class="font-display text-xl font-normal leading-snug text-ink">
                    Finalização via WhatsApp
                </h3>
                <p class="mt-3 text-sm leading-relaxed text-graphite">
                    @if ($mercadoPagoEnabled)
                        Reserve sua peça no site com confirmação imediata de estoque e conclua pelo atendimento no WhatsApp ou pagamento online disponível.
                    @else
                        Monte sua sacola no site com estoque real por numeração, reserve seu pedido e conclua o atendimento diretamente pelo WhatsApp.
                    @endif
                </p>
            </article>
        </div>
    </div>
</section>
