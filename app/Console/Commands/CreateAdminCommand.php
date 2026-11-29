<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;
use SensitiveParameter;

/**
 * Provisiona de forma segura e exclusivamente interativa via CLI uma nova conta administrativa,
 * compatível com produção (onde o AdminUserSeeder permanece propositalmente bloqueado).
 */
class CreateAdminCommand extends Command
{
    /**
     * Sem argumentos ou opções de senha/credenciais para impedir exposição em histórico de shell ou lista de processos.
     *
     * @var string
     */
    protected $signature = 'app:create-admin';

    /**
     * @var string
     */
    protected $description = 'Cria interativamente um novo usuário administrador com validação forte e sem sobrescrever contas existentes.';

    public function handle(): int
    {
        if (! $this->laravel->runningInConsole()) {
            $this->error('Este comando pode ser executado exclusivamente via CLI.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Nome completo do administrador'));
        $email = mb_strtolower(trim((string) $this->ask('E-mail do administrador')));

        $identityValidator = Validator::make(
            ['name' => $name, 'email' => $email],
            [
                'name' => ['required', 'string', 'min:2', 'max:120'],
                'email' => ['required', 'string', 'email:rfc', 'max:150'],
            ],
            [
                'name.required' => 'Informe o nome completo do administrador.',
                'name.min' => 'O nome deve ter ao menos 2 caracteres.',
                'name.max' => 'O nome deve ter no máximo 120 caracteres.',
                'email.required' => 'Informe o endereço de e-mail.',
                'email.email' => 'Informe um endereço de e-mail válido.',
                'email.max' => 'O e-mail deve ter no máximo 150 caracteres.',
            ]
        );

        if ($identityValidator->fails()) {
            foreach ($identityValidator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('Já existe um usuário cadastrado com este e-mail. Por segurança, contas existentes nunca são sobrescritas nem promovidas implicitamente.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Senha do administrador (mínimo 12 caracteres, com letras e números)');
        $confirmation = (string) $this->secret('Confirme a senha do administrador');

        if (! $this->validatePasswords($password, $confirmation)) {
            return self::FAILURE;
        }

        try {
            $admin = $this->persistAdmin($name, $email, $password);
        } catch (UniqueConstraintViolationException) {
            $this->error('Já existe um usuário cadastrado com este e-mail.');

            return self::FAILURE;
        }

        $this->info("Administrador [{$admin->email}] criado com sucesso (ID #{$admin->id}).");

        return self::SUCCESS;
    }

    private function validatePasswords(
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $confirmation,
    ): bool {
        if (! hash_equals($password, $confirmation)) {
            $this->error('A confirmação de senha não confere.');

            return false;
        }

        try {
            AdminUserSeeder::assertStrongPassword($password);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return false;
        }

        $passwordValidator = Validator::make(
            ['password' => $password],
            ['password' => ['required', 'string', Password::min(12)->letters()->numbers()]],
            [
                'password.min' => 'A senha administrativa deve conter ao menos 12 caracteres.',
            ]
        );

        if ($passwordValidator->fails()) {
            foreach ($passwordValidator->errors()->all() as $message) {
                $this->error($message);
            }

            return false;
        }

        return true;
    }

    private function persistAdmin(
        string $name,
        string $email,
        #[SensitiveParameter] string $password,
    ): User {
        return DB::transaction(function () use ($name, $email, $password): User {
            $alreadyExists = User::query()
                ->useWritePdo()
                ->where('email', $email)
                ->lockForUpdate()
                ->exists();

            if ($alreadyExists) {
                throw new UniqueConstraintViolationException('mysql', 'insert into users', [], new RuntimeException('Duplicate email'));
            }

            $user = new User([
                'name' => $name,
                'email' => $email,
                'phone' => null,
                'password' => Hash::make($password),
            ]);

            $user->forceFill([
                'role' => UserRole::Admin,
                'email_verified_at' => now(),
            ])->save();

            return $user;
        }, attempts: 3);
    }
}
