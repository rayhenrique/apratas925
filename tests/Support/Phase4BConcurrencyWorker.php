<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\User;
use App\Services\Admin\AdminCatalogService;
use App\Services\Admin\InventoryService;
use App\Services\Admin\StoreSettingService;
use App\Services\OrderService;
use App\View\Composers\StorefrontLayoutComposer;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';
putenv('APP_ENV=testing');

require dirname(__DIR__, 2).'/vendor/autoload.php';

$payloadJson = $argv[1] ?? '';
if ($payloadJson === '') {
    fwrite(STDERR, "Missing worker payload.\n");
    exit(1);
}

/** @var array<string, mixed> $config */
$config = json_decode(base64_decode($payloadJson), true, 512, JSON_THROW_ON_ERROR);

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

if (($config['use_database_session_and_cache'] ?? false) === true) {
    config()->set('session.driver', 'database');
    config()->set('cache.default', 'database');
    config()->set('session.block_store', 'database');
}

$connection = (string) config('database.default');
TestCase::validateTestingDatabaseConfig(
    environment: $app->environment(),
    connection: $connection,
    database: (string) config("database.connections.{$connection}.database"),
    username: (string) config("database.connections.{$connection}.username"),
);

// Abre conexão MySQL própria deste processo antes da barreira de sincronização
DB::connection()->getPdo();

$barrierDir = (string) $config['barrier_dir'];
$workerId = (string) $config['worker_id'];
file_put_contents($barrierDir.DIRECTORY_SEPARATOR."ready-{$workerId}", '1');

$deadline = microtime(true) + 5.0;
while (! is_file($barrierDir.DIRECTORY_SEPARATOR.'go') && microtime(true) < $deadline) {
    usleep(1_500);
}

$action = (string) $config['action'];
$result = ['ok' => false];

try {
    switch ($action) {
        case 'http_cart_add':
            /** @var HttpKernel $httpKernel */
            $httpKernel = $app->make(HttpKernel::class);
            $cookieName = (string) config('session.cookie');
            $encryptedCookie = (string) $config['encrypted_session_cookie'];

            $request = Request::create(
                uri: 'http://127.0.0.1:8000/carrinho/itens',
                method: 'POST',
                parameters: [
                    '_token' => (string) $config['csrf_token'],
                    'product_variant_id' => (int) $config['variant_id'],
                    'quantity' => (int) $config['quantity'],
                ],
                cookies: [
                    $cookieName => $encryptedCookie,
                ],
                server: [
                    'HTTP_ACCEPT' => 'application/json',
                    'REMOTE_ADDR' => '127.0.0.1',
                ],
            );

            $response = $httpKernel->handle($request);
            $httpKernel->terminate($request, $response);

            $result = [
                'ok' => $response->getStatusCode() >= 200 && $response->getStatusCode() < 300,
                'http_status' => $response->getStatusCode(),
                'body' => json_decode((string) $response->getContent(), true),
            ];
            break;

        case 'create_whatsapp_order':
            /** @var OrderService $orderService */
            $orderService = $app->make(OrderService::class);
            $buyer = isset($config['user_id']) && $config['user_id'] !== null
                ? User::query()->find((int) $config['user_id'])
                : null;

            $order = $orderService->createWhatsAppOrder(
                payload: (array) $config['order_payload'],
                buyer: $buyer,
                buyerSessionId: isset($config['buyer_session_id']) ? (string) $config['buyer_session_id'] : null,
            );

            $result = [
                'ok' => true,
                'order_id' => $order->id,
                'order_number' => $order->order_number,
            ];
            break;

        case 'confirm_payment':
            /** @var OrderService $orderService */
            $orderService = $app->make(OrderService::class);
            $order = $orderService->confirmPayment((int) $config['order_id']);

            $result = [
                'ok' => true,
                'status' => $order->status->value,
            ];
            break;

        case 'expire_order':
            /** @var OrderService $orderService */
            $orderService = $app->make(OrderService::class);
            $expired = $orderService->expireOrder((int) $config['order_id']);

            $result = [
                'ok' => true,
                'expired' => $expired,
            ];
            break;

        case 'admin_adjust_stock':
            /** @var InventoryService $inventoryService */
            $inventoryService = $app->make(InventoryService::class);
            $updatedVariant = $inventoryService->adjustStock(
                (int) $config['variant_id'],
                (int) $config['delta'],
            );

            $result = [
                'ok' => true,
                'stock_quantity' => $updatedVariant->stock_quantity,
            ];
            break;

        case 'admin_update_store_setting':
            /** @var StoreSettingService $settingService */
            $settingService = $app->make(StoreSettingService::class);
            $setting = $settingService->update([
                'whatsapp_number' => (string) $config['whatsapp_number'],
                'free_shipping_label' => (string) $config['free_shipping_label'],
            ]);

            $result = [
                'ok' => true,
                'id' => $setting->id,
                'whatsapp_number' => $setting->whatsapp_number,
            ];
            break;

        case 'storefront_read_settings':
            /** @var StorefrontLayoutComposer $composer */
            $composer = $app->make(StorefrontLayoutComposer::class);
            $resolved = $composer->resolveStoreSettings();

            $result = [
                'ok' => true,
                'whatsapp_number' => $resolved->whatsapp_number,
                'free_shipping_label' => $resolved->free_shipping_label,
            ];
            break;

        case 'admin_soft_delete_category':
            /** @var AdminCatalogService $catalogService */
            $catalogService = $app->make(AdminCatalogService::class);
            $category = Category::query()->findOrFail((int) $config['category_id']);
            $catalogService->softDeleteCategory($category);

            $result = [
                'ok' => true,
            ];
            break;

        case 'admin_create_product':
            /** @var AdminCatalogService $catalogService */
            $catalogService = $app->make(AdminCatalogService::class);
            $product = $catalogService->createProduct((array) $config['product_data']);

            $result = [
                'ok' => true,
                'product_id' => $product->id,
            ];
            break;

        default:
            throw new InvalidArgumentException("Unknown worker action: {$action}");
    }
} catch (Throwable $e) {
    $result = [
        'ok' => false,
        'exception' => $e::class,
        'message' => $e->getMessage(),
    ];
}

echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
