<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use App\Services\LegalDocuments;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    use NormalizesScalarInput;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => $this->trimScalarOrKeepNonScalar('name'),
            'email' => $this->mapScalarString('email', Str::lower(...)),
            'phone' => $this->trimScalarOrKeepNonScalar('phone', null),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            ...LegalDocuments::acceptanceRules(),
        ];
    }
}
