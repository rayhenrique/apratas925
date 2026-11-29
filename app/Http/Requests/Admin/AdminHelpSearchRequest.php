<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use Illuminate\Foundation\Http\FormRequest;

class AdminHelpSearchRequest extends FormRequest
{
    use NormalizesScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => $this->trimScalarOrKeepNonScalar('q', ''),
            'assunto' => $this->mapScalarString('assunto', static fn (string $v): string => mb_strtolower($v, 'UTF-8'), ''),
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'assunto' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
        ];
    }
}
