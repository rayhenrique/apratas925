# RELEASE-READINESS — Homologação Final do MVP Local (`v0.1.0-mvp-local`)

- **Projeto:** A. Pratas 925 (`apratas925.com`)
- **Base auditada:** `7d36d5f` (pós-Fase 5F)
- **Ambiente homologado:** PHP `8.4.15`, Laravel `13.x`, MySQL `8.4.7` (`InnoDB`, banco isolado `apratas925_testing`), Vite `8.x`, Tailwind CSS `v4`, Alpine.js `3.x`, GSAP `3.x`
- **Suíte automatizada verificada:** `101` testes / `1.642` asserções aprovados (`0` falhas, `0` vulnerabilidades em `composer audit` e `npm audit`)
- **Veredito para o MVP Local:** **APROVADO (`v0.1.0-mvp-local`)** — **0 bloqueios críticos** no escopo local (checkout assistido via WhatsApp + painel administrativo completo).

---

## 1. Matriz de Rastreabilidade de Requisitos e Evidências

| Requisito / Regra | Status | Evidência Técnica Verificada |
| :--- | :---: | :--- |
| **RF-01** Home editorial, catálogo, busca rápida (`?q=`), filtros, ordenação pelo preço efetivo mínimo e variações com estoque individual | **Aprovado (Local)** | `Phase4ACatalogAndCartTest`, `Phase5BEditorialHomeTest`, `Phase5CCatalogAndProductDetailTest`, `Phase5FFrontendAuditTest` + Chrome E2E |
| **RF-02** Sacola em sessão (`CartService`), validação nos 3 níveis (`Category`/`Product`/`ProductVariant`), frete grátis (`R$ 0,00`) e avisos sem remoção silenciosa | **Aprovado (Local)** | `Phase4ACatalogAndCartTest`, `Phase4BConcurrencyTest`, `Phase5DCartCheckoutAccountTest`, `Phase6MvpHomologationTest` |
| **RF-03 (MVP Local)** Checkout WhatsApp visitante e autenticado, confirmação explícita de snapshot de preços, `checkout_key` idempotente, reserva imediata (`24h`) e link `wa.me` com PII minimizado | **Aprovado (Local)** | `Phase4BOrderServiceTest`, `Phase4CCheckoutAndGuestOrderTest`, `Phase6MvpHomologationTest` + Chrome E2E (com e sem JS) |
| **RF-03 (Etapa VPS)** Checkout Mercado Pago (PIX / Cartão) e webhook idempotente (`CHECKOUT_MERCADO_PAGO_ENABLED=false`) | **Postergado (Escopo VPS)** | Schema `payment_transactions` pronto; UI e back-end ocultam/bloqueiam canal enquanto `false` (`Phase4ESecurityAndAuditTest`) |
| **RF-04** Consulta de pedidos: dono autenticado (`OrderPolicy`) e visitante por token de 256 bits (`SHA-256`, expiração, revogação, `no-store`, `no-referrer`) | **Aprovado (Local)** | `Phase3AuthAndAuthorizationTest`, `Phase4CCheckoutAndGuestOrderTest`, `Phase6MvpHomologationTest` + Chrome E2E |
| **RF-05** Painel `/admin`: dashboard real, CRUD de categorias/produtos/imagens/variações, ajustes transacionais de estoque, transições de pedido/rastreio e `store_settings` em runtime | **Aprovado (Local)** | `Phase4DAdminBackendTest`, `Phase4DInventoryConcurrencyTest`, `Phase5EAdminPanelTest`, `Phase6MvpHomologationTest` + Chrome E2E |
| **RN-01** `stock_quantity >= 0` sob concorrência real pela última unidade e restauração única em cancelamento/expiração | **Aprovado (Local)** | `Phase4BConcurrencyTest`, `Phase4DInventoryConcurrencyTest`, `Phase6MvpHomologationTest` |
| **RN-02** Total calculado exclusivamente no servidor (`subtotal + 0.00`), em centavos inteiros e com snapshots imutáveis em `order_items` | **Aprovado (Local)** | `Phase4BOrderServiceTest`, `Phase4CCheckoutAndGuestOrderTest`, `Phase6MvpHomologationTest` |
| **RN-04** Pedidos WhatsApp iniciam em `awaiting_whatsapp`; confirmação de pagamento não duplica baixa; reserva vencida impede confirmação e expira via `orders:expire-reservations` | **Aprovado (Local)** | `Phase4BOrderServiceTest`, `Phase4CCheckoutAndGuestOrderTest`, `Phase5FFrontendAuditTest` (`schedule:list` validado) |
| **RNF Segurança** CSRF, proteção contra IDOR/BOLA, Mass Assignment, SQLi (`LIKE` escapado), XSS/Alpine `@js`, rate limiting, rejeição de payloads não escalares e logs sanitizados | **Aprovado (Local)** | `Phase3AuthAndAuthorizationTest`, `Phase4ESecurityAndAuditTest`, `Phase6MvpHomologationTest` |
| **RNF Produção / Caches / Deps** `config:cache`, `route:cache`, `view:cache`, `npm run build`, `composer check-platform-reqs`, `composer audit`, `npm audit` | **Aprovado (Local)** | Caches compilados e testados contra HTTP Kernel (`200 OK`); `0` vulnerabilidades em Composer e npm |

---

## 2. Defeitos Identificados e Corrigidos na Fase 6

1. **[Severidade Alta — Preventiva] Invalidação pós-commit de `StoreSetting` e `Category` sob `upsert`/Query Builder e concorrência**
   - **Achado:** `StoreSettingService::update()` utilizava `DB::table('store_settings')->upsert(...)` e os seeders usavam `insertOrIgnore`/`insertGetId`, não disparando eventos Eloquent e mantendo o número antigo de WhatsApp em cache por até `300s`. Além disso, a invalidação via eventos Eloquent ocorria antes do `COMMIT` e sem serialização contra leituras de `Cache::remember`.
   - **Correção:** centralizados `invalidateSettingsCacheAfterCommit()` e `invalidateCategoriesCacheAfterCommit()` em `StorefrontLayoutComposer` com `DB::afterCommit(...)` + `Cache::lock(...)` + leitura em `useWritePdo()`, integrados a `StoreSettingService`, `AppServiceProvider` e seeders. Validado em `Phase6MvpHomologationTest`, `Phase4EConcurrencyAuditTest` e no Chrome E2E (reflexo imediato em Home, Catálogo, PDP, Checkout e página do pedido).

2. **[Severidade Alta — Descoberta na Homologação Integrada] Sacola não esvaziada ao comprar a última unidade ou mais de 50% do saldo**
   - **Achado:** após `OrderService::createWhatsAppOrder()` baixar o estoque da variação (ex.: de `3` para `1` ao comprar `2` unidades, ou de `1` para `0` ao comprar a última peça), `CartService::clearIfMatchesSnapshot()` recalculava o hash via `buildSummary()`, que passava a classificar o item como `insufficient_stock` / `out_of_stock` (`subtotal = 0`), divergindo do hash pré-pedido e deixando o item comprado preso na sacola.
   - **Correção:** implementado `CartService::computeSessionItemsSnapshotHash()` comparando os itens/quantidades/preços efetivos da sessão independentemente da baixa de estoque recém-realizada pelo próprio pedido, preservando a proteção contra limpeza acidental de novos itens adicionados depois.

3. **[Severidade Média — Segurança / Resiliência Frontend] Interpolação de strings em expressões Alpine no PDP**
   - **Achado:** `resources/views/products/show.blade.php` interpolava `'{{ ... }}'` dentro de `:src`, `:alt` e `x-text`, onde apóstrofos em nomes/rótulos/alt text (ex.: `Anel d'Ávila`) eram decodificados pelo parser HTML antes da avaliação JS do Alpine.
   - **Correção:** substituídas todas as interpolações inline por `@js(...)` (`JSON_HEX_APOS` / `\u0027`), coberto por asserção explícita em `Phase6MvpHomologationTest`.

---

## 3. Resumo da Homologação E2E no Chrome Isolado (`apratas925_testing`)

Fluxo executado em contextos de navegador isolados (`Target.createBrowserContext`) sem extensões nem envio de mensagens externas:
- **Admin autenticado:** login -> atualização do WhatsApp/frete em `/admin/configuracoes` -> criação de categoria, produto, upload de imagem, segundo upload, troca de imagem principal, exclusão de imagem secundária, criação de variação com `price_override` e ajuste transacional de estoque (`2 -> 1`).
- **Visitante (mobile `390px`):** reflexo imediato do novo WhatsApp na Home -> busca rápida no catálogo -> adição da última unidade à sacola -> checkout visitante com máscaras -> redirecionamento para `/pedidos/acompanhar/{token}` -> validação do link `wa.me` (frete `R$ 0,00`, snapshot íntegro e PII minimizado) -> PDP exibindo `Esgotado` -> acompanhamento atualizado após Admin confirmar pagamento, informar rastreio e marcar enviado/entregue.
- **Cliente com JavaScript 100% desabilitado (`setScriptExecutionDisabled`):** solicitação de recuperação de senha (`MAIL_MAILER=log`) -> cadastro SSR -> isolamento de `Meus Pedidos` -> bloqueio `403` em `/admin` -> compra completa SSR ponta a ponta sem JS.

---

## 4. Bloqueios Pré-Go-Live Comercial (Etapa VPS) e Riscos Residuais

> [!WARNING]
> Os itens abaixo **não foram marcados como concluídos** por dependerem de infraestrutura externa, hardware físico ou insumos comerciais da operação:

1. **Infraestrutura de Produção (`docs/DEPLOYMENT-CHECKLIST.md`):** provisionamento de VPS Linux com HTTPS, `APP_ENV=production`, `APP_DEBUG=false`, Nginx com sanitização de tokens em `access.log`, `TrustProxies` restrito, `cron` ativo para `orders:expire-reservations`, `SMTP` transacional real (SPF/DKIM/DMARC), WhatsApp comercial definitivo e rotina de backup com teste de restauração.
2. **Homologação Física Mobile e WebViews Nativas:** validação presencial em aparelhos reais iOS/Android abrindo links a partir das WebViews internas do Instagram e do WhatsApp, além de monitoramento de Core Web Vitals de campo (especialmente **INP**).
3. **Conteúdo Comercial, Fotografias Reais e Jurídico:** cadastro das fotografias definitivas das joias em Prata 925 (com aceite visual humano final) e publicação de CNPJ, Política de Privacidade (LGPD) e Política de Trocas/Arrependimento (CDC).
4. **Integração Mercado Pago (Etapa Posterior na VPS):** implementação de `MercadoPagoService` e `MercadoPagoWebhookController` com validação de assinatura, testes em Sandbox e idempotência antes de habilitar `CHECKOUT_MERCADO_PAGO_ENABLED=true`.
5. **Risco Residual Monitorado — Reserva anônima multi-sessão:** mitigado por rate limiting por IP/ator + expiração automática de reservas (`24h`), recomendando-se adicionar `limit_req_zone` no Nginx na VPS.
