<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderTrackingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'tracking_code' => is_scalar($this->input('tracking_code')) && trim((string) $this->input('tracking_code')) !== ''
                ? trim((string) $this->input('tracking_code'))
                : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'tracking_code' => ['nullable', 'string', 'max:80'],
        ];
    }
}
