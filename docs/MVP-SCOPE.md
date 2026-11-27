# MVP-SCOPE — A. Pratas 925 (`apratas925.com`)

## 1. Aprovado para Entrega Imediata (MVP)
- Home editorial minimalista mobile-first com categorias, produtos em destaque, pilares de confiança e bloco concierge WhatsApp.
- Catálogo de joias em prata 925 com busca rápida (`GET /produtos?q=...`), categorias, produtos e variações/numerações com controle de estoque individual.
- Carrinho (gerenciado pelo `CartService` com gaveta lateral em Alpine.js) com validação de estoque e **Frete Grátis para todo o Brasil** (`R$ 0,00`).
- Checkout duplo:
  - **Mercado Pago** (PIX e Cartão) com registro em `payment_transactions` e atualização via webhook/retorno.
  - **Finalizar pelo WhatsApp** com registro do pedido no banco e abertura de link `https://wa.me/...` contendo o resumo do pedido, itens e numerações.
- Consulta de pedidos pelo cliente.
- Painel admin para gerenciar categorias, produtos, variações/estoque, pedidos/status/rastreio e número de WhatsApp da loja.

## 2. Descartado / Postergado para Pós-MVP
- Área ou tabela de preços de revendedoras/atacado.
- Cálculo de frete por CEP / integração com transportadoras ou Correios.
- Outros gateways de pagamento além do Mercado Pago.
- Cupons de desconto, programas de fidelidade/cashback, avaliações com fotos, 3D/WebGL e automações avançadas de marketing.

## 3. Métricas de Sucesso Técnico e Funcional
- **Integridade de estoque e pedidos:** 100% dos pedidos salvos no MySQL sem saldo negativo de estoque e com valores calculados no servidor.
- **Webhook idempotente:** Eventos repetidos do Mercado Pago não duplicam movimentações de estoque nem corrompem o status do pedido.
- **Fluxo WhatsApp íntegro:** Pedidos enviados para o WhatsApp geram código único e link `wa.me` completo com itens, numerações e total.
- **Fluidez Mobile-First:** Navegação, busca, drawer de carrinho e animações GSAP rodando sem travamentos em `375px`–`430px` (incluindo WebView do Instagram).
- **Testes automatizados:** Cobertura de busca, carrinho/estoque, checkout duplo, webhooks e permissões administrativas passando sem erros.