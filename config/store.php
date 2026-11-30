<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Configurações da Loja A. Pratas 925
    |--------------------------------------------------------------------------
    |
    | Em runtime, a tabela `store_settings` é a fonte de verdade para
    | `whatsapp_number` e `free_shipping_label`. As variáveis de ambiente
    | fornecem o valor inicial utilizado pelo seeder e fallback seguro.
    |
    */

    'whatsapp_number' => env('STORE_WHATSAPP_NUMBER', ''),

    'free_shipping_label' => env('STORE_FREE_SHIPPING_LABEL', 'Frete Grátis para Todo o Brasil'),

    'seed_demo_catalog' => (bool) env('STORE_SEED_DEMO_CATALOG', false),

    'checkout' => [
        'whatsapp_enabled' => (bool) env('CHECKOUT_WHATSAPP_ENABLED', true),
        'mercado_pago_enabled' => (bool) env('CHECKOUT_MERCADO_PAGO_ENABLED', false),
    ],

    'orders' => [
        'reservation_hours' => max(1, (int) env('ORDER_RESERVATION_HOURS', 24)),
        'guest_token_ttl_days' => max(1, (int) env('ORDER_GUEST_TOKEN_TTL_DAYS', 30)),
        'checkout_attempt_ttl_minutes' => max(1, (int) env('ORDER_CHECKOUT_ATTEMPT_TTL_MINUTES', 30)),
        'max_units_per_order' => max(1, (int) env('ORDER_MAX_UNITS', 50)),
        'max_distinct_items_per_order' => max(1, (int) env('ORDER_MAX_DISTINCT_ITEMS', 25)),
        'max_pending_per_buyer' => max(1, (int) env('ORDER_MAX_PENDING_PER_BUYER', 5)),
    ],

    'admin' => [
        'low_stock_threshold' => max(1, (int) env('STORE_LOW_STOCK_THRESHOLD', 3)),
    ],

    'releases_path' => resource_path('releases.json'),

    'images' => [
        'disk' => 'public',
        'max_kb' => 5120,
        'batch_max_files' => 8,
        'batch_max_kb' => 15360,
        'max_display_edge' => 2400,
        'min_width' => 100,
        'min_height' => 100,
        'max_width' => 4096,
        'max_height' => 4096,
        'max_pixels' => max(10_000, (int) env('STORE_IMAGE_MAX_PIXELS', 12_500_000)),
        'max_memory_bytes' => max(8 * 1024 * 1024, (int) env('STORE_IMAGE_MAX_MEMORY_BYTES', 64 * 1024 * 1024)),
        'jpeg_quality' => 88,
        'webp_quality' => 88,
        'png_compression' => 6,
        'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
    ],

    'testing_database' => 'apratas925_testing',

    'protected_databases' => [
        'apratas925',
    ],

    'placeholder_whatsapp_numbers' => [
        '5500000000000',
        '0000000000000',
        '00000000000',
        '5511999999999',
        '11999999999',
    ],

    'admin_seed' => [
        'name' => env('ADMIN_SEED_NAME', 'Administrador A. Pratas 925'),
        'email' => env('ADMIN_SEED_EMAIL', 'admin@apratas925.com'),
        'phone' => env('ADMIN_SEED_PHONE'),
        'password' => env('ADMIN_SEED_PASSWORD'),
    ],

];
