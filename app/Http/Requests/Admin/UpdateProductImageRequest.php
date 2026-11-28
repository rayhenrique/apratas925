<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductImageRequest extends FormRequest
{
    use NormalizesScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $payload = [];

        if ($this->exists('alt_text')) {
            $payload['alt_text'] = $this->trimScalarOrKeepNonScalar('alt_text', null);
        }

        if ($this->exists('is_primary')) {
            $payload['is_primary'] = $this->normalizeBooleanInput('is_primary', false);
        }

        if ($this->exists('sort_order')) {
            $normalizedOrder = $this->trimScalarOrKeepNonScalar('sort_order', null);
            if ($normalizedOrder !== null) {
                $payload['sort_order'] = $normalizedOrder;
            } else {
                $this->request->remove('sort_order');
            }
        }

        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxKb = max(1, (int) config('store.images.max_kb', 5120));

        return [
            'image' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp', 'max:'.$maxKb],
            'alt_text' => ['nullable', 'string', 'max:150'],
            'is_primary' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
