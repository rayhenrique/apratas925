<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $name = is_scalar($this->input('name')) ? trim((string) $this->input('name')) : '';
        $rawSlug = is_scalar($this->input('slug')) ? trim((string) $this->input('slug')) : '';
        $rawPrice = is_scalar($this->input('base_price'))
            ? str_replace(',', '.', trim((string) $this->input('base_price')))
            : '';

        $this->merge([
            'category_id' => is_scalar($this->input('category_id')) ? $this->input('category_id') : null,
            'name' => $name,
            'slug' => Str::slug($rawSlug !== '' ? $rawSlug : $name),
            'short_description' => is_scalar($this->input('short_description')) && trim((string) $this->input('short_description')) !== ''
                ? trim((string) $this->input('short_description'))
                : null,
            'description' => is_scalar($this->input('description')) && trim((string) $this->input('description')) !== ''
                ? trim((string) $this->input('description'))
                : null,
            'material_purity' => is_scalar($this->input('material_purity')) && trim((string) $this->input('material_purity')) !== ''
                ? trim((string) $this->input('material_purity'))
                : '925',
            'base_price' => $rawPrice,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : false,
            'is_featured' => $this->has('is_featured') ? $this->boolean('is_featured') : false,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'slug' => [
                'required',
                'string',
                'min:2',
                'max:170',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('products', 'slug')->ignore($product?->id),
            ],
            'short_description' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'material_purity' => ['required', 'string', 'max:30'],
            'base_price' => ['required', 'string', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/'],
            'is_active' => ['required', 'boolean'],
            'is_featured' => ['required', 'boolean'],
        ];
    }
}
