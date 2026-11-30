<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalizesScalarInput;
use App\Models\User;
use App\Support\AdminPasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class ResetPasswordRequest extends FormRequest
{
    use NormalizesScalarInput;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge([
                'email' => $this->mapScalarString('email', Str::lower(...)),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:150'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $email = $this->input('email');
            $token = $this->input('token');
            $password = $this->input('password');

            if (! is_string($email) || ! is_string($token) || ! is_string($password)) {
                return;
            }

            $user = User::query()->where('email', $email)->first();

            // Aplica política forte administrativa apenas quando o token é válido para evitar enumeração de contas admin.
            if (! $user instanceof User || ! $user->isAdmin() || ! PasswordBroker::tokenExists($user, $token)) {
                return;
            }

            $adminPasswordValidator = ValidatorFacade::make(
                ['password' => $password],
                ['password' => ['required', 'string', ...AdminPasswordPolicy::rules()]],
                [
                    'password.min' => 'A senha administrativa deve conter ao menos 12 caracteres, com letras e números.',
                ]
            );

            if ($adminPasswordValidator->fails()) {
                foreach ($adminPasswordValidator->errors()->get('password') as $message) {
                    $validator->errors()->add('password', $message);
                }
            }
        });
    }
}
