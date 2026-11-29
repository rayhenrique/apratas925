# A. Pratas 925 (`apratas925.com`)

E-commerce editorial minimalista para joias em Prata 925, construído em **Laravel (PHP 8.4)**, **MySQL 8.4+**, **Blade**, **Tailwind CSS**, **Vite**, **Alpine.js** (estado de UI) e **GSAP (ScrollTrigger)**.

> **Estado atual do projeto:** **MVP Local Homologado (`v0.1.0-mvp-local` — Fases 1 a 6 concluídas no escopo local)**. Inclui Design System editorial mobile-first, Home editorial, catálogo/detalhe de produto, sacola, checkout assistido via WhatsApp, acompanhamento visitante por token, área do cliente, Painel Administrativo completo, auditorias de segurança/performance (`docs/BACKEND-AUDIT.md`, `docs/FRONTEND-AUDIT.md`) e prontidão/checklist de implantação (`docs/RELEASE-READINESS.md`, `docs/DEPLOYMENT-CHECKLIST.md`). Permanecem pendentes para a **etapa futura de VPS**: integração **Mercado Pago** (`CHECKOUT_MERCADO_PAGO_ENABLED=false`), envio de e-mails via **SMTP real** (`MAIL_MAILER=log` localmente), homologação em aparelhos físicos/WebViews nativas e publicação das fotografias comerciais definitivas.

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

## Rotas de Catálogo, Carrinho, Checkout, Autenticação e Admin (Fases 3 a 4D)

- **Catálogo, SEO e Carrinho:** `/`, `/produtos` (`?q=&categoria=&ordenar=`), `/produtos/{slug}`, `/sitemap.xml`, `/carrinho`, `/carrinho/itens` (`POST`/`PATCH`/`DELETE`), `/carrinho` (`DELETE`)
- **Checkout e Acompanhamento Visitante:** `/checkout` (`GET`/`POST`), `/pedidos/acompanhar/{token}` (`GET`, token de 256 bits válido por `ORDER_GUEST_TOKEN_TTL_DAYS=30`)
- **Públicas (`guest`):** `/login`, `/cadastro`, `/esqueci-minha-senha`, `/redefinir-senha/{token}`
- **Autenticadas (`auth`):** `/logout` (`POST`), `/minha-conta/pedidos`, `/minha-conta/pedidos/{order}` (protegida por `OrderPolicy`)
- **Administrativas (`auth` + `admin`):** `/admin`, `/admin/categorias`, `/admin/produtos`, `/admin/variacoes`, `/admin/pedidos`, `/admin/configuracoes` (`EnsureUserIsAdmin` + Policies)
- **Recuperação de senha local:** os links de redefinição são registrados em `storage/logs/laravel.log` (`MAIL_MAILER=log`); envio via SMTP real será configurado na etapa de VPS.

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

### Cron futuro na VPS (Linux)

Adicione no `crontab` do usuário da aplicação na VPS:

```cron
* * * * * cd /var/www/apratas925 && php artisan schedule:run >> /dev/null 2>&1
```

### Segurança de Proxy e Access Logs na Futura VPS

Antes de expor a aplicação na VPS, aplique obrigatoriamente as configurações documentadas na seção 3 de [`docs/BACKEND-AUDIT.md`](docs/BACKEND-AUDIT.md):
- **Sanitização de Access Logs (Nginx):** mascarar `/pedidos/acompanhar/<token>` e `/redefinir-senha/<token>` via `map $request_uri $sanitized_request_uri` para nunca registrar tokens em disco.
- **Proxy Reverso (`TrustProxies`):** confiar exclusivamente nos IPs internos do proxy (`127.0.0.1`, `::1`), nunca usando `*` aberto à internet.

---

## Documentação do Projeto

- [`AGENTS.md`](AGENTS.md) — Regras obrigatórias de arquitetura e segurança
- [`docs/PRD.md`](docs/PRD.md) — Requisitos funcionais e regras de negócio
- [`docs/MVP-SCOPE.md`](docs/MVP-SCOPE.md) — Escopo do MVP
- [`docs/DATABASE-SCHEMA.md`](docs/DATABASE-SCHEMA.md) — Especificação das tabelas, FKs e índices
- [`docs/ARCHITECTURE-DECISIONS.md`](docs/ARCHITECTURE-DECISIONS.md) — Decisões técnicas aprovadas e pendências
- [`docs/BACKEND-AUDIT.md`](docs/BACKEND-AUDIT.md) — Auditoria de segurança, concorrência e integridade (Fase 4E)
- [`docs/DESIGN-SYSTEM.md`](docs/DESIGN-SYSTEM.md) — Tokens, tipografia, componentes Blade e motion (Fase 5A)
- [`docs/TASKS.md`](docs/TASKS.md) — Plano de execução sequencial
