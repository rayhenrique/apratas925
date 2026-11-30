# TASKS — Roadmap Consolidado do Projeto (`apratas925.com`)

- [x] **Fases 1–6: MVP Local Homologado (`v0.1.0-mvp-local`)**
  - [x] Fundação Laravel 13 + PHP 8.4 + MySQL 8.4+ (`apratas925` e `apratas925_testing` isolados), Models, Policies, autenticação em sessão/Blade e proteções contra comandos destrutivos.
  - [x] Catálogo público, `CartService` em centavos inteiros com Session Blocking, `OrderService` transacional com reserva imediata (`24h`), expiração automática (`orders:expire-reservations`), checkout assistido via WhatsApp (`wa.me` com PII minimizado) e consulta visitante por token de 256 bits.
  - [x] Painel Administrativo completo (`/admin`), ajustes transacionais de estoque, upload GD sanitizante, Design System editorial mobile-first (Blade + Tailwind CSS v4 + Alpine.js UI-only + GSAP sob demanda), SEO/JSON-LD e auditorias técnica, visual e E2E (`docs/BACKEND-AUDIT.md`, `docs/FRONTEND-AUDIT.md`, `docs/RELEASE-READINESS.md`).

- [x] **Fase 7: Ajuda, Manual, Versões e `DEPLOY.md` (`v0.2.0`)**
  - [x] Central de Ajuda pública (`/ajuda`) com FAQ por assunto, busca/filtro SSR, cuidados com Prata 925, atendimento condicional via WhatsApp e link no rodapé da loja (sem expor versões ou modais administrativos aos clientes).
  - [x] Suporte administrativo (`/admin/ajuda`, `/admin/manual`, `/admin/versoes`), grupo "Suporte" e versão discreta na sidebar, versionamento SemVer em `resources/releases.json` + `ReleaseService` + `CHANGELOG.md` e modal reutilizável de novidades com ciência persistida por administrador (`admin_release_acknowledgments`) isolado em `resources/js/admin.js`.
  - [x] Comando interativo `php artisan app:create-admin` (compatível com produção, preservando bloqueio do `AdminUserSeeder`), `.env.production.example`, guia operacional único `DEPLOY.md` (Hostinger VPS + CloudPanel) e regras permanentes de versionamento em `AGENTS.md`.

- [x] **Fase 8: Deploy manual da v0.2.0 na Hostinger VPS com CloudPanel**, confirmado pelo proprietário.
  - [ ] Verificar os itens operacionais do [guia de deploy](../DEPLOY.md), incluindo DNS/SSL, administrador, agendamento, sanitização de logs, SMTP, WhatsApp oficial e teste de restauração.

- [x] **v0.3.0: Importação do catálogo WooCommerce**. Comando, simulação, retomada e revisão documentados no [guia de importação](WOOCOMMERCE-IMPORT.md).

- [x] **v0.3.1: Seleção e publicação do catálogo WooCommerce**. Seleção de joias em Prata 925 com preço fixo e publicação administrativa em lote.
  - [x] Atualizar para a v0.3.1 e importar a seleção em produção. Operação confirmada pelo proprietário.
  - [ ] Confirmar a publicação das peças revisadas em produção.

- [x] **v0.3.2: Ajustes pós-homologação**. Corrigir a largura do destaque móvel, recuperar fotos pendentes seletivamente e conferir inconsistências de publicação.
  - [x] Automatizar o deploy por tag, validar o backup e documentar o bootstrap privado da v0.3.1.

- [x] **v0.4.0: Identidade institucional e consolidação operacional**
  - [x] Padronizar créditos, documentação pública, termos de software proprietário e instruções de implantação.
  - [x] Consolidar descoberta de releases e manter checkout exclusivamente via WhatsApp.

- [x] **v0.5.0: Nova identidade visual e gerenciamento de fotografias**
  - [x] Reorganizar a Home e a navegação, aplicar a marca na loja e no painel e permitir capa opcional de coleção. Consulte a [identidade visual](IDENTIDADE-VISUAL.md).
  - [x] Aceitar fotos no cadastro e na edição de produtos, com prévias, ordenação e escolha da principal.

- [x] **v0.5.1: Refinamento visual da faixa de benefícios**. Adicionar os quatro ícones e conferir o alinhamento no celular e no computador.

- [x] **v0.6.0: Privacidade, transparência e experiência de compra**. Preparar minutas legais, privacidade do checkout e refinamentos da vitrine. Consulte o [guia de privacidade e SEO](PRIVACIDADE-SEO.md).
- [x] Adicionar Dados empresariais no painel e aviso informativo de cookies essenciais.
- [ ] Cadastrar os dados autorizados em produção, regularizar o CNPJ e homologar as minutas e condições comerciais com o proprietário.
- [ ] Avaliar a necessidade de CPF quando houver exigência fiscal, logística ou de integração com Mercado Pago.
- [x] **v0.7.0: Estatísticas de audiência e refinamento de privacidade**. Medição agregada com controle no painel e aviso de cookies discreto.
- [ ] Homologar a avaliação de legítimo interesse antes de ativar cada modo de audiência.
- [x] **v0.8.0: Gestão administrativa de usuários**. CRUD completo em `/admin/usuarios` (`admin` e `customer`), `UserPolicy`, `AdminUserService` com locks transacionais contra remoção do último administrador e proteção de pedidos vinculados, política centralizada de senha administrativa (`AdminPasswordPolicy`) e revogação de sessões/tokens após alterações sensíveis.

- [ ] **Fase 9: Mercado Pago após homologação com o proprietário**
  - [ ] Definir o escopo de PIX e cartão com o proprietário, implementar e homologar a integração em Sandbox. Preservar a arquitetura, as migrations e a flag desativada até a aprovação da operação.

- [ ] **Fase 10: Homologação Final em Produção e Lançamento (`v1.0.0`)**
  - [ ] Cadastrar fotografias reais definitivas e informações comerciais/legais (CNPJ, LGPD, CDC), validar em aparelhos físicos Android/iOS e WebViews nativas do Instagram/WhatsApp e remover proteção temporária para abertura pública.
