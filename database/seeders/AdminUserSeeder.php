<?php

namespace Database\Seeders;

use App\Support\AdminPasswordPolicy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use SensitiveParameter;

class AdminUserSeeder extends Seeder
{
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

    public static function assertStrongPassword(#[SensitiveParameter] string $password): void
    {
        AdminPasswordPolicy::assertStrong($password);
    }
}
