<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreProductVariantRequest extends FormRequest
{
    use NormalizesScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'label' => $this->trimScalarOrKeepNonScalar('label'),
            'sku' => $this->mapScalarString('sku', Str::upper(...)),
            'price_override' => $this->mapScalarString(
                'price_override',
                static fn (string $v): string => str_replace(',', '.', $v),
                null
            ),
            'stock_quantity' => $this->trimScalarOrKeepNonScalar('stock_quantity', '0'),
            'is_active' => $this->normalizeBooleanInput('is_active', true),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'min:1', 'max:80'],
            'sku' => ['required', 'string', 'min:2', 'max:80', 'regex:/^[A-Z0-9._-]+$/', Rule::unique('product_variants', 'sku')],
            'price_override' => ['nullable', 'string', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/'],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
