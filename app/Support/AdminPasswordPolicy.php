<?php

namespace App\Support;

use Closure;
use Illuminate\Validation\Rules\Password;
use RuntimeException;
use SensitiveParameter;

/**
 * Política centralizada de senha forte para contas administrativas.
 *
 * Aplicada uniformemente no seed local, CLI `app:create-admin`, cadastro/edição/promoção
 * no painel administrativo (`/admin/usuarios`) e recuperação de senha de administradores.
 */
final class AdminPasswordPolicy
{
    public const MIN_LENGTH = 12;

    /**
     * Senhas previsíveis proibidas para contas administrativas.
     *
     * @var list<string>
     */
    public const FORBIDDEN_PASSWORDS = [
        'password',
        'password123',
        'password1234',
        'admin123',
        'admin12345678',
        'admin',
        '123456',
        '12345678',
        '123456789',
        '123456789012',
        'qwerty',
        'qwerty123456',
        'apratas925',
        'apratas925123',
        'apratas',
        'changeme',
        'changeme1234',
        'root',
    ];

    /**
     * Regras de validação Laravel para senhas de administradores.
     *
     * @return list<mixed>
     */
    public static function rules(): array
    {
        return [
            Password::min(self::MIN_LENGTH)->letters()->numbers(),
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || self::isForbidden($value)) {
                    $fail('A senha administrativa é muito previsível. Escolha uma combinação forte com ao menos 12 caracteres, letras e números.');
                }
            },
        ];
    }

    public static function isForbidden(#[SensitiveParameter] string $password): bool
    {
        $normalized = mb_strtolower(trim($password), 'UTF-8');

        return in_array($normalized, self::FORBIDDEN_PASSWORDS, true);
    }

    public static function assertStrong(#[SensitiveParameter] string $password): void
    {
        $hasLetter = preg_match('/\pL/u', $password) === 1;
        $hasNumber = preg_match('/\pN/u', $password) === 1;

        if (mb_strlen($password, 'UTF-8') < self::MIN_LENGTH || ! $hasLetter || ! $hasNumber || self::isForbidden($password)) {
            throw new RuntimeException(
                'Senha administrativa inválida: informe uma senha forte com ao menos 12 caracteres, contendo letras e números, e não previsível.'
            );
        }
    }
}
