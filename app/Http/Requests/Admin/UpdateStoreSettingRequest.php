<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use Closure;
use Database\Seeders\StoreSettingSeeder;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStoreSettingRequest extends FormRequest
{
    use NormalizesScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'whatsapp_number' => $this->mapScalarString(
                'whatsapp_number',
                static fn (string $v): string => preg_replace('/\D+/', '', $v) ?? ''
            ),
            'free_shipping_label' => $this->trimScalarOrKeepNonScalar('free_shipping_label'),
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
                    if (! is_string($value)) {
                        $fail('Informe um número brasileiro de WhatsApp válido com DDI 55 e DDD.');

                        return;
                    }

                    if (preg_match('/^55[1-9]{2}(?:9\d{8}|[2-8]\d{7})$/', $value) !== 1) {
                        $fail('Informe um número brasileiro de WhatsApp válido com DDI 55 e DDD (ex.: 5511987654321).');

                        return;
                    }

                    if (app()->environment('production') && StoreSettingSeeder::isPlaceholderWhatsapp($value)) {
                        $fail('Números de WhatsApp fictícios ou placeholder são bloqueados em produção.');
                    }
                },
            ],
            'free_shipping_label' => ['required', 'string', 'min:3', 'max:100'],
        ];
    }
}
