# DEPLOYMENT-CHECKLIST — Implantação em Produção na VPS (`apratas925.com`)

Checklist operacional e de segurança para promoção do MVP da **A. Pratas 925** do ambiente local homologado (`v0.1.0-mvp-local`) para uma VPS Linux de produção.

> [!IMPORTANT]
> Este documento orienta exclusivamente a futura etapa de infraestrutura e go-live. Nenhum deploy externo ou integração de gateway foi executado na Fase 6 local.

---

## 1. Runtime: PHP, Extensões, MySQL, Nginx/PHP-FPM e Build Vite

- [ ] **PHP 8.4.x (`php-fpm`):** instalar a mesma linha homologada (`8.4.x`) com `opcache` habilitado (`opcache.validate_timestamps=0` em deploy imutável ou `1` com reload explícito do PHP-FPM) e `expose_php = Off`.
- [ ] **Extensões PHP obrigatórias:** `pdo_mysql`, `mbstring`, `openssl`, `intl`, `curl`, `gd` (com suporte ativo a **JPEG, PNG e WebP** + `exif` para rotação sanitizante em `ProductImageService`), `fileinfo` (`finfo`), `zip`, `bcmath`, `xml` e `ctype`.
- [ ] **Limites do PHP-FPM (`php.ini`):** `upload_max_filesize = 8M`, `post_max_size = 10M` (compatível com o teto de `5 MB` do `ProductImageService`), `memory_limit = 256M` (acima do orçamento máximo de `64 MB` por imagem decodificada em GD).
- [ ] **MySQL 8.0+ / 8.4+:** engine `InnoDB`, charset `utf8mb4` / collation `utf8mb4_unicode_ci`, modo estrito (`STRICT_TRANS_TABLES`), suporte a `CHECK` constraints (`store_settings_singleton_key_check`) e timezone UTC/consistente com `config/app.php`.
- [ ] **Nginx + PHP-FPM local:** PHP-FPM ouvindo somente em socket Unix local (`/run/php/php8.4-fpm.sock`) com permissões restritas ao usuário do Nginx; `client_max_body_size 8M;`; `fastcgi_param HTTP_PROXY "";` (mitigação `httpoxy`); `root /var/www/apratas925/public;`; cache longo (`expires 1y; add_header Cache-Control "public, immutable";`) para `/build/assets/`.
- [ ] **Build de produção frontend e dependências:**
  ```bash
  composer install --no-dev --prefer-dist --optimize-autoloader --classmap-authoritative
  npm ci
  npm run build
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache
  ```
  *(Garantir remoção de qualquer arquivo `public/hot`.)*

---

## 2. Domínio, DNS, HTTPS e Variáveis Críticas de Ambiente

- [ ] **DNS:** configurar registros `A` e `AAAA` de `apratas925.com` para o IP da VPS, redirecionamento `301` canônico entre `www.apratas925.com` e `apratas925.com`, e registro `CAA` restringindo autoridades certificadoras autorizadas.
- [ ] **HTTPS / TLS:** emitir certificado TLS (Let's Encrypt / Certbot com renovação automática `systemd` timer), forçar redirecionamento HTTP -> HTTPS (`301`), habilitar TLS `1.2`/`1.3` e cabeçalhos de segurança no Nginx:
  - `Strict-Transport-Security: max-age=31536000; includeSubDomains`
  - `X-Content-Type-Options: nosniff`
  - `X-Frame-Options: SAMEORIGIN`
- [ ] **Ambiente de produção no `.env`:**
  - `APP_NAME="A. Pratas 925"`
  - `APP_ENV=production` *(ativa bloqueio automático de comandos destrutivos `DB::prohibitDestructiveCommands`, oculta `/_design-system` e bloqueia números de WhatsApp placeholder)*
  - `APP_DEBUG=false` *(obrigatório — nunca expor stack traces em produção)*
  - `APP_URL=https://apratas925.com`
  - `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`
  - `CACHE_STORE=database` (ou `redis` dedicado local)

---

## 3. `APP_KEY`, Rotação de Chaves, Permissões e Credenciais

- [ ] **Geração única de `APP_KEY`:** gerar chave exclusiva na VPS (`php artisan key:generate --force`), nunca reutilizando chaves de desenvolvimento ou `.env.example`.
- [ ] **Política de rotação de `APP_KEY` (`APP_PREVIOUS_KEYS`):** caso seja necessário rotacionar `APP_KEY` no futuro, manter a chave anterior em `APP_PREVIOUS_KEYS=base64:...` durante a janela de expiração das sessões para evitar desconexão abrupta e preservar a recuperação determinística `HMAC-SHA256` de tentativas de checkout em voo (`orders.guest_token_hash` já emitidos permanecem válidos independentemente por usarem SHA-256 direto no banco).
- [ ] **Permissões de sistema de arquivos:**
  - Código-fonte pertencente ao usuário de deploy (`deploy:www-data`), diretórios `755` e arquivos `644`.
  - Escrita do PHP-FPM restrita exclusivamente a `storage/` e `bootstrap/cache/` (`775`).
  - `.env` com permissão `600` (legível apenas pelo usuário do PHP-FPM/deploy) e bloqueio explícito a arquivos ocultos (`location ~ /\.(?!well-known).* { deny all; }`) no Nginx.
- [ ] **Credencial administrativa inicial:** definir `ADMIN_SEED_EMAIL` real e `ADMIN_SEED_PASSWORD` forte (mínimo 16 caracteres aleatórios) apenas para o primeiro `php artisan db:seed --class=AdminUserSeeder --force`, removendo `ADMIN_SEED_PASSWORD` do `.env` após a criação da conta.

---

## 4. Banco Dedicado, Storage Persistente, `storage:link` e Backups Testados

- [ ] **Usuário MySQL dedicado de menor privilégio:** criar banco `apratas925_prod` e usuário exclusivo restrito a `127.0.0.1` (`SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES` apenas em `apratas925_prod.*`, sem privilégios globais `SUPER`, `FILE` ou `GRANT OPTION`). Nunca provisionar banco `_testing` na mesma instância produtiva com credenciais compartilhadas.
- [ ] **Migrations incrementais em produção:** executar `php artisan migrate --force` (comandos `migrate:fresh`, `migrate:reset`, `migrate:rollback` e `db:wipe` permanecem bloqueados em `production`).
- [ ] **Storage persistente e link simbólico:** garantir que `storage/app/public/products` resida em diretório persistente (compartilhado entre releases caso utilize estrutura `releases/` + `shared/`), executar `php artisan storage:link` e desabilitar execução de scripts PHP dentro de `/storage` no Nginx (`location ~* ^/storage/.*\.(php|phar|phtml)$ { deny all; }`).
- [ ] **Rotina de backup + teste obrigatório de restauração:**
  - Backup diário automatizado do MySQL (`mysqldump --single-transaction --quick --routines`) e incremental de `storage/app/public/`, criptografado e enviado para armazenamento externo (ex.: S3/Backblaze B2) com retenção definida.
  - **Teste periódico de restauração:** restaurar mensalmente um dump + pasta `products/` em ambiente isolado de homologação e validar contagem de `orders`, `order_items`, `product_variants` e carregamento das imagens.

---

## 5. Cron / Scheduler, Logs Sanitizados e `TrustProxies`

- [ ] **Agendador do Laravel (`cron`):** configurar no `crontab` do usuário da aplicação para expirar reservas vencidas (`orders:expire-reservations`, agendado a cada minuto com `withoutOverlapping(5)`):
  ```cron
  * * * * * cd /var/www/apratas925 && /usr/bin/php8.4 artisan schedule:run >> /dev/null 2>&1
  ```
- [ ] **Sanitização de logs no Nginx e rotação (`logrotate`):**
  - Aplicar obrigatoriamente o `map $request_uri $sanitized_request_uri` documentado na Seção 3.1 de `docs/BACKEND-AUDIT.md` para redigir `/pedidos/acompanhar/[REDACTED]` e `/redefinir-senha/[REDACTED]` nos access logs, nunca gravando `$request` bruto nem `$http_referer`.
  - Manter ativo o `CustomizeSanitizedLogger` / `SanitizeSensitiveLogProcessor` nos canais de log do Laravel (`LOG_LEVEL=warning` ou `info`, rotação `LOG_STACK=daily`, `LOG_DAILY_DAYS=14`).
- [ ] **Proxy Reverso Seguro (`TrustProxies`):**
  - Configurar firewall (`ufw` / security group) expondo apenas portas `80`, `443` e SSH restrito.
  - Configurar em `bootstrap/app.php` `$middleware->trustProxies(at: ['127.0.0.1', '::1'])` (exclusivamente o IP do Nginx/proxy reverso confiável; **nunca** usar `'*'` se a porta da aplicação estiver acessível externamente), preservando a eficácia dos rate limiters por IP (`checkout-submissions`, `auth-login`, `guest-order-lookup`).
  - Complementar com `limit_req_zone` no Nginx para `/checkout` e `/login`.

---

## 6. SMTP Transacional Real e Configuração Definitiva do WhatsApp

- [ ] **E-mail transacional (`SMTP`):** substituir `MAIL_MAILER=log` por provedor transacional real (ex.: SES, Postmark, Resend SMTP) com `MAIL_FROM_ADDRESS=contato@apratas925.com`, validando registros DNS **SPF**, **DKIM** e **DMARC** e testando ponta a ponta o fluxo `/esqueci-minha-senha` -> `/redefinir-senha/{token}`.
- [ ] **WhatsApp oficial da loja (`store_settings`):** definir `STORE_WHATSAPP_NUMBER=55DD9XXXXXXXX` real antes do `StoreSettingSeeder` e confirmar/atualizar em `/admin/configuracoes` (`PUT /admin/configuracoes`), verificando reflexo imediato nos links `wa.me` da Home, Catálogo, PDP, Checkout e página do pedido.

---

## 7. Homologação Física Mobile (Android / iOS) e WebViews Instagram / WhatsApp

- [ ] **Aparelhos físicos reais:** executar jornada completa de navegação, busca, filtros, adição à sacola, máscaras de telefone/CEP e finalização via WhatsApp em:
  - iPhone (Safari iOS + WebView in-app do Instagram e do WhatsApp);
  - Smartphone Android (Chrome Android + WebView in-app do Instagram e do WhatsApp).
- [ ] **Pontos específicos de WebView:** validar comportamento de `100dvh` e barra fixa inferior do PDP (`safe-area-inset-bottom`), ausência de zoom forçado ao focar inputs (`>= 16px`), abertura direta do aplicativo nativo do WhatsApp via link `https://wa.me/...` e preservação do estado ao retornar pelo botão Voltar (`bfcache`).

---

## 8. Fotografias Reais, Identidade Visual e Conteúdo Comercial / Legal

- [ ] **Acervo fotográfico definitivo:** substituir qualquer dado demonstrativo pelo catálogo comercial real via `/admin` (mantendo `STORE_SEED_DEMO_CATALOG=false` em produção), enviando fotografias autorais em proporção `4:5` (JPEG/WebP de alta nitidez) e realizando aprovação visual humana final da Home, Catálogo e PDP.
- [ ] **Conformidade comercial e legal (Brasil — CDC / Marco Civil / LGPD):** revisar rodapé e páginas institucionais com razão social/CNPJ, canal de atendimento, Política de Privacidade (LGPD), Termos de Uso e Política de Trocas, Arrependimento (7 dias) e Garantia da Prata 925.

---

## 9. Etapa Posterior na VPS — Integração Mercado Pago (PIX e Cartão)

- [ ] **Go-live inicial seguro:** publicar inicialmente com `CHECKOUT_WHATSAPP_ENABLED=true` e `CHECKOUT_MERCADO_PAGO_ENABLED=false` (nenhuma menção a pagamento online exibida na UI).
- [ ] **Implementação dedicada na etapa VPS:**
  1. Implementar `MercadoPagoService` e `MercadoPagoWebhookController` utilizando `payment_transactions` e o índice único já existente `(gateway, provider_payment_id)`.
  2. Validar assinatura criptográfica `x-signature` do Mercado Pago antes de processar qualquer webhook, rejeitando notificações inválidas ou replay fora da janela.
  3. Garantir idempotência transacional (`DB::transaction` + locks `Order FOR UPDATE`) para que webhooks repetidos ou fora de ordem nunca dupliquem confirmações nem reabram pedidos cancelados/expirados.
  4. Executar bateria completa em **Sandbox do Mercado Pago** (PIX aprovado, PIX expirado, cartão aprovado/recusado, concorrência entre webhook e `orders:expire-reservations`) antes de alternar `CHECKOUT_MERCADO_PAGO_ENABLED=true` com credenciais de produção.
