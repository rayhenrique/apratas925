@extends('layouts.admin')

@section('title', 'Configurações da Loja — Administração A. Pratas 925')

@section('content')
    <div class="mb-4">
        <h1 class="text-xl font-medium">Configurações da Loja</h1>
        <p class="text-sm text-[#52525B]">Fonte de verdade em runtime para atendimento WhatsApp e comunicação de frete grátis.</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-4 rounded border border-[#E8E6E1] bg-white p-6 text-sm">
        @csrf
        @method('PUT')

        <div>
            <label for="whatsapp_number" class="mb-1 block font-medium">WhatsApp da Loja (DDI 55 + DDD + número)</label>
            <input id="whatsapp_number" type="text" name="whatsapp_number" value="{{ old('whatsapp_number', $setting->whatsapp_number) }}"
                   required class="w-full max-w-md rounded border border-[#E8E6E1] px-3 py-1.5">
        </div>

        <div>
            <label for="free_shipping_label" class="mb-1 block font-medium">Texto de Frete Grátis</label>
            <input id="free_shipping_label" type="text" name="free_shipping_label" value="{{ old('free_shipping_label', $setting->free_shipping_label) }}"
                   required class="w-full max-w-md rounded border border-[#E8E6E1] px-3 py-1.5">
        </div>

        <div class="rounded border border-[#E8E6E1] bg-[#FAFAFA] p-3 text-xs text-[#52525B]">
            <p>Frete fixo do MVP: <strong>R$ 0,00</strong> (Frete Grátis).</p>
            <p>Mercado Pago: <strong>{{ $mercadoPagoEnabled ? 'Ativo' : 'Desativado nesta etapa' }}</strong>.</p>
        </div>

        <button type="submit" class="rounded bg-[#141414] px-4 py-2 text-white">Salvar Configurações</button>
    </form>
@endsection
