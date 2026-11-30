# LANDING-PAGE-SPEC — A. Pratas 925 (`apratas925.com`)

O [guia de identidade visual](IDENTIDADE-VISUAL.md) registra a evolução da Home, da marca e da fotografia sobre esta especificação inicial.

## 1. Visão Geral e Objetivo
Esta especificação define o design, a narrativa visual, a experiência **mobile-first** e o roteiro de animações da **Home principal da loja A. Pratas 925 (`apratas925.com`)**.

- **Propósito:** Converter visitantes vindos majoritariamente do Instagram e WhatsApp (mobile) em compradores confiantes, elevando a percepção de valor das joias em Prata 925 mesmo com fotos de catálogo/fundo neutro.
- **Proposta de Valor Central:** Joias em Prata 925 legítima com estoque real por numeração/variação, **Frete Grátis para Todo o Brasil** e atendimento ágil (**Finalização pelo WhatsApp** na etapa local; **Mercado Pago via PIX/Cartão** habilitado apenas na etapa da VPS quando `CHECKOUT_MERCADO_PAGO_ENABLED=true`).
> **Nota de exibição (Feature Flag):** Enquanto `CHECKOUT_MERCADO_PAGO_ENABLED=false`, a Home, o Manifesto de Qualidade e o Footer não devem exibir opções, ícones ou promessas de pagamento online (Mercado Pago / PIX / Cartão).
- **Conceito Criativo:** *Galeria editorial viva — o brilho da prata 925 em destaque absoluto sobre superfícies claras, com ritmo cinematográfico leve que guia do encantamento à compra em poucos toques.*

## 2. Público-Alvo e Contexto de Acesso
- **Perfil Principal:** Público majoritariamente mobile (`375px` a `430px`), vindo de links na bio, stories e directs do Instagram ou conversas no WhatsApp.
- **Restrição Crítica de Ambiente:** A página deve rodar com fluidez absoluta no WebView do Instagram e WhatsApp, sem *scroll-jacking* e sem bibliotecas 3D pesadas.

## 3. Design System — Luxo Editorial Minimalista

### Paleta de Cores
- **Fundo Principal (Alabastro / Off-White):** `#FAFAFA` e seções alternadas em `#F5F4F0`
- **Superfície de Cards e Catálogo:** `#FFFFFF`
- **Container de Foto de Produto:** `#F7F7F5` com borda sutil `#E8E6E1` (`1px`)
- **Texto Principal e CTAs Primários:** `#141414` (Preto Carvão)
- **Texto Secundário:** `#52525B` (Grafite Suave)
- **Acentos Metálicos / Divisores:** `#C4C7CE` e `#E5E5E0`

### Tipografia
- **Display / Títulos Editoriais:** `Playfair Display` (`400`, `500`, `600`)
- **Interface / Corpo / Preços / Botões:** `Montserrat` ou `Inter` (`300`, `400`, `500`, `600`, `tabular-nums` em preços)

### Grid, Espaçamento e Toque (Mobile-First)
- **Alvos de Toque:** Mínimo `44px x 44px` em botões, ícones de header e links de categoria.
- **Padding Lateral:** `px-4 sm:px-6 lg:px-8` com container máximo `max-w-7xl mx-auto`.
- **Proporção de Imagens de Catálogo:** Padronização em `aspect-[4/5]` com `object-cover` e fundo `#F7F7F5`.

## 4. Estrutura Narrativa da Home (7 Seções)
1. **Barra de Anúncio + Header Sticky Minimalista:** Faixa superior `#141414` exibindo `$storeSettings->free_shipping_label` + `Prata 925 Legítima`. Header com menu mobile drawer, busca rápida (`GET /produtos?q=...`) e gaveta do carrinho (Alpine.js para UI, `CartService` para dados).
2. **Hero Editorial:** No mobile, título serifado, subtítulo, CTAs (*Explorar Coleções* e *Falar no WhatsApp*) e 1 imagem principal (`aspect-[4/5]`) acima da dobra. No desktop, grid assimétrico de 12 colunas.
3. **Navegação por Categorias (`$categories`):** Carrossel horizontal nativo no mobile (`snap-x snap-mandatory`) e grid de 4–5 colunas no desktop.
4. **Destaques & Mais Desejados (`$featuredProducts`):** Grid `grid-cols-2 md:grid-cols-3 lg:grid-cols-4` usando `<x-product-card />` com selo `Prata 925`, preço e disponibilidade.
5. **Manifesto de Qualidade:** 3 pilares com ícones Lucide (`stroke-width="1.25"`): **Prata 925 Autêntica**, **Frete Grátis Nacional** e **Mercado Pago ou WhatsApp**.
6. **Experiência Concierge (WhatsApp):** Bloco escuro de contraste (`#141414`) convidando para tirar dúvidas sobre numeração de anel ou presentes, com botão direto para o WhatsApp da loja.
7. **Footer Clean:** Links de categorias, Meus Pedidos, garantia Prata 925, Mercado Pago (PIX/Cartão) e contato WhatsApp/Instagram.

## 5. Roteiro de Animações (GSAP + ScrollTrigger) e Interatividade (Alpine.js)
- Respeitar `prefers-reduced-motion: reduce`.
- Animar exclusivamente `opacity` e `transform` (`y`, `scale`).
- **Hero:** timeline imediata (`y: 20 -> 0`, `opacity: 0 -> 1`, `stagger: 0.08`, `duration: 0.65`).
- **Categorias e Destaques:** `ScrollTrigger` (`start: 'top 88%'`, `once: true`, `stagger: 0.06`, `duration: 0.55`).
- **Alpine.js:** estados `mobileMenuOpen`, `searchOpen` e `cartDrawerOpen` com `x-cloak` e `x-transition`.

## 6. Guia de Assets
- Imagens em `WebP` com `loading="lazy"` abaixo da dobra e `fetchpriority="high"` na imagem principal do Hero.
- Fallback minimalista `#F5F4F0` com monograma `A.925` quando não houver registro em `product_images`.
