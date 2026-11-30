@extends('layouts.checkout')

@section('title', 'Finalizar Pedido — A. Pratas 925')

@section('header_action')
    <a
        href="{{ route('cart.index') }}"
        class="inline-flex min-h-[44px] items-center gap-1.5 text-xs font-medium uppercase tracking-[0.14em] text-graphite transition-colors duration-200 hover:text-ink"
    >
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M19 12H5" />
            <path d="m12 19-7-7 7-7" />
        </svg>
        <span class="hidden sm:inline">Voltar para a sacola</span>
        <span class="sm:hidden">Sacola</span>
    </a>
@endsection

@php
    $items = is_array($cartSummary['items'] ?? null) ? $cartSummary['items'] : [];
    $itemsCount = (int) ($cartSummary['items_count'] ?? 0);
    $subtotalAmount = (string) ($cartSummary['subtotal_amount'] ?? '0.00');
    $totalAmount = (string) ($cartSummary['total_amount'] ?? '0.00');
    $reservationHours = max(1, (int) config('store.orders.reservation_hours', 24));
    $whatsappEnabled = (bool) config('store.checkout.whatsapp_enabled', true);

    $states = [
        'AC' => 'AC — Acre',
        'AL' => 'AL — Alagoas',
        'AP' => 'AP — Amapá',
        'AM' => 'AM — Amazonas',
        'BA' => 'BA — Bahia',
        'CE' => 'CE — Ceará',
        'DF' => 'DF — Distrito Federal',
        'ES' => 'ES — Espírito Santo',
        'GO' => 'GO — Goiás',
        'MA' => 'MA — Maranhão',
        'MT' => 'MT — Mato Grosso',
        'MS' => 'MS — Mato Grosso do Sul',
        'MG' => 'MG — Minas Gerais',
        'PA' => 'PA — Pará',
        'PB' => 'PB — Paraíba',
        'PR' => 'PR — Paraná',
        'PE' => 'PE — Pernambuco',
        'PI' => 'PI — Piauí',
        'RJ' => 'RJ — Rio de Janeiro',
        'RN' => 'RN — Rio Grande do Norte',
        'RS' => 'RS — Rio Grande do Sul',
        'RO' => 'RO — Rondônia',
        'RR' => 'RR — Roraima',
        'SC' => 'SC — Santa Catarina',
        'SP' => 'SP — São Paulo',
        'SE' => 'SE — Sergipe',
        'TO' => 'TO — Tocantins',
    ];

    $selectedState = strtoupper((string) old('shipping_state', ''));
    $initialPhone = (string) old('customer_phone', $user?->phone ?? '');
    $initialZip = (string) old('shipping_zip', '');
@endphp

@section('content')
    <div class="space-y-8">
        <header class="border-b border-divider pb-6">
            <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
                Finalização Segura · Prata 925 Legítima
            </p>
            <h1 class="mt-2 font-display text-[2rem] leading-[1.14] font-normal tracking-[-0.015em] text-ink sm:text-4xl">
                Finalizar Pedido pelo WhatsApp
            </h1>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-graphite">
                @if ($user)
                    Dados preenchidos a partir da sua conta. Revise o endereço e confirme os valores antes de registrar o pedido.
                @else
                    Compra disponível sem cadastro obrigatório. Preencha seus dados de contato e entrega para reservar as peças e concluir via WhatsApp.
                @endif
            </p>
        </header>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:gap-10">
            {{-- Resumo Mobile colapsável / visível antes do formulário --}}
            <aside class="lg:order-2 lg:col-span-5">
                <div class="rounded-[4px] border border-hairline bg-surface p-5 sm:p-6 lg:sticky lg:top-8 shadow-[var(--shadow-editorial-card)]">
                    <details open class="group">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-2 pb-4 border-b border-divider">
                            <div>
                                <h2 class="font-display text-xl font-normal text-ink">Resumo do Pedido</h2>
                                <p class="price-tabular text-xs text-graphite">
                                    {{ $itemsCount }} {{ $itemsCount === 1 ? 'peça selecionada' : 'peças selecionadas' }}
                                </p>
                            </div>
                            <x-ui.price :amount="$totalAmount" size="md" class="lg:hidden" />
                        </summary>

                        <ul class="divide-y divide-divider py-2">
                            @foreach ($items as $item)
                                <li class="flex items-start justify-between gap-3 py-3.5 text-sm">
                                    <div class="min-w-0 flex-1 space-y-0.5">
                                        <p class="font-display text-sm text-ink break-words">{{ $item['product_name'] }}</p>
                                        <p class="text-xs text-graphite">
                                            {{ $item['variant_label'] }} · Qtd: <span class="price-tabular">{{ $item['quantity'] }}</span>
                                        </p>
                                    </div>
                                    <div class="shrink-0 text-right">
                                        <x-ui.price :amount="$item['line_total']" size="sm" />
                                    </div>
                                </li>
                            @endforeach
                        </ul>

                        <dl class="space-y-2 border-t border-divider pt-4 text-sm">
                            <div class="flex items-center justify-between text-graphite">
                                <dt>Subtotal</dt>
                                <dd><x-ui.price :amount="$subtotalAmount" size="sm" /></dd>
                            </div>
                            <div class="flex items-center justify-between text-graphite">
                                <dt>Frete</dt>
                                <dd class="text-xs font-medium uppercase tracking-[0.12em] text-status-available">Grátis (R$ 0,00)</dd>
                            </div>
                            <div class="flex items-center justify-between border-t border-divider pt-3 text-ink">
                                <dt class="font-medium">Total</dt>
                                <dd><x-ui.price :amount="$totalAmount" size="lg" /></dd>
                            </div>
                        </dl>
                    </details>
                </div>
            </aside>

            {{-- Formulário Principal (preserva checkout_key, price_snapshot_hash, confirm_prices e normalizações) --}}
            <section aria-label="Dados do comprador e endereço de entrega" class="lg:order-1 lg:col-span-7">
                <form
                    method="POST"
                    action="{{ route('checkout.store') }}"
                    x-data="checkoutForm(@js(['phone' => $initialPhone, 'zip' => $initialZip]))"
                    @submit="onSubmit($event)"
                    class="space-y-8 rounded-[4px] border border-hairline bg-surface p-5 sm:p-8 shadow-[var(--shadow-editorial-card)]"
                >
                    @csrf
                    <input type="hidden" name="checkout_key" value="{{ $checkoutKey }}">
                    <input type="hidden" name="price_snapshot_hash" value="{{ $priceSnapshotHash }}">

                    {{-- Bloco 1: Dados Pessoais --}}
                    <fieldset class="space-y-4">
                        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-divider pb-3">
                            <legend class="font-display text-xl font-normal text-ink">
                                1. Dados de Contato
                            </legend>
                            @guest
                                <a href="{{ route('login') }}" class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.12em] text-graphite underline hover:text-ink">
                                    Já tem conta? Entrar
                                </a>
                            @endguest
                        </div>

                        <x-ui.input
                            name="customer_name"
                            id="customer_name"
                            label="Nome completo"
                            :value="$user?->name"
                            required
                            autocomplete="name"
                            placeholder="Como devemos identificar seu pedido"
                        />

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-ui.input
                                name="customer_email"
                                id="customer_email"
                                type="email"
                                label="E-mail"
                                :value="$user?->email"
                                required
                                autocomplete="email"
                                inputmode="email"
                                placeholder="voce@exemplo.com"
                            />

                            <x-ui.input
                                name="customer_phone"
                                id="customer_phone"
                                type="tel"
                                label="WhatsApp / Telefone com DDD"
                                :value="$user?->phone"
                                ::value="phone"
                                @input="handlePhoneInput($event)"
                                @keydown="handlePhoneKeydown($event)"
                                maxlength="16"
                                required
                                autocomplete="tel"
                                inputmode="tel"
                                placeholder="(11) 98888-7777"
                            />
                        </div>
                    </fieldset>

                    {{-- Bloco 2: Endereço de Entrega --}}
                    <fieldset class="space-y-4 border-t border-divider pt-6">
                        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-divider pb-3">
                            <legend class="font-display text-xl font-normal text-ink">
                                2. Endereço de Entrega
                            </legend>
                            <span class="text-[11px] font-medium uppercase tracking-[0.14em] text-status-available">
                                Frete Grátis Nacional
                            </span>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-12">
                            <div class="sm:col-span-5">
                                <x-ui.input
                                    name="shipping_zip"
                                    id="shipping_zip"
                                    label="CEP"
                                    ::value="zip"
                                    @input="handleZipInput($event)"
                                    @keydown="handleZipKeydown($event)"
                                    maxlength="9"
                                    required
                                    autocomplete="postal-code"
                                    inputmode="numeric"
                                    placeholder="01310-100"
                                />
                            </div>

                            <div class="sm:col-span-7">
                                <x-ui.select
                                    name="shipping_state"
                                    id="shipping_state"
                                    label="UF"
                                    :options="$states"
                                    :selected="$selectedState"
                                    placeholder="Selecione o estado"
                                    required
                                    autocomplete="address-level1"
                                />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-ui.input
                                name="shipping_city"
                                id="shipping_city"
                                label="Cidade"
                                required
                                autocomplete="address-level2"
                            />

                            <x-ui.input
                                name="shipping_neighborhood"
                                id="shipping_neighborhood"
                                label="Bairro"
                                required
                            />
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-12">
                            <div class="sm:col-span-8">
                                <x-ui.input
                                    name="shipping_street"
                                    id="shipping_street"
                                    label="Logradouro"
                                    required
                                    autocomplete="street-address"
                                />
                            </div>

                            <div class="sm:col-span-4">
                                <x-ui.input
                                    name="shipping_number"
                                    id="shipping_number"
                                    label="Número"
                                    required
                                    autocomplete="address-line2"
                                />
                            </div>
                        </div>

                        <x-ui.input
                            name="shipping_complement"
                            id="shipping_complement"
                            label="Complemento (opcional)"
                            placeholder="Apto, bloco, referência..."
                        />

                        @php
                            $notesError = $errors->first('notes');
                        @endphp
                        <div class="w-full space-y-1.5">
                            <label for="notes" class="block text-xs font-medium uppercase tracking-[0.12em] text-graphite">
                                Observações de entrega (opcional)
                            </label>
                            <textarea
                                id="notes"
                                name="notes"
                                rows="2"
                                maxlength="500"
                                @if ($notesError) aria-invalid="true" aria-describedby="notes-error" @endif
                                placeholder="Horário preferido ou informação auxiliar de entrega"
                                class="block w-full rounded-[4px] border {{ $notesError ? 'border-status-soldout bg-status-soldout-bg/40' : 'border-hairline hover:border-silver focus:border-ink' }} bg-surface px-3.5 py-2.5 text-base sm:text-sm text-ink placeholder:text-graphite/60 focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                            >{{ old('notes') }}</textarea>
                            @if ($notesError)
                                <p id="notes-error" class="text-xs font-medium text-status-soldout" role="alert">
                                    {{ $notesError }}
                                </p>
                            @endif
                        </div>
                    </fieldset>

                    {{-- Bloco 3: Canal ativo e Confirmação Explícita dos Valores --}}
                    <fieldset class="space-y-4 border-t border-divider pt-6">
                        <legend class="font-display text-xl font-normal text-ink">
                            3. Confirmação do Pedido
                        </legend>

                        @if ($whatsappEnabled)
                            <div class="rounded-[4px] border border-hairline bg-linen p-4 text-sm">
                                <p class="font-medium text-ink">Canal habilitado: WhatsApp</p>
                                <p class="mt-1 text-xs leading-relaxed text-graphite">
                                    Ao confirmar, as peças serão reservadas por {{ $reservationHours }}h e você será redirecionado para a página do pedido com o botão direto do WhatsApp da loja.
                                </p>
                            </div>
                        @endif

                        @php
                            $confirmError = $errors->first('confirm_prices');
                        @endphp
                        <div class="space-y-1.5">
                            <label
                                for="confirm_prices"
                                class="flex min-h-[44px] cursor-pointer items-start gap-3 rounded-[4px] border {{ $confirmError ? 'border-status-soldout bg-status-soldout-bg/40' : 'border-hairline bg-alabaster' }} p-3.5 text-sm text-ink"
                            >
                                <input
                                    id="confirm_prices"
                                    type="checkbox"
                                    name="confirm_prices"
                                    value="1"
                                    required
                                    @checked((bool) old('confirm_prices', false))
                                    @if ($confirmError) aria-invalid="true" aria-describedby="confirm-prices-error" @endif
                                    class="mt-0.5 h-5 w-5 shrink-0 rounded-[2px] border-hairline accent-[#141414]"
                                >
                                <span class="leading-relaxed">
                                    Confirmo os itens, numerações e valores exibidos no resumo acima.
                                </span>
                            </label>
                            @if ($confirmError)
                                <p id="confirm-prices-error" class="text-xs font-medium text-status-soldout" role="alert">
                                    {{ $confirmError }}
                                </p>
                            @endif
                        </div>

                        <x-legal.acceptance />

                        <x-ui.button
                            type="submit"
                            data-cookie-priority
                            variant="primary"
                            size="lg"
                            :full-width="true"
                            ::disabled="submitting"
                        >
                            <span x-show="!submitting">Finalizar pelo WhatsApp</span>
                            <span x-show="submitting" x-cloak>Registrando pedido...</span>
                        </x-ui.button>
                    </fieldset>
                </form>
            </section>
        </div>
    </div>
@endsection
