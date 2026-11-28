<?php

namespace App\Http\Requests\Checkout;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
{
    /**
     * UFs oficiais do Brasil.
     *
     * @var list<string>
     */
    private const BRAZILIAN_STATES = [
        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO',
        'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI',
        'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawPhoneDigits = preg_replace('/\D+/', '', (string) $this->input('customer_phone', '')) ?? '';
        if (strlen($rawPhoneDigits) === 10 || strlen($rawPhoneDigits) === 11) {
            $rawPhoneDigits = '55'.$rawPhoneDigits;
        }

        $rawZipDigits = preg_replace('/\D+/', '', (string) $this->input('shipping_zip', '')) ?? '';
        $formattedZip = strlen($rawZipDigits) === 8
            ? substr($rawZipDigits, 0, 5).'-'.substr($rawZipDigits, 5, 3)
            : trim((string) $this->input('shipping_zip', ''));

        $this->merge([
            'checkout_key' => Str::lower(trim((string) $this->input('checkout_key', ''))),
            'price_snapshot_hash' => Str::lower(trim((string) $this->input('price_snapshot_hash', ''))),
            'customer_name' => trim((string) $this->input('customer_name', '')),
            'customer_email' => Str::lower(trim((string) $this->input('customer_email', ''))),
            'customer_phone' => $rawPhoneDigits,
            'shipping_zip' => $formattedZip,
            'shipping_street' => trim((string) $this->input('shipping_street', '')),
            'shipping_number' => trim((string) $this->input('shipping_number', '')),
            'shipping_complement' => $this->filled('shipping_complement')
                ? trim((string) $this->input('shipping_complement'))
                : null,
            'shipping_neighborhood' => trim((string) $this->input('shipping_neighborhood', '')),
            'shipping_city' => trim((string) $this->input('shipping_city', '')),
            'shipping_state' => Str::upper(trim((string) $this->input('shipping_state', ''))),
            'notes' => $this->filled('notes') ? trim((string) $this->input('notes')) : null,
        ]);
    }

    /**
     * Retorna apenas campos estritamente permitidos; campos privilegiados ou monetários
     * enviados pelo cliente (`user_id`, `buyer_context`, `status`, `items`, preços, totais) são ignorados.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'checkout_key' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'price_snapshot_hash' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'confirm_prices' => ['accepted'],
            'customer_name' => ['required', 'string', 'min:3', 'max:150'],
            'customer_email' => ['required', 'string', 'email', 'max:150'],
            'customer_phone' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $digits = (string) $value;

                    // Formato esperado normalizado: 55 + DDD ([1-9]{2}) + 8 dígitos (fixo) ou 9 dígitos começando com 9 (celular)
                    if (preg_match('/^55[1-9]{2}(?:9\d{8}|[2-8]\d{7})$/', $digits) !== 1) {
                        $fail('Informe um telefone ou WhatsApp brasileiro válido com DDD.');

                        return;
                    }

                    $localSubscriber = substr($digits, 4);
                    if (count(array_unique(str_split($localSubscriber))) === 1) {
                        $fail('Informe um telefone ou WhatsApp brasileiro válido.');
                    }
                },
            ],
            'shipping_zip' => [
                'required',
                'string',
                'regex:/^\d{5}-\d{3}$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $digits = str_replace('-', '', (string) $value);
                    if (count(array_unique(str_split($digits))) === 1) {
                        $fail('Informe um CEP brasileiro válido.');
                    }
                },
            ],
            'shipping_street' => ['required', 'string', 'min:2', 'max:180'],
            'shipping_number' => ['required', 'string', 'min:1', 'max:30'],
            'shipping_complement' => ['nullable', 'string', 'max:100'],
            'shipping_neighborhood' => ['required', 'string', 'min:2', 'max:100'],
            'shipping_city' => ['required', 'string', 'min:2', 'max:100'],
            'shipping_state' => ['required', 'string', 'size:2', Rule::in(self::BRAZILIAN_STATES)],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
