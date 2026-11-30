# DESIGN-SYSTEM — A. Pratas 925 (`apratas925.com`)

Sistema de design **Luxo Editorial Minimalista (Mobile-First)** consolidado nas **Fases 5A–5F** sobre Laravel SSR + Blade + Tailwind CSS v4 (`@theme`) + Vite + Alpine.js (somente estado de UI) + GSAP (`ScrollTrigger` carregado sob demanda).

---

## 1. Tokens Centralizados (`resources/css/app.css`)

### Paleta de Cores
| Token CSS | Hex | Uso Editorial |
| :--- | :--- | :--- |
| `--color-alabaster` | `#F8F7F5` | Fundo principal da loja |
| `--color-linen` | `#F4F2EE` | Marfim para seções editoriais |
| `--color-surface` | `#FFFFFF` | Cards, formulários, modais e drawers |
| `--color-media` | `#F8F7F5` | Fundo de fotografia |
| `--color-secondary` | `#F8F7F5` | Fundo de seções secundárias |
| `--color-ink` | `#171717` | Texto, títulos e ações primárias |
| `--color-graphite` | `#626262` | Texto secundário |
| `--color-silver` | `#BFC3C7` | Acentos metálicos |
| `--color-hairline` | `#E4E1DC` | Contornos de superfícies |
| `--color-divider` | `#E4E1DC` | Divisores horizontais |
| `--color-petrol` | `#263840` | Atendimento na página inicial |

Estados semânticos contidos (sem neon, com alto contraste):
- Disponível (`--color-status-available` `#1E5631` sobre `#F0F6F2`)
- Últimas unidades / aviso (`--color-status-low` `#854D0E` sobre `#FEF9EC`)
- Esgotado / erro (`--color-status-soldout` `#7F1D1D` sobre `#FDF2F2`)
- Informativo (`--color-status-info` `#27272A` sobre `#F4F4F5`)

### Tipografia e Fontes Otimizadas
- **Display (`--font-display`):** `Playfair Display` (`400`, `500`, `600`)
- **Interface (`--font-sans`):** `Inter` (`300`, `400`, `500`, `600`) com `.price-tabular` (`font-variant-numeric: tabular-nums`) em todos os preços.
- **Carregamento otimizado:** empacotadas localmente via `laravel-vite-plugin/fonts` (`vite.config.js`), gerando WOFF2 self-hosted no build Vite (zero requisição externa em runtime, sem bloqueio de renderização).

### Grid, Espaçamento e Ergonomia Mobile
- Container editorial `.editorial-container`: `max-w-7xl` (`80rem`), padding lateral `px-4 sm:px-6 lg:px-8`.
- Alvos de toque obrigatórios `>= 44px x 44px` (`.touch-target`, `min-h-[44px]`).
- Inputs e selects usam `text-base sm:text-sm` (`16px` no mobile) para impedir zoom automático no iOS Safari.
- Estados de hover em cards isolados em `@media (hover: hover) and (pointer: fine)` para evitar *sticky hover* em dispositivos touch.

---

## 2. Componentes Blade Reutilizáveis (`resources/views/components/ui/`)

| Componente | Responsabilidade |
| :--- | :--- |
| `<x-ui.button>` | CTAs e ações (`primary`, `secondary`, `subtle`, `ghost`, `inverse`, `danger`), tamanhos `sm`/`md`/`lg`, `href` ou `<button>`, mínimo `44px`, `focus-visible` e press tátil `scale(0.98)` em `160ms`. |
| `<x-ui.input>` | Campo de formulário acessível com `label`, `hint`, erro inline, `aria-invalid`, `aria-describedby` e `16px` no mobile. |
| `<x-ui.select>` | Select nativo estilizado editorialmente com seta SVG (`stroke-width="1.25"`), acessível por teclado e sem dependência de JS. |
| `<x-ui.badge>` | Selos editoriais (`silver`, `available`, `low-stock`, `sold-out`, `dark`, `neutral`). |
| `<x-ui.alert>` | Feedback contextual (`success`, `warning`, `error`/`danger`, `info`) com `role="status"` / `role="alert"`. |
| `<x-ui.validation-summary>` | Lista consolidada de erros de validação (`$errors`) em `role="alert"`. |
| `<x-ui.price>` | Formatação BRL sem float drift com `tabular-nums`, comparativo opcional (`compare-at`) e selo `Frete Grátis`. |
| `<x-ui.product-media>` | Container `aspect-[4/5]` (`#F7F7F5` + borda `#E8E6E1` + moldura interna sutil), `width="800" height="1000"`, `object-cover`, `loading="lazy"` / `fetchpriority="high"` e fallback minimalista `#F5F4F0` com monograma `A.925`. |
| `<x-ui.section-heading>` | Cabeçalho de seção com eyebrow em caixa alta espaçada, título serifado `Playfair Display` e subtítulo. |

Componentes especializados adicionais:
- **Pedidos (`resources/views/components/order/*`):** `<x-order.status-badge>` e `<x-order.detail-card>` compartilhados entre acompanhamento visitante e conta do cliente.
- **Administração (`resources/views/components/admin/*`):** `<x-admin.page-header>`, `<x-admin.metric-card>`, `<x-admin.section-card>`, `<x-admin.filter-bar>`, `<x-admin.empty-state>` e `<x-admin.status-pill>`.

---

## 3. Motion (GSAP), Acessibilidade de Overlays e Interatividade (Alpine.js)

- **GSAP + ScrollTrigger sob demanda (`resources/js/animations.js`):**
  - Carregado via *code-splitting* dinâmico (`import('./animations')`) **somente** em páginas públicas que possuem `[data-anim]` e quando `prefers-reduced-motion: reduce` **não** está ativo (páginas transacionais, autenticação e `/admin` não baixam GSAP).
  - Anima exclusivamente `opacity` e `transform` (`y`, `scale`), sem `pin` e sem *scroll-jacking*.
  - Revelações de scroll utilizam `ScrollTrigger.create({ onEnter })` apenas para blocos abaixo da dobra inicial, mantendo 100% do documento visível antes da rolagem, em impressão e sem JS.
- **Alpine.js, Focus Trap e Máscaras (`resources/js/app.js`, `focus-trap.js`, `masks.js`):**
  - Controla exclusivamente estado efêmero de UI (`storeUi`, `catalogFilters`, `productDetail`, `checkoutForm`, `phoneFieldMask`, `copyText`, `adminUi`, `imageUploadPreview`, `dsShowcase`).
  - Todos os drawers e modais aplicam retenção de foco (`Tab` / `Shift+Tab`), foco inicial determinístico (`[data-autofocus]`), bloqueio de scroll, fechamento por `Escape`/backdrop, restauração do foco ao gatilho original e limpeza em `pageshow` (`bfcache`).
  - Máscaras de telefone brasileiro e CEP preservam a posição do cursor em edições intermediárias, removem DDI `+55` na colagem e permitem apagar separadores com `Backspace`.
  - Todos os fluxos essenciais (busca, catálogo, sacola, checkout e painel admin) funcionam integralmente sem JavaScript via formulários HTML/SSR nativos.

---

## 4. Showcase Local / Testing e Auditoria Visual

- **Rota:** `GET /_design-system` (`DesignSystemController`), registrada **exclusivamente** quando `app()->environment(['local', 'testing'])` (inexistente / `404` em `production`).
- Inclui toggle **Stress Test (`break-ui`)** para validação de textos extensos, SKUs sem espaço, preços altos (`R$ 999.999,99` e `R$ 0,00`) e fallback `A.925`.
- **Auditoria consolidada (Fase 5F):** resultados de responsividade (`375–1440px`), WCAG 2.2 AA, bundle, SQL e Core Web Vitals laboratoriais documentados em `docs/FRONTEND-AUDIT.md`.

---

## 5. Agent Skills Instaladas no Escopo do Workspace

- **Origem:** `https://github.com/emilkowalski/skills`
- **Revisão fixada:** `64eb3deb9a5fbfa041faf783e0bc3fd635872e9c`
- **Lockfile:** `skills-lock.json` (versão 2, escopo local do workspace)
- **Diretório reconhecido:** `.agents/skills/` (`emil-design-eng`, `animate`, `choreograph`, `animation-performance`, `review-animations`, `mobile-native`, `break-ui`) — nenhuma instalação global e nenhum script executável externo.
- **Regra de precedência:** `AGENTS.md`, `docs/LANDING-PAGE-SPEC.md` e `docs/DESIGN-SYSTEM.md` sempre prevalecem sobre recomendações externas.
