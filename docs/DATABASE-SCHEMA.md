# DATABASE-SCHEMA — A. Pratas 925 (`apratas925.com`)

## 1. Diagrama Textual de Entidades e Relacionamentos

```text
users (1) ────< (N) orders
categories (1) ────< (N) products
products (1) ────< (N) product_variants
products (1) ────< (N) product_images
orders (1) ────< (N) order_items
product_variants (1) ────< (N) order_items (nullOnDelete)
orders (1) ────< (N) payment_transactions
```

## 2. Definição Detalhada das Tabelas (MySQL 8.0+ / Laravel)

> **Ambiente e isolamento:** Plataforma de referência **PHP 8.4** com MySQL 8.0+ (`apratas925` como banco principal e `apratas925_testing` exclusivo para testes automatizados, ambos em `utf8mb4_unicode_ci` com `strict => true`).

### `users`
- `id`: `bigIncrements` (PK)
- `name`: `string` (120, not null)
- `email`: `string` (150, unique, not null)
- `phone`: `string` (20, nullable, index)
- `password`: `string` (not null)
- `role`: `enum('customer', 'admin')` (default `'customer'`, index)
- `email_verified_at`: `timestamp` (nullable)
- `remember_token`: `string` (100, nullable)
- `created_at`, `updated_at`: `timestamps`

### `categories`
- `id`: `bigIncrements` (PK)
- `name`: `string` (100, not null)
- `slug`: `string` (120, unique, not null)
- `description`: `text` (nullable)
- `cover_path`: `string` (nullable). Caminho da capa opcional em WebP no disco público.
- `is_active`: `boolean` (default `true`, index)
- `sort_order`: `unsignedInteger` (default `0`)
- `created_at`, `updated_at`, `deleted_at`: `timestamps` + `softDeletes`
- Índices adicionais: `index(['is_active', 'sort_order'])`

### `products`
- `id`: `bigIncrements` (PK)
- `category_id`: `foreignId` -> `categories.id` (`restrict` on delete)
- `name`: `string` (150, not null)
- `slug`: `string` (170, unique, not null)
- `short_description`: `string` (255, nullable)
- `description`: `longText` (nullable)
- `material_purity`: `string` (30, default `'925'`)
- `base_price`: `decimal(10, 2)` (not null)
- `is_active`: `boolean` (default `true`, index)
- `is_featured`: `boolean` (default `false`, index)
- `created_at`, `updated_at`, `deleted_at`: `timestamps` + `softDeletes`
- Índices: `index(['category_id', 'is_active'])`, `index(['is_active', 'is_featured'])`

### `product_images`
- `id`: `bigIncrements` (PK)
- `product_id`: `foreignId` -> `products.id` (`cascade` on delete)
- `path`: `string` (255, not null)
- `alt_text`: `string` (150, nullable)
- `is_primary`: `boolean` (default `false`)
- `sort_order`: `unsignedInteger` (default `0`)
- `created_at`, `updated_at`: `timestamps`
- Índices: `index(['product_id', 'is_primary'])`

### `product_variants`
- `id`: `bigIncrements` (PK)
- `product_id`: `foreignId` -> `products.id` (`cascade` on delete)
- `label`: `string` (80, not null)
- `sku`: `string` (80, unique, not null)
- `price_override`: `decimal(10, 2)` (nullable)
- `stock_quantity`: `unsignedInteger` (default `0`, not null)
- `is_active`: `boolean` (default `true`, index)
- `created_at`, `updated_at`, `deleted_at`: `timestamps` + `softDeletes`
- Índices: `index(['product_id', 'is_active'])`

### `orders`
- `id`: `bigIncrements` (PK)
- `order_number`: `string` (30, unique, not null)
- `user_id`: `foreignId` -> `users.id` (nullable, `nullOnDelete`)
- `idempotency_scope_key`: `string` (190, nullable) — escopo do comprador (`user:{id}` ou hash de token de sessão/contexto)
- `idempotency_key`: `string` (120, unique, nullable) — chave de idempotência de submissão
- `idempotency_payload_hash`: `string` (64, nullable) — SHA-256 do payload normalizado
- `guest_token_hash`: `string` (64, unique, nullable) — SHA-256 do token criptográfico de 256 bits para consulta visitante
- `guest_token_expires_at`: `timestamp` (nullable) — expiração configurável do token visitante
- `guest_token_revoked_at`: `timestamp` (nullable) — revogação explícita do token visitante
- `customer_name`: `string` (150, not null)
- `customer_email`: `string` (150, not null)
- `customer_phone`: `string` (20, not null)
- `shipping_zip`: `string` (15, not null)
- `shipping_street`: `string` (180, not null)
- `shipping_number`: `string` (30, not null)
- `shipping_complement`: `string` (100, nullable)
- `shipping_neighborhood`: `string` (100, not null)
- `shipping_city`: `string` (100, not null)
- `shipping_state`: `string` (2, not null)
- `checkout_channel`: `enum('mercado_pago', 'whatsapp')` (not null, index)
- `status`: `enum('pending_payment', 'awaiting_whatsapp', 'paid', 'shipped', 'delivered', 'cancelled')` (default `'pending_payment'`, index)
- `subtotal_amount`: `decimal(10, 2)` (not null)
- `shipping_amount`: `decimal(10, 2)` (default `0.00`, not null)
- `total_amount`: `decimal(10, 2)` (not null)
- `tracking_code`: `string` (80, nullable)
- `stock_reserved_at`: `timestamp` (nullable)
- `reserved_until`: `timestamp` (nullable)
- `stock_restored_at`: `timestamp` (nullable)
- `whatsapp_sent_at`: `timestamp` (nullable)
- `paid_at`: `timestamp` (nullable)
- `cancelled_at`: `timestamp` (nullable)
- `cancellation_reason`: `string` (255, nullable)
- `notes`: `text` (nullable) — observações enviadas pelo cliente no checkout
- `internal_notes`: `text` (nullable) — notas internas restritas ao painel administrativo (nunca expostas ao cliente/visitante)
- `created_at`, `updated_at`: `timestamps`
- Índices adicionais: `index(['status', 'created_at'])`, `index(['status', 'reserved_until'])`, `index(['idempotency_scope_key', 'status'])`

### `order_items`
- `id`: `bigIncrements` (PK)
- `order_id`: `foreignId` -> `orders.id` (`cascade` on delete)
- `product_variant_id`: `foreignId` -> `product_variants.id` (nullable, `nullOnDelete`)
- `product_name`: `string` (150, not null)
- `variant_label`: `string` (80, not null)
- `sku`: `string` (80, not null)
- `unit_price`: `decimal(10, 2)` (not null)
- `quantity`: `unsignedInteger` (not null)
- `line_total`: `decimal(10, 2)` (not null)
- `created_at`, `updated_at`: `timestamps`

### `payment_transactions`
- `id`: `bigIncrements` (PK)
- `order_id`: `foreignId` -> `orders.id` (`cascade` on delete)
- `gateway`: `string` (30, default `'mercado_pago'`, not null)
- `external_reference`: `string` (120, not null, index)
- `provider_payment_id`: `string` (120, nullable, index)
- `payment_method`: `string` (40, nullable)
- `status`: `string` (40, not null, index)
- `amount`: `decimal(10, 2)` (not null)
- `payload`: `json` (nullable)
- `processed_at`: `timestamp` (nullable)
- `created_at`, `updated_at`: `timestamps`
- Índices adicionais: `unique(['gateway', 'provider_payment_id'])` (garante idempotência de webhooks na etapa VPS)

### `store_settings`
- `id`: `bigIncrements` (PK)
- `singleton_key`: `unsignedTinyInteger` (default `1`, `unique`, `check (singleton_key = 1)`) — garante registro único em banco mesmo sob concorrência
- `whatsapp_number`: `string` (20, not null)
- `free_shipping_label`: `string` (100, default `'Frete Grátis para Todo o Brasil'`)
- `created_at`, `updated_at`: `timestamps`
- Fonte de verdade em runtime para atendimento WhatsApp e mensagem de frete grátis.
