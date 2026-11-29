# DESIGN-SYSTEM — A. Pratas 925 (`apratas925.com`)

Sistema de design **Luxo Editorial Minimalista (Mobile-First)** implementado na **Fase 5A** sobre Laravel SSR + Blade + Tailwind CSS v4 (`@theme`) + Vite + Alpine.js (somente estado de UI) + GSAP (`ScrollTrigger`).

---

## 1. Tokens Centralizados (`resources/css/app.css`)

### Paleta de Cores
| Token CSS | Hex | Uso Editorial |
| :--- | :--- | :--- |
| `--color-alabaster` | `#FAFAFA` | Fundo principal da loja |
| `--color-linen` | `#F5F4F0` | Seções alternadas e fallback `A.925` |
| `--color-surface` | `#FFFFFF` | Cards, formulários, modais e drawers |
| `--color-media` | `#F7F7F5` | Container de fotografia (`aspect-[4/5]`) |
| `--color-ink` | `#141414` | Texto principal, headings e CTAs primários |
| `--color-graphite` | `#52525B` | Texto secundário (contraste AA/AAA sobre claros) |
| `--color-silver` | `#C4C7CE` | Acentos metálicos e borda hover |
| `--color-hairline` | `#E8E6E1` | Borda 1px de cards, fotos e inputs |
| `--color-divider` | `#E5E5E0` | Divisores horizontais |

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
| `<x-ui.alert>` | Feedback contextual (`success`, `warning`, `error`, `info`) com `role="status"` / `role="alert"`. |
| `<x-ui.validation-summary>` | Lista consolidada de erros de validação (`$errors`) em `role="alert"`. |
| `<x-ui.price>` | Formatação BRL sem float drift com `tabular-nums`, comparativo opcional (`compare-at`) e selo `Frete Grátis`. |
| `<x-ui.product-media>` | Container `aspect-[4/5]` (`#F7F7F5` + borda `#E8E6E1`), `object-cover`, `loading="lazy"` / `fetchpriority="high"` e fallback minimalista `#F5F4F0` com monograma `A.925`. |
| `<x-ui.section-heading>` | Cabeçalho de seção com eyebrow em caixa alta espaçada, título serifado `Playfair Display` e subtítulo. |

---

## 3. Motion (GSAP) e Interatividade (Alpine.js)

- **GSAP + ScrollTrigger (`resources/js/animations.js`):**
  - Respeita `window.matchMedia('(prefers-reduced-motion: reduce)').matches` (nenhuma animação executada quando ativo).
  - Anima exclusivamente `opacity` e `transform` (`y`, `scale`), sem `pin` e sem *scroll-jacking*.
  - Progressive enhancement: nenhum elemento inicia oculto no CSS estático; sem JS, toda a página renderiza imediatamente legível.
- **Alpine.js (`resources/js/app.js`):**
  - Controla exclusivamente estado efêmero de UI (`storeUi`: `mobileMenuOpen`, `searchOpen`, `cartDrawerOpen`; `dsShowcase`: toggle de stress test e overlays do showcase).
  - Todos os fluxos essenciais (busca, catálogo, carrinho, checkout) funcionam sem JavaScript via formulários HTML/SSR nativos.

---

## 4. Showcase Local / Testing

- **Rota:** `GET /_design-system` (`DesignSystemController`), registrada **exclusivamente** quando `app()->environment(['local', 'testing'])` (inexistente / `404` em `production`).
- Inclui toggle **Stress Test (`break-ui`)** para validação de textos extensos, SKUs sem espaço, preços altos (`R$ 999.999,99` e `R$ 0,00`) e fallback `A.925`.
- **Nota de validação visual automatizada (Fase 5A):** A tentativa de conexão com o Chrome via DevTools falhou no host Windows por ausência de `DevToolsActivePort` (`chrome://inspect/#remote-debugging` não habilitado no ambiente local). Os screenshots automatizados em `375/390/430/768/1440px` ficam pendentes de habilitação do remote debugging ou inspeção manual em `http://127.0.0.1:8000/_design-system`.

---

## 5. Agent Skills Instaladas no Escopo do Workspace

- **Origem:** `https://github.com/emilkowalski/skills`
- **Revisão fixada:** `64eb3deb9a5fbfa041faf783e0bc3fd635872e9c`
- **Lockfile:** `skills-lock.json` (versão 2, escopo local do workspace)
- **Diretório reconhecido:** `.agents/skills/` (`emil-design-eng`, `animate`, `choreograph`, `animation-performance`, `review-animations`, `mobile-native`, `break-ui`) — nenhuma instalação global e nenhum script executável externo.
- **Regra de precedência:** `AGENTS.md`, `docs/LANDING-PAGE-SPEC.md` e `docs/DESIGN-SYSTEM.md` sempre prevalecem sobre recomendações externas.
