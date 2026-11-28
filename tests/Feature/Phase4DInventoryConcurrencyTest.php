<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class Phase4DInventoryConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(
            0,
            DB::transactionLevel(),
            'Testes de concorrência real exigem autocommit para visibilidade entre conexões MySQL.'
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
        $barrierDir = storage_path('framework/testing/barrier-4d-'.Str::uuid());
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
            'customer_name' => 'Comprador Concorrente 4D',
            'customer_email' => 'concorrente4d@apratas925.test',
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

    public function test_concurrent_admin_stock_adjustments_never_lose_updates(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '180.00']);
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 10]);

        $results = $this->runConcurrentWorkers([
            ['action' => 'admin_adjust_stock', 'variant_id' => $variant->id, 'delta' => 5],
            ['action' => 'admin_adjust_stock', 'variant_id' => $variant->id, 'delta' => 3],
        ]);

        $this->assertTrue($results[0]['ok'], json_encode($results[0]));
        $this->assertTrue($results[1]['ok'], json_encode($results[1]));
        $this->assertSame(18, $variant->fresh()->stock_quantity);
    }

    public function test_concurrent_admin_stock_increment_and_checkout_preserve_exact_balance(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '210.00']);
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 5]);
        $buyer = User::factory()->customer()->create();

        $results = $this->runConcurrentWorkers([
            ['action' => 'admin_adjust_stock', 'variant_id' => $variant->id, 'delta' => 5],
            [
                'action' => 'create_whatsapp_order',
                'user_id' => $buyer->id,
                'order_payload' => $this->baseOrderPayload($variant->id, 2),
            ],
        ]);

        $this->assertTrue($results[0]['ok'], json_encode($results[0]));
        $this->assertTrue($results[1]['ok'], json_encode($results[1]));
        $this->assertSame(8, $variant->fresh()->stock_quantity);
    }

    public function test_concurrent_admin_decrement_and_checkout_allow_only_single_winner_without_negative_stock(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '240.00']);
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 4]);
        $buyer = User::factory()->customer()->create();

        $results = $this->runConcurrentWorkers([
            ['action' => 'admin_adjust_stock', 'variant_id' => $variant->id, 'delta' => -3],
            [
                'action' => 'create_whatsapp_order',
                'user_id' => $buyer->id,
                'order_payload' => $this->baseOrderPayload($variant->id, 3),
            ],
        ]);

        $successes = array_values(array_filter($results, static fn (array $r): bool => $r['ok'] === true));
        $failures = array_values(array_filter($results, static fn (array $r): bool => $r['ok'] === false));

        $this->assertCount(1, $successes);
        $this->assertCount(1, $failures);
        $this->assertSame(1, $variant->fresh()->stock_quantity);
    }

    public function test_concurrent_admin_adjustment_and_order_expiration_restoration_preserve_exact_stock(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '150.00']);
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 3]);

        $order = app(OrderService::class)->createWhatsAppOrder($this->baseOrderPayload($variant->id, 2));
        $this->assertSame(1, $variant->fresh()->stock_quantity);

        Order::query()->whereKey($order->id)->update(['reserved_until' => now()->subMinute()]);

        $results = $this->runConcurrentWorkers([
            ['action' => 'admin_adjust_stock', 'variant_id' => $variant->id, 'delta' => 4],
            ['action' => 'expire_order', 'order_id' => $order->id],
        ]);

        $this->assertTrue($results[0]['ok'], json_encode($results[0]));
        $this->assertTrue($results[1]['ok'], json_encode($results[1]));
        $this->assertTrue($results[1]['expired']);
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->stock_restored_at);
        $this->assertSame(7, $variant->fresh()->stock_quantity);
    }
}
