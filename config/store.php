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
