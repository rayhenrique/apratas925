<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    use NormalizesScalarInput;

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
            'name' => $name,
            'slug' => $slug,
            'description' => $this->trimScalarOrKeepNonScalar('description', null),
            'is_active' => $this->normalizeBooleanInput('is_active', false),
            'sort_order' => $this->trimScalarOrKeepNonScalar('sort_order', '0'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Category|null $category */
        $category = $this->route('category');

        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'slug' => [
                'required',
                'string',
                'min:2',
                'max:120',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('categories', 'slug')->ignore($category?->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'cover' => ['nullable', 'file', 'max:'.config('store.images.max_kb', 5120)],
            'remove_cover' => ['sometimes', 'boolean', 'prohibits:cover'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
