# ARCHITECTURE-DECISIONS — A. Pratas 925 (`apratas925.com`)

Este documento registra as decisões técnicas aprovadas na Fase 1, suas justificativas, as implementações postergadas para a etapa de implantação em VPS e as pendências arquiteturais em aberto para as próximas fases.

---

## 1. Decisões Técnicas Aprovadas (Fase 1)

### AD-01 — Plataforma PHP 8.4 e Composer Platform Pinning
- **Decisão:** Adotar **PHP 8.4** (executado localmente com `PHP 8.4.15` do WampServer) como plataforma de referência, configurando `require.php = "^8.4"` e `config.platform.php = "8.4.15"` no `composer.json`.
- **Justificativa:** O ambiente local possui múltiplas versões de PHP no sistema (`8.5.0` no `PATH` global e `8.4.15` disponível). Fixar `8.4.15` no `composer.json` e invocar explicitamente PHP 8.4 nos comandos evita resolução de dependências incompatíveis com a futura VPS e atende requisitos mínimos do Symfony 8.1+ (`>=8.4.1`). Nenhuma configuração global do Windows/WampServer foi alterada.

### AD-02 — MySQL 8.4.7 com Bancos Isolados e Usuários Dedicados
- **Decisão:** Provisionar dois bancos separados (`apratas925` e `apratas925_testing`) em MySQL 8.4.7 (`utf8mb4` / `utf8mb4_unicode_ci`), acessados por usuários dedicados (`apratas925_app` e `apratas925_test`) com privilégios restritos apenas ao respectivo banco, mantendo `strict => true` e `engine => InnoDB` na conexão Laravel.
- **Justificativa:** O MySQL local do WampServer possui `sql_mode` global vazio. A conexão Laravel força `strict => true` por sessão, evitando truncamentos silenciosos. Usuários dedicados e `TestCase::assertSafeTestingDatabase()` + listener em `AppServiceProvider` impedem que testes automatizados ou comandos destrutivos (`migrate:fresh`, `migrate:rollback`, `db:wipe`) atinjam o banco principal `apratas925`.

### AD-03 — Stack SSR Nativa sem SPA
- **Decisão:** Utilizar Laravel com Blade, Tailwind CSS v4 e Vite (adicionando Alpine.js apenas para estado de UI e GSAP + ScrollTrigger na Fase 5), sem React, Vue, Inertia.js ou Livewire.
- **Justificativa:** Reduz complexidade de deploy, melhora tempo de carregamento inicial em WebViews mobile (Instagram/WhatsApp) e preserva SSR nativo para SEO.

### AD-04 — Adaptação da Tabela `users`
- **Decisão:** Adaptar a migration padrão `users` com a migration `adapt_users_table_for_store` (`name(120)`, `email(150)`, `phone(20)` nullable indexado, `role` enum `['customer', 'admin']` default `'customer'` indexado).
- **Justificativa:** Garante aderência estrita ao `DATABASE-SCHEMA.md` e permite que `AdminUserSeeder` opere desde a Fase 1.

### AD-05 — Centralização em `config/store.php` e Feature Flag Mercado Pago
- **Decisão:** Centralizar configurações da loja em `config/store.php` (lendo variáveis de `.env`), manter `CHECKOUT_MERCADO_PAGO_ENABLED=false` e `CHECKOUT_WHATSAPP_ENABLED=true`, e reservar `config('services.mercadopago.*')` sem exigir credenciais nesta etapa.
- **Justificativa:** Permite uso seguro de `php artisan config:cache` em produção e controla a habilitação futura do Mercado Pago sem alterações estruturais no banco.

### AD-06 — Mercado Pago após homologação com o proprietário (estrutura de banco preservada)
- **Decisão:** Manter integralmente no MySQL a tabela `payment_transactions`, o valor `'mercado_pago'` em `orders.checkout_channel` e `'pending_payment'` em `orders.status`. Não instalar SDK do Mercado Pago, não realizar chamadas HTTP externas e não exibir opções/promessas de pagamento online na interface da loja enquanto `CHECKOUT_MERCADO_PAGO_ENABLED=false`.
- **Justificativa:** Permite lançar e validar primeiro o fluxo enxuto via WhatsApp em ambiente local, mantendo o banco 100% pronto para a integração na VPS sem migrations destrutivas futuras.

### AD-07 — Índices Compostos e Chave Única para Idempotência
- **Decisão:** Adicionar os índices compostos `categories(is_active, sort_order)`, `products(is_active, is_featured)` e `orders(status, created_at)`, além do índice único composto `payment_transactions(gateway, provider_payment_id)`.
- **Justificativa:** Otimiza as consultas principais da Home e do painel administrativo e garante idempotência real no nível de banco contra webhooks concorrentes do Mercado Pago (no MySQL 8, múltiplos registros com `provider_payment_id = NULL` permanecem permitidos).

### AD-08 — Carrinho em Sessão Validado no Servidor
- **Decisão:** Armazenar o carrinho na sessão do servidor (`SESSION_DRIVER=database` em runtime local/VPS, `array` em testes), utilizando a tabela nativa `sessions` e revalidando preços e estoques no MySQL pelo `CartService` (Fase 4).
- **Justificativa:** Evita criar tabela extra não prevista no `DATABASE-SCHEMA.md` mantendo persistência confiável e validação server-side obrigatória.

### AD-09 — `store_settings` como Fonte de Verdade em Runtime e Segurança dos Seeders
- **Decisão:** Em runtime, `store_settings` é a fonte de verdade para WhatsApp e texto de frete grátis; variáveis `.env` servem apenas para carga inicial e fallback. Os seeders são estritamente idempotentes e seguros:
  - `AdminUserSeeder`: nunca roda em `production`, exige senha forte (mínimo 12 caracteres e não previsível), usa `Hash::make()`, nunca redefine senha de admin existente e nunca promove um cliente existente.
  - `StoreSettingSeeder`: nunca sobrescreve configuração existente e bloqueia números fictícios/placeholder em `production`.
  - `CatalogDemoSeeder`: executa somente em `local`/`testing` com `STORE_SEED_DEMO_CATALOG=true`, nunca sobrescreve produtos/estoques existentes e inclui variações sem estoque para testes.

### AD-10 — Models, Backed Enums, Disponibilidade Comercial e Preservação de Histórico (Fase 2)
- **Decisão:**
  - Utilizar PHP 8.4 string-backed enums (`UserRole`, `CheckoutChannel`, `OrderStatus`) com cast nativo nos Models `User` e `Order`.
  - Manter `User::$role` estritamente fora de `$fillable` e com valor padrão `'customer'`, impedindo escalação de privilégio via mass assignment.
  - Aplicar `SoftDeletes` exclusivamente em `Category`, `Product` e `ProductVariant`.
  - Calcular `ProductVariant::effective_price` com checagem estrita `price_override !== null` (preservando precisão `decimal:2` e valor `'0.00'`) sem conversão para float.
  - Exigir que a disponibilidade comercial (`availableForSale` / `isAvailableForSale`) valide variação ativa com estoque suficiente, produto ativo não excluído e categoria ativa não excluída, aproveitando relações já carregadas (`relationLoaded()`) para evitar consultas N+1.
  - Configurar `OrderItem::productVariant()` com `withTrashed()` para manter acesso ao histórico de pedidos mesmo após soft delete da variação.

### AD-11 — Autenticação Nativa, `EnsureUserIsAdmin` e `OrderPolicy` (Fase 3)
- **Decisão:**
  - Implementar autenticação nativa via sessão e Blade (`AuthenticatedSessionController`, `RegisteredUserController`, `PasswordResetLinkController`, `NewPasswordController`) com `FormRequest`s dedicados, `Hash::make()`, CSRF, regeneração/invalidação de sessão, rotação de token e rate limiters (`auth-login`, `auth-register`, `auth-password-reset` + throttle por e-mail+IP de 5 tentativas no login).
  - Restringir o cadastro público exclusivamente a `UserRole::Customer`, ignorando qualquer campo `role` enviado no payload, e aplicar redirecionamentos seguros por perfil (impedindo Open Redirect e redirecionamento de clientes para `/admin`).
  - Registrar o alias de middleware `'admin' => EnsureUserIsAdmin::class` em `bootstrap/app.php` e a `OrderPolicy` em `AppServiceProvider`, exigindo proprietário autenticado (`user_id === user->id`) ou administrador; pedidos visitantes (`user_id === null`) retornam `false` na policy de proprietário até a implementação da consulta por token na Fase 4.
  - Impedir enumeração de contas na recuperação de senha retornando resposta idêntica para e-mails existentes e inexistentes, operando localmente com `MAIL_MAILER=log` (SMTP real postergado para a VPS).

### AD-12 — Hardening de Redirect, Catálogo Público e `CartService` (Fase 4A)
- **Decisão:**
  - Restringir `AuthenticatedSessionController::resolveSafeRedirect()` estritamente à mesma origem (`http`/`https`, host e porta exatos), rejeitando barras invertidas, userinfo, caracteres de controle, prefixos `//` e caminhos `/admin` para não-administradores, normalizando o retorno para caminho relativo.
  - Exibir produtos ativos em categorias ativas mesmo quando esgotados no catálogo/detalhe, sinalizando indisponibilidade sem ocultar o item nem permitir compra sem estoque.
  - Implementar `CartService` sobre sessão do servidor usando exclusivamente aritmética em centavos inteiros (zero `float`), preservando `price_override = '0.00'`, frete fixo `0.00`, feedback explícito para alterações de preço/estoque/disponibilidade sem remoções silenciosas e exclusão mútua por sessão via `Cache::lock` (sem reservar nem baixar estoque no banco na Fase 4A).

### AD-13 — Session Blocking Nativo, `OrderService`, Reserva Configurável e Concorrência Real (Fase 4B)
- **Decisão:**
  - Aplicar **Session Blocking nativo** do Laravel (`->block(10, 10)`) nas rotas mutáveis do carrinho (e futuro checkout), complementado por lock reentrante em `CartService`, serializando o ciclo completo desde `StartSession` até a persistência na tabela `sessions`.
  - Adotar checkout visitante permitido, `stock_quantity` como estoque disponível para venda e **reserva imediata** na criação de pedidos WhatsApp (`status = awaiting_whatsapp`, `reserved_until = now() + ORDER_RESERVATION_HOURS`, padrão `24h`).
  - Adquirir locks em ordem determinística dentro de `DB::transaction`: `FOR UPDATE` em `product_variants` (`id ASC`) como primeira leitura da transação, seguido de `FOR SHARE` em `products` (`id ASC`) e `categories` (`id ASC`), protegendo contra edições administrativas concorrentes sem serializar compradores de variações distintas nem causar ciclos de gap lock.
  - Gerar `order_number` no formato não sequencial `AP-YYYYMMDD-XXXXXX` com entropia criptográfica (`random_int`), sem `MAX(id)+1`.
  - Persistir `idempotency_key` (`UNIQUE`), `idempotency_scope_key` (vinculado ao usuário ou sessão/contexto visitante) e `idempotency_payload_hash` (SHA-256), retornando o pedido original em repetições válidas e rejeitando payloads divergentes ou tentativas de terceiros sem expor o pedido.
  - Confirmar pagamento sem nova baixa; cancelar ou expirar pedidos pendentes restaura o estoque exatamente uma vez (`stock_restored_at`), inclusive para variações `SoftDeletes`, bloqueando `forceDelete` em produtos/variações com reservas ativas e impedindo reabertura de pedidos `cancelled` ou cancelamento automático de `paid`/`shipped`/`delivered`.
  - Executar expiração em lotes a cada minuto via `orders:expire-reservations` com `withoutOverlapping` e `Cache::lock`.

### AD-14 — Contratos de Checkout, Privacidade no `wa.me` e Token Visitante de 256 Bits (Fase 4C)
- **Decisão:**
  - **Correções 4B:** vincular o escopo de visitante a um token persistente em sessão (`checkout.buyer_scope_token`), permitindo replay idempotente pós-limpeza de carrinho sem apagar itens de compras posteriores; em `confirmPayment()`, verificar `reserved_until <= now()` independentemente do scheduler e persistir a expiração/restauração em transação commitada antes de lançar `InvalidOrderTransitionException` (evitando rollback indevido).
  - **Checkout HTTP:** `GET /checkout` emite `checkout_key` (256 bits) e `price_snapshot_hash` vinculados à sessão/usuário; `POST /checkout` exige confirmação explícita (`confirm_prices`), valida telefone brasileiro, CEP e UF em `CheckoutRequest`, ignora campos privilegiados/monetários do cliente, aplica Session Blocking (`->block`), rate limiting (`checkout-submissions`) e limites de unidades (`ORDER_MAX_UNITS`) e pedidos pendentes por comprador (`ORDER_MAX_PENDING_PER_BUYER`), limpando o carrinho somente após commit bem-sucedido via `clearIfMatchesSnapshot()`.
  - **Privacidade no `WhatsAppCheckoutService`:** montar `https://wa.me/` exclusivamente a partir de snapshots persistidos (`orders`/`order_items`) e `StoreSetting` validado (bloqueando placeholders em `production`), **minimizando PII na URL** (apenas código do pedido, primeiro nome + `Cidade/UF`, itens, quantidades e valores; e-mail, telefone, CEP, logradouro e notas internas permanecem restritos ao banco/painel admin). Abrir o link não marca envio nem pagamento.
  - **Consulta de Pedidos e Cabeçalhos de Privacidade:** clientes autenticados usam `OrderPolicy`; visitantes acessam `/pedidos/acompanhar/{token}` mediante token aleatório de 256 bits (`random_bytes(32)`), persistido apenas como SHA-256 (`guest_token_hash` `UNIQUE`), com expiração configurável (`ORDER_GUEST_TOKEN_TTL_DAYS=30`), revogação explícita e recuperação segura em retries da mesma sessão sem rotacionar o hash. Todas as páginas sensíveis enviam `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` e `Referrer-Policy: no-referrer` (`SensitivePageHeaders` + handler de exceções), ocultando notas internas e PII desnecessária.

### AD-15 — Back-End Administrativo, Estoque Transacional e Upload Seguro de Imagens (Fase 4D)
- **Decisão:**
  - Proteger todas as rotas `/admin/*` com `auth`, `admin` (`EnsureUserIsAdmin`), `sensitive.headers` e `$this->authorize(...)` explícito via Policies (`CategoryPolicy`, `ProductPolicy`, `ProductVariantPolicy`, `ProductImagePolicy`, `StoreSettingPolicy`, `OrderPolicy`). Proibir `forceDelete` em categorias, produtos, variações e pedidos via painel, preservando histórico de `orders`/`order_items`.
  - Centralizar ajustes de estoque em `InventoryService` com incremento/decremento explícito sob `DB::transaction(..., attempts: 3)` usando a mesma hierarquia de locks do `OrderService` (`ProductVariant FOR UPDATE` -> `Product FOR SHARE`), nunca sobrescrevendo saldos concorrentes nem alterando reservas existentes. `UpdateProductVariantRequest` nunca aceita `stock_quantity`.
  - Validar imagens de produto com `finfo` (MIME real), `getimagesize` (tipo e dimensões) e decodificação GD (`imagecreatefromjpeg`/`png`/`webp`), rejeitando SVG e executáveis, gerando nomes UUID no disco `public`, garantindo imagem principal única e agendando remoção de arquivos substituídos/excluídos exclusivamente em `DB::afterCommit()` para evitar perda ou órfãos em rollback.
  - Gerenciar pedidos exclusivamente via `OrderService` (`confirmPayment`, `cancelOrder`, `markAsShipped`, `markAsDelivered`, `updateTrackingCode`, `updateInternalNotes`, `revokeGuestAccessToken`), adicionando `orders.internal_notes` (oculto em `$hidden` e fora de `$fillable`) separado de `orders.notes` (somente leitura no painel).
  - Gerenciar `StoreSetting` via `StoreSettingService` exigindo DDI `55`, bloqueando placeholders em `production`, mantendo `shipping_amount = 0.00` e `CHECKOUT_MERCADO_PAGO_ENABLED=false`.

### AD-16 — Auditoria e Hardening de Segurança, Concorrência e Imagens (Fase 4E)
- **Decisão:**
  - **Checkout, TTL e Recuperação Pós-Falha:** aplicar TTL configurável (`ORDER_CHECKOUT_ATTEMPT_TTL_MINUTES=30`) para tentativas abertas em `checkout.attempts` verificando replays idempotentes **antes** do TTL; inicializar `checkout.buyer_scope_token` em `GET /checkout` e derivar o token visitante via `HMAC-SHA256` (`APP_KEY` + `scopeKey` + `idempotencyKey`) mantendo apenas `SHA-256` em `orders.guest_token_hash`, permitindo recuperação exata mesmo após falha entre o commit no MySQL e a persistência da sessão sem rotacionar o hash nem invalidar links legítimos.
  - **Feature Flags e Validação Pré-Reserva:** impor `CHECKOUT_WHATSAPP_ENABLED` e `CHECKOUT_MERCADO_PAGO_ENABLED` no servidor e validar o número de WhatsApp em `StoreSetting` **antes** de iniciar transação ou reservar estoque.
  - **Entradas Não Escalares:** rejeitar arrays/objetos em campos escalares com HTTP 422/302 (nunca HTTP 500 e nunca coerção silenciosa para `null`) via `NormalizesScalarInput`.
  - **Concorrência e Locks:** serializar a checagem de `max_pending_per_buyer` entre múltiplas sessões do mesmo comprador via `Cache::lock('orders:buyer-pending:...')`; eliminar a leitura bloqueante reversa `Category -> Product` em `softDeleteCategory()`; e impor linha única física em `store_settings` com `singleton_key = 1` (`UNIQUE` + `CHECK`) e `upsert` atômico.
  - **Hardening de Imagens:** limitar dimensões a `4096x4096`, pixels totais (`max_pixels = 12.500.000`) e orçamento estimado de memória antes da decodificação GD; aplicar orientação EXIF em JPEG e reencodificar em canvas TrueColor limpo (removendo metadados EXIF/GPS e dados residuais, preservando qualidade e canal alfa em PNG/WebP), com `DB::afterCommit` resiliente a falhas de disco.
  - **Privacidade em Logs e Cabeçalhos:** redigir tokens (`/pedidos/acompanhar/[REDACTED]`, `/redefinir-senha/[REDACTED]`), credenciais e PII nos logs via `CustomizeSanitizedLogger` + `#[\SensitiveParameter]`, estender `sensitive.headers` às rotas de autenticação/reset, invalidar sessões ativas em banco após reset de senha e documentar sanitização de logs do Nginx e `TrustProxies` em `docs/BACKEND-AUDIT.md`.

### AD-17 — Frontend Foundation, Design System Editorial e Agent Skills Locais (Fase 5A)
- **Decisão:**
  - Instalar exclusivamente no escopo do workspace (`.agents/skills/` + `skills-lock.json`) as 7 Agent Skills de `emilkowalski/skills` (commit `64eb3deb9a5fbfa041faf783e0bc3fd635872e9c`), sem instalação global e subordinadas estritamente às regras do projeto em `AGENTS.md` e `docs/LANDING-PAGE-SPEC.md`.
  - Empacotar `Playfair Display` (`400/500/600`) e `Inter` (`300/400/500/600`) via `laravel-vite-plugin/fonts` (WOFF2 self-hosted no build Vite), centralizando tokens editoriais via Tailwind CSS v4 `@theme` em `resources/css/app.css`.
  - Instalar `alpinejs` (`^3.17.5`) apenas para estado efêmero de UI (`storeUi`, `dsShowcase`) e `gsap` (`^3.15.1`) com `ScrollTrigger` restrito a `opacity`/`transform`, sem `pin`/scroll-jacking e respeitando `prefers-reduced-motion: reduce`; manter 100% dos fluxos essenciais funcionais sem JS (progressive enhancement SSR).
  - Padronizar componentes Blade em `resources/views/components/ui/*` (`button`, `input`, `select`, `badge`, `alert`, `validation-summary`, `price`, `product-media`, `section-heading`) e expor o showcase `/_design-system` exclusivamente em `local`/`testing` (rota inexistente e `404` em `production`).

---

## 2. Etapa Futura — Integração Mercado Pago na VPS (Pendente)

Na v0.4.0, o checkout é exclusivamente via WhatsApp e `CHECKOUT_MERCADO_PAGO_ENABLED` permanece desativada. A integração futura depende de homologação com o proprietário e inclui:
- Instalação do SDK oficial ou cliente HTTP dedicado do Mercado Pago (`MercadoPagoService`).
- Implementação da geração de cobrança PIX e Cartão + persistência em `payment_transactions`.
- Implementação de `MercadoPagoWebhookController` com validação de assinatura (`MERCADO_PAGO_WEBHOOK_SECRET`), idempotência via `(gateway, provider_payment_id)` e atualização transacional de status/estoque.
- Exposição condicional das opções de pagamento online e selos de PIX/Cartão nas views Blade apenas quando `config('store.checkout.mercado_pago_enabled') === true`.
- Testes automatizados de checkout Mercado Pago, webhook idempotente, assinatura inválida e estorno de estoque em cancelamento.

---

## 3. Pendências para as Próximas Fases

- **Fase 4 (4A a 4E):** Concluída (`AD-12` a `AD-16`; relatório completo em `docs/BACKEND-AUDIT.md`).
- **Fase 5:** Implementação do design system editorial mobile-first em Blade + Tailwind CSS + Alpine.js (estado de UI) + GSAP (`ScrollTrigger` respeitando `prefers-reduced-motion`).
- **Etapa VPS:** Configuração de Nginx com sanitização de logs de acesso, `TrustProxies` restrito, HTTPS, `cron` (`schedule:run`) e SMTP transacional.
