<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VariantIndexRequest extends FormRequest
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
            'product_id' => $this->trimScalarOrKeepNonScalar('product_id', null),
            'status' => $this->trimScalarOrKeepNonScalar('status', null),
            'stock' => $this->trimScalarOrKeepNonScalar('stock', null),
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
            'q' => ['nullable', 'string', 'max:120'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive'])],
            'stock' => ['nullable', 'string', Rule::in(['low', 'out', 'in_stock'])],
            'trashed' => ['nullable', 'string', Rule::in(['without', 'with', 'only'])],
            'ordenar' => ['nullable', 'string', Rule::in(['stock_asc', 'sku_asc', 'recent'])],
        ];
    }
}
