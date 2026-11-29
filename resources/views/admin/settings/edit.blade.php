@extends('layouts.admin')

@section('title', 'Configurações da Loja — Administração A. Pratas 925')

@section('content')
    <x-admin.page-header
        eyebrow="Operação"
        title="Configurações da Loja"
        subtitle="Fonte de verdade em runtime para o número oficial de WhatsApp e o texto de frete grátis exibidos na vitrine."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Configurações'],
        ]"
    />

    <div class="max-w-3xl space-y-6">
        <x-admin.section-card title="Atendimento e Frete">
            <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-5">
                @csrf
                @method('PUT')

                <x-ui.input
                    name="whatsapp_number"
                    id="whatsapp_number"
                    label="WhatsApp da Loja (DDI 55 + DDD + número)"
                    :value="$setting->whatsapp_number"
                    inputmode="numeric"
                    required
                    hint="Informe somente dígitos com código do país e DDD (ex.: 5511988887777)."
                />

                <x-ui.input
                    name="free_shipping_label"
                    id="free_shipping_label"
                    label="Texto de Frete Grátis"
                    :value="$setting->free_shipping_label"
                    required
                    hint="Exibido na barra de anúncio, no cabeçalho de seções e no rodapé da loja."
                />

                <div class="rounded-[4px] border border-hairline bg-linen p-4 text-xs leading-relaxed text-graphite space-y-1.5">
                    <p>Frete fixo do MVP: <strong class="text-ink">R$ 0,00</strong> (Frete Grátis para Todo o Brasil).</p>
                    <p>
                        Checkout via Mercado Pago:
                        <strong class="text-ink">{{ $mercadoPagoEnabled ? 'Ativo' : 'Desativado nesta etapa' }}</strong>.
                    </p>
                </div>

                <div class="border-t border-divider pt-5">
                    <x-ui.button type="submit" variant="primary" size="lg">
                        Salvar Configurações
                    </x-ui.button>
                </div>
            </form>
        </x-admin.section-card>
    </div>
@endsection
