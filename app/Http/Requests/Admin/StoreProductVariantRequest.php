<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $rawPrice = is_scalar($this->input('price_override'))
            ? str_replace(',', '.', trim((string) $this->input('price_override')))
            : '';

        $this->merge([
            'label' => is_scalar($this->input('label')) ? trim((string) $this->input('label')) : '',
            'sku' => is_scalar($this->input('sku')) ? Str::upper(trim((string) $this->input('sku'))) : '',
            'price_override' => $rawPrice !== '' ? $rawPrice : null,
            'stock_quantity' => is_scalar($this->input('stock_quantity')) && $this->input('stock_quantity') !== ''
                ? $this->input('stock_quantity')
                : 0,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : true,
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
