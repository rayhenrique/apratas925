# Auditoria Visual, UX, Acessibilidade, SEO e Performance Frontend (Fase 5F)

**Projeto:** A. Pratas 925 (`apratas925.com`)  
**Commit base auditado:** `17193f2` (pós-Fase 5E)  
**Escopo:** Fase 5F (`docs/TASKS.md`) — Home editorial, catálogo, detalhe do produto, sacola, checkout WhatsApp, pedido visitante, autenticação, conta do cliente e painel administrativo (`/admin`).  
**Skills aplicadas seletivamente:** `emil-design-eng`, `animate`, `choreograph`, `animation-performance`, `review-animations`, `mobile-native` e `break-ui` (subordinadas às regras de `AGENTS.md`, `docs/DESIGN-SYSTEM.md`, `docs/LANDING-PAGE-SPEC.md` e `docs/PRD.md`).

---

## 1. Metodologia e Ambiente de Validação

1. **Inspeção estática de código e queries:** revisão de controllers públicos e administrativos, `StorefrontLayoutComposer`, templates Blade, CSS (`@theme` Tailwind v4) e módulos JS (`app.js`, `animations.js`).
2. **Testes automatizados de regressão (`PHPUnit`):** execução exclusiva contra o banco `apratas925_testing`, preservando integralmente o banco principal `apratas925`.
3. **Auditoria laboratorial em Chrome isolado (CDP Headless):** instância dedicada do Google Chrome com perfil temporário isolado (`--user-data-dir`), sem extensões nem sessão pessoal, apontando para servidor isolado em `127.0.0.1:8001` (`APP_ENV=testing`, `DB_DATABASE=apratas925_testing`, `SESSION_DRIVER=file`, `CACHE_STORE=file`).
4. **Distinção entre métricas de laboratório e métricas de campo:** todas as medições de FCP, LCP, CLS e TBT abaixo são **medições laboratoriais sintéticas locais** (incluindo simulação Slow 4G `1.6 Mbps` / RTT `150 ms` + CPU `4x throttle`). Elas **não substituem** dados reais de campo (CrUX / RUM de usuários reais sob TLS, CDN e aparelhos físicos), sobretudo para **INP** (*Interaction to Next Paint*).

---

## 2. Achados por Severidade e Correções Aplicadas

### Severidade Alta

1. **[F5F-01] Ordenação de preço no catálogo divergente do preço efetivo exibido nos cards**
   - **Causa:** `ProductController::index` ordenava `menor_preco` e `maior_preco` por `products.base_price`, ignorando `product_variants.price_override` (inclusive `0.00`) e disponibilidade de estoque, gerando ordem incoerente frente ao valor renderizado em `<x-product-card />`.
   - **Correção:** implementada subconsulta canônica `EFFECTIVE_MIN_PRICE_SQL` em `ProductController` e alinhada a mesma regra de 3 níveis em `resources/views/components/product-card.blade.php`: (1º) menor preço efetivo (`COALESCE(price_override, base_price)`) entre variações ativas com `stock_quantity > 0`; (2º) menor preço efetivo entre variações ativas caso todas estejam esgotadas; (3º) fallback para `products.base_price`.

2. **[F5F-02] Queries redundantes no layout público, supressão de categorias na sacola e risco de `__PHP_Incomplete_Class` em cache persistente**
   - **Causa:** `categories` era consultada múltiplas vezes na mesma requisição (até 3× no PDP e 2× na Home/Catálogo), `product_images` era carregada em duplicidade no PDP (`images` + `primaryImage`), e `/carrinho` recebia `categories = collect()` para caber no orçamento de queries. Além disso, persistir Models/Collections diretamente em `Cache::remember` sob Laravel 13 (`serializable_classes = false` em `file`/`database`/`redis`) dispara `TypeError` (`__PHP_Incomplete_Class`).
   - **Correção:** `StorefrontLayoutComposer` registrado como `scoped` em `AppServiceProvider`, sincronizado por `spl_object_id(request())`, armazenando apenas arrays escalares puros em cache de curta duração (`300s`) com hidratação em memória (`Category::hydrate`) e invalidação imediata via eventos Eloquent (`saved`, `deleted`, `restored`) em `Category` e `StoreSetting`. `HomeController` e `ProductController` passaram a reutilizar categorias/imagens já carregadas, e a navegação completa de categorias foi restaurada em `/carrinho` e `/minha-conta/*`.

3. **[F5F-03] Carregamento desnecessário de GSAP + ScrollTrigger em todas as páginas da aplicação**
   - **Causa:** `resources/js/app.js` importava estaticamente `gsap` e `ScrollTrigger`, obrigando páginas transacionais (`/carrinho`, `/checkout`, `/login`, `/cadastro`, `/minha-conta/*`), `/admin/*` e usuários com `prefers-reduced-motion: reduce` a baixar e parsear ~115 kB extras de JavaScript.
   - **Correção:** aplicado *code-splitting* assíncrono (`import('./animations')`) condicionado simultaneamente à presença de `[data-anim]` no DOM e `!window.matchMedia('(prefers-reduced-motion: reduce)').matches`.

### Severidade Média

4. **[F5F-04] Ausência de *focus trap*, foco inicial determinístico, restauração de foco e limpeza de estado em `bfcache`**
   - **Causa:** menu mobile, modal de busca rápida, gaveta da sacola, drawer de filtros do catálogo e diálogo administrativo de confirmação não retinham `Tab` / `Shift+Tab` nem devolviam o foco ao botão acionador ao fechar; o retorno pelo botão Voltar (`pageshow` com `event.persisted = true`) podia manter `submitting = true` ou travamento de scroll.
   - **Correção:** criado `resources/js/focus-trap.js` (`activateOverlayFocusTrap` + `resetAllOverlayScrollLocks`) integrado a todos os overlays com `data-autofocus`, fechamento via `Escape`/backdrop e listeners `pageshow` para restaurar estado visual e `submitting = false`.

5. **[F5F-05] Máscaras de telefone e CEP deslocando cursor em edição intermediária e travando `Backspace` em separadores**
   - **Causa:** reatribuição simples de string formatada movia o cursor para o fim do campo ao editar dígitos internos, não removia DDI `+55` em colagens e reintroduzia `)` / `-` ao pressionar `Backspace` logo após um separador.
   - **Correção:** criado `resources/js/masks.js` (`applyMaskPreservingCursor` e `handleMaskBackspaceKeydown`), aplicado em `/checkout` e `/cadastro`.

6. **[F5F-06] Apresentação incompleta de reservas vencidas e tokens visitantes expirados em `/admin/pedidos` + variante `danger` de alerta**
   - **Causa:** pedidos `awaiting_whatsapp` / `pending_payment` cujo `reserved_until` já havia expirado ainda exibiam botão ativo de confirmar pagamento na UI (embora bloqueado no servidor), e tokens visitantes expirados exibiam ação de revogação redundante; adicionalmente, `<x-ui.alert variant="danger">` caía no estilo neutro `info` por aceitar apenas `'error'`.
   - **Correção:** adicionados badges e alerta `Reserva de estoque vencida` com bloqueio explícito do botão (`Reserva vencida — confirmação bloqueada`), badge `Expirado` para `guest_token_expires_at` vencido (ocultando o botão de revogação e mantendo zero exposição de hash/token), e suporte a `'danger'` com `role="alert"` em `resources/views/components/ui/alert.blade.php`.

7. **[F5F-07] Refinamento visual editorial, colisão tipográfica no header, `ScrollTrigger` abaixo da dobra e SEO técnico**
   - **Causa:** em larguras intermediárias/mobile a marca centralizada `A. PRATAS 925` aproximava-se excessivamente dos itens laterais do header; `gsap.from` com `immediateRender: true` ocultava seções abaixo da dobra antes da rolagem; faltavam `/sitemap.xml`, regras explícitas em `public/robots.txt`, `canonical`, `og:type="product"` e JSON-LD estruturado.
   - **Correção:** header reestruturado em `grid-cols-[1fr_auto_1fr]` com espaçamento simétrico; Hero refinado em composição de galeria; categorias em placas editoriais numeradas (`01–05`); pilares em tríptico aberto (`divide-x`); `ScrollTrigger.create({ onEnter })` preservando visibilidade integral do documento antes da rolagem; dimensões `width`/`height` explícitas em fotos e miniaturas; implementados `SitemapController` (`GET /sitemap.xml`), `public/robots.txt`, `canonical`, OpenGraph real, `noindex, follow` em buscas/ordenações, preservação estrita de `noindex, nofollow` + `no-referrer` em páginas sensíveis e JSON-LD real (`OnlineStore`, `WebSite`, `Product`, `BreadcrumbList`) sem avaliações ou descontos inventados.

---

## 3. Métricas Comparativas Antes vs. Depois

### 3.1 Bundle Vite de Produção

| Asset | Antes (`17193f2`) | Depois (Fase 5F) | Impacto |
| :--- | ---: | ---: | :--- |
| `app.js` (entrada inicial em todas as páginas) | `175,91 kB` (`65,88 kB` gzip) | **`67,54 kB` (`23,11 kB` gzip)** | **-61,6% bruto / -64,9% gzip** nas páginas sem motion |
| `animations.js` (chunk assíncrono sob demanda) | *(embutido em `app.js`)* | `115,03 kB` (`45,02 kB` gzip) | Carregado **apenas** em `/` e `/produtos` quando `!prefers-reduced-motion` |
| `app.css` (Tailwind v4 + tokens `@theme`) | `91,95 kB` (`17,72 kB` gzip) | `97,38 kB` (`18,38 kB` gzip) | `+0,66 kB` gzip pelos refinamentos editoriais/admin |
| `fonts.css` + WOFF2 (`Playfair Display` + `Inter`) | `5,25 kB` (`0,52 kB` gzip) | `5,25 kB` (`0,52 kB` gzip) | Self-hosted local (`font-display: swap`), zero chamada externa |

### 3.2 Consultas SQL por Rota (`SESSION_DRIVER=database`, inclui 2 queries de sessão)

| Rota | Antes (`17193f2`) | Depois (Cold Cache) | Depois (Warm Cache) | Evolução |
| :--- | ---: | ---: | ---: | :--- |
| `GET /` (Home) | `9` (`7` app) | `8` (`6` app) | **`6` (`4` app)** | **-43% queries de aplicação** |
| `GET /produtos` (Catálogo) | `9` (`7` app) | `8` (`6` app) | **`6` (`4` app)** | **-43% queries de aplicação** |
| `GET /produtos/{slug}` (Detalhe) | `13` (`11` app) | `10` (`8` app) | **`8` (`6` app)** | **-45% queries de aplicação (-5 queries)** |
| `GET /carrinho` (Sacola vazia) | Categorias suprimidas | `4` (`2` app) | **`2` (`0` app)** | **Navegação completa restaurada** |

### 3.3 Core Web Vitals Laboratoriais (Chrome Headless Isolado — `apratas925_testing`)

> **Nota técnica:** valores coletados via `PerformanceObserver` (`paint`, `largest-contentful-paint`, `layout-shift`, `longtask`) com cache de rede desabilitado no navegador. Metas de referência: **LCP <= 2500 ms**, **CLS <= 0,10**, **TBT <= 200 ms** (proxy laboratorial de responsividade da main thread; o **INP <= 200 ms** oficial exige telemetria RUM de campo).

| Cenário / Página | Viewport | Rede / CPU | FCP (ms) | LCP (ms) | CLS | TBT (ms) | Chunk GSAP Baixado? |
| :--- | :--- | :--- | ---: | ---: | ---: | ---: | :--- |
| Home (`/`) | `1440×900` | Local sem throttle | `480` | **`480`** | **`0,0000`** | **`0`** | Sim (`[data-anim]`) |
| Home (`/`) | `390×844` | Local sem throttle | `208` | **`208`** | **`0,0000`** | **`0`** | Sim (`[data-anim]`) |
| Home (`/`) | `390×844` | **Slow 4G + CPU 4x** | `1796` | **`1796`** | **`0,0000`** | **`72`** | Sim (`[data-anim]`) |
| Home (`prefers-reduced-motion: reduce`) | `390×844` | Local sem throttle | `240` | **`240`** | **`0,0000`** | **`0`** | **Não (`0 B` GSAP)** |
| Catálogo (`/produtos`) | `390×844` | Local sem throttle | `196` | **`196`** | **`0,0000`** | **`0`** | Sim (`[data-anim]`) |
| Catálogo (`/produtos`) | `1440×900` | Local sem throttle | `180` | **`212`** | **`0,0000`** | **`0`** | Sim (`[data-anim]`) |
| Detalhe (`/produtos/{slug}`) | `390×844` | Local sem throttle | `344` | **`344`** | **`0,0000`** | **`0`** | **Não (`0 B` GSAP)** |
| Detalhe (`/produtos/{slug}`) | `1440×900` | Local sem throttle | `216` | **`216`** | **`0,0000`** | **`0`** | **Não (`0 B` GSAP)** |
| Sacola (`/carrinho`) | `390×844` | Local sem throttle | `120` | **`120`** | **`0,0000`** | **`0`** | **Não (`0 B` GSAP)** |
| Login (`/login`) | `390×844` | Local sem throttle | `152` | **`152`** | **`0,0000`** | **`0`** | **Não (`0 B` GSAP)** |
| Checkout (`/checkout`) e Admin (`/admin/*`) | `1440×900` | Local sem throttle | — | — | **`0,0000`** | **`0`** | **Não (`0 B` GSAP)** |

---

## 4. Checklist de Validação UX, Acessibilidade (WCAG 2.2 AA) e Resiliência

- **Responsividade real sem overflow horizontal (`scrollWidth <= innerWidth`):** aprovado em `375px`, `390px`, `430px`, `768px` e `1440px` em Home, Catálogo, PDP, Sacola, Checkout, Login, Cadastro e Admin.
- **Alvos de toque e ergonomia mobile (`mobile-native`):** botões, ícones de header, seletores de variação e paginação com mínimo `44×44px`; inputs com `16px` no mobile (`text-base sm:text-sm`) evitando zoom forçado no iOS; `100dvh` e `env(safe-area-inset-bottom)` aplicados em barras e gavetas.
- **Teclado e leitores de tela:** link "Pular para o conteúdo principal" funcional; foco inicial, ciclo `Tab`/`Shift+Tab`, fechamento por `Escape`, travamento de scroll e restauração ao elemento acionador validados em todos os modais/drawers.
- **Fallback de imagens quebradas (`break-ui`):** erro HTTP `404` em `<img>` aciona `x-on:error` exibindo o monograma editorial `A.925` sem ícone quebrado do navegador nem colapso de proporção `4:5`.
- **Funcionamento sem JavaScript (`Emulation.setScriptExecutionDisabled`):** navegação, busca/filtros `<noscript>`, seleção de variação por `<input type="radio">`, adição à sacola (`POST /carrinho/itens`) e submissão SSR de checkout funcionais sem JS.
- **Privacidade e segurança:** zero PII real, tokens visitantes, hashes ou credenciais em metadados, JSON-LD, logs ou capturas de tela.

---

## 5. Riscos Residuais e Limitações Declaradas

1. **WebViews reais do Instagram e WhatsApp em hardware físico:** não é possível emular fielmente as WebViews nativas in-app do Instagram/WhatsApp (iOS WKWebView / Android System WebView com barras dinâmicas proprietárias) a partir do ambiente local Windows sem dispositivos físicos conectados. As mitigações estruturais (`min-h-dvh`, `safe-area-inset-bottom`, `touch-action: manipulation`, inputs `16px`, ausência de `pin`/scroll-jacking e fallback SSR) estão ativas, devendo ser homologadas em celulares reais na publicação em staging/VPS.
2. **Fotografias reais do acervo e aprovação visual humana:** as validações laboratoriais utilizaram fotografias sintéticas geradas exclusivamente em `testing` (removidas do repositório após a auditoria) e o fallback `A.925`. O cadastro das fotografias definitivas de estúdio das peças em Prata 925 e o aceite visual humano final permanecem recomendados antes da abertura comercial.
3. **Core Web Vitals de campo (CrUX / RUM):** os tempos acima refletem execução local; após o deploy na VPS com HTTPS/Nginx, recomenda-se monitorar LCP, CLS e especialmente **INP** em tráfego real.
