# A. Pratas 925 (`apratas925.com`)

E-commerce editorial minimalista para joias em Prata 925, construído em **Laravel (PHP 8.4)**, **MySQL 8.4+**, **Blade**, **Tailwind CSS**, **Vite**, **Alpine.js** (estado de UI) e **GSAP (ScrollTrigger)**.

> **Estado atual do projeto:** **Versão `v0.2.0` concluída localmente (Fases 1–7)**. Inclui o MVP local homologado (`v0.1.0-mvp-local`), Central de Ajuda pública (`/ajuda`), Central de Ajuda administrativa (`/admin/ajuda`), Manual do Sistema (`/admin/manual`), Controle de Versões SemVer com modal administrativo de novidades (`/admin/versoes`), comando `php artisan app:create-admin` e guia operacional único de implantação em [`DEPLOY.md`](DEPLOY.md). Permanecem como próximas etapas na VPS: **Fase 8** (Deploy manual pelo proprietário), **Fase 9** (Mercado Pago na VPS — `CHECKOUT_MERCADO_PAGO_ENABLED=false` localmente) e **Fase 10** (Homologação física em Android/iOS, WebViews Instagram/WhatsApp, fotos definitivas e lançamento).

---

## Pré-requisitos Locais (Windows)

- **PHP 8.4.x** (ex.: `C:\wamp64\bin\php\php8.4.15\php.exe`) com extensões padrão do Laravel + `pdo_mysql`, `mbstring`, `openssl`, `intl`, `curl`, `gd`, `zip`, `fileinfo`
- **Composer** (`composer.phar`)
- **MySQL 8.0+** (testado com **MySQL 8.4.7** na porta `3306`)
- **Node.js** e **npm**
- **Git**

---

## Instalação e Configuração Local (Windows / PowerShell)

### 1. Selecionar PHP 8.4 na sessão do terminal (sem alterar PATH global)

```powershell
$env:PATH = "C:\wamp64\bin\php\php8.4.15;C:\wamp64\bin\mysql\mysql8.4.7\bin;$env:PATH"
php -v
```

### 2. Instalar dependências PHP e JavaScript

```powershell
composer install
npm install
```

### 3. Provisionar bancos e usuários dedicados no MySQL 8.4+

Crie os dois bancos (`apratas925` e `apratas925_testing`) em `utf8mb4_unicode_ci` e dois usuários dedicados (`apratas925_app` e `apratas925_test`) com senhas fortes distintas e privilégios restritos exclusivamente ao respectivo banco.

### 4. Configurar arquivos de ambiente

```powershell
Copy-Item .env.example .env
Copy-Item .env.testing.example .env.testing
php artisan key:generate
php artisan storage:link
```

Preencha em `.env` e `.env.testing`:
- `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (usando os usuários dedicados correspondentes)
- `ADMIN_SEED_PASSWORD` (mínimo 12 caracteres, forte e não previsível)
- `STORE_WHATSAPP_NUMBER` e `STORE_SEED_DEMO_CATALOG=true` (apenas no `.env` local, se desejar catálogo demonstrativo)

### 5. Executar migrations, seeders e build de assets

```powershell
php artisan migrate
php artisan db:seed
npm run build
```

---

## Executando os Testes Automatizados

Os testes rodam exclusivamente contra `apratas925_testing` (com proteção automática em `tests/TestCase.php` e `app/Providers/AppServiceProvider.php` para impedir operações destrutivas em `apratas925`).

```powershell
php artisan migrate:fresh --env=testing
php artisan test
```

---

## Iniciar e Parar os Servidores Locais

### Iniciar aplicação e bundler Vite

Em dois terminais PowerShell (com o `$env:PATH` apontando para PHP 8.4.15):

```powershell
# Terminal 1 — Servidor HTTP Laravel
php artisan serve --host=127.0.0.1 --port=8000
```

```powershell
# Terminal 2 — Vite (hot reload em desenvolvimento)
npm run dev
```

Acesse no navegador: `http://127.0.0.1:8000`

### Parar os servidores

- Pressione `Ctrl + C` em cada terminal em execução, ou finalize os processos pelo ID (`Stop-Process -Id <PID>`).

---

## Rotas Principais da Aplicação

- **Loja, Ajuda, SEO e Sacola:** `/`, `/produtos` (`?q=&categoria=&ordenar=`), `/produtos/{slug}`, `/ajuda` (`?q=&assunto=`), `/sitemap.xml`, `/carrinho`, `/carrinho/itens` (`POST`/`PATCH`/`DELETE`), `/carrinho` (`DELETE`)
- **Checkout e Acompanhamento Visitante:** `/checkout` (`GET`/`POST`), `/pedidos/acompanhar/{token}` (`GET`, token de 256 bits válido por `ORDER_GUEST_TOKEN_TTL_DAYS=30`)
- **Públicas (`guest`):** `/login`, `/cadastro`, `/esqueci-minha-senha`, `/redefinir-senha/{token}`
- **Autenticadas (`auth`):** `/logout` (`POST`), `/minha-conta/pedidos`, `/minha-conta/pedidos/{order}` (protegida por `OrderPolicy`)
- **Administrativas (`auth` + `admin`):** `/admin`, `/admin/categorias`, `/admin/produtos`, `/admin/variacoes`, `/admin/pedidos`, `/admin/configuracoes`, `/admin/ajuda`, `/admin/manual`, `/admin/versoes` (`EnsureUserIsAdmin` + Policies)
- **Provisionamento CLI de Administrador (Compatível com Produção):** `php artisan app:create-admin` (interativo e seguro; `AdminUserSeeder` permanece restrito a ambientes não produtivos).
- **Recuperação de senha local:** os links de redefinição são registrados em `storage/logs/laravel.log` (`MAIL_MAILER=log`); envio via SMTP real é configurado no deploy conforme [`DEPLOY.md`](DEPLOY.md).

---

## Roadmap Resumido

- **[x] Fases 1–6:** MVP local homologado (`v0.1.0-mvp-local`).
- **[x] Fase 7:** Central de Ajuda, Manual do Sistema, Controle de Versões (`v0.2.0`) e [`DEPLOY.md`](DEPLOY.md).
- **[ ] Fase 8:** Deploy manual pelo proprietário na Hostinger VPS + CloudPanel ([`DEPLOY.md`](DEPLOY.md)).
- **[ ] Fase 9:** Integração Mercado Pago na VPS (PIX e Cartão em Sandbox -> Produção).
- **[ ] Fase 10:** Homologação física (Android/iOS e WebViews Instagram/WhatsApp), acervo fotográfico definitivo e lançamento.

---

## Expiração Automática de Reservas de Pedidos (Fase 4B)

Pedidos criados via WhatsApp reservam estoque imediatamente pelo prazo definido em `ORDER_RESERVATION_HOURS` (padrão `24` horas). Reservas vencidas sem confirmação são canceladas em lotes pelo comando `orders:expire-reservations`, restaurando o estoque exatamente uma vez.

### Execução manual ou contínua em ambiente local

```powershell
# Executar expiração sob demanda
php artisan orders:expire-reservations

# Manter o agendador rodando localmente a cada minuto
php artisan schedule:work
```

### Implantação e Operação em Produção (VPS)

Todas as instruções de primeira implantação, agendamento do `schedule:run` no CloudPanel, sanitização de logs no Nginx, `TrustProxies`, backup com teste de restauração, atualização por tags Git e rollback estão consolidadas no guia único **[`DEPLOY.md`](DEPLOY.md)** (junto ao modelo **[`.env.production.example`](.env.production.example)**).

---

## Documentação do Projeto

- [`DEPLOY.md`](DEPLOY.md) — Guia operacional único de deploy, segurança, backup e atualizações na VPS (Hostinger + CloudPanel)
- [`CHANGELOG.md`](CHANGELOG.md) — Histórico técnico de alterações por versão SemVer
- [`AGENTS.md`](AGENTS.md) — Regras obrigatórias de arquitetura, segurança e versionamento
- [`docs/PRD.md`](docs/PRD.md) — Requisitos funcionais e regras de negócio
- [`docs/MVP-SCOPE.md`](docs/MVP-SCOPE.md) — Escopo do MVP
- [`docs/DATABASE-SCHEMA.md`](docs/DATABASE-SCHEMA.md) — Especificação das tabelas, FKs e índices
- [`docs/ARCHITECTURE-DECISIONS.md`](docs/ARCHITECTURE-DECISIONS.md) — Decisões técnicas aprovadas e pendências
- [`docs/BACKEND-AUDIT.md`](docs/BACKEND-AUDIT.md) — Auditoria de segurança, concorrência e integridade (Fase 4E)
- [`docs/FRONTEND-AUDIT.md`](docs/FRONTEND-AUDIT.md) — Auditoria visual, mobile, acessibilidade e motion (Fase 5F)
- [`docs/RELEASE-READINESS.md`](docs/RELEASE-READINESS.md) — Matriz de homologação final do MVP local (`v0.1.0-mvp-local`)
- [`docs/DESIGN-SYSTEM.md`](docs/DESIGN-SYSTEM.md) — Tokens, tipografia, componentes Blade e motion (Fase 5A)
- [`docs/TASKS.md`](docs/TASKS.md) — Roadmap consolidado do projeto
