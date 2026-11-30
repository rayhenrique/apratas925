<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AdminReleaseAcknowledgment;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\Admin\ReleaseService;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class Phase7HelpManualVersioningTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    public function test_public_help_center_renders_topics_filters_search_and_respects_whatsapp_settings(): void
    {
        Config::set('store.checkout.whatsapp_enabled', true);
        StoreSetting::query()->create([
            'singleton_key' => 1,
            'whatsapp_number' => '5511988887777',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        $home = $this->get('/');
        $home->assertOk();
        $home->assertSee(route('help.index'), false);
        $home->assertSeeText('Central de Ajuda');

        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk();
        $sitemap->assertSee(route('help.index'), false);

        $help = $this->get('/ajuda');
        $help->assertOk();
        $help->assertSeeText('Central de Ajuda');
        $help->assertSeeText('Compra e Escolha de Numeração');
        $help->assertSeeText('Sacola e Reserva de Estoque');
        $help->assertSeeText('Finalização pelo WhatsApp');
        $help->assertSeeText('Acompanhamento de Pedidos');
        $help->assertSeeText('Frete e Envio');
        $help->assertSeeText('Prata 925 e Conservação das Joias');
        $help->assertSee('"@type":"FAQPage"', false);
        $help->assertSee('https://wa.me/5511988887777?text=', false);

        $searched = $this->get('/ajuda?q=oxida%C3%A7%C3%A3o');
        $searched->assertOk();
        $searched->assertSeeText('É normal a Prata 925 escurecer com o tempo?');
        $searched->assertDontSeeText('Preciso criar uma conta para comprar na A. Pratas 925?');
        $searched->assertDontSee('"@type":"FAQPage"', false);

        $filteredByTopic = $this->get('/ajuda?assunto=frete-e-envio');
        $filteredByTopic->assertOk();
        $filteredByTopic->assertSeeText('Qual é o valor do frete?');
        $filteredByTopic->assertDontSeeText('Como escolher a numeração do anel ou o comprimento da corrente?');

        $emptySearch = $this->get('/ajuda?q=termo-inexistente-xyz-999');
        $emptySearch->assertOk();
        $emptySearch->assertSeeText('Nenhuma pergunta encontrada para os termos informados.');

        $nonScalar = $this->from('/ajuda')->get('/ajuda?q[]=invalido');
        $nonScalar->assertRedirect('/ajuda');
        $nonScalar->assertSessionHasErrors(['q']);

        Config::set('store.checkout.whatsapp_enabled', false);
        $helpDisabledWhatsapp = $this->get('/ajuda');
        $helpDisabledWhatsapp->assertOk();
        $helpDisabledWhatsapp->assertDontSee('https://wa.me/5511988887777', false);
        $helpDisabledWhatsapp->assertSeeText('Explore nosso catálogo completo para conferir disponibilidade por numeração');
    }

    public function test_admin_help_manual_and_release_routes_enforce_auth_and_admin_authorization(): void
    {
        $this->get('/admin/ajuda')->assertRedirect('/login');
        $this->get('/admin/manual')->assertRedirect('/login');
        $this->get('/admin/versoes')->assertRedirect('/login');
        $this->post('/admin/versoes/reconhecer', ['version' => 'v0.2.0'])->assertRedirect('/login');

        $customer = User::factory()->create(['role' => UserRole::Customer]);
        $this->actingAs($customer)->get('/admin/ajuda')->assertForbidden();
        $this->actingAs($customer)->get('/admin/manual')->assertForbidden();
        $this->actingAs($customer)->get('/admin/versoes')->assertForbidden();
        $this->actingAs($customer)->post('/admin/versoes/reconhecer', ['version' => 'v0.2.0'])->assertForbidden();

        $admin = User::factory()->admin()->create();

        foreach (['/admin/ajuda', '/admin/manual', '/admin/versoes'] as $uri) {
            $response = $this->actingAs($admin)->get($uri);
            $response->assertOk();
            $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);
            $response->assertSee('<meta name="referrer" content="no-referrer">', false);
            $response->assertSeeText('Suporte');
            $response->assertSeeText('Central de Ajuda');
            $response->assertSeeText('Manual do Sistema');
            $response->assertSeeText('Histórico de Versões');
            $response->assertSeeText('Versão v0.8.1');
            $response->assertSeeText('Desenvolvido por KL Tecnologia');
            $response->assertSee('href="https://kltecnologia.com"', false);
        }
    }

    public function test_admin_help_search_manual_chapters_and_owner_friendly_release_history(): void
    {
        $admin = User::factory()->admin()->create();

        $help = $this->actingAs($admin)->get('/admin/ajuda?q=rastreio');
        $help->assertOk();
        $help->assertSeeText('Como informar ou corrigir o código de rastreio depois que o pedido já foi enviado?');
        $help->assertSee(route('admin.orders.index'), false);
        $help->assertSee(route('admin.manual.index').'#rastreio', false);

        $nonScalarHelp = $this->actingAs($admin)->from('/admin/ajuda')->get('/admin/ajuda?q[]=x');
        $nonScalarHelp->assertRedirect('/admin/ajuda');
        $nonScalarHelp->assertSessionHasErrors(['q']);

        $manual = $this->actingAs($admin)->get('/admin/manual');
        $manual->assertOk();

        $expectedChapters = [
            'Dashboard e Indicadores',
            'Cadastro e Organização de Categorias',
            'Cadastro, Edição e Publicação de Produtos',
            'Envio, Ordenação e Substituição de Fotografias',
            'Variações, Numerações, SKUs e Preços',
            'Entradas, Saídas e Reservas de Estoque',
            'Gerenciamento de Pedidos',
            'Confirmação Manual de Pagamento',
            'Cancelamento, Expiração e Restauração de Estoque',
            'Código de Rastreio, Envio e Entrega',
            'Configurações da Loja',
        ];

        foreach ($expectedChapters as $chapterTitle) {
            $manual->assertSeeText($chapterTitle);
        }
        $manual->assertSeeText('Deixe o CNPJ em branco até obter o número oficial.');

        foreach (['APP_KEY', 'DB_PASSWORD', 'HMAC-SHA256', 'Eloquent'] as $forbiddenInternal) {
            $manual->assertDontSee($forbiddenInternal, false);
        }

        $versionsPage = $this->actingAs($admin)->get('/admin/versoes');
        $versionsPage->assertOk();
        $versionsPage->assertSeeTextInOrder(['v0.8.1', 'v0.8.0', 'v0.7.0', 'v0.6.0', 'v0.5.1', 'v0.5.0', 'v0.4.0', 'v0.3.2', 'v0.3.1', 'v0.3.0', 'v0.2.0', 'v0.1.0-mvp-local']);

        $rawReleasesJson = (string) file_get_contents(resource_path('releases.json'));
        $forbiddenJargon = [
            'refatoração',
            'refatoracao',
            'migrations',
            'migration',
            'controllers',
            'controller',
            'commits',
            'commit',
            'hashes',
            'hash',
            'bibliotecas',
            'biblioteca',
        ];

        foreach ($forbiddenJargon as $term) {
            $this->assertDoesNotMatchRegularExpression(
                '/\b'.preg_quote($term, '/').'\b/iu',
                $rawReleasesJson,
                "O arquivo resources/releases.json não deve conter jargão técnico [{$term}]."
            );
        }
    }

    public function test_release_service_validates_schema_and_orders_strictly_by_semver_not_lexicographically(): void
    {
        $path = $this->writeTempReleases([
            'current_version' => 'v0.10.0',
            'releases' => [
                $this->makeReleasePayload('v0.2.0', 'Versão 0.2.0'),
                $this->makeReleasePayload('v0.1.0-mvp-local', 'Marco inicial'),
                $this->makeReleasePayload('v0.10.0', 'Versão 0.10.0'),
                $this->makeReleasePayload('v0.2.0-rc.2', 'Candidata 2', false),
                $this->makeReleasePayload('v0.1.0', 'Estável 0.1.0'),
                $this->makeReleasePayload('v0.2.0-rc.10', 'Candidata 10', false),
            ],
        ]);

        $service = new ReleaseService($path);
        $orderedVersions = $service->all()->pluck('version')->all();

        $this->assertSame([
            'v0.10.0',
            'v0.2.0',
            'v0.2.0-rc.10',
            'v0.2.0-rc.2',
            'v0.1.0',
            'v0.1.0-mvp-local',
        ], $orderedVersions);
        $this->assertSame('v0.10.0', $service->currentVersion());

        $invalidSemverPath = $this->writeTempReleases([
            'releases' => [
                $this->makeReleasePayload('versao-invalida', 'Inválida'),
            ],
        ]);
        $this->expectExceptionMessageMatches('/SemVer inválida/');
        (new ReleaseService($invalidSemverPath))->all();
    }

    public function test_release_service_rejects_mismatched_current_version_duplicates_and_non_boolean_modal_flag(): void
    {
        $mismatchPath = $this->writeTempReleases([
            'current_version' => 'v0.1.0',
            'releases' => [
                $this->makeReleasePayload('v0.2.0', 'Mais nova'),
                $this->makeReleasePayload('v0.1.0', 'Anterior'),
            ],
        ]);

        try {
            (new ReleaseService($mismatchPath))->all();
            $this->fail('Deveria rejeitar current_version divergente da maior SemVer.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('diverge da maior versão SemVer', $e->getMessage());
        }

        $duplicatePath = $this->writeTempReleases([
            'releases' => [
                $this->makeReleasePayload('0.2.0', 'Sem prefixo v'),
                $this->makeReleasePayload('v0.2.0', 'Com prefixo v'),
            ],
        ]);

        try {
            (new ReleaseService($duplicatePath))->all();
            $this->fail('Deveria rejeitar versões duplicadas após normalização.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Versão duplicada', $e->getMessage());
        }

        $nonBoolModalPath = $this->writeTempReleases([
            'releases' => [
                array_merge($this->makeReleasePayload('v0.2.0', 'Teste'), ['show_modal' => 'sim']),
            ],
        ]);

        try {
            (new ReleaseService($nonBoolModalPath))->all();
            $this->fail('Deveria rejeitar show_modal não booleano.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('show_modal deve ser booleano', $e->getMessage());
        }
    }

    public function test_modal_displays_on_first_admin_visit_to_initial_release(): void
    {
        $path = $this->writeTempReleases([
            'current_version' => 'v0.1.0-mvp-local',
            'releases' => [
                $this->makeReleasePayload('v0.1.0-mvp-local', 'Primeira Versão da Loja'),
            ],
        ]);
        Config::set('store.releases_path', $path);

        $admin = User::factory()->admin()->create();

        $dashboard = $this->actingAs($admin)->get('/admin');
        $dashboard->assertOk();
        $dashboard->assertSee('id="admin-release-modal-title"', false);
        $dashboard->assertSeeText('Primeira Versão da Loja');
        $dashboard->assertSeeText('Entendi, continuar');
        $dashboard->assertSeeText('Ver histórico de versões');
        $dashboard->assertDontSeeText('atualização anterior disponível');
    }

    public function test_modal_displays_after_update_summarizes_skipped_releases_and_stays_off_admin_forms(): void
    {
        $admin = User::factory()->admin()->create();

        AdminReleaseAcknowledgment::query()->create([
            'user_id' => $admin->id,
            'version' => 'v0.1.0-mvp-local',
            'acknowledged_at' => now()->subDay(),
        ]);

        $path = $this->writeTempReleases([
            'current_version' => 'v0.3.0',
            'releases' => [
                $this->makeReleasePayload('v0.3.0', 'Melhorias de Gestão de Pedidos'),
                $this->makeReleasePayload('v0.2.0', 'Central de Ajuda e Manual'),
                $this->makeReleasePayload('v0.1.0-mvp-local', 'Marco Inicial'),
            ],
        ]);
        Config::set('store.releases_path', $path);

        $dashboard = $this->actingAs($admin)->get('/admin');
        $dashboard->assertOk();
        $dashboard->assertSee('id="admin-release-modal-title"', false);
        $dashboard->assertSeeText('Melhorias de Gestão de Pedidos');
        $dashboard->assertSeeText('Há 1 atualização anterior disponível para consulta no histórico de versões.');

        // Formulários administrativos em andamento nunca devem renderizar o modal automático
        foreach (['/admin/produtos/criar', '/admin/categorias/criar', '/admin/configuracoes'] as $formUri) {
            $formPage = $this->actingAs($admin)->get($formUri);
            $formPage->assertOk();
            $formPage->assertDontSee('id="admin-release-modal-title"', false);
        }

        // Ao confirmar v0.3.0, nem v0.3.0 nem a v0.2.0 pulada voltam a abrir automaticamente
        $this->actingAs($admin)
            ->postJson('/admin/versoes/reconhecer', ['version' => 'v0.3.0'])
            ->assertOk()
            ->assertJson(['ok' => true, 'version' => 'v0.3.0']);

        $afterAck = $this->actingAs($admin)->get('/admin');
        $afterAck->assertOk();
        $afterAck->assertDontSee('id="admin-release-modal-title"', false);
    }

    public function test_acknowledgment_persists_across_sessions_isolates_admins_and_ignores_client_user_id(): void
    {
        $adminA = User::factory()->admin()->create(['email' => 'admin.a@apratas925.local']);
        $adminB = User::factory()->admin()->create(['email' => 'admin.b@apratas925.local']);

        $this->actingAs($adminA)
            ->postJson('/admin/versoes/reconhecer', [
                'version' => 'v0.8.0',
                'user_id' => $adminB->id,
            ])
            ->assertOk()
            ->assertJson(['ok' => true, 'version' => 'v0.8.0']);

        $this->assertDatabaseHas('admin_release_acknowledgments', [
            'user_id' => $adminA->id,
            'version' => 'v0.8.0',
        ]);
        $this->assertDatabaseMissing('admin_release_acknowledgments', [
            'user_id' => $adminB->id,
        ]);

        // Nova sessão limpa de Admin A (simulando outro navegador/dispositivo)
        $this->flushSession();
        $dashboardAdminA = $this->actingAs($adminA)->get('/admin');
        $dashboardAdminA->assertOk();
        $dashboardAdminA->assertDontSee('id="admin-release-modal-title"', false);

        // Admin B independente continua visualizando as novidades pendentes
        $this->flushSession();
        $dashboardAdminB = $this->actingAs($adminB)->get('/admin');
        $dashboardAdminB->assertOk();
        $dashboardAdminB->assertSee('id="admin-release-modal-title"', false);
        $dashboardAdminB->assertSeeText('Gestão administrativa de usuários e reforço de segurança de acesso');
        $dashboardAdminB->assertDontSeeText('Refinamento visual da faixa de benefícios');
    }

    public function test_acknowledgment_endpoint_is_idempotent_validates_version_csrf_and_fails_gracefully(): void
    {
        $admin = User::factory()->admin()->create();

        // CSRF obrigatório quando ambiente não é testing (ValidateCsrfToken ativo)
        $originalEnv = app()->environment();
        $this->app['env'] = 'production';
        try {
            $csrfResponse = $this->actingAs($admin)
                ->postJson('/admin/versoes/reconhecer', ['version' => 'v0.2.0']);
            $csrfResponse->assertStatus(419);
        } finally {
            $this->app['env'] = $originalEnv;
        }

        // Idempotência em chamadas repetidas (JSON + Form POST)
        $this->actingAs($admin)
            ->postJson('/admin/versoes/reconhecer', ['version' => 'v0.2.0'])
            ->assertOk()
            ->assertJson(['ok' => true, 'version' => 'v0.2.0']);

        $this->actingAs($admin)
            ->from('/admin')
            ->post('/admin/versoes/reconhecer', ['version' => '0.2.0'])
            ->assertRedirect('/admin');

        $this->assertSame(
            1,
            AdminReleaseAcknowledgment::query()
                ->where('user_id', $admin->id)
                ->where('version', 'v0.2.0')
                ->count()
        );

        // Versão inexistente rejeitada no servidor
        $this->actingAs($admin)
            ->postJson('/admin/versoes/reconhecer', ['version' => 'v9.9.9'])
            ->assertStatus(422)
            ->assertJson(['ok' => false]);

        // Payload não escalar rejeitado sem HTTP 500
        $this->actingAs($admin)
            ->postJson('/admin/versoes/reconhecer', ['version' => ['v0.2.0']])
            ->assertStatus(422);

        // Falha inesperada de persistência não bloqueia utilização do painel
        $this->mock(ReleaseService::class, function ($mock): void {
            $mock->shouldReceive('acknowledge')
                ->once()
                ->andThrow(new RuntimeException('Falha transitória simulada de escrita'));
        });

        $graceful = $this->actingAs($admin)
            ->postJson('/admin/versoes/reconhecer', ['version' => 'v0.2.0']);
        $graceful->assertOk();
        $graceful->assertJson([
            'ok' => false,
            'non_blocking' => true,
        ]);
    }

    public function test_internal_releases_with_show_modal_false_do_not_trigger_modal_on_dashboard(): void
    {
        $admin = User::factory()->admin()->create();

        AdminReleaseAcknowledgment::query()->create([
            'user_id' => $admin->id,
            'version' => 'v0.2.0',
            'acknowledged_at' => now()->subHour(),
        ]);

        $path = $this->writeTempReleases([
            'current_version' => 'v0.2.1',
            'releases' => [
                $this->makeReleasePayload('v0.2.1', 'Ajustes Internos de Estabilidade', false),
                $this->makeReleasePayload('v0.2.0', 'Central de Ajuda e Manual', true),
                $this->makeReleasePayload('v0.1.0-mvp-local', 'Marco Inicial', true),
            ],
        ]);
        Config::set('store.releases_path', $path);

        $dashboard = $this->actingAs($admin)->get('/admin');
        $dashboard->assertOk();
        $dashboard->assertDontSee('id="admin-release-modal-title"', false);
        $dashboard->assertSeeText('Versão v0.2.1');

        $history = $this->actingAs($admin)->get('/admin/versoes');
        $history->assertOk();
        $history->assertSeeText('v0.2.1');
        $history->assertSeeText('Melhoria interna');
    }

    public function test_release_history_supports_manual_reopen_with_and_without_javascript(): void
    {
        $admin = User::factory()->admin()->create();

        AdminReleaseAcknowledgment::query()->create([
            'user_id' => $admin->id,
            'version' => 'v0.2.0',
            'acknowledged_at' => now(),
        ]);

        $history = $this->actingAs($admin)->get('/admin/versoes');
        $history->assertOk();
        $history->assertSee(route('admin.releases.index', ['rever' => 'v0.1.0-mvp-local']), false);
        $history->assertSeeText('Rever novidades');

        // Reabertura SSR pura (funcional mesmo com JavaScript desativado)
        $reopened = $this->actingAs($admin)->get('/admin/versoes?rever=v0.1.0-mvp-local');
        $reopened->assertOk();
        $reopened->assertSee('id="admin-release-modal-title"', false);
        $reopened->assertSeeText('Primeira Versão da Loja A. Pratas 925 e Painel de Gestão');
        $reopened->assertSee('<noscript>', false);
    }

    public function test_public_storefront_html_js_and_routes_expose_zero_version_or_release_data(): void
    {
        foreach (['/', '/produtos', '/ajuda', '/carrinho', '/login'] as $publicUri) {
            $response = $this->get($publicUri);
            $response->assertOk();

            $html = $response->getContent();
            $this->assertIsString($html);
            $this->assertStringNotContainsString('v0.2.0', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('v0.3.0', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('v0.3.1', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('v0.3.2', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('v0.4.0', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('v0.5.0', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('v0.5.1', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('v0.6.0', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('v0.7.0', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('v0.8.0', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('v0.8.1', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('v0.1.0-mvp-local', $html, "Página pública [{$publicUri}] não pode expor versão.");
            $this->assertStringNotContainsString('adminReleaseModal', $html);
            $this->assertStringNotContainsString('admin-release-modal-title', $html);
            $this->assertStringNotContainsString('/admin/versoes', $html);
        }

        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        /** @var array<string, array{file: string, imports?: list<string>}> $manifest */
        $manifest = json_decode((string) file_get_contents($manifestPath), true, 16, JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('resources/js/app.js', $manifest);
        $this->assertArrayHasKey('resources/js/admin.js', $manifest);

        $publicFilesToInspect = [$manifest['resources/js/app.js']['file']];
        foreach ($manifest['resources/js/app.js']['imports'] ?? [] as $importKey) {
            if (isset($manifest[$importKey]['file'])) {
                $publicFilesToInspect[] = $manifest[$importKey]['file'];
            }
        }

        foreach ($publicFilesToInspect as $assetRelativePath) {
            $bundleContents = (string) file_get_contents(public_path('build/'.$assetRelativePath));
            $this->assertStringNotContainsString('adminReleaseModal', $bundleContents);
            $this->assertStringNotContainsString('v0.2.0', $bundleContents);
            $this->assertStringNotContainsString('v0.3.0', $bundleContents);
            $this->assertStringNotContainsString('v0.3.1', $bundleContents);
            $this->assertStringNotContainsString('v0.3.2', $bundleContents);
            $this->assertStringNotContainsString('v0.4.0', $bundleContents);
            $this->assertStringNotContainsString('v0.5.0', $bundleContents);
            $this->assertStringNotContainsString('v0.5.1', $bundleContents);
            $this->assertStringNotContainsString('v0.6.0', $bundleContents);
            $this->assertStringNotContainsString('v0.7.0', $bundleContents);
            $this->assertStringNotContainsString('v0.8.0', $bundleContents);
            $this->assertStringNotContainsString('v0.8.1', $bundleContents);
            $this->assertStringNotContainsString('v0.1.0-mvp-local', $bundleContents);
        }
    }

    public function test_create_admin_cli_command_validates_inputs_prevents_overwrite_or_promotion_and_preserves_seeder_guard(): void
    {
        $originalEnv = $this->app['env'];

        try {
            // Simula ambiente de produção para comprovar compatibilidade com APP_ENV=production
            $this->app->detectEnvironment(static fn (): string => 'production');

            // 1. AdminUserSeeder continua bloqueado (no-op seguro) em produção
            (new AdminUserSeeder)->run();
            $this->assertSame(0, User::query()->where('role', UserRole::Admin->value)->count());

            // 2. Comando CLI cria administrador verificado sem expor senha na saída
            $secretPassword = 'Prata925# Forte2026';
            $this->artisan('app:create-admin')
                ->expectsQuestion('Nome completo do administrador', 'Proprietária A. Pratas')
                ->expectsQuestion('E-mail do administrador', 'GESTAO@APRATAS925.COM')
                ->expectsQuestion('Senha do administrador (mínimo 12 caracteres, com letras e números)', $secretPassword)
                ->expectsQuestion('Confirme a senha do administrador', $secretPassword)
                ->doesntExpectOutputToContain($secretPassword)
                ->expectsOutputToContain('Administrador [gestao@apratas925.com] criado com sucesso')
                ->assertExitCode(0);

            $createdAdmin = User::query()->where('email', 'gestao@apratas925.com')->firstOrFail();
            $this->assertTrue($createdAdmin->isAdmin());
            $this->assertNotNull($createdAdmin->email_verified_at);
            $this->assertTrue(Hash::check($secretPassword, $createdAdmin->password));

            // 3. Recusa sobrescrever administrador existente
            $originalHash = $createdAdmin->password;
            $this->artisan('app:create-admin')
                ->expectsQuestion('Nome completo do administrador', 'Tentativa Sobrescrita')
                ->expectsQuestion('E-mail do administrador', 'gestao@apratas925.com')
                ->expectsOutputToContain('nunca são sobrescritas nem promovidas')
                ->assertExitCode(1);

            $this->assertSame($originalHash, $createdAdmin->fresh()->password);

            // 4. Recusa promover implicitamente cliente existente
            $customer = User::factory()->create([
                'email' => 'cliente@apratas925.com',
                'role' => UserRole::Customer,
            ]);
            $customerHash = $customer->password;

            $this->artisan('app:create-admin')
                ->expectsQuestion('Nome completo do administrador', 'Cliente Existente')
                ->expectsQuestion('E-mail do administrador', 'cliente@apratas925.com')
                ->expectsOutputToContain('nunca são sobrescritas nem promovidas')
                ->assertExitCode(1);

            $customer->refresh();
            $this->assertSame(UserRole::Customer, $customer->role);
            $this->assertSame($customerHash, $customer->password);

            // 5. Rejeita confirmação divergente e senhas curtas/fracas
            $this->artisan('app:create-admin')
                ->expectsQuestion('Nome completo do administrador', 'Outro Admin')
                ->expectsQuestion('E-mail do administrador', 'outro@apratas925.com')
                ->expectsQuestion('Senha do administrador (mínimo 12 caracteres, com letras e números)', 'Prata925# Forte2026')
                ->expectsQuestion('Confirme a senha do administrador', 'SenhaDiferente2026')
                ->expectsOutputToContain('A confirmação de senha não confere.')
                ->assertExitCode(1);

            $this->artisan('app:create-admin')
                ->expectsQuestion('Nome completo do administrador', 'Outro Admin')
                ->expectsQuestion('E-mail do administrador', 'outro@apratas925.com')
                ->expectsQuestion('Senha do administrador (mínimo 12 caracteres, com letras e números)', 'curta123')
                ->expectsQuestion('Confirme a senha do administrador', 'curta123')
                ->assertExitCode(1);

            $this->assertDatabaseMissing('users', ['email' => 'outro@apratas925.com']);
        } finally {
            $this->app->detectEnvironment(static fn (): string => (string) $originalEnv);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function writeTempReleases(array $data): string
    {
        $path = tempnam(sys_get_temp_dir(), 'apratas_releases_');
        if ($path === false) {
            throw new RuntimeException('Não foi possível criar arquivo temporário de releases.');
        }

        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->tempFiles[] = $path;

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function makeReleasePayload(string $version, string $title, bool $showModal = true): array
    {
        return [
            'version' => $version,
            'release_date' => '2026-11-29',
            'title' => $title,
            'summary' => "Resumo operacional da {$title}.",
            'highlights' => [
                "Benefício prático principal da {$title}.",
            ],
            'show_modal' => $showModal,
        ];
    }
}
