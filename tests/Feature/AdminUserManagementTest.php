<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Exceptions\Admin\AdminDomainException;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\AdminUserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_PASSWORD = 'AdminForte#9250';

    public function test_authorization_and_sensitive_headers_on_admin_user_routes(): void
    {
        $target = User::factory()->create();

        // Visitante redireciona para /login
        $this->get(route('admin.users.index'))->assertRedirect('/login');
        $this->get(route('admin.users.create'))->assertRedirect('/login');
        $this->post(route('admin.users.store'), [])->assertRedirect('/login');
        $this->get(route('admin.users.show', $target))->assertRedirect('/login');
        $this->get(route('admin.users.edit', $target))->assertRedirect('/login');
        $this->put(route('admin.users.update', $target), [])->assertRedirect('/login');
        $this->delete(route('admin.users.destroy', $target), [])->assertRedirect('/login');

        // Cliente autenticado recebe 403 em todas as rotas administrativas de usuários
        $customer = User::factory()->create(['role' => UserRole::Customer]);
        $this->actingAs($customer)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.users.create'))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.users.store'), [])->assertForbidden();
        $this->actingAs($customer)->get(route('admin.users.show', $target))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.users.edit', $target))->assertForbidden();
        $this->actingAs($customer)->put(route('admin.users.update', $target), [])->assertForbidden();
        $this->actingAs($customer)->delete(route('admin.users.destroy', $target), [])->assertForbidden();

        // Administrador acessa com headers sensíveis (no-store, no-referrer, noindex)
        $admin = $this->createAdmin();
        $response = $this->actingAs($admin)->get(route('admin.users.index'));
        $response->assertOk();
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $response->assertSeeText('Usuários');
    }

    public function test_index_filters_search_sorting_and_rejects_non_scalar_queries(): void
    {
        $admin = $this->createAdmin('Gestora Principal', 'gestora@apratas925.test');
        $alice = User::factory()->unverified()->create([
            'name' => 'Alice Silveira',
            'email' => 'alice@cliente.test',
            'phone' => '(11) 98765-4321',
            'role' => UserRole::Customer,
        ]);
        User::factory()->create([
            'name' => 'Bruno Prado',
            'email' => 'bruno@cliente.test',
            'phone' => '(21) 91111-2222',
            'role' => UserRole::Customer,
        ]);

        // Busca por telefone
        $byPhone = $this->actingAs($admin)->get(route('admin.users.index', ['q' => '98765-4321']));
        $byPhone->assertOk();
        $byPhone->assertSeeText('Alice Silveira');
        $byPhone->assertDontSeeText('Bruno Prado');

        // Filtro por role=admin
        $onlyAdmins = $this->actingAs($admin)->get(route('admin.users.index', ['role' => 'admin']));
        $onlyAdmins->assertOk();
        $onlyAdmins->assertSeeText('Gestora Principal');
        $onlyAdmins->assertDontSeeText('Alice Silveira');

        // Ordenação por nome A-Z
        $sorted = $this->actingAs($admin)->get(route('admin.users.index', ['ordenar' => 'name_asc']));
        $sorted->assertOk();
        $sorted->assertSeeTextInOrder(['Alice Silveira', 'Bruno Prado', 'Gestora Principal']);

        // Payload não escalar rejeitado sem HTTP 500
        $nonScalar = $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->get('/admin/usuarios?q[]=invalido');
        $nonScalar->assertRedirect(route('admin.users.index'));
        $nonScalar->assertSessionHasErrors(['q']);

        // Detalhes do usuário
        $show = $this->actingAs($admin)->get(route('admin.users.show', $alice));
        $show->assertOk();
        $show->assertSeeText('Alice Silveira');
        $show->assertSeeText('alice@cliente.test');
        $show->assertSeeText('Não verificado');
        $show->assertSeeText('Não registrado');
    }

    public function test_create_customer_and_admin_enforces_password_policy_current_password_and_does_not_fabricate_timestamps(): void
    {
        $admin = $this->createAdmin();

        // 1. Criar cliente normaliza e-mail, aceita senha padrão (8+ letras/números) e não fabrica timestamps
        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => '  Carla Mendes  ',
                'email' => '  CARLA@Exemplo.COM  ',
                'phone' => '(11) 97777-8888',
                'role' => 'customer',
                'password' => 'Cliente925',
                'password_confirmation' => 'Cliente925',
            ])
            ->assertRedirect();

        $carla = User::query()->where('email', 'carla@exemplo.com')->firstOrFail();
        $this->assertSame('Carla Mendes', $carla->name);
        $this->assertSame(UserRole::Customer, $carla->role);
        $this->assertNull($carla->email_verified_at);
        $this->assertNull($carla->terms_accepted_at);
        $this->assertNull($carla->privacy_acknowledged_at);
        $this->assertTrue(Hash::check('Cliente925', $carla->password));

        // 2. Criar administrador sem confirmar senha atual do admin falha
        $this->actingAs($admin)
            ->from(route('admin.users.create'))
            ->post(route('admin.users.store'), [
                'name' => 'Novo Admin',
                'email' => 'novo.admin@apratas925.test',
                'role' => 'admin',
                'password' => 'Prata925#Segura2026',
                'password_confirmation' => 'Prata925#Segura2026',
            ])
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors(['current_password']);

        // 3. Criar administrador com senha fraca (<12) ou previsível falha
        $this->actingAs($admin)
            ->from(route('admin.users.create'))
            ->post(route('admin.users.store'), [
                'name' => 'Novo Admin',
                'email' => 'novo.admin@apratas925.test',
                'role' => 'admin',
                'password' => 'admin12345678',
                'password_confirmation' => 'admin12345678',
                'current_password' => self::ADMIN_PASSWORD,
            ])
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors(['password']);

        // 4. Criar administrador com senha forte + current_password válida funciona sem fabricar verificação/aceites
        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Segundo Admin',
                'email' => 'SEGUNDO.ADMIN@apratas925.test',
                'phone' => null,
                'role' => 'admin',
                'password' => 'Prata925#Segura2026',
                'password_confirmation' => 'Prata925#Segura2026',
                'current_password' => self::ADMIN_PASSWORD,
            ])
            ->assertRedirect();

        $secondAdmin = User::query()->where('email', 'segundo.admin@apratas925.test')->firstOrFail();
        $this->assertTrue($secondAdmin->isAdmin());
        $this->assertNull($secondAdmin->email_verified_at);
        $this->assertNull($secondAdmin->terms_accepted_at);
        $this->assertNull($secondAdmin->privacy_acknowledged_at);
    }

    public function test_mass_assignment_protection_and_public_registration_remain_strictly_customer(): void
    {
        $massAssigned = User::query()->create([
            'name' => 'Tentativa Mass',
            'email' => 'mass@apratas925.test',
            'password' => Hash::make('Cliente925'),
            'role' => UserRole::Admin->value,
        ]);

        $this->assertSame(UserRole::Customer, $massAssigned->fresh()->role);

        $this->post(route('register.store'), [
            'name' => 'Cliente Publico',
            'email' => 'publico@apratas925.test',
            'phone' => '(11) 96666-5555',
            'password' => 'Cliente925',
            'password_confirmation' => 'Cliente925',
            'role' => 'admin',
            'terms_accepted' => '1',
            'privacy_acknowledged' => '1',
        ])->assertRedirect(route('account.orders.index'));

        $registered = User::query()->where('email', 'publico@apratas925.test')->firstOrFail();
        $this->assertSame(UserRole::Customer, $registered->role);
    }

    public function test_update_optional_password_promotion_policy_and_session_token_revocation(): void
    {
        Config::set('session.driver', 'database');

        $admin = $this->createAdmin();
        $customer = User::factory()->create([
            'name' => 'Diana Costa',
            'email' => 'diana@cliente.test',
            'role' => UserRole::Customer,
            'password' => Hash::make('Cliente925'),
            'remember_token' => 'old-remember-token-diana',
        ]);
        $originalPasswordHash = $customer->password;

        // 1. Edição simples de nome/telefone mantém senha sem exigir current_password
        $this->actingAs($admin)
            ->put(route('admin.users.update', $customer), [
                'name' => 'Diana Costa Lima',
                'email' => 'diana@cliente.test',
                'phone' => '(11) 95555-4444',
                'role' => 'customer',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertRedirect(route('admin.users.show', $customer));

        $customer->refresh();
        $this->assertSame('Diana Costa Lima', $customer->name);
        $this->assertSame($originalPasswordHash, $customer->password);
        $this->assertSame('old-remember-token-diana', $customer->remember_token);

        // 2. Promoção customer -> admin sem nova senha forte é bloqueada
        $this->actingAs($admin)
            ->from(route('admin.users.edit', $customer))
            ->put(route('admin.users.update', $customer), [
                'name' => 'Diana Costa Lima',
                'email' => 'diana@cliente.test',
                'role' => 'admin',
                'password' => '',
                'password_confirmation' => '',
                'current_password' => self::ADMIN_PASSWORD,
            ])
            ->assertRedirect(route('admin.users.edit', $customer))
            ->assertSessionHasErrors(['password']);

        // 3. Seed sessão ativa e token de reset da Diana; promoção com senha forte revoga tudo
        DB::table('sessions')->insert([
            'id' => 'diana-session-1',
            'user_id' => $customer->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestBrowser',
            'payload' => base64_encode('a:0:{}'),
            'last_activity' => time(),
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => 'diana@cliente.test',
            'token' => Hash::make('reset-token-diana'),
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $customer), [
                'name' => 'Diana Costa Lima',
                'email' => 'diana.admin@apratas925.test',
                'role' => 'admin',
                'password' => 'Prata925#Promovida',
                'password_confirmation' => 'Prata925#Promovida',
                'current_password' => self::ADMIN_PASSWORD,
            ])
            ->assertRedirect(route('admin.users.show', $customer));

        $customer->refresh();
        $this->assertTrue($customer->isAdmin());
        $this->assertNotSame('old-remember-token-diana', $customer->remember_token);
        $this->assertTrue(Hash::check('Prata925#Promovida', $customer->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'diana-session-1']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'diana@cliente.test']);

        // 4. Quando o próprio admin troca sua senha, outras sessões dele são revogadas e a sessão atual segue autenticada
        $admin->forceFill(['remember_token' => 'old-admin-remember'])->save();
        DB::table('sessions')->insert([
            'id' => 'admin-other-device-session',
            'user_id' => $admin->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'OtherDevice',
            'payload' => base64_encode('a:0:{}'),
            'last_activity' => time(),
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => $admin->email,
            'token' => Hash::make('reset-token-admin'),
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => 'admin',
                'password' => 'NovaSenhaAdmin#2026',
                'password_confirmation' => 'NovaSenhaAdmin#2026',
                'current_password' => self::ADMIN_PASSWORD,
            ])
            ->assertRedirect(route('admin.users.show', $admin));

        $admin->refresh();
        $this->assertTrue(Hash::check('NovaSenhaAdmin#2026', $admin->password));
        $this->assertNotSame('old-admin-remember', $admin->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'admin-other-device-session']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $admin->email]);
        $this->assertAuthenticatedAs($admin);
    }

    public function test_blocks_self_delete_self_demotion_last_admin_and_users_with_orders(): void
    {
        $admin = $this->createAdmin();

        // 1. Autoexclusão bloqueada por Policy (403) e Service
        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin), [
                'current_password' => self::ADMIN_PASSWORD,
            ])
            ->assertForbidden();

        try {
            app(AdminUserService::class)->deleteUser($admin, $admin);
            $this->fail('Deveria bloquear autoexclusão no service.');
        } catch (AdminDomainException $e) {
            $this->assertStringContainsString('própria conta', $e->getMessage());
        }

        // 2. Autorrebaixamento bloqueado
        $this->actingAs($admin)
            ->from(route('admin.users.edit', $admin))
            ->put(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => 'customer',
                'current_password' => self::ADMIN_PASSWORD,
            ])
            ->assertRedirect(route('admin.users.edit', $admin))
            ->assertSessionHasErrors(['user']);
        $this->assertTrue($admin->fresh()->isAdmin());

        // 3. Usuário com pedido vinculado não pode ser excluído
        $customerWithOrder = User::factory()->create(['role' => UserRole::Customer]);
        $order = Order::query()->create([
            'order_number' => 'AP-2026-USR01',
            'user_id' => $customerWithOrder->id,
            'customer_name' => $customerWithOrder->name,
            'customer_email' => $customerWithOrder->email,
            'customer_phone' => '11999998888',
            'shipping_zip' => '01001-000',
            'shipping_street' => 'Rua das Flores',
            'shipping_number' => '100',
            'shipping_neighborhood' => 'Centro',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'checkout_channel' => 'whatsapp',
            'status' => OrderStatus::AwaitingWhatsApp,
            'subtotal_amount' => '180.00',
            'shipping_amount' => '0.00',
            'total_amount' => '180.00',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.users.show', $customerWithOrder))
            ->delete(route('admin.users.destroy', $customerWithOrder), [
                'current_password' => self::ADMIN_PASSWORD,
            ])
            ->assertRedirect(route('admin.users.show', $customerWithOrder))
            ->assertSessionHasErrors(['user']);

        $this->assertDatabaseHas('users', ['id' => $customerWithOrder->id]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'user_id' => $customerWithOrder->id]);

        // 4. Exclusão exige current_password válida e exclui fisicamente usuário sem pedidos
        $customerWithoutOrders = User::factory()->create(['role' => UserRole::Customer]);
        $this->actingAs($admin)
            ->from(route('admin.users.show', $customerWithoutOrders))
            ->delete(route('admin.users.destroy', $customerWithoutOrders), [
                'current_password' => 'SenhaErrada#9999',
            ])
            ->assertRedirect(route('admin.users.show', $customerWithoutOrders))
            ->assertSessionHasErrors(['current_password']);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $customerWithoutOrders), [
                'current_password' => self::ADMIN_PASSWORD,
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseMissing('users', ['id' => $customerWithoutOrders->id]);
    }

    public function test_password_reset_enforces_admin_password_policy_for_admins_without_enumerating_invalid_tokens(): void
    {
        $admin = $this->createAdmin('Admin Reset', 'admin.reset@apratas925.test');
        $customer = User::factory()->create([
            'email' => 'cliente.reset@apratas925.test',
            'role' => UserRole::Customer,
        ]);

        // 1. Token válido de admin rejeita senha curta (8 chars) e previsível
        $adminToken = Password::broker()->createToken($admin);

        $this->from('/redefinir-senha/'.$adminToken)
            ->post(route('password.store'), [
                'token' => $adminToken,
                'email' => $admin->email,
                'password' => 'Curta123',
                'password_confirmation' => 'Curta123',
            ])
            ->assertRedirect('/redefinir-senha/'.$adminToken)
            ->assertSessionHasErrors(['password']);

        $this->from('/redefinir-senha/'.$adminToken)
            ->post(route('password.store'), [
                'token' => $adminToken,
                'email' => $admin->email,
                'password' => 'admin12345678',
                'password_confirmation' => 'admin12345678',
            ])
            ->assertRedirect('/redefinir-senha/'.$adminToken)
            ->assertSessionHasErrors(['password']);

        // 2. Token inválido para e-mail de admin NÃO aciona erro de política de senha admin (evita enumeração)
        $this->from('/redefinir-senha/token-falso')
            ->post(route('password.store'), [
                'token' => 'token-falso',
                'email' => $admin->email,
                'password' => 'Curta123',
                'password_confirmation' => 'Curta123',
            ])
            ->assertRedirect('/redefinir-senha/token-falso')
            ->assertSessionHasErrors(['email'])
            ->assertSessionDoesntHaveErrors(['password']);

        // 3. Token válido de admin aceita senha forte de 12+ caracteres (letras e números)
        $this->post(route('password.store'), [
            'token' => $adminToken,
            'email' => $admin->email,
            'password' => 'AdminNova#2026!',
            'password_confirmation' => 'AdminNova#2026!',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('AdminNova#2026!', $admin->fresh()->password));

        // 4. Cliente continua podendo redefinir com 8+ caracteres (letras e números)
        $customerToken = Password::broker()->createToken($customer);
        $this->post(route('password.store'), [
            'token' => $customerToken,
            'email' => $customer->email,
            'password' => 'Nova1234',
            'password_confirmation' => 'Nova1234',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('Nova1234', $customer->fresh()->password));
    }

    public function test_concurrent_deletion_of_two_admins_never_removes_last_admin(): void
    {
        // Executa fora de transação aberta (RefreshDatabase já usa DatabaseTransactions? Não, em MySQL usa migrate:fresh + beginTransaction).
        // Para testar concorrência real entre 2 processos PHP no MySQL apratas925_testing, comitamos os 2 admins e limpamos no finally.
        DB::rollBack();

        $adminA = null;
        $adminB = null;
        $scriptPath = tempnam(sys_get_temp_dir(), 'apratas_admin_race_');
        $this->assertIsString($scriptPath);

        try {
            $adminA = $this->createAdmin('Admin Race A', 'race.a.'.Str::random(6).'@apratas925.test');
            $adminB = $this->createAdmin('Admin Race B', 'race.b.'.Str::random(6).'@apratas925.test');

            // Garante que existem exatamente 2 admins no banco de testes para a corrida
            User::query()
                ->where('role', UserRole::Admin->value)
                ->whereNotIn('id', [$adminA->id, $adminB->id])
                ->delete();

            $basePath = base_path();
            $workerCode = <<<'PHP'
<?php
putenv('APP_ENV=testing');
putenv('DB_DATABASE=apratas925_testing');
$_ENV['APP_ENV'] = 'testing';
$_ENV['DB_DATABASE'] = 'apratas925_testing';

require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$service = app(App\Services\Admin\AdminUserService::class);

try {
    $actor = App\Models\User::query()->findOrFail((int) $argv[2]);
    $target = App\Models\User::query()->findOrFail((int) $argv[3]);
    $service->deleteUser($actor, $target);
    echo json_encode(['status' => 'deleted', 'target' => $target->id]);
} catch (App\Exceptions\Admin\AdminDomainException|Illuminate\Database\Eloquent\ModelNotFoundException $e) {
    echo json_encode(['status' => 'blocked', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
PHP;
            file_put_contents($scriptPath, $workerCode);

            $phpBinary = PHP_BINARY;
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];

            $proc1 = proc_open([$phpBinary, $scriptPath, $basePath, (string) $adminA->id, (string) $adminB->id], $descriptors, $pipes1, $basePath);
            $proc2 = proc_open([$phpBinary, $scriptPath, $basePath, (string) $adminB->id, (string) $adminA->id], $descriptors, $pipes2, $basePath);

            $this->assertIsResource($proc1);
            $this->assertIsResource($proc2);

            fclose($pipes1[0]);
            fclose($pipes2[0]);

            $out1 = stream_get_contents($pipes1[1]);
            $out2 = stream_get_contents($pipes2[1]);
            fclose($pipes1[1]);
            fclose($pipes1[2]);
            fclose($pipes2[1]);
            fclose($pipes2[2]);

            proc_close($proc1);
            proc_close($proc2);

            $res1 = json_decode((string) $out1, true);
            $res2 = json_decode((string) $out2, true);

            $statuses = [$res1['status'] ?? null, $res2['status'] ?? null];
            $deletedCount = count(array_filter($statuses, static fn ($s): bool => $s === 'deleted'));
            $blockedCount = count(array_filter($statuses, static fn ($s): bool => $s === 'blocked'));

            $this->assertSame(1, $deletedCount, 'Exatamente 1 exclusão deve concluir sob concorrência: '.json_encode([$res1, $res2]));
            $this->assertSame(1, $blockedCount, 'A segunda exclusão simultânea deve ser bloqueada: '.json_encode([$res1, $res2]));
            $this->assertSame(1, User::query()->where('role', UserRole::Admin->value)->count());
        } finally {
            @unlink($scriptPath);
            if ($adminA instanceof User) {
                User::query()->whereKey($adminA->id)->delete();
            }
            if ($adminB instanceof User) {
                User::query()->whereKey($adminB->id)->delete();
            }
            DB::beginTransaction();
        }
    }

    private function createAdmin(string $name = 'Admin Principal', ?string $email = null): User
    {
        return User::factory()->admin()->create([
            'name' => $name,
            'email' => $email ?? 'admin.'.Str::random(6).'@apratas925.test',
            'password' => Hash::make(self::ADMIN_PASSWORD),
        ]);
    }
}
