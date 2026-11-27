<?php

namespace Tests\Feature;

use Database\Seeders\AdminUserSeeder;
use Database\Seeders\CatalogDemoSeeder;
use Database\Seeders\StoreSettingSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class Phase1FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mysql_strict_mode_is_active_and_database_is_testing(): void
    {
        $databaseName = DB::selectOne('SELECT DATABASE() AS db')->db;
        $sqlMode = (string) DB::selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;

        $this->assertSame('apratas925_testing', $databaseName);
        $this->assertStringContainsString('STRICT_TRANS_TABLES', $sqlMode);
    }

    public function test_testing_database_guard_rejects_main_database_and_privileged_users(): void
    {
        $this->expectException(RuntimeException::class);
        TestCase::validateTestingDatabaseConfig('testing', 'mysql', 'apratas925', 'apratas925_test');
    }

    public function test_testing_database_guard_rejects_root_and_app_users(): void
    {
        try {
            TestCase::validateTestingDatabaseConfig('testing', 'mysql', 'apratas925_testing', 'root');
            $this->fail('Deveria bloquear usuário root nos testes.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('root', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        TestCase::validateTestingDatabaseConfig('testing', 'mysql', 'apratas925_testing', 'apratas925_app');
    }

    public function test_testing_database_guard_rejects_sqlite(): void
    {
        $this->expectException(RuntimeException::class);
        TestCase::validateTestingDatabaseConfig('testing', 'sqlite', ':memory:', 'apratas925_test');
    }

    public function test_all_expected_tables_columns_and_soft_deletes_exist(): void
    {
        $expectedTables = [
            'users',
            'categories',
            'products',
            'product_images',
            'product_variants',
            'orders',
            'order_items',
            'payment_transactions',
            'store_settings',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabela [{$table}] não encontrada.");
        }

        $this->assertTrue(Schema::hasColumns('users', ['id', 'name', 'email', 'phone', 'password', 'role']));
        $this->assertTrue(Schema::hasColumn('categories', 'deleted_at'));
        $this->assertTrue(Schema::hasColumn('products', 'deleted_at'));
        $this->assertTrue(Schema::hasColumn('product_variants', 'deleted_at'));

        // SoftDeletes deve existir apenas em categories, products e product_variants
        $this->assertFalse(Schema::hasColumn('users', 'deleted_at'));
        $this->assertFalse(Schema::hasColumn('product_images', 'deleted_at'));
        $this->assertFalse(Schema::hasColumn('orders', 'deleted_at'));
        $this->assertFalse(Schema::hasColumn('order_items', 'deleted_at'));
        $this->assertFalse(Schema::hasColumn('payment_transactions', 'deleted_at'));
        $this->assertFalse(Schema::hasColumn('store_settings', 'deleted_at'));
    }

    public function test_foreign_keys_and_approved_indexes_exist(): void
    {
        $fks = collect(DB::select("
            SELECT kcu.TABLE_NAME, kcu.COLUMN_NAME, kcu.REFERENCED_TABLE_NAME, rc.DELETE_RULE
            FROM information_schema.KEY_COLUMN_USAGE kcu
            JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
              ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
             AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
            WHERE kcu.CONSTRAINT_SCHEMA = DATABASE()
              AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
        "));

        $this->assertSame(
            'RESTRICT',
            $fks->first(fn ($r) => $r->TABLE_NAME === 'products' && $r->COLUMN_NAME === 'category_id')?->DELETE_RULE
        );
        $this->assertSame(
            'CASCADE',
            $fks->first(fn ($r) => $r->TABLE_NAME === 'product_images' && $r->COLUMN_NAME === 'product_id')?->DELETE_RULE
        );
        $this->assertSame(
            'CASCADE',
            $fks->first(fn ($r) => $r->TABLE_NAME === 'product_variants' && $r->COLUMN_NAME === 'product_id')?->DELETE_RULE
        );
        $this->assertSame(
            'SET NULL',
            $fks->first(fn ($r) => $r->TABLE_NAME === 'orders' && $r->COLUMN_NAME === 'user_id')?->DELETE_RULE
        );
        $this->assertSame(
            'CASCADE',
            $fks->first(fn ($r) => $r->TABLE_NAME === 'order_items' && $r->COLUMN_NAME === 'order_id')?->DELETE_RULE
        );
        $this->assertSame(
            'SET NULL',
            $fks->first(fn ($r) => $r->TABLE_NAME === 'order_items' && $r->COLUMN_NAME === 'product_variant_id')?->DELETE_RULE
        );
        $this->assertSame(
            'CASCADE',
            $fks->first(fn ($r) => $r->TABLE_NAME === 'payment_transactions' && $r->COLUMN_NAME === 'order_id')?->DELETE_RULE
        );

        $indexes = collect(DB::select("
            SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
            GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE
        "));

        $this->assertNotNull($indexes->first(fn ($i) => $i->TABLE_NAME === 'categories' && $i->cols === 'is_active,sort_order'));
        $this->assertNotNull($indexes->first(fn ($i) => $i->TABLE_NAME === 'products' && $i->cols === 'category_id,is_active'));
        $this->assertNotNull($indexes->first(fn ($i) => $i->TABLE_NAME === 'products' && $i->cols === 'is_active,is_featured'));
        $this->assertNotNull($indexes->first(fn ($i) => $i->TABLE_NAME === 'orders' && $i->cols === 'status,created_at'));

        $uniquePaymentIdx = $indexes->first(
            fn ($i) => $i->TABLE_NAME === 'payment_transactions'
                && (int) $i->NON_UNIQUE === 0
                && $i->cols === 'gateway,provider_payment_id'
        );
        $this->assertNotNull($uniquePaymentIdx);
    }

    public function test_payment_transactions_unique_index_allows_multiple_nulls_and_blocks_duplicates(): void
    {
        $orderId = DB::table('orders')->insertGetId([
            'order_number' => 'AP-TEST-0001',
            'user_id' => null,
            'customer_name' => 'Cliente Teste',
            'customer_email' => 'cliente@teste.com',
            'customer_phone' => '5511988887777',
            'shipping_zip' => '01001000',
            'shipping_street' => 'Praça da Sé',
            'shipping_number' => '100',
            'shipping_complement' => null,
            'shipping_neighborhood' => 'Sé',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'checkout_channel' => 'mercado_pago',
            'status' => 'pending_payment',
            'subtotal_amount' => '150.00',
            'shipping_amount' => '0.00',
            'total_amount' => '150.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Múltiplos provider_payment_id NULL devem ser permitidos
        DB::table('payment_transactions')->insert([
            [
                'order_id' => $orderId,
                'gateway' => 'mercado_pago',
                'external_reference' => 'AP-TEST-0001-1',
                'provider_payment_id' => null,
                'status' => 'pending',
                'amount' => '150.00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'order_id' => $orderId,
                'gateway' => 'mercado_pago',
                'external_reference' => 'AP-TEST-0001-2',
                'provider_payment_id' => null,
                'status' => 'pending',
                'amount' => '150.00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('payment_transactions')->insert([
            'order_id' => $orderId,
            'gateway' => 'mercado_pago',
            'external_reference' => 'AP-TEST-0001-3',
            'provider_payment_id' => 'MP-999999',
            'status' => 'approved',
            'amount' => '150.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('payment_transactions')->insert([
            'order_id' => $orderId,
            'gateway' => 'mercado_pago',
            'external_reference' => 'AP-TEST-0001-4',
            'provider_payment_id' => 'MP-999999',
            'status' => 'approved',
            'amount' => '150.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_admin_user_seeder_is_idempotent_safe_and_never_promotes_customer(): void
    {
        $this->seed(AdminUserSeeder::class);

        $adminEmail = mb_strtolower((string) config('store.admin_seed.email'));
        $admin = DB::table('users')->where('email', $adminEmail)->first();

        $this->assertNotNull($admin);
        $this->assertSame('admin', $admin->role);
        $this->assertTrue(Hash::check((string) config('store.admin_seed.password'), $admin->password));

        $originalHash = $admin->password;

        // Mesmo se a senha configurada mudar, não redefine a senha de admin existente
        config()->set('store.admin_seed.password', 'OutraSenhaSuperForte!987654');
        $this->seed(AdminUserSeeder::class);

        $adminAfter = DB::table('users')->where('email', $adminEmail)->first();
        $this->assertSame($originalHash, $adminAfter->password);

        // Não promove cliente existente para admin
        $customerEmail = 'cliente.existente@apratas925.com';
        DB::table('users')->insert([
            'name' => 'Cliente Existente',
            'email' => $customerEmail,
            'password' => Hash::make('ClienteSenhaForte!987'),
            'role' => 'customer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        config()->set('store.admin_seed.email', $customerEmail);
        $this->seed(AdminUserSeeder::class);

        $customerAfter = DB::table('users')->where('email', $customerEmail)->first();
        $this->assertSame('customer', $customerAfter->role);
    }

    public function test_admin_user_seeder_rejects_predictable_passwords(): void
    {
        config()->set('store.admin_seed.email', 'novo.admin@apratas925.com');
        config()->set('store.admin_seed.password', 'admin123');

        $this->expectException(RuntimeException::class);
        $this->seed(AdminUserSeeder::class);
    }

    public function test_store_setting_seeder_does_not_overwrite_existing_settings_and_validates_placeholder(): void
    {
        $this->seed(StoreSettingSeeder::class);

        $setting = DB::table('store_settings')->first();
        $this->assertNotNull($setting);
        $this->assertSame('Frete Grátis para Todo o Brasil', $setting->free_shipping_label);

        DB::table('store_settings')->where('id', $setting->id)->update([
            'whatsapp_number' => '5511976543210',
            'free_shipping_label' => 'Frete Grátis Customizado',
        ]);

        config()->set('store.whatsapp_number', '5511900001111');
        $this->seed(StoreSettingSeeder::class);

        $this->assertSame(1, DB::table('store_settings')->count());
        $after = DB::table('store_settings')->first();
        $this->assertSame('5511976543210', $after->whatsapp_number);
        $this->assertSame('Frete Grátis Customizado', $after->free_shipping_label);

        $this->assertTrue(StoreSettingSeeder::isPlaceholderWhatsapp('5500000000000'));
        $this->assertTrue(StoreSettingSeeder::isPlaceholderWhatsapp('5511999999999'));
        $this->assertFalse(StoreSettingSeeder::isPlaceholderWhatsapp('5511976543210'));
    }

    public function test_catalog_demo_seeder_respects_flag_and_is_idempotent_without_overwriting(): void
    {
        // Flag desativada por padrão em testing
        config()->set('store.seed_demo_catalog', false);
        $this->seed(CatalogDemoSeeder::class);
        $this->assertSame(0, DB::table('categories')->count());

        // Flag ativada
        config()->set('store.seed_demo_catalog', true);
        $this->seed(CatalogDemoSeeder::class);

        $this->assertSame(5, DB::table('categories')->count());
        $this->assertGreaterThanOrEqual(5, DB::table('products')->count());
        $this->assertGreaterThan(0, DB::table('products')->where('is_featured', true)->count());
        $this->assertGreaterThan(0, DB::table('product_variants')->where('stock_quantity', 0)->count());

        $variant = DB::table('product_variants')->where('sku', 'AP-AN-SOL-14')->first();
        $this->assertNotNull($variant);

        DB::table('product_variants')->where('id', $variant->id)->update(['stock_quantity' => 99]);

        // Reexecução não sobrescreve estoques ou produtos existentes
        $this->seed(CatalogDemoSeeder::class);

        $variantAfter = DB::table('product_variants')->where('id', $variant->id)->first();
        $this->assertSame(99, (int) $variantAfter->stock_quantity);
    }
}
