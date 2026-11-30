<?php

namespace App\Services\Admin;

use App\Exceptions\Admin\AdminDomainException;
use App\Models\StoreSetting;
use App\View\Composers\StorefrontLayoutComposer;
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

    public function updateAudience(string $mode): void
    {
        DB::transaction(function () use ($mode): void {
            $setting = StoreSetting::query()->where('singleton_key', 1)->lockForUpdate()->first();
            if ($setting === null) {
                if ($mode === 'off') {
                    return;
                }

                throw new AdminDomainException('Salve primeiro as configurações gerais da loja.');
            }

            $setting->audience_mode = $mode;
            $setting->audience_approved_at = $mode === 'off' ? null : now();
            $setting->save();

            StorefrontLayoutComposer::invalidateSettingsCacheAfterCommit();
        }, attempts: 3);
    }

    /**
     * Atualiza de forma atômica o registro único (`singleton_key = 1`) de `store_settings`,
     * impedindo criação duplicada mesmo sob requisições administrativas concorrentes.
     *
     * @param  array{whatsapp_number: string, free_shipping_label: string, business_details?: array<string, string|null>}  $data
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

        $business = [];
        if (array_key_exists('business_details', $data)) {
            $details = array_filter($data['business_details'], static fn (?string $value): bool => filled($value));
            foreach (['state', 'cnpj'] as $field) {
                if (isset($details[$field])) {
                    $details[$field] = strtoupper($details[$field]);
                }
            }
            $business['business_details'] = $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR);
        }

        return DB::transaction(function () use ($digits, $freeShippingLabel, $business): StoreSetting {
            $now = now();

            DB::table('store_settings')->upsert(
                [
                    [
                        'singleton_key' => 1,
                        'whatsapp_number' => $digits,
                        'free_shipping_label' => $freeShippingLabel,
                        'created_at' => $now,
                        'updated_at' => $now,
                        ...$business,
                    ],
                ],
                ['singleton_key'],
                ['whatsapp_number', 'free_shipping_label', 'updated_at', ...array_keys($business)],
            );

            StorefrontLayoutComposer::invalidateSettingsCacheAfterCommit();

            return StoreSetting::query()
                ->useWritePdo()
                ->where('singleton_key', 1)
                ->firstOrFail();
        }, attempts: 3);
    }
}
