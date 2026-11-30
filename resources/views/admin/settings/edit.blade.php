@extends('layouts.admin')

@section('title', 'Configurações da Loja — Administração A. Pratas 925')

@section('content')
    <x-admin.page-header
        eyebrow="Operação"
        title="Configurações da Loja"
        subtitle="Gerencie o atendimento, o frete e os dados empresariais exibidos na loja."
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

                <fieldset class="space-y-4 border-t border-divider pt-5">
                    <legend class="pr-3 font-display text-xl text-ink">Dados empresariais</legend>
                    <p class="text-sm text-graphite">Os dados preenchidos aqui serão exibidos publicamente. O atendimento usa o WhatsApp configurado acima.</p>

                    @if (blank($setting->business_details['cnpj'] ?? null))
                        <x-ui.alert variant="warning">CNPJ pendente para regularização. Preencha quando o número oficial estiver disponível.</x-ui.alert>
                    @endif

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        @foreach ([
                            'trade_name' => ['Nome comercial', 'text', 120],
                            'owner' => ['Proprietário', 'text', 120],
                            'email' => ['E-mail', 'email', 254],
                            'street' => ['Logradouro', 'text', 160],
                            'number' => ['Número', 'text', 20],
                            'district' => ['Bairro', 'text', 100],
                            'city' => ['Cidade', 'text', 100],
                            'state' => ['UF', 'text', 2],
                            'postal_code' => ['CEP', 'text', 9],
                            'country' => ['País', 'text', 80],
                            'cnpj' => ['CNPJ', 'text', 18],
                        ] as $key => [$label, $type, $maxLength])
                            <x-ui.input
                                :name="'business_details['.$key.']'"
                                :id="'business-'.$key"
                                :label="$label"
                                :type="$type"
                                :value="old('business_details.'.$key, $setting->business_details[$key] ?? null)"
                                :error="$errors->first('business_details.'.$key)"
                                :maxlength="$maxLength"
                            />
                        @endforeach
                    </div>
                </fieldset>

                <div class="border-t border-divider pt-5">
                    <x-ui.button type="submit" variant="primary" size="lg">
                        Salvar Configurações
                    </x-ui.button>
                </div>
            </form>
        </x-admin.section-card>

        <div id="audiencia" class="scroll-mt-24">
            <x-admin.section-card title="Audiência da loja">
                <form method="POST" action="{{ route('admin.settings.audience.update') }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <x-ui.select
                        name="mode"
                        label="Modo de medição"
                        :selected="$setting->audienceMode()"
                        :options="[
                            'off' => 'Desativada',
                            'basic' => 'Estatísticas básicas',
                            'estimated' => 'Estatísticas básicas e estimativa de únicos',
                        ]"
                        hint="A coleta inicia desativada. Escolha apenas o modo coberto pela avaliação de legítimo interesse homologada."
                    />

                    <label class="flex min-h-[44px] items-start gap-2 py-2 text-sm text-graphite">
                        <input type="checkbox" name="approval" value="1" @checked(old('approval')) @error('approval') aria-invalid="true" aria-describedby="audience-approval-error" @enderror class="mt-1 size-4 shrink-0 accent-ink">
                        <span>Confirmo que a avaliação de legítimo interesse para o modo selecionado foi homologada. Marque apenas ao ativar a medição.</span>
                    </label>
                    @error('approval')
                        <p id="audience-approval-error" role="alert" class="text-sm text-status-soldout">{{ $message }}</p>
                    @enderror

                    @if ($setting->audienceMode() !== 'off')
                        <p class="text-sm text-graphite">Última confirmação registrada em {{ $setting->audience_approved_at->format('d/m/Y H:i') }}.</p>
                    @endif

                    <x-ui.button type="submit" variant="primary" size="sm">Salvar medição de audiência</x-ui.button>
                </form>
            </x-admin.section-card>
        </div>
    </div>
@endsection
