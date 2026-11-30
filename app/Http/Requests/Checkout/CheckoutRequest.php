<?php

namespace App\Http\Requests\Checkout;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use App\Services\LegalDocuments;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
{
    use NormalizesScalarInput;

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
        $rawPhone = $this->input('customer_phone');
        if (is_scalar($rawPhone)) {
            $phoneDigits = preg_replace('/\D+/', '', (string) $rawPhone) ?? '';
            if (strlen($phoneDigits) === 10 || strlen($phoneDigits) === 11) {
                $phoneDigits = '55'.$phoneDigits;
            }
            $normalizedPhone = $phoneDigits;
        } else {
            $normalizedPhone = $rawPhone ?? '';
        }

        $rawZip = $this->input('shipping_zip');
        if (is_scalar($rawZip)) {
            $zipDigits = preg_replace('/\D+/', '', (string) $rawZip) ?? '';
            $normalizedZip = strlen($zipDigits) === 8
                ? substr($zipDigits, 0, 5).'-'.substr($zipDigits, 5, 3)
                : trim((string) $rawZip);
        } else {
            $normalizedZip = $rawZip ?? '';
        }

        $this->merge([
            'checkout_key' => $this->mapScalarString('checkout_key', Str::lower(...)),
            'price_snapshot_hash' => $this->mapScalarString('price_snapshot_hash', Str::lower(...)),
            'customer_name' => $this->trimScalarOrKeepNonScalar('customer_name'),
            'customer_email' => $this->mapScalarString('customer_email', Str::lower(...)),
            'customer_phone' => $normalizedPhone,
            'shipping_zip' => $normalizedZip,
            'shipping_street' => $this->trimScalarOrKeepNonScalar('shipping_street'),
            'shipping_number' => $this->trimScalarOrKeepNonScalar('shipping_number'),
            'shipping_complement' => $this->trimScalarOrKeepNonScalar('shipping_complement', null),
            'shipping_neighborhood' => $this->trimScalarOrKeepNonScalar('shipping_neighborhood'),
            'shipping_city' => $this->trimScalarOrKeepNonScalar('shipping_city'),
            'shipping_state' => $this->mapScalarString('shipping_state', Str::upper(...)),
            'notes' => $this->trimScalarOrKeepNonScalar('notes', null),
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
                    if (! is_string($value)) {
                        $fail('Informe um telefone ou WhatsApp brasileiro válido com DDD.');

                        return;
                    }

                    if (preg_match('/^55[1-9]{2}(?:9\d{8}|[2-8]\d{7})$/', $value) !== 1) {
                        $fail('Informe um telefone ou WhatsApp brasileiro válido com DDD.');

                        return;
                    }

                    $localSubscriber = substr($value, 4);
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
                    if (! is_string($value)) {
                        $fail('Informe um CEP brasileiro válido.');

                        return;
                    }

                    $digits = str_replace('-', '', $value);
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
            ...LegalDocuments::acceptanceRules(),
        ];
    }
}
