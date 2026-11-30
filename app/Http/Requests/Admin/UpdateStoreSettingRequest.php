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
            'business_details' => ['sometimes', 'array:trade_name,owner,email,street,number,district,city,state,postal_code,country,cnpj'],
            'business_details.trade_name' => ['nullable', 'string', 'max:120'],
            'business_details.owner' => ['nullable', 'string', 'max:120'],
            'business_details.email' => ['nullable', 'email', 'max:254'],
            'business_details.street' => ['nullable', 'string', 'max:160'],
            'business_details.number' => ['nullable', 'string', 'max:20'],
            'business_details.district' => ['nullable', 'string', 'max:100'],
            'business_details.city' => ['nullable', 'string', 'max:100'],
            'business_details.state' => ['nullable', 'string', 'regex:/^(?:AC|AL|AP|AM|BA|CE|DF|ES|GO|MA|MT|MS|MG|PA|PB|PR|PE|PI|RJ|RN|RS|RO|RR|SC|SP|SE|TO)$/iD'],
            'business_details.postal_code' => ['nullable', 'string', 'regex:/^\d{5}-?\d{3}$/D'],
            'business_details.country' => ['nullable', 'string', 'max:80'],
            'business_details.cnpj' => ['nullable', 'string', 'regex:~^(?:[A-Z0-9]{12}\d{2}|[A-Z0-9]{2}\.[A-Z0-9]{3}\.[A-Z0-9]{3}/[A-Z0-9]{4}-\d{2})$~iD'],
        ];
    }

    public function messages(): array
    {
        return [
            'business_details.state.regex' => 'Informe uma UF brasileira válida, com duas letras.',
            'business_details.postal_code.regex' => 'Informe um CEP com oito dígitos.',
            'business_details.cnpj.regex' => 'Informe um CNPJ com 14 posições, com ou sem pontuação.',
        ];
    }
}
