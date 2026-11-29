# BACKEND-AUDIT — Auditoria de Segurança, Concorrência e Integridade (Fase 4E)

- **Projeto:** A. Pratas 925 (`apratas925.com`)
- **Base auditada:** commit `de8f306f0dcf788d69fe9978e723aa69671a8446` (Fases 1 a 4D)
- **Ambiente verificado:** PHP `8.4.15`, Laravel `13.x`, MySQL `8.4.7` (`strict => true`, `InnoDB`), Node.js / Vite `8.x`
- **Dependências e plataforma:**
  - `composer audit`: **0 vulnerabilidades conhecidas**
  - `composer check-platform-reqs`: **100% compatível com PHP 8.4.15**
  - `npm audit`: **0 vulnerabilidades conhecidas**

---

## 1. Matriz de Achados e Correções Aplicadas

| ID | Severidade | Domínio | Achado Comprovado em `de8f306` | Correção Aplicada na Fase 4E | Evidência / Teste de Regressão |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **AUD-01** | **Alta** | Entrada / Disponibilidade | Payloads não escalares (ex.: `customer_phone[]=1`, `email[]=x`, `GET /produtos?q[]=anel`, `GET /?q[]=anel`) causavam `Array to string conversion` / `TypeError` (**HTTP 500**) em `CheckoutRequest`, `Auth/*Request`, `ProductCatalogRequest` e `layouts/store.blade.php`, ou eram convertidos silenciosamente em `null` em campos opcionais administrativos. | Criada a trait `NormalizesScalarInput` preservando valores não escalares intactos até o validador rejeitá-los com **HTTP 422 / 302**, aplicada em todos os `FormRequest`s; protegido `request('q')` com `is_string()` no layout da loja e query `email` no reset de senha. | `Phase4ESecurityAndAuditTest::test_non_scalar_array_payloads_are_rejected_without_http_500_across_public_auth_checkout_and_admin` |
| **AUD-02** | **Alta** | Checkout / Resiliência | Em `OrderService::createWhatsAppOrder()`, o token visitante era gerado aleatoriamente em memória e gravado na sessão apenas ao final do `POST /checkout`. Uma falha entre o commit no MySQL e a persistência da sessão impedia recuperar o link no retry (`404`), sendo proibido rotacionar `guest_token_hash` sob pena de invalidar links já recebidos. | Inicialização prévia de `checkout.buyer_scope_token` em `GET /checkout` e derivação determinística do token de 256 bits via PRF `HMAC-SHA256(APP_KEY, scopeKey, idempotencyKey)` mantendo apenas `SHA-256` no banco (`guest_token_hash`). Replays legítimos recomputam e verificam `hash_equals` sem rotacionar o hash e respeitando expiração/revogação. | `Phase4ESecurityAndAuditTest::test_guest_token_recovers_deterministically_after_session_persistence_failure_without_rotating_hash` |
| **AUD-03** | **Alta** | Regras de Negócio / Estoque | `CHECKOUT_WHATSAPP_ENABLED` não era imposto no servidor e `WhatsAppCheckoutService::resolveValidatedDestinationNumber()` só rodava após criar o pedido, permitindo reservar estoque por 24h mesmo com canal desativado ou WhatsApp inválido/placeholder em produção. | Enforcement explícito de `store.checkout.whatsapp_enabled` e `store.checkout.mercado_pago_enabled` em `CartService`, `CheckoutController` e `OrderService`, validando o número de destino em `StoreSetting` **antes** de abrir transação ou baixar estoque. | `Phase4ESecurityAndAuditTest::test_feature_flags_and_whatsapp_destination_are_enforced_before_reserving_stock` |
| **AUD-04** | **Alta** | Upload / Memória / Privacidade | `ProductImageService` permitia até `6000x6000` (36 MP, ~180 MB+ em RAM sob `memory_limit=128M`) sem estimativa prévia de memória e gravava os bytes originais no disco sem remover metadados EXIF/GPS ou payloads residuais anexados ao final do arquivo. | Limite reduzido para `4096x4096` + teto explícito `max_pixels` (`12.500.000`) + cálculo prévio de orçamento de memória antes do GD; normalização de orientação EXIF em JPEG; cópia para canvas TrueColor limpo (preservando transparência alfa em PNG/WebP) e reencodificação completa; tratamento resiliente de `DB::afterCommit` com `try/catch` + `Log::warning`. | `Phase4ESecurityAndAuditTest::test_image_service_enforces_pixel_and_memory_caps_strips_residual_bytes_and_preserves_alpha` |
| **AUD-05** | **Alta** | Concorrência / Deadlock | `AdminCatalogService::softDeleteCategory()` adquiria `Category FOR UPDATE` seguido de `Product FOR SHARE`, invertendo o DAG global (`Product -> Category` usado em `updateProduct`/`restoreProduct`) e abrindo janela para deadlock sob concorrência administrativa. | `softDeleteCategory()` agora executa `Category::lockForUpdate()` como primeira operação da transação (aguardando todos os `Category FOR SHARE` concorrentes comitarem) e verifica existência em `products` via `useWritePdo()` sem adquirir lock reverso em `products`. | `Phase4EConcurrencyAuditTest::test_concurrent_category_soft_delete_and_product_creation_never_deadlock_or_orphan_product` |
| **AUD-06** | **Média** | Concorrência / Integridade | `enforcePendingOrdersLimit()` consultava `orders` sem serialização entre múltiplas sessões simultâneas do mesmo comprador autenticado (`user_id`) e `store_settings` não possuía restrição física de linha única no MySQL. | Serialização por ator via `Cache::lock('orders:buyer-pending:...')` fora dos row locks de `ProductVariant` + `useWritePdo()`; migration incremental adicionando `singleton_key TINYINT UNSIGNED DEFAULT 1 UNIQUE CHECK (singleton_key = 1)` em `store_settings` com `upsert` atômico. | `Phase4EConcurrencyAuditTest` (testes de limite multi-sessão e singleton concorrente) |
| **AUD-07** | **Média** | Sessão / Checkout | `checkout.attempts` não aplicava TTL em tentativas abertas indefinidamente, e `CartService::withSessionLock` usava lock de `5s` contra `10s` do Session Blocking HTTP. | Implementado TTL configurável `ORDER_CHECKOUT_ATTEMPT_TTL_MINUTES=30` para tentativas não concluídas, executando a checagem de replay idempotente **antes** do TTL para não quebrar replays de pedidos já comitados; alinhado lock interno do `CartService` para `10s` e adicionado teto de overflow monetário no resumo do carrinho. | `Phase4ESecurityAndAuditTest::test_checkout_attempts_ttl_expires_stale_attempts_while_preserving_committed_order_replay` |
| **AUD-08** | **Média** | Privacidade / Logs / Cabeçalhos | Exceções ou logs de erro contendo `/pedidos/acompanhar/{token}`, `/redefinir-senha/{token}`, credenciais ou PII podiam ser persistidos em texto puro; rotas públicas de autenticação/reset não aplicavam `sensitive.headers`; `Order` não bloqueava `$order->delete()` na camada do Model. | Criados `SanitizeSensitiveLogProcessor` e `CustomizeSanitizedLogger` (cobrindo registros e stack traces formatados), `#[\SensitiveParameter]` nos parâmetros de token/senha, `dontFlash` ampliado, `sensitive.headers` + `<meta name="referrer" content="no-referrer">` nas rotas de auth/reset, invalidação de sessões no banco após reset de senha e bloqueio em `Order::booted()` contra exclusão física. | `Phase4ESecurityAndAuditTest::test_logs_redact_tokens_secrets_and_pii_and_order_blocks_model_level_physical_delete` |

---

## 2. Verificação de Segurança, Autorização e Performance

1. **Autorização e IDOR/BOLA:**
   - Todas as rotas `/admin/*` exigem `auth` + `admin` (`EnsureUserIsAdmin`) + `$this->authorize(...)` explícito em Policies (`CategoryPolicy`, `ProductPolicy`, `ProductVariantPolicy`, `ProductImagePolicy`, `StoreSettingPolicy`, `OrderPolicy`).
   - Rotas aninhadas de imagens e variações utilizam `Route::scopeBindings()`, impedindo manipulação cruzada entre produtos (`404`).
   - Clientes autenticados acessam apenas seus próprios pedidos (`OrderPolicy::view`); pedidos visitantes (`user_id = null`) exigem exclusivamente o token CSPRNG/HMAC de 256 bits (`/pedidos/acompanhar/{token}`).
2. **Mass Assignment, XSS, CSRF e SQL Injection:**
   - `User::$role`, `Order::$internal_notes`, `Order::$guest_token_hash`, `Order::$idempotency_*` e `StoreSetting::$singleton_key` estão fora de `$fillable`.
   - Auditoria em `resources/views/**` confirmou **zero ocorrências de `{!! !!}`** (100% escapado via `{{ }}`).
   - CSRF ativo em todas as rotas web mutáveis; `resolveSafeRedirect()` bloqueia Open Redirect, esquemas inválidos, portas divergentes e caminhos `/admin` para clientes.
   - Consultas usam Eloquent / bindings parametrizados com escape explícito de curingas `LIKE` (`\`, `%`, `_`) no catálogo público e nas listagens administrativas.
3. **Ordem Global de Locks (DAG Livre de Deadlocks):**
   - Fluxos de pedidos e estoque: `Order (FOR UPDATE)` -> `ProductVariant (FOR UPDATE, id ASC)` -> `Product (FOR SHARE / FOR UPDATE, id ASC)` -> `Category (FOR SHARE / FOR UPDATE, id ASC)`.
   - Fluxo de imagens: `Product (FOR UPDATE)` -> `ProductImage (FOR UPDATE, id ASC)`.
   - Nenhum fluxo adquire lock ascendente contra essa hierarquia.
4. **N+1 e Índices:**
   - Home, Catálogo, Carrinho, Dashboard Admin e listagens paginadas utilizam `with(...)`, `withCount(...)` e `withSum(...)` com paginação e ordenação determinística (`id` como critério de desempate).
   - Índices compostos verificados em `categories(is_active, sort_order)`, `products(category_id, is_active)`, `products(is_active, is_featured)`, `product_images(product_id, is_primary)`, `product_variants(product_id, is_active)`, `orders(status, created_at)`, `orders(status, reserved_until)`, `orders(idempotency_scope_key, status)`, `payment_transactions(gateway, provider_payment_id)` e `store_settings(singleton_key)`.

---

## 3. Diretrizes Obrigatórias para Implantação na Futura VPS

### 3.1 Sanitização dos Access Logs no Nginx
Tokens de acompanhamento visitante (`/pedidos/acompanhar/<token>`) e de redefinição de senha (`/redefinir-senha/<token>`) trafegam no path da URI. Para impedir que fiquem gravados em texto puro em `/var/log/nginx/access.log`, configure um `map` no bloco `http` do Nginx antes de ativar o virtual host em produção:

```nginx
map $request_uri $sanitized_request_uri {
    ~^(/pedidos/acompanhar/)[A-Za-z0-9_-]+(.*)$   $1[REDACTED]$2;
    ~^(/redefinir-senha/)[A-Za-z0-9_-]+(.*)$      $1[REDACTED]$2;
    default                                       $request_uri;
}

log_format apratas_privacy '$remote_addr - $remote_user [$time_local] '
                           '"$request_method $sanitized_request_uri $server_protocol" '
                           '$status $body_bytes_sent "$http_User_Agent"';

access_log /var/log/nginx/apratas925.access.log apratas_privacy;
```

> **Importante:** Nunca inclua `$request` bruto nem `$http_referer` sem sanitização no `log_format` de produção.

### 3.2 Configuração Segura de Proxy Reverso (`TrustProxies`)
- Na VPS, o PHP-FPM / Octane deve escutar apenas localmente (socket Unix ou `127.0.0.1:9000`), atrás do Nginx/Caddy local.
- **Nunca configure `trustProxies(at: '*')` se a aplicação puder receber conexões diretas**, pois um cliente externo poderia falsificar `X-Forwarded-For` (burlando rate limiters baseados em IP) e `X-Forwarded-Host` / `X-Forwarded-Proto` (afetando geração de URLs e validação de redirecionamentos).
- Configure em `bootstrap/app.php` na etapa da VPS exclusivamente os IPs confiáveis do proxy reverso (ex.: `127.0.0.1`, `::1`, ou a CIDR privada do load balancer com firewall bloqueando tráfego externo direto na porta da aplicação):
  ```php
  $middleware->trustProxies(at: ['127.0.0.1', '::1']);
  ```
- Garanta no Nginx `fastcgi_param HTTP_PROXY "";` (mitigação `httpoxy`) e cabeçalhos `Strict-Transport-Security`, `X-Content-Type-Options: nosniff` e `X-Frame-Options: SAMEORIGIN`.

---

## 4. Riscos Residuais e Controles Mitigatórios

1. **Reserva de estoque por múltiplas sessões anônimas descartáveis:** como o checkout visitante sem cadastro é requisito de negócio do MVP, um agente malicioso distribuído que descarte cookies a cada requisição não compartilha `idempotency_scope_key`. **Mitigação ativa:** rate limiting por IP em `GET /checkout` (`30/min`) e `POST /checkout` (`15/min` por IP e `8/min` por ator) + expiração automática de reservas (`orders:expire-reservations` a cada minuto). Na VPS, recomenda-se complementar com rate limit no Nginx (`limit_req_zone`).
2. **Rotação de `APP_KEY`:** a chave `APP_KEY` criptografa cookies/sessões e também alimenta o `HMAC-SHA256` customizado usado exclusivamente na recuperação determinística do token visitante caso ocorra falha entre o commit no MySQL e a gravação da sessão (`OrderService::deriveDeterministicGuestToken`). **Atenção:** `APP_PREVIOUS_KEYS` é suportada apenas pelo `Encrypter` nativo do Laravel (sessões/cookies) e **não** resolve automaticamente a recomputação `HMAC-SHA256` customizada de uma tentativa visitante em voo. Links visitantes já emitidos permanecem válidos após rotação porque `findOrderByGuestToken()` compara diretamente `SHA-256` em `orders.guest_token_hash`, mas qualquer rotação de `APP_KEY` em produção deve ocorrer apenas em janela de manutenção (`php artisan down`), preservando a chave original nos deploys normais conforme `DEPLOY.md`.
3. **Dependências da Etapa VPS (Pendentes por Decisão de Escopo):** `CHECKOUT_MERCADO_PAGO_ENABLED=false` (integração e webhook idempotente do Mercado Pago postergados para a Fase 9 na VPS), `MAIL_MAILER=log` local (SMTP transacional real com SPF/DKIM/DMARC pendente para o deploy na VPS), criação do administrador produtivo via `php artisan app:create-admin` (`AdminUserSeeder` permanece bloqueado em `production`) e agendamento `cron` ativo no CloudPanel (`* * * * * ... artisan schedule:run`).
