<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\Orders\InvalidOrderTransitionException;
use App\Exceptions\Orders\OrderDomainException;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class Phase4BConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(
            0,
            DB::transactionLevel(),
            'Testes de concorrência real exigem autocommit (sem transação aberta) para visibilidade entre processos.'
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
     * Dispara N processos PHP independentes sincronizados por barreira de arquivo,
     * cada um abrindo sua própria conexão TCP com `apratas925_testing`.
     *
     * @param  array<int, array<string, mixed>>  $workerConfigs
     * @return array<int, array<string, mixed>>
     */
    private function runConcurrentWorkers(array $workerConfigs): array
    {
        $barrierDir = storage_path('framework/testing/barrier-'.Str::uuid());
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

            // Aguarda todos os processos carregarem o framework e conectarem ao MySQL antes de liberar a largada simultânea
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
                    "Worker falhou ao executar. STDERR: {$stderr} | STDOUT: {$stdout}"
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
    private function baseOrderPayload(int $variantId, int $quantity, ?string $idempotencyKey = null): array
    {
        return [
            'idempotency_key' => $idempotencyKey,
            'customer_name' => 'Compradora Concorrente',
            'customer_email' => 'concorrente@apratas925.test',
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

    public function test_native_session_blocking_prevents_lost_updates_and_stock_overflow_on_concurrent_cart_requests(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '150.00']);
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 5]);

        // Prepara uma sessão real persistida na tabela `sessions` usando o handler nativo do Laravel
        $sessionId = Str::random(40);
        $dbSession = app('session')->driver('database');
        $dbSession->setId($sessionId);
        $dbSession->start();
        $csrfToken = $dbSession->token();
        $dbSession->save();

        /** @var Encrypter $encrypter */
        $encrypter = app(Encrypter::class);
        $cookieName = (string) config('session.cookie');
        $encryptedSessionCookie = $encrypter->encrypt(
            CookieValuePrefix::create($cookieName, $encrypter->getKey()).$sessionId,
            false
        );

        // 1. Duas requisições HTTP concorrentes somando 2 + 2 unidades na MESMA sessão -> resultado exato = 4 (sem lost update)
        $results = $this->runConcurrentWorkers([
            [
                'action' => 'http_cart_add',
                'use_database_session_and_cache' => true,
                'encrypted_session_cookie' => $encryptedSessionCookie,
                'csrf_token' => $csrfToken,
                'variant_id' => $variant->id,
                'quantity' => 2,
            ],
            [
                'action' => 'http_cart_add',
                'use_database_session_and_cache' => true,
                'encrypted_session_cookie' => $encryptedSessionCookie,
                'csrf_token' => $csrfToken,
                'variant_id' => $variant->id,
                'quantity' => 2,
            ],
        ]);

        $this->assertTrue($results[0]['ok'], json_encode($results[0], JSON_UNESCAPED_UNICODE));
        $this->assertTrue($results[1]['ok'], json_encode($results[1], JSON_UNESCAPED_UNICODE));

        $reloadedSession = app('session')->driver('database');
        $reloadedSession->setId($sessionId);
        $reloadedSession->start();
        $this->assertSame(4, $reloadedSession->get("cart.items.{$variant->id}.quantity"));

        // 2. Mais duas requisições concorrentes tentando +1 e +1 quando restam apenas 5 em estoque (4 + 1 = 5 ok; 5 + 1 = 6 falha 422)
        $secondWave = $this->runConcurrentWorkers([
            [
                'action' => 'http_cart_add',
                'use_database_session_and_cache' => true,
                'encrypted_session_cookie' => $encryptedSessionCookie,
                'csrf_token' => $csrfToken,
                'variant_id' => $variant->id,
                'quantity' => 1,
            ],
            [
                'action' => 'http_cart_add',
                'use_database_session_and_cache' => true,
                'encrypted_session_cookie' => $encryptedSessionCookie,
                'csrf_token' => $csrfToken,
                'variant_id' => $variant->id,
                'quantity' => 1,
            ],
        ]);

        $statuses = array_column($secondWave, 'http_status');
        sort($statuses);
        $this->assertSame([200, 422], $statuses);

        $reloadedAfter = app('session')->driver('database');
        $reloadedAfter->setId($sessionId);
        $reloadedAfter->start();
        $this->assertSame(5, $reloadedAfter->get("cart.items.{$variant->id}.quantity"));
    }

    public function test_two_concurrent_buyers_competing_for_last_unit_results_in_single_winner_and_zero_stock(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '189.90']);
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 1]);

        $buyer1 = User::factory()->customer()->create();
        $buyer2 = User::factory()->customer()->create();

        $results = $this->runConcurrentWorkers([
            [
                'action' => 'create_whatsapp_order',
                'user_id' => $buyer1->id,
                'order_payload' => $this->baseOrderPayload($variant->id, 1),
            ],
            [
                'action' => 'create_whatsapp_order',
                'user_id' => $buyer2->id,
                'order_payload' => $this->baseOrderPayload($variant->id, 1),
            ],
        ]);

        $successes = array_values(array_filter($results, static fn (array $r): bool => $r['ok'] === true));
        $failures = array_values(array_filter($results, static fn (array $r): bool => $r['ok'] === false));

        $this->assertCount(1, $successes);
        $this->assertCount(1, $failures);
        $this->assertSame(OrderDomainException::class, $failures[0]['exception']);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(0, $variant->fresh()->stock_quantity);
    }

    public function test_concurrent_duplicate_submissions_with_same_idempotency_key_create_one_order_and_deduct_once(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '110.00']);
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 5]);
        $buyer = User::factory()->customer()->create();

        $sharedPayload = $this->baseOrderPayload($variant->id, 2, 'idem-race-key-925');

        $results = $this->runConcurrentWorkers([
            [
                'action' => 'create_whatsapp_order',
                'user_id' => $buyer->id,
                'order_payload' => $sharedPayload,
            ],
            [
                'action' => 'create_whatsapp_order',
                'user_id' => $buyer->id,
                'order_payload' => $sharedPayload,
            ],
        ]);

        $this->assertTrue($results[0]['ok'], json_encode($results[0], JSON_UNESCAPED_UNICODE));
        $this->assertTrue($results[1]['ok'], json_encode($results[1], JSON_UNESCAPED_UNICODE));
        $this->assertSame($results[0]['order_id'], $results[1]['order_id']);
        $this->assertSame($results[0]['order_number'], $results[1]['order_number']);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(3, $variant->fresh()->stock_quantity);
    }

    public function test_concurrent_race_between_confirmation_and_expiration_never_corrupts_stock_or_state(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '199.00']);
        $orderService = app(OrderService::class);

        for ($iteration = 1; $iteration <= 3; $iteration++) {
            $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 1]);
            $order = $orderService->createWhatsAppOrder($this->baseOrderPayload($variant->id, 1));

            // Torna a reserva elegível para expiração imediata (estoque atual = 0)
            Order::query()->whereKey($order->id)->update([
                'reserved_until' => now()->subMinute(),
            ]);
            $this->assertSame(0, $variant->fresh()->stock_quantity);

            $results = $this->runConcurrentWorkers([
                [
                    'action' => 'confirm_payment',
                    'order_id' => $order->id,
                ],
                [
                    'action' => 'expire_order',
                    'order_id' => $order->id,
                ],
            ]);

            $confirmOutcome = $results[0];
            $expireOutcome = $results[1];
            $finalOrder = $order->fresh();
            $finalStock = $variant->fresh()->stock_quantity;

            if ($finalOrder->status === OrderStatus::Paid) {
                $this->assertTrue($confirmOutcome['ok']);
                $this->assertTrue($expireOutcome['ok']);
                $this->assertFalse($expireOutcome['expired']);
                $this->assertNull($finalOrder->stock_restored_at);
                $this->assertSame(0, $finalStock);
            } else {
                // Com reserva já vencida, tanto `expireOrder` quanto `confirmPayment` (auto-expiração sem rollback)
                // garantem status Cancelled e restauração única do estoque (= 1), nunca dupla restauração (= 2).
                $this->assertSame(OrderStatus::Cancelled, $finalOrder->status);
                $this->assertTrue($expireOutcome['ok']);
                $this->assertFalse($confirmOutcome['ok']);
                $this->assertSame(InvalidOrderTransitionException::class, $confirmOutcome['exception']);
                $this->assertNotNull($finalOrder->stock_restored_at);
                $this->assertSame(1, $finalStock);
            }
        }
    }
}
