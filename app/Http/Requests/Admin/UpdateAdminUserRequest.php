<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Http\Requests\Concerns\NormalizesScalarInput;
use App\Models\User;
use App\Support\AdminPasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateAdminUserRequest extends FormRequest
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
        /** @var User $targetUser */
        $targetUser = $this->route('user');
        $requestedRole = is_string($this->input('role')) ? $this->input('role') : $targetUser->role->value;
        $requestedEmail = is_string($this->input('email')) ? $this->input('email') : $targetUser->email;
        $rawPassword = $this->input('password');
        $hasPassword = is_string($rawPassword) && $rawPassword !== '';

        $isPromotionToAdmin = $targetUser->isCustomer() && $requestedRole === UserRole::Admin->value;
        $isRoleChange = $targetUser->role->value !== $requestedRole;
        $isAdminEmailChange = $targetUser->isAdmin() && $targetUser->email !== $requestedEmail;
        $isTargetAdminAfter = $requestedRole === UserRole::Admin->value;
        $isSensitiveChange = $isRoleChange || $hasPassword || $isAdminEmailChange;

        if ($isPromotionToAdmin) {
            $passwordRules = ['required', 'string', 'confirmed', ...AdminPasswordPolicy::rules()];
        } elseif ($hasPassword) {
            $passwordRules = $isTargetAdminAfter
                ? ['nullable', 'string', 'confirmed', ...AdminPasswordPolicy::rules()]
                : ['nullable', 'string', 'confirmed', Password::defaults()];
        } else {
            $passwordRules = ['nullable', 'string', 'confirmed'];
        }

        $currentPasswordRules = $isSensitiveChange
            ? ['required', 'string', 'current_password:web']
            : ['nullable', 'string'];

        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($targetUser->id),
            ],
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
        /** @var User|null $targetUser */
        $targetUser = $this->route('user');
        $requestedRole = is_string($this->input('role')) ? $this->input('role') : $targetUser?->role->value;
        $isPromotionToAdmin = $targetUser instanceof User && $targetUser->isCustomer() && $requestedRole === UserRole::Admin->value;

        return [
            'email.unique' => 'Já existe outro usuário cadastrado com este e-mail.',
            'password.required' => $isPromotionToAdmin
                ? 'Ao promover um cliente para administrador, defina uma nova senha forte com ao menos 12 caracteres, letras e números.'
                : 'Informe uma nova senha válida.',
            'password.min' => $requestedRole === UserRole::Admin->value
                ? 'A senha administrativa deve conter ao menos 12 caracteres, com letras e números.'
                : 'A senha deve conter ao menos 8 caracteres, com letras e números.',
            'current_password.required' => 'Confirme sua senha atual de administrador para aplicar alterações de perfil, senha ou e-mail administrativo.',
            'current_password.current_password' => 'A senha atual do administrador está incorreta.',
        ];
    }
}
