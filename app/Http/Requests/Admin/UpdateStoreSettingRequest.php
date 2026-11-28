<?php

namespace App\Http\Requests\Admin;

use Closure;
use Database\Seeders\StoreSettingSeeder;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStoreSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $rawNumber = is_scalar($this->input('whatsapp_number'))
            ? (string) $this->input('whatsapp_number')
            : '';
        $digits = preg_replace('/\D+/', '', $rawNumber) ?? '';

        $this->merge([
            'whatsapp_number' => $digits,
            'free_shipping_label' => is_scalar($this->input('free_shipping_label'))
                ? trim((string) $this->input('free_shipping_label'))
                : '',
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'whatsapp_number' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $digits = (string) $value;

                    if (preg_match('/^55[1-9]{2}(?:9\d{8}|[2-8]\d{7})$/', $digits) !== 1) {
                        $fail('Informe um número brasileiro de WhatsApp válido com DDI 55 e DDD (ex.: 5511987654321).');

                        return;
                    }

                    if (app()->environment('production') && StoreSettingSeeder::isPlaceholderWhatsapp($digits)) {
                        $fail('Números de WhatsApp fictícios ou placeholder são bloqueados em produção.');
                    }
                },
            ],
            'free_shipping_label' => ['required', 'string', 'min:3', 'max:100'],
        ];
    }
}
