<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class Phase3AuthAndAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('auth-login');
        RateLimiter::clear('auth-register');
        RateLimiter::clear('auth-password-reset');
    }

    public function test_customer_can_login_regenerating_session_and_redirects_to_account_orders(): void
    {
        $customer = User::factory()->customer()->create([
            'email' => 'cliente.login@apratas925.test',
            'password' => Hash::make('Prata925!Login'),
        ]);

        $this->get(route('login'))->assertOk();
        $oldSessionId = session()->getId();

        $response = $this->post(route('login.store'), [
            'email' => 'CLIENTE.LOGIN@apratas925.test ',
            'password' => 'Prata925!Login',
        ]);

        $response->assertRedirect(route('account.orders.index'));
        $this->assertAuthenticatedAs($customer);
        $this->assertNotSame($oldSessionId, session()->getId());
    }

    public function test_admin_login_redirects_to_admin_dashboard(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin.login@apratas925.test',
            'password' => Hash::make('Prata925!Admin'),
        ]);

        $response = $this->post(route('login.store'), [
            'email' => 'admin.login@apratas925.test',
            'password' => 'Prata925!Admin',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_customer_login_ignores_admin_or_external_intended_urls(): void
    {
        $customer = User::factory()->customer()->create([
            'email' => 'cliente.redirect@apratas925.test',
            'password' => Hash::make('Prata925!Redirect'),
        ]);

        $maliciousTargets = [
            'http://127.0.0.1:8000/admin',
            'http://127.0.0.1:8000/ADMIN/painel',
            '/%61dmin',
            'https://evil.example.com/phish',
            'http://127.0.0.1:9000/minha-conta/pedidos',
            'https://127.0.0.1:8000/minha-conta/pedidos',
            'http://127.0.0.1:8000@evil.example.com/minha-conta/pedidos',
            'javascript:alert(1)',
            'data:text/html,<h1>x</h1>',
            'ftp://127.0.0.1:8000/minha-conta/pedidos',
            '//evil.example.com',
            '///evil.example.com',
            '/\\evil.example.com',
            '\\\\evil.example.com\\share',
            "http://127.0.0.1:8000/minha-conta/pedidos\nLocation: https://evil.example.com",
        ];

        foreach ($maliciousTargets as $target) {
            $this->withSession(['url.intended' => $target])
                ->post('http://127.0.0.1:8000/login', [
                    'email' => $customer->email,
                    'password' => 'Prata925!Redirect',
                ])
                ->assertRedirect(route('account.orders.index'));

            $this->post(route('logout'));
        }

        // Destino válido da mesma origem é aceito com normalização segura
        $this->withSession(['url.intended' => 'http://127.0.0.1:8000/produtos?q=anel'])
            ->post('http://127.0.0.1:8000/login', [
                'email' => $customer->email,
                'password' => 'Prata925!Redirect',
            ])
            ->assertRedirect('/produtos?q=anel');
    }

    public function test_invalid_login_fails_with_generic_error_and_triggers_rate_limiting(): void
    {
        $customer = User::factory()->customer()->create([
            'email' => 'rate.limit@apratas925.test',
            'password' => Hash::make('Prata925!Correta'),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->from(route('login'))
                ->post(route('login.store'), [
                    'email' => $customer->email,
                    'password' => 'SenhaErrada123',
                ])
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors('email');

            $this->assertGuest();
        }

        // 6a tentativa é bloqueada pelo limiter mesmo informando a senha correta
        $blockedResponse = $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $customer->email,
                'password' => 'Prata925!Correta',
            ]);

        $blockedResponse->assertRedirect(route('login'));
        $blockedResponse->assertSessionHasErrors('email');
        $this->assertStringContainsString(
            'Muitas tentativas de login',
            (string) session('errors')->first('email')
        );
        $this->assertGuest();
    }

    public function test_public_registration_creates_customer_only_and_ignores_role_escalation_payload(): void
    {
        $this->get(route('register'))->assertOk();
        $oldSessionId = session()->getId();

        $response = $this->post(route('register.store'), [
            'name' => 'Maria Prata',
            'email' => 'Maria.Prata@Apratas925.Test',
            'phone' => '5511998887766',
            'password' => 'Prata925!Segura',
            'password_confirmation' => 'Prata925!Segura',
            'role' => UserRole::Admin->value,
        ]);

        $response->assertRedirect(route('account.orders.index'));
        $this->assertNotSame($oldSessionId, session()->getId());

        $user = User::where('email', 'maria.prata@apratas925.test')->firstOrFail();

        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertFalse($user->isAdmin());
        $this->assertTrue(Hash::check('Prata925!Segura', $user->password));
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_invalidates_session_and_rotates_csrf_token(): void
    {
        $customer = User::factory()->customer()->create();
        $this->actingAs($customer);

        $this->get(route('account.orders.index'))->assertOk();
        $sessionIdBefore = session()->getId();
        $csrfBefore = session()->token();

        $response = $this->post(route('logout'));

        $response->assertRedirect(route('home'));
        $this->assertGuest();
        $this->assertNotSame($sessionIdBefore, session()->getId());
        $this->assertNotSame($csrfBefore, session()->token());
    }

    public function test_forgot_password_prevents_account_enumeration_and_reset_works_with_valid_token(): void
    {
        Notification::fake();

        $customer = User::factory()->customer()->create([
            'email' => 'reset.cliente@apratas925.test',
            'password' => Hash::make('Prata925!Antiga'),
        ]);

        $existingResponse = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $customer->email]);

        $nonExistingResponse = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'inexistente@apratas925.test']);

        $existingResponse->assertRedirect(route('password.request'));
        $nonExistingResponse->assertRedirect(route('password.request'));

        // Anti-enumeração: exatamente a mesma mensagem de status para e-mail existente ou inexistente
        $this->assertSame(
            $existingResponse->getSession()->get('status'),
            $nonExistingResponse->getSession()->get('status')
        );

        Notification::assertSentTo($customer, ResetPassword::class, function (ResetPassword $notification) use ($customer): bool {
            $this->get(route('password.reset', [
                'token' => $notification->token,
                'email' => $customer->email,
            ]))->assertOk();

            $resetResponse = $this->post(route('password.store'), [
                'token' => $notification->token,
                'email' => $customer->email,
                'password' => 'Prata925!NovaSenha9',
                'password_confirmation' => 'Prata925!NovaSenha9',
            ]);

            $resetResponse->assertRedirect(route('login'));

            return true;
        });

        $this->assertTrue(Hash::check('Prata925!NovaSenha9', $customer->fresh()->password));

        // Token inválido não redefine senha
        $invalidReset = $this->from(route('password.reset', ['token' => 'token-invalido']))
            ->post(route('password.store'), [
                'token' => 'token-invalido',
                'email' => $customer->email,
                'password' => 'Prata925!Outra99',
                'password_confirmation' => 'Prata925!Outra99',
            ]);

        $invalidReset->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('Prata925!NovaSenha9', $customer->fresh()->password));

        // Confirma que novo login funciona com a senha redefinida
        $this->post(route('login.store'), [
            'email' => $customer->email,
            'password' => 'Prata925!NovaSenha9',
        ])->assertRedirect(route('account.orders.index'));

        $this->assertSame('array', config('mail.default'));
        $this->assertArrayHasKey('log', config('mail.mailers'));
        $this->assertInstanceOf(PasswordBroker::class, Password::broker());
    }

    public function test_route_rate_limiting_blocks_excessive_register_and_password_reset_requests(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.email'), ['email' => "teste{$i}@apratas925.test"])
                ->assertRedirect();
        }

        $this->post(route('password.email'), ['email' => 'teste6@apratas925.test'])
            ->assertStatus(429);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('register.store'), [
                'name' => '',
                'email' => 'invalido',
                'password' => '123',
                'password_confirmation' => '456',
            ])->assertRedirect();
        }

        $this->post(route('register.store'), [
            'name' => 'Excedeu Limite',
            'email' => 'limite@apratas925.test',
            'password' => 'Prata925!Segura',
            'password_confirmation' => 'Prata925!Segura',
        ])->assertStatus(429);
    }

    public function test_protected_routes_enforce_guest_customer_and_admin_access_controls(): void
    {
        $customer = User::factory()->customer()->create();
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->for($customer)->create();

        // Visitante
        $this->get(route('account.orders.index'))->assertRedirect(route('login'));
        $this->get(route('account.orders.show', $order))->assertRedirect(route('login'));
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

        // Customer
        $this->actingAs($customer);
        $this->get(route('account.orders.index'))->assertOk();
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('login'))->assertRedirect(route('account.orders.index'));
        $this->get(route('register'))->assertRedirect(route('account.orders.index'));

        // Admin
        $this->actingAs($admin);
        $this->get(route('admin.dashboard'))->assertOk();
        $this->get(route('login'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_order_policy_enforces_ownership_prevents_idor_and_blocks_guest_orders_for_customers(): void
    {
        $owner = User::factory()->customer()->create();
        $otherCustomer = User::factory()->customer()->create();
        $admin = User::factory()->admin()->create();

        $ownerOrder = Order::factory()->for($owner)->create(['order_number' => 'AP-100001']);
        $otherOrder = Order::factory()->for($otherCustomer)->create(['order_number' => 'AP-100002']);
        $guestOrder = Order::factory()->guest()->create(['order_number' => 'AP-100003']);

        // Policy direta
        $this->assertTrue($owner->can('view', $ownerOrder));
        $this->assertFalse($owner->can('update', $ownerOrder));
        $this->assertFalse($owner->can('delete', $ownerOrder));
        $this->assertFalse($owner->can('view', $otherOrder));
        $this->assertFalse($owner->can('view', $guestOrder));

        $this->assertFalse($otherCustomer->can('view', $ownerOrder));
        $this->assertFalse($otherCustomer->can('view', $guestOrder));

        $this->assertTrue($admin->can('view', $ownerOrder));
        $this->assertTrue($admin->can('view', $otherOrder));
        $this->assertTrue($admin->can('view', $guestOrder));
        $this->assertTrue($admin->can('update', $guestOrder));
        $this->assertFalse($admin->can('delete', $guestOrder));
        $this->assertFalse($admin->can('forceDelete', $guestOrder));

        // HTTP IDOR / BOLA
        $this->actingAs($owner);
        $this->get(route('account.orders.index'))
            ->assertOk()
            ->assertSee('AP-100001')
            ->assertDontSee('AP-100002')
            ->assertDontSee('AP-100003');

        $this->get(route('account.orders.show', $ownerOrder))->assertOk();
        $this->get(route('account.orders.show', $otherOrder))->assertForbidden();
        $this->get(route('account.orders.show', $guestOrder))->assertForbidden();
    }
}
