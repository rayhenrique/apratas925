<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustVariantStockRequest extends FormRequest
{
    use NormalizesScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'direction' => $this->trimScalarOrKeepNonScalar('direction'),
            'quantity' => $this->trimScalarOrKeepNonScalar('quantity', null),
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
