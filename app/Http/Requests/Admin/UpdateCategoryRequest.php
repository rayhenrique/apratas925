<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $name = is_scalar($this->input('name')) ? trim((string) $this->input('name')) : '';
        $rawSlug = is_scalar($this->input('slug')) ? trim((string) $this->input('slug')) : '';

        $this->merge([
            'name' => $name,
            'slug' => Str::slug($rawSlug !== '' ? $rawSlug : $name),
            'description' => is_scalar($this->input('description')) && trim((string) $this->input('description')) !== ''
                ? trim((string) $this->input('description'))
                : null,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : false,
            'sort_order' => is_scalar($this->input('sort_order')) && $this->input('sort_order') !== ''
                ? $this->input('sort_order')
                : 0,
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
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
