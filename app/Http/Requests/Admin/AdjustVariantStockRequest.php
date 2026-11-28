<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustVariantStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'direction' => is_scalar($this->input('direction')) ? trim((string) $this->input('direction')) : '',
            'quantity' => is_scalar($this->input('quantity')) ? $this->input('quantity') : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'direction' => ['required', 'string', Rule::in(['increment', 'decrement'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
