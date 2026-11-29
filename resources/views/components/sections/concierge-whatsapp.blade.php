@props([
    'whatsappUrl' => null,
])

<section
    aria-labelledby="concierge-heading"
    class="bg-ink text-surface"
>
    <div class="editorial-container py-16 sm:py-20 lg:py-24">
        <div
            data-anim="reveal-up"
            class="grid grid-cols-1 items-center gap-10 lg:grid-cols-12 lg:gap-12"
        >
            <div class="lg:col-span-8">
                <p class="text-[11px] font-medium uppercase tracking-[0.22em] text-silver">
                    Atendimento Direto
                </p>
                <h2
                    id="concierge-heading"
                    class="mt-3 font-display text-[clamp(1.75rem,3.6vw,2.75rem)] leading-[1.15] font-normal tracking-[-0.015em] text-surface"
                >
                    Dúvidas sobre numeração, medidas ou escolha de presente?
                </h2>
                <p class="mt-4 max-w-2xl text-sm leading-relaxed text-silver sm:text-base">
                    Nosso atendimento via WhatsApp ajuda a confirmar medidas de anéis, comprimentos de correntes e disponibilidade real antes de concluir o seu pedido.
                </p>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row lg:col-span-4 lg:flex-col lg:items-end">
                @if ($whatsappUrl)
                    <x-ui.button
                        :href="$whatsappUrl"
                        variant="inverse"
                        size="lg"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="w-full sm:w-auto lg:w-full"
                    >
                        <span>Falar pelo WhatsApp</span>
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z" />
                        </svg>
                    </x-ui.button>
                @else
                    <x-ui.button
                        :href="route('products.index')"
                        variant="inverse"
                        size="lg"
                        class="w-full sm:w-auto lg:w-full"
                    >
                        Explorar catálogo
                    </x-ui.button>
                @endif

                <a
                    href="{{ route('cart.index') }}"
                    class="inline-flex min-h-[44px] items-center justify-center px-2 text-xs font-medium uppercase tracking-[0.14em] text-silver transition-colors duration-200 hover:text-surface"
                >
                    Revisar minha sacola
                </a>
            </div>
        </div>
    </div>
</section>
