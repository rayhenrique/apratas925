<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use App\Http\Requests\Concerns\ValidatesProductImageBatch;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    use NormalizesScalarInput, ValidatesProductImageBatch;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->trimScalarOrKeepNonScalar('name');
        $rawSlug = $this->input('slug');

        if ($rawSlug === null || (is_scalar($rawSlug) && trim((string) $rawSlug) === '')) {
            $slug = is_string($name) ? Str::slug($name) : '';
        } elseif (is_scalar($rawSlug)) {
            $slug = Str::slug(trim((string) $rawSlug));
        } else {
            $slug = $rawSlug;
        }

        $this->merge([
            'category_id' => $this->trimScalarOrKeepNonScalar('category_id', null),
            'name' => $name,
            'slug' => $slug,
            'short_description' => $this->trimScalarOrKeepNonScalar('short_description', null),
            'description' => $this->trimScalarOrKeepNonScalar('description', null),
            'material_purity' => $this->trimScalarOrKeepNonScalar('material_purity', '925'),
            'base_price' => $this->mapScalarString('base_price', static fn (string $v): string => str_replace(',', '.', $v)),
            'is_active' => $this->normalizeBooleanInput('is_active', false),
            'is_featured' => $this->normalizeBooleanInput('is_featured', false),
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
            ...$this->productImageRules(),
        ];
    }
}
