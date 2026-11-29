# Cursor / AI IDE Rules — A. Pratas 925 (Laravel + MySQL)

## Stack e Padrões
- Utilize **PHP 8.4** (mínimo 8.2+ compatível), **Laravel (última versão estável)** e **MySQL 8.0+**.
- Siga o padrão **PSR-12** e convenções do Laravel (`snake_case` em tabelas no plural e colunas, `PascalCase` em Models/Services/Policies/Requests, `camelCase` em métodos e variáveis).
- Interface com **Blade + Tailwind CSS + Alpine.js + GSAP (ScrollTrigger)**, seguindo o design editorial minimalista mobile-first definido em `docs/LANDING-PAGE-SPEC.md` e `docs/IMPLEMENTATION-PROMPT.md`.
- Consulte `docs/ARCHITECTURE-DECISIONS.md` para decisões arquiteturais vigentes, feature flags (`CHECKOUT_MERCADO_PAGO_ENABLED=false` no ambiente local até a etapa da VPS) e `store_settings` como fonte de verdade em runtime.

## Regras Arquiteturais Obrigatórias
- **Nunca coloque lógica de negócios pesada nem queries Eloquent dentro de rotas ou views Blade.**
- Mantenha **Controllers magros**: delegue regras de negócio, transações e integrações (`MercadoPagoService`, `WhatsAppCheckoutService`, `OrderService`, `CartService`) para classes de serviço.
- **Alpine.js controla apenas estado de UI** (menu mobile, modal de busca, abrir/fechar gaveta do carrinho). Itens, estoque e totais do carrinho são sempre validados no servidor pelo `CartService`.
- Valide todas as entradas de formulário e requisição em classes `FormRequest`.
- Declare `$fillable`, `$casts` explícitos e relacionamentos nos Models; use `SoftDeletes` apenas em `Category`, `Product` e `ProductVariant`.

## Comandos Artisan
- Utilize `php artisan make:...` (`make:model -m`, `make:request`, `make:policy`, `make:controller`, `make:test`) para gerar arquivos conforme as convenções do framework.

## Segurança, Performance e Integridade de Dados
- Mantenha **CSRF** ativo nas rotas web mutáveis.
- Previna **SQL Injection** usando Eloquent ORM e bindings parametrizados.
- Aplique autorização com `$this->authorize(...)` ou `Policies` e middleware de admin nas rotas administrativas.
- Use `DB::transaction` em operações de pedido e estoque, e garanta idempotência no processamento de webhooks do Mercado Pago.
- Calcule totais no back-end com `shipping_amount = 0.00` (Frete Grátis para todo o Brasil) no MVP.
- Em animações GSAP, anime apenas `opacity` e `transform`, respeite `prefers-reduced-motion` e não use *scroll-jacking* no mobile.

## Acompanhamento de Progresso
- A cada etapa concluída do `docs/TASKS.md`, atualize o arquivo marcando `[x]` no item correspondente.

## Agent Skills de Frontend (`.agents/skills/`)
- As skills instaladas no workspace (`emil-design-eng`, `animate`, `choreograph`, `animation-performance`, `review-animations`, `mobile-native`, `break-ui`) servem como referência seletiva para refinamento de UI, motion, ergonomia mobile e stress tests visuais nas etapas de frontend (Fase 5+).
- Use-as apenas quando relevantes à tarefa: `emil-design-eng` (polimento de componentes), `animate`/`choreograph`/`animation-performance`/`review-animations` (motion e auditoria de animações), `mobile-native` (toque, viewport e comportamento mobile), `break-ui` (dados extremos e overflow).
- **Precedência obrigatória:** `AGENTS.md`, `docs/LANDING-PAGE-SPEC.md`, `docs/IMPLEMENTATION-PROMPT.md`, `docs/DESIGN-SYSTEM.md` e `docs/ARCHITECTURE-DECISIONS.md` sempre prevalecem sobre recomendações externas. Nunca introduza React, Vue, Framer Motion ou bibliotecas externas de UI; preserve estritamente Laravel SSR + Blade + Tailwind CSS v4 + Alpine.js (somente estado de UI) + GSAP (ScrollTrigger).