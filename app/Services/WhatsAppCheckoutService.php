<?php

namespace App\Services;

use App\Exceptions\Orders\WhatsAppCheckoutException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StoreSetting;
use Database\Seeders\StoreSettingSeeder;

class WhatsAppCheckoutService
{
    /**
     * Gera o link `https://wa.me/` codificado com RFC 3986 (`rawurlencode`),
     * utilizando exclusivamente snapshots persistidos do pedido e o número validado em `StoreSetting`.
     */
    public function buildCheckoutUrl(Order $order, ?string $message = null): string
    {
        $destinationDigits = $this->resolveValidatedDestinationNumber();
        $message ??= $this->buildMessage($order);

        return 'https://wa.me/'.$destinationDigits.'?text='.rawurlencode($message);
    }

    /**
     * Envia o resumo comercial, sem identificação do comprador, endereço ou token de acompanhamento.
     */
    public function buildMessage(Order $order): string
    {
        $items = $order->relationLoaded('items')
            ? $order->getRelation('items')
            : $order->items()->get();

        if ($items->isEmpty()) {
            throw new WhatsAppCheckoutException('O pedido não possui itens persistidos para gerar a mensagem.');
        }

        $lines = [
            'Olá! Gostaria de finalizar meu pedido na A. Pratas 925.',
            '',
            'Pedido: '.$this->sanitizeInlineText($order->order_number),
            '',
            'Itens do pedido:',
        ];

        /** @var OrderItem $item */
        foreach ($items as $item) {
            $productName = $this->sanitizeInlineText($item->product_name);
            $variantLabel = $this->sanitizeInlineText($item->variant_label);
            $unitPrice = self::formatBrl((string) $item->unit_price);
            $lineTotal = self::formatBrl((string) $item->line_total);

            $lines[] = "- {$item->quantity}x {$productName} ({$variantLabel}) — {$unitPrice} (Subtotal: {$lineTotal})";
        }

        $lines[] = '';
        $lines[] = 'Subtotal: '.self::formatBrl((string) $order->subtotal_amount);
        $lines[] = 'Frete: Grátis ('.self::formatBrl((string) $order->shipping_amount).')';
        $lines[] = 'Total: '.self::formatBrl((string) $order->total_amount);

        return implode("\n", $lines);
    }

    public function resolveValidatedDestinationNumber(): string
    {
        $setting = StoreSetting::query()->orderBy('id')->first();
        $rawNumber = $setting instanceof StoreSetting
            ? $setting->whatsapp_number
            : (string) config('store.whatsapp_number', '');

        $digits = preg_replace('/\D+/', '', $rawNumber) ?? '';

        if (preg_match('/^[1-9]\d{11,14}$/', $digits) !== 1) {
            throw new WhatsAppCheckoutException(
                'Número de WhatsApp de atendimento da loja inválido ou ausente.'
            );
        }

        if (app()->environment('production') && StoreSettingSeeder::isPlaceholderWhatsapp($digits)) {
            throw new WhatsAppCheckoutException(
                'Número de WhatsApp fictício/placeholder bloqueado em ambiente de produção.'
            );
        }

        return $digits;
    }

    public static function formatBrl(string $decimalAmount): string
    {
        $cents = CartService::decimalToCents($decimalAmount);
        $normalized = CartService::centsToDecimal($cents);
        [$intPart, $decPart] = explode('.', $normalized);

        $formattedInt = number_format((int) $intPart, 0, ',', '.');

        return "R$ {$formattedInt},{$decPart}";
    }

    private function sanitizeInlineText(string $text): string
    {
        $withoutControls = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text) ?? '';

        return trim($withoutControls);
    }
}
