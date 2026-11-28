<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use App\Models\ProductVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProductVariantRequest extends FormRequest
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
            'is_active' => $this->normalizeBooleanInput('is_active', false),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var ProductVariant|null $variant */
        $variant = $this->route('variant');

        return [
            'label' => ['required', 'string', 'min:1', 'max:80'],
            'sku' => [
                'required',
                'string',
                'min:2',
                'max:80',
                'regex:/^[A-Z0-9._-]+$/',
                Rule::unique('product_variants', 'sku')->ignore($variant?->id),
            ],
            'price_override' => ['nullable', 'string', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
