@props(['whatsappUrl' => null])

<section aria-labelledby="concierge-heading" class="bg-petrol text-surface">
    <div data-anim="reveal-up" class="editorial-container grid items-center gap-6 py-12 sm:py-16 lg:grid-cols-[minmax(0,1fr)_auto]">
        <div>
            <h2 id="concierge-heading" class="font-display text-[clamp(1.8rem,3.6vw,2.75rem)] leading-tight">
                Precisa de ajuda para escolher?
            </h2>
            <p class="mt-3 max-w-xl text-sm leading-relaxed text-linen sm:text-base">
                @if ($whatsappUrl)
                    Fale com nossa equipe para tirar dúvidas sobre medidas, disponibilidade ou encontrar a joia ideal para presentear.
                @else
                    Consulte nossa Central de Ajuda para saber mais sobre medidas, disponibilidade e pedidos.
                @endif
            </p>
        </div>
        <div>
            @if ($whatsappUrl)
                <x-ui.button :href="$whatsappUrl" variant="inverse" size="lg" target="_blank" rel="noopener noreferrer">Falar pelo WhatsApp</x-ui.button>
            @else
                <x-ui.button :href="route('help.index')" variant="inverse" size="lg">Central de Ajuda</x-ui.button>
            @endif
        </div>
    </div>
</section>
