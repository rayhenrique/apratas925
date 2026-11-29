<?php

namespace Database\Seeders;

use App\View\Composers\StorefrontLayoutComposer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StoreSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rawWhatsapp = (string) config('store.whatsapp_number', '');
        $whatsappNumber = preg_replace('/\D+/', '', $rawWhatsapp) ?? '';
        $freeShippingLabel = trim((string) config(
            'store.free_shipping_label',
            'Frete Grátis para Todo o Brasil'
        ));

        if ($whatsappNumber === '') {
            $whatsappNumber = '5500000000000';
        }

        if (app()->isProduction() && self::isPlaceholderWhatsapp($whatsappNumber)) {
            throw new RuntimeException(
                'Número de WhatsApp fictício ou inválido bloqueado em ambiente de produção.'
            );
        }

        // store_settings é a fonte de verdade em runtime: nunca sobrescrever registro existente.
        if (DB::table('store_settings')->exists()) {
            return;
        }

        $now = now();

        DB::table('store_settings')->insertOrIgnore([
            'singleton_key' => 1,
            'whatsapp_number' => $whatsappNumber,
            'free_shipping_label' => $freeShippingLabel !== ''
                ? $freeShippingLabel
                : 'Frete Grátis para Todo o Brasil',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        StorefrontLayoutComposer::invalidateSettingsCacheAfterCommit();
    }

    public static function isPlaceholderWhatsapp(string $number): bool
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';

        if ($digits === '' || strlen($digits) < 10 || strlen($digits) > 15) {
            return true;
        }

        $placeholders = config('store.placeholder_whatsapp_numbers', []);
        if (in_array($digits, $placeholders, true)) {
            return true;
        }

        if (str_contains($digits, '0000000')) {
            return true;
        }

        // Rejeita números com todos os dígitos repetidos após DDI (ex.: 5599999999999).
        $localPart = substr($digits, 2);

        return $localPart !== '' && count(array_unique(str_split($localPart))) === 1;
    }
}
