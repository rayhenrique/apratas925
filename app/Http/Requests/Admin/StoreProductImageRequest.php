<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'alt_text' => is_scalar($this->input('alt_text')) && trim((string) $this->input('alt_text')) !== ''
                ? trim((string) $this->input('alt_text'))
                : null,
            'is_primary' => $this->has('is_primary') ? $this->boolean('is_primary') : false,
            'sort_order' => is_scalar($this->input('sort_order')) && $this->input('sort_order') !== ''
                ? $this->input('sort_order')
                : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxKb = max(1, (int) config('store.images.max_kb', 5120));

        return [
            'image' => ['required', 'file', 'mimes:jpeg,jpg,png,webp', 'max:'.$maxKb],
            'alt_text' => ['nullable', 'string', 'max:150'],
            'is_primary' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
