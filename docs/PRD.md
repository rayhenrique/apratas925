# PRD — A. Pratas 925 (`apratas925.com`)

## 1. Resumo do Produto e Problema Resolvido
A **A. Pratas 925** comercializa joias em prata 925 via WhatsApp e Instagram. O atendimento manual causa atrito na consulta de numerações/variações, risco de vender peças sem estoque, demora no fechamento e ausência de registro centralizado de pedidos.

O MVP entrega um e-commerce próprio em **Laravel + MySQL** com:
- Home editorial minimalista mobile-first e catálogo organizado por categorias, produtos, busca rápida (`GET /produtos?q=...`) e variações (ex.: numeração de anel, tamanho de corrente ou variação única) com estoque individual.
- Frete grátis para todo o Brasil (`R$ 0,00`).
- Checkout inicialmente via **Finalizar pelo WhatsApp** (registrando o pedido no banco e direcionando o cliente com o resumo do pedido para o WhatsApp da loja), com a integração do **Mercado Pago** (PIX e Cartão) postergada para a etapa da VPS — preservando desde já toda a estrutura de banco e controlada por feature flag (`CHECKOUT_MERCADO_PAGO_ENABLED=false`). Enquanto o Mercado Pago estiver desativado, a interface não deve exibir opções nem promessas de pagamento online.
- Painel administrativo para gestão de catálogo, estoque, pedidos, código de rastreio e número de WhatsApp da loja (`store_settings` como fonte de verdade em runtime).

## 2. Matriz de Permissões (Roles & Permissions)

| Recurso / Ação | Visitante / Cliente Final | Admin |
| :--- | :---: | :---: |
| Visualizar home, catálogo, busca rápida, categorias e variações ativas | Sim | Sim |
| Adicionar/remover itens no carrinho com frete grátis nacional | Sim | Sim |
| Finalizar pedido via Mercado Pago (PIX / Cartão) | Sim | Sim |
| Finalizar pedido via WhatsApp (gera pedido + link `wa.me`) | Sim | Sim |
| Consultar próprios pedidos e status/rastreio | Sim (próprios) | Sim (todos) |
| Criar, editar, ativar/desativar categorias, produtos e variações | Não | Sim |
| Ajustar estoque e gerenciar pedidos / atualizar status e rastreio | Não | Sim |
| Alterar configurações da loja (WhatsApp de atendimento, frete) | Não | Sim |

## 3. Requisitos Funcionais por Módulo

### RF-01: Home Editorial, Catálogo, Busca Rápida e Variações
- Home mobile-first exibindo categorias ativas (`$categories`) e produtos em destaque (`$featuredProducts`) conforme `LANDING-PAGE-SPEC.md`.
- Busca rápida no header direcionando para o catálogo filtrado (`GET /produtos?q=...`).
- Cada produto possui uma ou mais variações (`product_variants`), contendo rótulo/numeração (ex.: `Aro 16`, `45cm`, `Único`), SKU único, preço próprio opcional (usando `base_price` do produto quando nulo) e estoque (`stock_quantity`).
- Apenas variações ativas com estoque disponível podem ser adicionadas ao carrinho.

### RF-02: Carrinho (Drawer + Back-End) e Frete Grátis Nacional
- Carrinho armazenado na **sessão** do servidor (`SESSION_DRIVER=database` em runtime) e gerenciado pelo `CartService` com operações de adicionar, alterar quantidade e remover itens, validando sempre contra o estoque disponível da variação no MySQL.
- A gaveta lateral (drawer) usa Alpine.js apenas para estado visual (abrir/fechar), consumindo itens, subtotal e frete validados pelo back-end.
- Frete calculado no back-end como **Frete Grátis para Todo o Brasil** (`0.00`).

### RF-03: Checkout (WhatsApp no MVP Local; Mercado Pago na VPS)
- Coleta e validação de dados do cliente (nome, e-mail, telefone brasileiro com DDD) e endereço de entrega nacional (CEP, logradouro, número, complemento, bairro, cidade, UF), permitindo compra como visitante ou cliente autenticado mediante confirmação explícita do resumo de preços exibido.
- **Finalizar pelo WhatsApp (ativo no MVP local):** cria o pedido com código único (`AP-YYYYMMDD-XXXXXX`), mantém o endereço completo e contatos salvos exclusivamente no banco para gestão administrativa e gera o link `https://wa.me/...` (usando `store_settings` e snapshots persistidos) **minimizando dados pessoais na URL** (incluindo código do pedido, primeiro nome + `Cidade/UF`, itens, numerações, quantidades, valores, frete grátis e total). Abrir o link não altera automaticamente o status nem confirma pagamento.
- **Mercado Pago (PIX / Cartão — etapa VPS, `CHECKOUT_MERCADO_PAGO_ENABLED=false` localmente):** cria o pedido e a cobrança/pagamento no Mercado Pago, registra em `payment_transactions` e atualiza o status do pedido via webhook/retorno.

### RF-04: Consulta de Pedidos do Cliente
- Clientes autenticados consultam seus pedidos via `OrderPolicy`; compradores visitantes consultam exclusivamente via link com token criptográfico individual de 256 bits (`guest_token_hash` SHA-256 com expiração configurável e revogação), exibindo apenas dados necessários (status, destino `Cidade/UF`, itens, total, código de rastreio e botão WhatsApp), sem expor dados de terceiros nem notas internas e com `Cache-Control: no-store` e `Referrer-Policy: no-referrer`.

### RF-05: Painel Administrativo
- CRUD de categorias, produtos, imagens e variações/estoque.
- Listagem, filtro por status, visualização de detalhes, atualização de status e registro de código de rastreio nos pedidos.
- Configuração do número de WhatsApp da loja (DDI + DDD + número) e texto de frete grátis.

## 4. Requisitos Não-Funcionais
- **Integridade Transacional:** Criação de pedidos, movimentações de estoque e alterações de status críticas devem ocorrer dentro de `DB::transaction`.
- **Segurança:** Proteção CSRF habilitada, queries parametrizadas via Eloquent/Query Builder, validação obrigatória via `FormRequest`, autorização via `Policies` e tratamento idempotente de webhooks do Mercado Pago.
- **Performance e Manutenibilidade:** Índices em chaves estrangeiras, `slug` e `order_number`; paginação nas listagens; animações leves (GSAP restrito a `opacity`/`transform`); backups periódicos do MySQL e do storage de imagens.

## 5. Regras de Negócio Críticas e Validações
- **RN-01:** `stock_quantity` nunca pode ser negativo (`>= 0`).
- **RN-02:** O total do pedido é sempre recalculado no servidor (`subtotal_amount + shipping_amount`, com `shipping_amount = 0.00` no MVP).
- **RN-03:** Webhooks do Mercado Pago devem ser idempotentes para não duplicar confirmações nem reverter pedidos já pagos/enviados indevidamente.
- **RN-04:** Pedidos via WhatsApp ficam registrados no banco com status `awaiting_whatsapp` para acompanhamento e confirmação/cancelamento pelo admin.