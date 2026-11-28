<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => is_scalar($this->input('q')) ? trim((string) $this->input('q')) : null,
            'category_id' => is_scalar($this->input('category_id')) && $this->input('category_id') !== ''
                ? $this->input('category_id')
                : null,
            'status' => is_scalar($this->input('status')) ? trim((string) $this->input('status')) : null,
            'featured' => is_scalar($this->input('featured')) && $this->input('featured') !== ''
                ? trim((string) $this->input('featured'))
                : null,
            'trashed' => is_scalar($this->input('trashed')) ? trim((string) $this->input('trashed')) : null,
            'ordenar' => is_scalar($this->input('ordenar')) ? trim((string) $this->input('ordenar')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive'])],
            'featured' => ['nullable', 'string', Rule::in(['1', '0'])],
            'trashed' => ['nullable', 'string', Rule::in(['without', 'with', 'only'])],
            'ordenar' => ['nullable', 'string', Rule::in(['recent', 'name_asc', 'price_asc', 'price_desc'])],
        ];
    }
}
