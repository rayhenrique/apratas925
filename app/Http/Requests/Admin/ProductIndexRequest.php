<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductIndexRequest extends FormRequest
{
    use NormalizesScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => $this->trimScalarOrKeepNonScalar('q', null),
            'category_id' => $this->trimScalarOrKeepNonScalar('category_id', null),
            'status' => $this->trimScalarOrKeepNonScalar('status', null),
            'featured' => $this->trimScalarOrKeepNonScalar('featured', null),
            'trashed' => $this->trimScalarOrKeepNonScalar('trashed', null),
            'ordenar' => $this->trimScalarOrKeepNonScalar('ordenar', null),
            'curated' => $this->trimScalarOrKeepNonScalar('curated', null),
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
            'curated' => ['nullable', 'string', Rule::in(['1'])],
        ];
    }
}
