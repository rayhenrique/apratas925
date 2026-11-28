<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => is_scalar($this->input('q')) ? trim((string) $this->input('q')) : null,
            'status' => is_scalar($this->input('status')) ? trim((string) $this->input('status')) : null,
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
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive'])],
            'trashed' => ['nullable', 'string', Rule::in(['without', 'with', 'only'])],
            'ordenar' => ['nullable', 'string', Rule::in(['sort_order', 'name_asc', 'recent'])],
        ];
    }
}
