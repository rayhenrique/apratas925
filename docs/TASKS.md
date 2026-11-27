# TASKS — Plano de Execução Sequencial (`apratas925.com`)

- [x] **Fase 1: Setup, Envs e Migrations / Seeders**
  - [x] Configurar projeto Laravel (PHP 8.4 / `platform: 8.4.15`), conexão MySQL 8.0+ (`apratas925` e `apratas925_testing` isolado com usuários dedicados), `config/store.php` (`CHECKOUT_MERCADO_PAGO_ENABLED=false`), variáveis `MERCADO_PAGO_*` e `STORE_WHATSAPP_NUMBER` no `.env` e proteção contra comandos destrutivos.
  - [x] Adaptar `users` (`name(120)`, `email(150)`, `phone`, `role`) e criar migrations de `categories`, `products`, `product_images`, `product_variants`, `orders`, `order_items`, `payment_transactions` (incluindo índice único `(gateway, provider_payment_id)`) e `store_settings` com chaves estrangeiras e índices compostos aprovados.
  - [x] Criar seeders iniciais seguros e idempotentes (`AdminUserSeeder`, `StoreSettingSeeder` e `CatalogDemoSeeder` restrito a `local`/`testing`).

- [x] **Fase 2: Models, Relacionamentos, Casts e Factories**
  - [x] Implementar Models `Category`, `Product`, `ProductImage`, `ProductVariant`, `Order`, `OrderItem`, `PaymentTransaction` e `StoreSetting`, e atualizar `User` (`orders()`, proteção de `role`), com `$fillable`, casts (`decimal:2`, `boolean`, `array`, `datetime`, backed enums) e `SoftDeletes` exclusivamente em `Category`, `Product` e `ProductVariant`.
  - [x] Criar helper/accessor para preço efetivo da variação (`price_override ?? product->base_price`), scopes reutilizáveis e checagem de disponibilidade comercial e de estoque.
  - [x] Criar factories determinísticas para testes automatizados.

- [x] **Fase 3: Autenticação, Middlewares e Policies de Autorização**
  - [x] Configurar autenticação via sessão e Blade (`login`, `cadastro`, `logout`, recuperação/reset de senha via `MAIL_MAILER=log`, anti-enumeração e rate limiting) e checagem de perfil (`admin` vs `customer`, cadastro público restrito a `UserRole::Customer`).
  - [x] Criar middleware `EnsureUserIsAdmin` registrado em `bootstrap/app.php` para rotas administrativas e redirecionamentos seguros por perfil.
  - [x] Criar `OrderPolicy` para restringir visualização de pedidos ao dono autenticado ou ao admin (bloqueando pedidos visitantes sem `user_id` para clientes).

- [ ] **Fase 4: Form Requests, Services e Controllers**
  - [ ] Criar `FormRequest`s para categorias, produtos, variações, checkout, atualização de pedidos e configurações da loja.
  - [ ] Criar `CartService` (adicionar, atualizar, remover, validar estoque e aplicar frete grátis `0.00`).
  - [ ] Criar `OrderService` com `DB::transaction` para criar pedidos, validar/baixar ou restaurar estoque e gerar `order_number` único.
  - [ ] Criar `MercadoPagoService` e `MercadoPagoWebhookController` (etapa VPS: PIX/Cartão, registro de transação e webhook idempotente quando `CHECKOUT_MERCADO_PAGO_ENABLED=true`).
  - [ ] Criar `WhatsAppCheckoutService` para formatar a mensagem com itens, numerações, endereço e gerar o link `https://wa.me/...`.
  - [ ] Criar controllers enxutos para home (`$categories`, `$featuredProducts`, `$storeSettings`), catálogo com busca (`GET /produtos?q=...`), carrinho, checkout, área do cliente e painel admin.

- [ ] **Fase 5: Views Blade, Design Editorial Mobile-First, Alpine.js e GSAP**
  - [ ] Instalar `gsap` via npm (`npm install gsap`) e configurar `resources/js/app.js` / `resources/js/animations.js` com `ScrollTrigger` e respeito a `prefers-reduced-motion`.
  - [ ] Implementar `layouts/app.blade.php` e componentes da Home (`components/sections/*` e `components/product-card.blade.php`) seguindo `docs/LANDING-PAGE-SPEC.md` e `docs/IMPLEMENTATION-PROMPT.md`.
  - [ ] Integrar Alpine.js para Menu Mobile Drawer, Modal de Busca Rápida (`GET /produtos?q=...`) e Gaveta do Carrinho (consumindo dados do `CartService`).
  - [ ] Desenvolver página de catálogo, detalhe do produto com seletor de numeração/variação e tela de checkout com seleção entre **Mercado Pago (PIX / Cartão)** e **Finalizar pelo WhatsApp**.
  - [ ] Desenvolver área de pedidos do cliente e painel admin (catálogo/variações/estoque, pedidos/status/rastreio, configuração do WhatsApp).

- [ ] **Fase 6: Testes Automatizados (Pest ou PHPUnit) das Regras Centrais**
  - [ ] Testar busca rápida no catálogo, carrinho, validação de estoque e frete grátis (`0.00`).
  - [ ] Testar checkout via WhatsApp e geração do link `wa.me` com itens e numerações.
  - [ ] Testar checkout via Mercado Pago, webhook idempotente e estorno de estoque em cancelamento (etapa VPS).
  - [ ] Testar autorização e bloqueio de rotas administrativas para não-admins.