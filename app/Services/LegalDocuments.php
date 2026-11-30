<?php

namespace App\Services;

use App\Models\StoreSetting;
use App\View\Composers\StorefrontLayoutComposer;
use Illuminate\Validation\Rule;

class LegalDocuments
{
    public const VERSION = '1.0';

    public const UPDATED = '2026-11-30';

    public const PAGES = [
        'termos-de-uso' => ['Termos de Uso', 'Conheça as condições de compra e uso da A. Pratas 925.'],
        'politica-de-privacidade' => ['Política de Privacidade', 'Saiba como a loja trata seus dados e como exercer seus direitos.'],
        'politica-de-cookies' => ['Política de Cookies', 'Entenda os cookies usados na navegação, na conta e na sacola.'],
        'trocas-e-devolucoes' => ['Trocas e Devoluções', 'Veja como solicitar arrependimento, troca, devolução ou atendimento por defeito.'],
        'politica-de-entrega' => ['Política de Entrega', 'Saiba como a loja confirma o endereço, o envio e o acompanhamento de pedidos.'],
        'contato' => ['Contato', 'Fale com a A. Pratas 925 sobre pedidos, atendimento e privacidade.'],
        'sobre' => ['Sobre a A. Pratas 925', 'Conheça nossa loja de joias em prata 925 e nosso atendimento pelo WhatsApp.'],
    ];

    /** @return array<string, string> */
    public static function supplier(?StoreSetting $settings = null): array
    {
        $settings ??= app(StorefrontLayoutComposer::class)->resolveStoreSettings();

        return array_filter($settings->business_details ?? [], static fn (mixed $value): bool => is_string($value) && trim($value) !== '');
    }

    public static function published(): bool
    {
        if (! config('legal.approved')) {
            return false;
        }

        $supplier = self::supplier();

        return isset(
            $supplier['trade_name'], $supplier['owner'], $supplier['email'], $supplier['street'], $supplier['number'],
            $supplier['district'], $supplier['city'], $supplier['state'], $supplier['postal_code'], $supplier['country'],
        );
    }

    /** @return array<string, mixed> */
    public static function organizationData(StoreSetting $settings, ?string $whatsappUrl): array
    {
        $supplier = self::supplier($settings);
        $street = implode(', ', array_filter([$supplier['street'] ?? null, $supplier['number'] ?? null], static fn (?string $value): bool => $value !== null));
        $address = array_filter([
            'streetAddress' => implode(' · ', array_filter([$street, $supplier['district'] ?? null])),
            'addressLocality' => $supplier['city'] ?? null,
            'addressRegion' => $supplier['state'] ?? null,
            'postalCode' => $supplier['postal_code'] ?? null,
            'addressCountry' => $supplier['country'] ?? null,
        ]);

        return array_filter([
            'name' => $supplier['trade_name'] ?? null,
            'email' => $supplier['email'] ?? null,
            'taxID' => $supplier['cnpj'] ?? null,
            'telephone' => $whatsappUrl !== null ? '+'.preg_replace('/\D+/', '', (string) $settings->whatsapp_number) : null,
            'address' => $address === [] ? null : ['@type' => 'PostalAddress', ...$address],
        ]);
    }

    public static function acceptanceRules(): array
    {
        if (! self::published()) {
            return [];
        }

        return [
            'terms_version' => ['required', Rule::in([self::VERSION])],
            'privacy_version' => ['required', Rule::in([self::VERSION])],
            'accept_terms' => ['required', 'accepted'],
            'acknowledge_privacy' => ['required', 'accepted'],
        ];
    }

    public static function acceptanceRecord(array $validated): array
    {
        if (! isset($validated['terms_version'], $validated['privacy_version'])) {
            return [];
        }

        $now = now();

        return [
            'terms_version' => $validated['terms_version'],
            'terms_accepted_at' => $now,
            'privacy_version' => $validated['privacy_version'],
            'privacy_acknowledged_at' => $now,
        ];
    }
}
