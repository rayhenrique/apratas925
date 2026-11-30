<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Http\Requests\Concerns\NormalizesScalarInput;
use App\Support\AdminPasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreAdminUserRequest extends FormRequest
{
    use NormalizesScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => $this->trimScalarOrKeepNonScalar('name', ''),
            'email' => $this->mapScalarString('email', Str::lower(...), ''),
            'phone' => $this->trimScalarOrKeepNonScalar('phone', null),
            'role' => $this->mapScalarString('role', Str::lower(...), ''),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $isCreatingAdmin = $this->input('role') === UserRole::Admin->value;

        $passwordRules = $isCreatingAdmin
            ? ['required', 'string', 'confirmed', ...AdminPasswordPolicy::rules()]
            : ['required', 'string', 'confirmed', Password::defaults()];

        $currentPasswordRules = $isCreatingAdmin
            ? ['required', 'string', 'current_password:web']
            : ['nullable', 'string'];

        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:20'],
            'role' => ['required', 'string', Rule::in(array_map(static fn (UserRole $r): string => $r->value, UserRole::cases()))],
            'password' => $passwordRules,
            'current_password' => $currentPasswordRules,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Já existe um usuário cadastrado com este e-mail.',
            'password.min' => $this->input('role') === UserRole::Admin->value
                ? 'A senha administrativa deve conter ao menos 12 caracteres, com letras e números.'
                : 'A senha deve conter ao menos 8 caracteres, com letras e números.',
            'current_password.required' => 'Confirme sua senha atual de administrador para cadastrar uma nova conta administrativa.',
            'current_password.current_password' => 'A senha atual do administrador está incorreta.',
        ];
    }
}
