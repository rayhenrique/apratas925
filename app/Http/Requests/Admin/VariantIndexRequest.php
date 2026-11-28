<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VariantIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => is_scalar($this->input('q')) ? trim((string) $this->input('q')) : null,
            'product_id' => is_scalar($this->input('product_id')) && $this->input('product_id') !== ''
                ? $this->input('product_id')
                : null,
            'status' => is_scalar($this->input('status')) ? trim((string) $this->input('status')) : null,
            'stock' => is_scalar($this->input('stock')) ? trim((string) $this->input('stock')) : null,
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
            'product_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive'])],
            'stock' => ['nullable', 'string', Rule::in(['low', 'out', 'in_stock'])],
            'trashed' => ['nullable', 'string', Rule::in(['without', 'with', 'only'])],
            'ordenar' => ['nullable', 'string', Rule::in(['stock_asc', 'sku_asc', 'recent'])],
        ];
    }
}
