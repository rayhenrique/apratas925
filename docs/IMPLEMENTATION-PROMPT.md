Atue como Frontend Expert e Motion Designer especializado em Laravel, Blade, Tailwind CSS, Alpine.js e GSAP. Implemente a Home principal da loja **A. Pratas 925 (`apratas925.com`)** seguindo rigorosamente `docs/PRD.md`, `docs/DATABASE-SCHEMA.md` e `docs/LANDING-PAGE-SPEC.md`:

## 1. Estrutura Blade (Modular e SSR Nativo)
Organize as views conectadas aos dados preparados pelo Controller (`$categories`, `$featuredProducts`, `$storeSettings`, `$cartSummary`):

- `resources/views/layouts/app.blade.php` — Layout base com Google Fonts (`Playfair Display` + `Montserrat`/`Inter`), SEO/OpenGraph, `@vite(['resources/css/app.css', 'resources/js/app.js'])` e estado Alpine.js para drawers/modal.
- `resources/views/home.blade.php` — Composição das 7 seções.
- `resources/views/components/sections/`:
  - `announcement-bar.blade.php`
  - `header.blade.php`
  - `hero.blade.php`
  - `categories-showcase.blade.php`
  - `featured-products.blade.php`
  - `brand-pillars.blade.php`
  - `concierge-whatsapp.blade.php`
  - `footer.blade.php`
- `resources/views/components/product-card.blade.php` — Card reutilizável para cada produto em destaque/catálogo.

## 2. Estilização (Exclusivamente Tailwind CSS — Mobile-First)
- Paleta **Luxo Editorial Minimalista**: `#FAFAFA`, `#F5F4F0`, `#FFFFFF`, `#F7F7F5`, bordas `#E8E6E1`, primário `#141414`, secundário `#52525B`, prata `#C4C7CE`.
- Alvos de toque com mínimo `min-h-[44px] min-w-[44px]`.
- Categorias com `flex overflow-x-auto snap-x snap-mandatory gap-3` no mobile e grid de 4–5 colunas em `md:`/`lg:`.
- Produtos em destaque com `grid-cols-2 md:grid-cols-3 lg:grid-cols-4` e fotos em `aspect-[4/5] object-cover`.
- Ícones **Lucide** (ou Heroicons) com `stroke-width="1.25"`.

## 3. Animações Cinematográficas Leves (GSAP + ScrollTrigger via Vite)
- Instale `gsap` (`npm install gsap`) e inicialize `gsap` + `ScrollTrigger` em `resources/js/app.js` (ou `resources/js/animations.js`).
- Respeite `window.matchMedia('(prefers-reduced-motion: reduce)').matches`.
- Anime apenas `opacity` e `transform` (`y`, `scale`), sem `pin` e sem *scroll-jacking*:
  - `[data-anim="hero-stagger"]` e `[data-anim="hero-media"]` na carga inicial.
  - `[data-anim="reveal-grid"]` e `[data-anim="reveal-up"]` via `ScrollTrigger` (`start: 'top 88%'`, `once: true`).

## 4. Interatividade com Alpine.js (UI-Only)
- Controle apenas estado de interface com `x-data` e `x-cloak`:
  - `mobileMenuOpen`: menu lateral mobile com fechamento por `Escape`.
  - `searchOpen`: modal de busca rápida submetendo `GET /produtos?q=...`.
  - `cartDrawerOpen`: gaveta lateral do carrinho exibindo os itens, subtotal e **Frete Grátis (`R$ 0,00`)** fornecidos pelo `CartService` no back-end, com link direto para o checkout.

## 5. Restrições de Qualidade
- Zero queries Eloquent nas views Blade.
- HTML semântico (`<header>`, `<main>`, `<section>`, `<article>`, `<footer>`) e atributos `alt` descritivos.
- Responsividade validada sem overflow horizontal em `375px`, `768px`, `1024px` e `1440px`.