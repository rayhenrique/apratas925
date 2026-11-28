<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryIndexRequest extends FormRequest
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
            'status' => $this->trimScalarOrKeepNonScalar('status', null),
            'trashed' => $this->trimScalarOrKeepNonScalar('trashed', null),
            'ordenar' => $this->trimScalarOrKeepNonScalar('ordenar', null),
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
