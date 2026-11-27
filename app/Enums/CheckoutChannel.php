<?php

namespace App\Enums;

enum CheckoutChannel: string
{
    case MercadoPago = 'mercado_pago';
    case WhatsApp = 'whatsapp';

    public function label(): string
    {
        return match ($this) {
            self::MercadoPago => 'Mercado Pago',
            self::WhatsApp => 'WhatsApp',
        };
    }
}
