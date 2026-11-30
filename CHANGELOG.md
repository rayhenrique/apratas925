# Changelog Técnico — A. Pratas 925

Todas as alterações técnicas relevantes deste projeto são documentadas neste arquivo.

O formato segue [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e o projeto adota [Versionamento Semântico (SemVer 2.0.0)](https://semver.org/lang/pt-BR/).
> **Nota:** As novidades voltadas ao proprietário da loja no painel administrativo ficam separadas em `resources/releases.json` em linguagem operacional de negócio.

---

## [Não publicado]

## [v0.8.1] - 2026-11-30

**Acesso rápido à conta no cabeçalho mobile**

- Torna visível o ícone de conta no cabeçalho público mobile entre a busca e a sacola (`44px` de área de toque, `aria-label` contextual e foco acessível), preservando o menu hamburger, o cabeçalho desktop e o equilíbrio do logotipo de `320px` a `1440px`.

## [v0.8.0] - 2026-11-30

**Gestão administrativa de usuários**

- Adiciona CRUD administrativo completo em `/admin/usuarios` (`admin.users.*`, middleware `auth`, `admin` e `sensitive.headers`), com `AdminUserController`, `AdminUserService`, `UserPolicy`, `FormRequests` dedicados (`UserIndexRequest`, `StoreAdminUserRequest`, `UpdateAdminUserRequest`, `DestroyAdminUserRequest`) e item "Usuários" na sidebar.
- Centraliza a política de senha forte administrativa em `App\Support\AdminPasswordPolicy` (mínimo 12 caracteres, letras, números e bloqueio de senhas previsíveis), aplicada no seeder local, CLI `app:create-admin`, cadastro/edição/promoção de administradores e recuperação de senha (`ResetPasswordRequest`).
- Exige confirmação de `current_password` em operações sensíveis (criação de admin, alteração de perfil/senha/e-mail administrativo e exclusão), preserva `role` fora de `$fillable` e não fabrica `email_verified_at` nem aceites legais.
- Implementa bloqueio transacional com locks determinísticos contra autoexclusão, autorrebaixamento, remoção/rebaixamento do último administrador sob concorrência e exclusão de usuários com pedidos vinculados, além da revogação de sessões, `remember_token` e `password_reset_tokens` (preservando a sessão atual do administrador que altera a própria conta).
- Atualiza Manual do Sistema (Capítulo 13), Central de Ajuda administrativa, `docs/TASKS.md` e `resources/releases.json` (`show_modal=true`).

## [v0.7.0] - 2026-11-30

**Estatísticas de audiência e refinamento de privacidade**

- Reposiciona o aviso de cookies em uma caixa discreta que preserva os botões principais da loja e mantém a dispensa local.
- Adiciona estatísticas agregadas de audiência ao painel, incluindo origens por domínio, estimativa opcional de visitantes únicos por período e conversão agregada de pedidos. A coleta começa desativada e mantém 90 dias.
- Permite ativar, selecionar ou interromper a medição no painel. Qualquer ativação requer confirmação da homologação para o modo escolhido.

## [v0.6.0] - 2026-11-30

**Privacidade, transparência e experiência de compra**

- Adiciona dados empresariais editáveis no painel, exibição pública dos campos preenchidos e sinalização administrativa de CNPJ pendente.
- Adiciona minutas legais, aviso dispensável de cookies essenciais e controle de aprovação e indexação, com registro separado de aceite dos termos e ciência da política de privacidade.
- Melhora confirmação e alternativa manual do checkout por WhatsApp, menu de coleções e faixa de confiança. Mantém nomes e slugs existentes.
- Aplica migrations incrementais para os dados empresariais e os registros de aceite e ciência. A homologação jurídica das minutas e o preenchimento do CNPJ continuam pendentes.

## [v0.5.1] - 2026-11-29

- Adiciona quatro ícones SVG de traço fino à faixa de benefícios da Home, com alinhamento responsivo e ocultação para leitores de tela.

## [v0.5.0] - 2026-11-29

- Aplica a nova identidade da A. Pratas 925 à vitrine e ao painel, com navegação responsiva, recursos de marca otimizados e uma Home que prioriza fotos de joias disponíveis.
- Permite adicionar, organizar e escolher a foto principal de um lote no cadastro e na edição de produtos. O processamento reaproveita a validação de imagens, gera WebP e reverte as gravações parciais quando um arquivo falha.
- Adiciona capa de coleção opcional com uma migration incremental e atualiza o Manual, a Central de Ajuda e a documentação visual.

## [v0.4.0] - 2026-11-29

- Adiciona o crédito institucional da KL Tecnologia à vitrine, ao painel e aos guias administrativos.
- Reformula a apresentação do repositório, documenta os termos do software proprietário e mantém as licenças de terceiros.
- Consolida a descoberta de tags estáveis anotadas, o bootstrap privado e a compatibilidade do cache de locks do Laravel no deploy. Documenta a futura migração para uma chave SSH de leitura.
- Mantém o checkout exclusivamente via WhatsApp. A integração Mercado Pago fica prevista para depois da homologação com o proprietário.

## [v0.3.2] - 2026-11-29

- Corrige o dimensionamento intrínseco da grade do destaque na Home em telas estreitas.
- Adiciona recuperação seletiva de pendências WooCommerce por relatório, com orçamento dedicado para originais e redimensionamento proporcional antes da codificação WebP.
- Valida novamente os critérios do lote para produtos já ativos e informa quando a variação está inativa, sem alterar automaticamente o cadastro.
- Automatiza atualizações por tag anotada no CloudPanel com simulação em leitura, confirmação, backup validado e manutenção preservada em caso de falha. Documenta o bootstrap privado a partir da v0.3.1.

## [v0.3.1] - 2026-11-29

### Adicionado

- Modo `--curated` no importador WooCommerce, com seleção comercial antes de gravar cadastros, conferência de duplicidades em todo o CSV, consolidação de categorias e prioridade para fontes locais de fotos.
- Relatório privado com resultado por registro, distribuição por categoria, faixa de preços, fontes de fotos e estimativa de armazenamento.
- Publicação administrativa em lote com confirmação, Policy e verificação de categoria, material, preço, variação, saldo e imagem principal no momento da ativação. Cadastros selecionados ficam inativos até a revisão.

## [v0.3.0] - 2026-11-29

### Adicionado

- Importação por CLI de produtos simples do WooCommerce, com simulação, lotes, validação decimal, checkpoints transacionais e relatório privado de inconsistências.
- Cruzamento das imagens do CSV com anexos do WordPress, prioridade para arquivos locais e retomada de fotos pendentes. Originais HTTPS têm destino restrito, endereço validado e fixado na conexão e limite de transferência.
- Reaproveitamento da validação de imagem administrativa para guardar galerias WebP sanitizadas. A revisão de catálogo importado foi incluída no manual e na ajuda administrativa.

## [v0.2.0] - 2026-11-29

### Adicionado
- **Central de Ajuda Pública (`/ajuda`):** `HelpController`, `HelpSearchRequest`, `HelpCenterService` e view `resources/views/help/index.blade.php` com busca/filtro SSR por assunto, acordeões acessíveis sem JS, `FAQPage` JSON-LD, atendimento condicional via WhatsApp e link no rodapé/sitemap.
- **Suporte Administrativo (`/admin/ajuda`, `/admin/manual`, `/admin/versoes`):** `Admin\HelpController`, `Admin\ReleaseController`, `AdminHelpService`, grupo "Suporte" na sidebar administrativa e exibição discreta da versão atual no rodapé do menu via `AdminLayoutComposer`.
- **Controle de Versões SemVer e Modal de Novidades:** `resources/releases.json`, `ReleaseService` (validação estrita e ordenação SemVer 2.0.0 sem chamadas externas ou execução de Git em runtime), migration incremental `create_admin_release_acknowledgments_table`, model `AdminReleaseAcknowledgment`, endpoint idempotente `POST /admin/versoes/reconhecer` e componente `<x-admin.release-modal>` isolado no bundle exclusivo `resources/js/admin.js`.
- **Provisionamento Seguro em Produção (`app:create-admin`):** comando CLI interativo `CreateAdminCommand` com senha oculta, validação forte (`>= 12` caracteres, letras e números), bloqueio de promoção implícita ou sobrescrita de contas existentes e proteção `SensitiveParameter`.
- **Documentação Operacional de Deploy:** `DEPLOY.md` (guia único para Hostinger VPS + CloudPanel), `.env.production.example` e regras permanentes de versionamento em `AGENTS.md`.

### Corrigido e Aprimorado
- **Isolamento de Bundle Frontend:** extração do JS administrativo (`adminUi`, `adminReleaseModal`, `imageUploadPreview`) para `resources/js/admin.js`, garantindo zero código ou metadados de versões no bundle público `resources/js/app.js`.
- **Documentação de Segurança (`APP_KEY` e `AdminUserSeeder`):** corrigida a nota sobre `APP_PREVIOUS_KEYS` (aplicável apenas ao `Encrypter` nativo, não resolvendo automaticamente o fallback `HMAC-SHA256` customizado de tentativas visitantes em voo) e padronizado `php artisan app:create-admin` no lugar do `AdminUserSeeder` em produção.

---

## [v0.1.0-mvp-local] - 2026-11-29

### Adicionado
- **Fundação, Domínio e Segurança (Fases 1–4E):** arquitetura Laravel 13 + PHP 8.4 + MySQL 8.4+, autenticação nativa com sessão/Blade, `EnsureUserIsAdmin`, Policies (`Category`, `Product`, `ProductVariant`, `ProductImage`, `StoreSetting`, `Order`), `CartService` em centavos inteiros com Session Blocking, `OrderService` transacional com locks determinísticos, reserva imediata (`24h`), expiração agendada (`orders:expire-reservations`), `WhatsAppCheckoutService` com PII minimizado, consulta visitante por token de 256 bits (`SHA-256`), upload GD sanitizante (`ProductImageService`) e logs redigidos (`CustomizeSanitizedLogger`).
- **Experiência Editorial e Painel Administrativo (Fases 5A–5F):** Design System minimalista mobile-first em Tailwind CSS v4 + Blade + Alpine.js (somente UI) + GSAP (`ScrollTrigger` sob demanda), Home editorial de 7 seções, catálogo com ordenação pelo preço efetivo mínimo, PDP com galeria 4:5 e fallback `A.925`, sacola, checkout focado em conversão, painel `/admin` completo, `/sitemap.xml`, `robots.txt` e JSON-LD real.
- **Homologação Local (Fase 6):** invalidação pós-commit (`DB::afterCommit` + `Cache::lock`) de `StoreSetting` e `Category`, correção de limpeza pós-checkout da sacola ao zerar estoque e suíte de regressão/concorrência e validação Chrome E2E.
