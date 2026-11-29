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

- [x] **Fase 4: Form Requests, Services e Controllers**
  - [x] **Fase 4A — Catálogo, Busca e Carrinho**
    - [x] Endurecer `resolveSafeRedirect()` em `AuthenticatedSessionController` (mesma origem HTTP/HTTPS, porta/esquema, bloqueio de barras invertidas, userinfo e destinos admin para não-admins).
    - [x] Criar `ProductCatalogRequest`, `HomeController` (`$categories`, `$featuredProducts`, `$storeSettings`, `$cartSummary`) e `ProductController` (`GET /produtos?q=...` paginado, filtros, ordenação determinística, detalhe por `slug`, exibição de ativos esgotados e prevenção de N+1).
    - [x] Criar `CartService` em sessão (centavos inteiros, frete `0.00`, validação nos 3 níveis e estoque acumulado, preservação de `price_override = 0.00`, avisos explícitos sem remoção silenciosa e lock contra concorrência), `CartController`, `AddCartItemRequest`, `UpdateCartItemRequest`, rate limiter `cart-mutations` e views mínimas.
  - [x] **Fase 4B — Pedidos, Reserva/Estorno e Estoque**
    - [x] Aplicar Session Blocking nativo (`->block()`) nas mutações do carrinho complementado por lock reentrante no `CartService`.
    - [x] Criar migration incremental em `orders` (`idempotency_*`, `stock_reserved_at`, `reserved_until`, `stock_restored_at`, `cancelled_at`, `cancellation_reason`), comando `orders:expire-reservations` agendado a cada minuto e bloqueio de `forceDelete` com reservas pendentes.
    - [x] Implementar `OrderService` com `DB::transaction`, locks determinísticos (`FOR UPDATE` em variações e `FOR SHARE` em produtos/categorias), `order_number` único sem `MAX(id)+1`, idempotência vinculada ao comprador, reserva imediata (`ORDER_RESERVATION_HOURS=24`) e restauração única em cancelamentos/expirações, validado com concorrência real multiprocesso.
  - [x] **Fase 4C — Checkout WhatsApp e Consulta por Token**
    - [x] Aplicar correções 4B em `OrderService` (replay idempotente pós-limpeza de carrinho com escopo persistente em sessão, bloqueio de confirmação de reserva vencida persistindo expiração sem rollback e alinhamento de locks/retries).
    - [x] Implementar `CheckoutRequest`, `CheckoutController` (confirmação explícita de snapshot de preços, `checkout_key` de 256 bits, Session Blocking, rate limiting e limites de unidades/pedidos pendentes) e `WhatsAppCheckoutService` (snapshots persistidos, `store_settings`, minimização de PII na URL `wa.me` e bloqueio de placeholders em produção).
    - [x] Implementar consulta segura de pedidos visitantes por token de 256 bits (`guest_token_hash` SHA-256, expiração configurável, revogação, `GuestOrderController` e headers `no-store` / `no-referrer`).
  - [x] **Fase 4D — Back-End Administrativo**
    - [x] Criar `FormRequest`s, Policies (`Category`, `Product`, `ProductVariant`, `ProductImage`, `StoreSetting`, `OrderPolicy`), Services (`AdminDashboardService`, `AdminCatalogService`, `InventoryService`, `ProductImageService`, `StoreSettingService`), controllers enxutos e views Blade mínimas sob `/admin` para dashboard, categorias, produtos, imagens (JPEG/PNG/WebP validados via `finfo`/`getimagesize`/GD), variações/estoque transacional, pedidos/rastreio/notas internas/revogação de token e `store_settings`.
  - [x] **Fase 4E — Auditoria e Hardening da Fase 4**
    - [x] Revisar fluxos completos de serviços, concorrência (locks DAG em `softDeleteCategory`, serialização multi-sessão de `max_pending_per_buyer` e singleton físico em `store_settings`), reencodificação sanitizante de imagens (limites de pixels/memória pré-GD, orientação EXIF e preservação de transparência), autorização, N+1, dependências (`composer audit`, `npm audit`, `check-platform-reqs`) e documentar em `docs/BACKEND-AUDIT.md`.
    - [x] Endurecer explicitamente: (1) TTL das tentativas de checkout (`checkout.attempts`) preservando replay legítimo, (2) rejeição consistente de payloads não escalares sem HTTP 500 (`NormalizesScalarInput`), (3) recuperação segura do token visitante via `HMAC-SHA256` após falha entre commit e persistência da sessão, (4) proteção contra vazamento de tokens/PII em logs/exceções (`CustomizeSanitizedLogger` + `#[\SensitiveParameter]`) e (5) enforcement estrito das feature flags (`CHECKOUT_WHATSAPP_ENABLED` e `CHECKOUT_MERCADO_PAGO_ENABLED`) e WhatsApp antes da reserva de estoque.
  - [ ] **Etapa Futura VPS — Mercado Pago**
    - [ ] Criar `MercadoPagoService` e `MercadoPagoWebhookController` (PIX/Cartão, registro de transação e webhook idempotente quando `CHECKOUT_MERCADO_PAGO_ENABLED=true`).

- [x] **Fase 5: Views Blade, Design Editorial Mobile-First, Alpine.js e GSAP**
  - [x] **Fase 5A — Foundation / Design System**
    - [x] Revisar e instalar no escopo do workspace (`.agents/skills/` + `skills-lock.json`) as 7 Agent Skills de `emilkowalski/skills` (`emil-design-eng`, `animate`, `choreograph`, `animation-performance`, `review-animations`, `mobile-native`, `break-ui`) e registrar diretrizes seletivas em `AGENTS.md`.
    - [x] Instalar `alpinejs` e `gsap` via npm, configurar carregamento otimizado de `Playfair Display` + `Inter` no Vite (`laravel-vite-plugin/fonts`), tokens centralizados via Tailwind CSS v4 `@theme` (`resources/css/app.css`), `resources/js/animations.js` (`ScrollTrigger` + `prefers-reduced-motion`) e `resources/js/app.js` (Alpine.js somente UI).
    - [x] Criar componentes Blade reutilizáveis (`resources/views/components/ui/*`), `docs/DESIGN-SYSTEM.md` e showcase visual exclusivo de `local`/`testing` (`/_design-system`, `404` em produção) com stress test (`break-ui`).
  - [x] **Fase 5B — Home Editorial**
    - [x] Implementar `layouts/app.blade.php`, componentes da Home (`components/sections/*`, `components/product-card.blade.php`) e interatividade Alpine.js (Menu Mobile Drawer, Modal de Busca Rápida e Gaveta do Carrinho) seguindo `docs/LANDING-PAGE-SPEC.md` e `docs/IMPLEMENTATION-PROMPT.md`.
  - [x] **Fase 5C — Catálogo e Detalhe de Produto**
    - [x] Aplicar o Design System editorial nas páginas de catálogo (`/produtos`), filtros/busca rápida e detalhe do produto (`/produtos/{slug}`) com seletor de numeração/variação e disponibilidade real.
  - [x] **Fase 5D — Carrinho, Checkout e Conta do Cliente**
    - [x] Aplicar o Design System editorial nas views de carrinho (`/carrinho`), checkout WhatsApp (`/checkout`), acompanhamento visitante (`/pedidos/acompanhar/{token}`), autenticação e área do cliente (`/minha-conta/pedidos`), mantendo Mercado Pago oculto enquanto `CHECKOUT_MERCADO_PAGO_ENABLED=false`.
  - [x] **Fase 5E — Painel Administrativo**
    - [x] Refinar as views do painel `/admin` com os componentes do Design System editorial (dashboard, categorias, produtos/imagens, variações/estoque, pedidos/rastreio e configurações).
  - [x] **Fase 5F — Auditoria Visual e Performance Frontend**
    - [x] Validar responsividade real (`375`, `390`, `430`, `768`, `1440px`), acessibilidade WCAG 2.2 AA, teclado, `prefers-reduced-motion`, fluxo sem JS, SEO/JSON-LD (`/sitemap.xml`, `robots.txt`), Core Web Vitals laboratoriais/bundle (code-splitting de GSAP) e captura de screenshots finais em Chrome isolado (`docs/FRONTEND-AUDIT.md`; homologação em WebView nativa de aparelho físico e aprovação visual humana com fotos definitivas registradas para a etapa de VPS).
    - [x] Refinamento do Hero, equilíbrio da vitrine desktop, legibilidade/centralização simétrica do header e validação laboratorial com fixtures fotográficas sintéticas em `testing` + fallback `A.925`.
    - [x] Corrigir inconsistência entre ordenação por `base_price` e preço efetivo mínimo exibido no catálogo (`EFFECTIVE_MIN_PRICE_SQL` alinhado ao `<x-product-card />`).
    - [x] Otimizar consultas redundantes do `StorefrontLayoutComposer` (cache escalar compatível com `serializable_classes=false` + invalidação Eloquent + categorias restauradas na sacola), refinar máscaras de telefone/CEP com colagem/cursor/`Backspace` e implementar retenção/restauração de foco e recuperação `bfcache` nos overlays.

- [x] **Fase 6: Testes Automatizados e Homologação Final do MVP Local (`v0.1.0-mvp-local`)** *(escopo local concluído; itens exclusivos de VPS mantidos pendentes abaixo)*
  - [x] Testar busca rápida no catálogo, carrinho, validação de estoque, frete grátis (`0.00`), invalidação pós-commit do cache de `store_settings`/`categories` (`upsert`/transações) e limpeza pós-checkout da sacola ao consumir a última unidade.
  - [x] Testar checkout via WhatsApp e geração do link `wa.me` com itens, numerações, snapshots imutáveis, minimização de PII, concorrência pela última unidade e fluxos críticos sem JavaScript (`Phase6MvpHomologationTest` + Chrome isolado).
  - [ ] Testar checkout via Mercado Pago, webhook idempotente e estorno de estoque em cancelamento *(pendente para a etapa futura de VPS — estorno único em cancelamento/expiração do fluxo WhatsApp já homologado localmente)*.
  - [x] Testar autorização, isolamento IDOR/BOLA, bloqueio de rotas administrativas para não-admins, caches (`config:cache`, `route:cache`, `view:cache`), auditorias (`composer audit`, `npm audit`, `check-platform-reqs`) e consolidar `docs/DEPLOYMENT-CHECKLIST.md` e `docs/RELEASE-READINESS.md`.