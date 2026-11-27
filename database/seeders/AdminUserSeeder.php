<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    /**
     * Senhas previsíveis proibidas para contas administrativas.
     *
     * @var array<int, string>
     */
    private const FORBIDDEN_PASSWORDS = [
        'password',
        'admin123',
        'admin',
        '123456',
        '12345678',
        '123456789',
        'qwerty',
        'apratas925',
        'apratas',
        'changeme',
        'root',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $name = trim((string) config('store.admin_seed.name', 'Administrador A. Pratas 925'));
        $email = mb_strtolower(trim((string) config('store.admin_seed.email', 'admin@apratas925.com')));
        $phone = config('store.admin_seed.phone');
        $password = (string) config('store.admin_seed.password', '');

        if ($email === '') {
            throw new RuntimeException('ADMIN_SEED_EMAIL não configurado para AdminUserSeeder.');
        }

        $existingUser = DB::table('users')->where('email', $email)->first();

        if ($existingUser !== null) {
            // Nunca redefinir senha de administrador existente nem promover cliente existente.
            return;
        }

        if ($password === '') {
            $password = Str::password(24);
        }

        self::assertStrongPassword($password);

        $now = now();

        DB::table('users')->insert([
            'name' => $name !== '' ? $name : 'Administrador A. Pratas 925',
            'email' => $email,
            'phone' => is_string($phone) && trim($phone) !== '' ? trim($phone) : null,
            'email_verified_at' => $now,
            'password' => Hash::make($password),
            'role' => 'admin',
            'remember_token' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public static function assertStrongPassword(string $password): void
    {
        $normalized = mb_strtolower(trim($password));

        if (mb_strlen($password) < 12 || in_array($normalized, self::FORBIDDEN_PASSWORDS, true)) {
            throw new RuntimeException(
                'Senha administrativa inválida: informe uma senha forte com ao menos 12 caracteres e não previsível.'
            );
        }
    }
}
