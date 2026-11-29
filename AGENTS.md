# Cursor / AI IDE Rules — A. Pratas 925 (Laravel + MySQL)

## Stack e Padrões
- Utilize **PHP 8.4**, **Laravel 13** e **MySQL 8.0+**, conforme os requisitos do projeto.
- Siga o padrão **PSR-12** e convenções do Laravel (`snake_case` em tabelas no plural e colunas, `PascalCase` em Models/Services/Policies/Requests, `camelCase` em métodos e variáveis).
- Interface com **Blade + Tailwind CSS + Alpine.js + GSAP (ScrollTrigger)**, seguindo o design editorial minimalista mobile-first definido em `docs/LANDING-PAGE-SPEC.md` e `docs/IMPLEMENTATION-PROMPT.md`.
- Consulte `docs/ARCHITECTURE-DECISIONS.md` para decisões arquiteturais vigentes e use `store_settings` como fonte de verdade em runtime. Na v0.4.0, o checkout é exclusivamente via WhatsApp. Preserve `CHECKOUT_MERCADO_PAGO_ENABLED=false` e a base da futura integração até homologação com o proprietário.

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

## Regras Permanentes de Versionamento e Publicação
- Preserve o crédito institucional “Desenvolvido por KL Tecnologia” com link para `https://kltecnologia.com`. Respeite o `LICENSE`, os direitos contratuais do cliente e os avisos de terceiros em `docs/THIRD-PARTY.md`.
- Use somente capturas demonstrativas sanitizadas e parâmetros genéricos na documentação pública. Mantenha endereços de infraestrutura, credenciais, backups, catálogo bruto e relatórios privados fora do Git.
- Toda publicação oficial deve possuir uma versão **SemVer** válida e uma **tag Git anotada** correspondente (ex.: `v0.2.0`).
- Atualize obrigatoriamente `resources/releases.json` e `CHANGELOG.md` antes de qualquer nova publicação/tag.
- Em `resources/releases.json`, descreva sempre **benefícios operacionais práticos em `pt-BR`** voltados ao proprietário da loja e usuários comuns do painel.
- **Proibido jargão técnico nas novidades administrativas (`resources/releases.json`):** nunca utilize termos como *refatoração*, *migrations*, *controllers*, *commits*, *hashes*, *queries*, *middlewares* ou nomes de bibliotecas/frameworks; detalhes técnicos pertencem exclusivamente ao `CHANGELOG.md`.
- Defina `show_modal: true` somente quando a versão trouxer melhorias visíveis ou relevantes para a rotina do administrador; alterações exclusivamente internas devem usar `show_modal: false`.
- **Não crie nova versão nem modal a cada commit:** agrupe entregas coesas em releases planejadas.
- Mantenha a Central de Ajuda (`/ajuda` e `/admin/ajuda`) e o Manual do Sistema (`/admin/manual`) sincronizados sempre que funcionalidades forem criadas ou alteradas.
- Atualize `DEPLOY.md` sempre que houver novos passos operacionais, variáveis de ambiente ou requisitos de infraestrutura.
- **Nunca publique releases sem validação automatizada completa** (`php artisan test` em `apratas925_testing`, Pint, `npm run build` e auditorias).
- **Nunca exponha número de versão, histórico de releases ou modal de atualizações aos clientes finais** (nem no HTML, nem no bundle JavaScript público `resources/js/app.js`, nem em rotas públicas da loja).
