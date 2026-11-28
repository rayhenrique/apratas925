<?php

namespace App\Services\Admin;

use App\Exceptions\Admin\AdminDomainException;
use App\Models\StoreSetting;
use Database\Seeders\StoreSettingSeeder;
use Illuminate\Support\Facades\DB;

class StoreSettingService
{
    public function current(): StoreSetting
    {
        $setting = StoreSetting::query()->orderBy('id')->first();

        if ($setting instanceof StoreSetting) {
            return $setting;
        }

        return new StoreSetting([
            'whatsapp_number' => preg_replace('/\D+/', '', (string) config('store.whatsapp_number', '')) ?? '',
            'free_shipping_label' => (string) config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil'),
        ]);
    }

    /**
     * @param  array{whatsapp_number: string, free_shipping_label: string}  $data
     */
    public function update(array $data): StoreSetting
    {
        $digits = preg_replace('/\D+/', '', (string) ($data['whatsapp_number'] ?? '')) ?? '';

        if (preg_match('/^55[1-9]{2}(?:9\d{8}|[2-8]\d{7})$/', $digits) !== 1) {
            throw new AdminDomainException(
                'Informe um número brasileiro de WhatsApp válido com DDI 55 e DDD (ex.: 5511987654321).'
            );
        }

        if (app()->environment('production') && StoreSettingSeeder::isPlaceholderWhatsapp($digits)) {
            throw new AdminDomainException(
                'Números de WhatsApp fictícios ou placeholder são bloqueados em ambiente de produção.'
            );
        }

        $freeShippingLabel = trim((string) ($data['free_shipping_label'] ?? ''));
        if ($freeShippingLabel === '' || mb_strlen($freeShippingLabel) > 100) {
            throw new AdminDomainException('O texto de frete grátis deve ter entre 1 e 100 caracteres.');
        }

        return DB::transaction(function () use ($digits, $freeShippingLabel): StoreSetting {
            $setting = StoreSetting::query()
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $setting instanceof StoreSetting) {
                return StoreSetting::query()->create([
                    'whatsapp_number' => $digits,
                    'free_shipping_label' => $freeShippingLabel,
                ]);
            }

            $setting->update([
                'whatsapp_number' => $digits,
                'free_shipping_label' => $freeShippingLabel,
            ]);

            return $setting->fresh();
        }, attempts: 3);
    }
}
