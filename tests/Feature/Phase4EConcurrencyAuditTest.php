<?php

namespace Tests\Feature;

use App\Exceptions\Admin\AdminDomainException;
use App\Exceptions\Orders\OrderDomainException;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\OrderService;
use App\View\Composers\StorefrontLayoutComposer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class Phase4EConcurrencyAuditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(
            0,
            DB::transactionLevel(),
            'Testes de concorrência real exigem autocommit para visibilidade entre processos MySQL.'
        );

        $this->wipeTestingTables();
    }

    protected function tearDown(): void
    {
        $this->wipeTestingTables();

        parent::tearDown();
    }

    private function wipeTestingTables(): void
    {
        $this->assertSafeTestingDatabase();

        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        foreach ([
            'payment_transactions',
            'order_items',
            'orders',
            'product_images',
            'product_variants',
            'products',
            'categories',
            'store_settings',
            'sessions',
            'cache',
            'cache_locks',
            'users',
        ] as $table) {
            DB::table($table)->truncate();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * @param  array<int, array<string, mixed>>  $workerConfigs
     * @return array<int, array<string, mixed>>
     */
    private function runConcurrentWorkers(array $workerConfigs): array
    {
        $barrierDir = storage_path('framework/testing/barrier-4e-'.Str::uuid());
        File::ensureDirectoryExists($barrierDir);

        $workerScript = base_path('tests/Support/Phase4BConcurrencyWorker.php');
        $processes = [];

        try {
            foreach ($workerConfigs as $index => $workerConfig) {
                $workerId = (string) ($index + 1);
                $payload = base64_encode(json_encode(
                    $workerConfig + [
                        'barrier_dir' => $barrierDir,
                        'worker_id' => $workerId,
                    ],
                    JSON_THROW_ON_ERROR
                ));

                $process = new Process([PHP_BINARY, $workerScript, $payload], base_path());
                $process->setTimeout(25);
                $process->start();
                $processes[$workerId] = $process;
            }

            $waitDeadline = microtime(true) + 10.0;
            while (microtime(true) < $waitDeadline) {
                $allReady = true;
                foreach (array_keys($processes) as $workerId) {
                    if (! is_file($barrierDir.DIRECTORY_SEPARATOR."ready-{$workerId}")) {
                        $allReady = false;
                        break;
                    }
                }

                if ($allReady) {
                    break;
                }

                usleep(2_000);
            }

            file_put_contents($barrierDir.DIRECTORY_SEPARATOR.'go', '1');

            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $stdout = trim($process->getOutput());
                $stderr = trim($process->getErrorOutput());

                $this->assertSame(
                    0,
                    $process->getExitCode(),
                    "Worker falhou. STDERR: {$stderr} | STDOUT: {$stdout}"
                );

                $results[] = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            File::deleteDirectory($barrierDir);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function baseOrderPayload(int $variantId, int $quantity): array
    {
        return [
            'customer_name' => 'Comprador Multi-Sessão',
            'customer_email' => 'multisessao@apratas925.test',
            'customer_phone' => '5511977776666',
            'shipping_zip' => '01310-100',
            'shipping_street' => 'Avenida Paulista',
            'shipping_number' => '1000',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'items' => [
                ['variant_id' => $variantId, 'quantity' => $quantity],
            ],
        ];
    }

    public function test_pending_orders_limit_is_enforced_atomically_across_concurrent_sessions_of_same_buyer(): void
    {
        StoreSetting::factory()->create(['whatsapp_number' => '5511976543210']);

        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '120.00']);
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 20]);
        $buyer = User::factory()->customer()->create();

        $maxPending = max(1, (int) config('store.orders.max_pending_per_buyer', 5));
        $orderService = app(OrderService::class);

        // Preenche (maxPending - 1) pedidos pendentes para deixar apenas 1 vaga
        for ($i = 1; $i < $maxPending; $i++) {
            $orderService->createWhatsAppOrder($this->baseOrderPayload($variant->id, 1), $buyer);
        }

        // Dispara 2 sessões distintas simultâneas do MESMO comprador disputando a última vaga pendente
        $results = $this->runConcurrentWorkers([
            [
                'action' => 'create_whatsapp_order',
                'use_database_session_and_cache' => true,
                'user_id' => $buyer->id,
                'buyer_session_id' => 'browser-session-A',
                'order_payload' => $this->baseOrderPayload($variant->id, 1),
            ],
            [
                'action' => 'create_whatsapp_order',
                'use_database_session_and_cache' => true,
                'user_id' => $buyer->id,
                'buyer_session_id' => 'browser-session-B',
                'order_payload' => $this->baseOrderPayload($variant->id, 1),
            ],
        ]);

        $successes = array_values(array_filter($results, static fn (array $r): bool => $r['ok'] === true));
        $failures = array_values(array_filter($results, static fn (array $r): bool => $r['ok'] === false));

        $this->assertCount(1, $successes);
        $this->assertCount(1, $failures);
        $this->assertSame(OrderDomainException::class, $failures[0]['exception']);
        $this->assertSame($maxPending, Order::query()->where('user_id', $buyer->id)->count());
        $this->assertSame(20 - $maxPending, $variant->fresh()->stock_quantity);
    }

    public function test_store_setting_maintains_single_record_under_concurrent_initial_upserts(): void
    {
        $this->assertSame(0, DB::table('store_settings')->count());

        $results = $this->runConcurrentWorkers([
            [
                'action' => 'admin_update_store_setting',
                'use_database_session_and_cache' => true,
                'whatsapp_number' => '5511987654321',
                'free_shipping_label' => 'Frete Grátis Concorrente A',
            ],
            [
                'action' => 'storefront_read_settings',
                'use_database_session_and_cache' => true,
            ],
            [
                'action' => 'admin_update_store_setting',
                'use_database_session_and_cache' => true,
                'whatsapp_number' => '5511976543210',
                'free_shipping_label' => 'Frete Grátis Concorrente B',
            ],
            [
                'action' => 'storefront_read_settings',
                'use_database_session_and_cache' => true,
            ],
            [
                'action' => 'admin_update_store_setting',
                'use_database_session_and_cache' => true,
                'whatsapp_number' => '5521988887777',
                'free_shipping_label' => 'Frete Grátis Concorrente C',
            ],
        ]);

        foreach ($results as $res) {
            $this->assertTrue($res['ok'], json_encode($res));
        }

        $this->assertSame(1, DB::table('store_settings')->count());
        $this->assertSame(1, (int) DB::table('store_settings')->value('singleton_key'));

        // Garante que após a rajada concorrente de upserts + leituras, o cache compartilhado reflete exatamente o valor comitado
        $committedRow = DB::table('store_settings')->where('singleton_key', 1)->first();
        $this->assertNotNull($committedRow);

        $previousCache = config('cache.default');
        try {
            config(['cache.default' => 'database']);
            $composer = $this->app->make(StorefrontLayoutComposer::class);
            $composer->flushMemoized();
            $resolvedAfterCommit = $composer->resolveStoreSettings();

            $this->assertSame((string) $committedRow->whatsapp_number, $resolvedAfterCommit->whatsapp_number);
            $this->assertSame((string) $committedRow->free_shipping_label, $resolvedAfterCommit->free_shipping_label);
        } finally {
            config(['cache.default' => $previousCache]);
        }
    }

    public function test_concurrent_category_soft_delete_and_product_creation_never_deadlock_or_orphan_product(): void
    {
        for ($iteration = 1; $iteration <= 3; $iteration++) {
            $category = Category::factory()->create([
                'name' => "Categoria Corrida {$iteration}",
                'slug' => "categoria-corrida-{$iteration}",
            ]);

            $results = $this->runConcurrentWorkers([
                [
                    'action' => 'admin_soft_delete_category',
                    'category_id' => $category->id,
                ],
                [
                    'action' => 'admin_create_product',
                    'product_data' => [
                        'category_id' => $category->id,
                        'name' => "Produto Corrida {$iteration}",
                        'slug' => "produto-corrida-{$iteration}",
                        'material_purity' => '925',
                        'base_price' => '199.90',
                        'is_active' => true,
                        'is_featured' => false,
                    ],
                ],
            ]);

            $deleteRes = $results[0];
            $createRes = $results[1];

            $freshCategory = Category::withTrashed()->findOrFail($category->id);
            $activeProductsCount = Product::query()->where('category_id', $category->id)->count();

            if ($freshCategory->trashed()) {
                $this->assertTrue($deleteRes['ok']);
                $this->assertFalse($createRes['ok']);
                $this->assertSame(AdminDomainException::class, $createRes['exception']);
                $this->assertSame(0, $activeProductsCount);
            } else {
                $this->assertTrue($createRes['ok']);
                $this->assertFalse($deleteRes['ok']);
                $this->assertSame(AdminDomainException::class, $deleteRes['exception']);
                $this->assertSame(1, $activeProductsCount);
            }
        }
    }
}
