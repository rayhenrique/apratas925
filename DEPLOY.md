# DEPLOY.md — Guia Oficial de Implantação e Atualização (`apratas925.com`)

Guia operacional único, sequencial e autossuficiente para implantação manual e manutenção da loja **A. Pratas 925** pelo proprietário na VPS Hostinger com **CloudPanel**, preservando integralmente os demais sites já hospedados no servidor.

---

## 1. Infraestrutura e Parâmetros Definidos

| Item | Valor Definido |
| :--- | :--- |
| **Provedor / Servidor** | Hostinger VPS (IP `72.60.142.2`) |
| **Painel de Controle** | CloudPanel (instalação existente — **não reinstalar nem alterar outros sites**) |
| **Domínio Principal** | `apratas925.com` (`https://apratas925.com`) |
| **Aplicação / Stack** | Laravel `13.x`, Nginx + PHP-FPM, MySQL `8.x`, Assets compilados com Vite |
| **PHP Recomendado** | `8.4.x` (mesma linha homologada no projeto) |
| **Usuário SSH / Site User** | `apratas925-novo` *(isolado pelo CloudPanel; nunca operar a aplicação como `root`)* |
| **Diretório da Aplicação** | `/home/apratas925-novo/htdocs/apratas925.com` |
| **Document Root (Nginx)** | `/home/apratas925-novo/htdocs/apratas925.com/public` |
| **Banco de Dados MySQL** | Host `127.0.0.1`, Porta `3306`, Database `apratas925`, Usuário `apratas925` |
| **Repositório GitHub** | `https://github.com/rayhenrique/apratas925.git` |
| **Tag Homologada Inicial** | `v0.2.0` |

> [!CAUTION]
> **Regras de ouro na VPS compartilhada com outros sites:**
> 1. Opere os comandos da aplicação conectado via SSH exclusivamente como `apratas925-novo` (nunca `root`).
> 2. Nunca reinicie ou edite configurações globais de Nginx/MySQL que afetem outros domínios fora da tela específica do site `apratas925.com` no CloudPanel.
> 3. Nunca utilize `chmod -R 777`, `git reset --hard`, `git clean -fd`, `php artisan migrate:fresh` ou `php artisan db:wipe` em produção.

---

## 2. Preparação no CloudPanel, DNS e SSL (Interface Web)

Antes de abrir o terminal SSH, confira ou conclua estas etapas no painel web do CloudPanel:

### 2.1 Criar ou conferir o Site no CloudPanel
1. Acesse o CloudPanel -> **+ Add Site** -> **Create a PHP Site** (caso o site ainda não tenha sido criado):
   - **Application:** `Laravel 11 / Generic PHP` (compatível com Laravel 13)
   - **Domain Name:** `apratas925.com`
   - **Site User:** `apratas925-novo` (defina senha forte de SSH e guarde em gerenciador de senhas)
   - **PHP Version:** `8.4`
2. Na aba **Settings** do site `apratas925.com` no CloudPanel, confirme:
   - **Document Root:** `/home/apratas925-novo/htdocs/apratas925.com/public`
   - **PHP Version:** `8.4` (`memory_limit = 256M`, `upload_max_filesize = 8M`, `post_max_size = 10M`).
3. Na aba **Varnish Cache** (se presente no CloudPanel): mantenha **Varnish desativado** inicialmente (a loja utiliza sessões autenticadas, sacola dinâmica, tokens CSRF e links sensíveis `no-store`).

### 2.2 Criar o Banco de Dados Dedicado no CloudPanel
1. No menu do site `apratas925.com` -> **Databases** -> **Add Database**:
   - **Database Name:** `apratas925`
   - **Database User Name:** `apratas925`
   - **Database User Password:** gere uma senha forte exclusiva (24+ caracteres alfanuméricos, sem espaços ou aspas simples) e anote para o `.env`.

### 2.3 Configurar DNS, Certificado SSL/TLS e Proteção Temporária
1. No painel DNS onde o domínio `apratas925.com` está registrado:
   - Registro `A` para `@` -> `72.60.142.2`
   - Registro `A` (ou `CNAME`) para `www` -> `72.60.142.2` (ou `apratas925.com`)
2. Aguarde a propagação DNS (`nslookup apratas925.com` deve responder `72.60.142.2`).
3. No CloudPanel -> site `apratas925.com` -> **SSL/TLS** -> **Actions** -> **New Let's Encrypt Certificate** -> inclua `apratas925.com` e `www.apratas925.com` -> **Create and Install**.
4. **Proteção temporária durante a homologação:** em **Security** -> **Basic Authentication** do site `apratas925.com` no CloudPanel, habilite temporariamente um usuário/senha HTTP para que apenas você acesse o site enquanto cadastra as joias reais e valida o fluxo antes da abertura pública.

---

## 3. Preflight via SSH (Verificação Antes de Instalar)

Conecte-se via SSH **exclusivamente com o usuário do site**:

```bash
ssh apratas925-novo@72.60.142.2
```

Execute os comandos de verificação abaixo e confirme cada resultado antes de prosseguir:

```bash
# 1. Confirmar usuário atual e caminho base
whoami
pwd

# 2. Localizar o binário exato do PHP 8.4 CLI no CloudPanel e checar versão
which php8.4 || which php
/usr/bin/php8.4 -v

# 3. Confirmar extensões obrigatórias no PHP 8.4 CLI
/usr/bin/php8.4 -m | grep -E "pdo_mysql|mbstring|openssl|intl|curl|gd|fileinfo|zip|bcmath|exif|xml|ctype"

# 4. Confirmar suporte a WebP/JPEG/PNG na extensão GD
/usr/bin/php8.4 -r 'print_r(gd_info());' | grep -E "JPEG|PNG|WebP"

# 5. Confirmar Composer, Node.js, npm, Git e espaço em disco
composer --version
node -v
npm -v
git --version
df -h /home/apratas925-novo

# 6. Inspecionar o diretório do site (NÃO presuma que está vazio!)
ls -la /home/apratas925-novo/htdocs/apratas925.com
```

**Resultados esperados no preflight:**
- `whoami` retorna `apratas925-novo`.
- `/usr/bin/php8.4 -v` retorna `PHP 8.4.x` (use sempre `/usr/bin/php8.4` em todos os comandos `artisan` e `composer` para não executar acidentalmente outra versão global de PHP instalada na VPS).
- `JPEG Support => 1`, `PNG Support => 1`, `WebP Support => 1`.
- **Sobre o diretório `/home/apratas925-novo/htdocs/apratas925.com`:** o CloudPanel normalmente cria a pasta com um arquivo `index.php` ou pasta `public/` padrão de boas-vindas. **Nunca apague cegamente se houver arquivos desconhecidos** — faça backup preventivo antes conforme o Passo 4.1.

---

## 4. Primeira Implantação Passo a Passo

### 4.1 Preparar o diretório com segurança e baixar a tag homologada

```bash
cd /home/apratas925-novo/htdocs

# Se a pasta apratas925.com já existir com arquivos padrão do CloudPanel, guarde um backup datado na home do usuário:
if [ -d "apratas925.com" ] && [ "$(ls -A apratas925.com)" ]; then
    mkdir -p ~/backups/pre-deploy-$(date +%Y%m%d-%H%M%S)
    cp -a apratas925.com/. ~/backups/pre-deploy-$(date +%Y%m%d-%H%M%S)/
fi

# Caso ainda não seja um repositório Git desta aplicação:
# Remova apenas o placeholder inicial após confirmar no ls -la que só há o template vazio do CloudPanel,
# ou clone em pasta temporária e mova para apratas925.com:
git clone https://github.com/rayhenrique/apratas925.git apratas925.com-release
rm -rf apratas925.com/* apratas925.com/.[!.]* 2>/dev/null || true
mv apratas925.com-release/.git apratas925.com/
mv apratas925.com-release/* apratas925.com/
mv apratas925.com-release/.[!.]* apratas925.com/ 2>/dev/null || true
rmdir apratas925.com-release

cd /home/apratas925-novo/htdocs/apratas925.com

# Fazer checkout explícito da tag homologada v0.2.0
git fetch --tags origin
git checkout v0.2.0
```

**Verificação esperada:** `git describe --tags --exact-match` deve responder `v0.2.0`.

---

### 4.2 Instalar dependências PHP e compilar os assets frontend

```bash
cd /home/apratas925-novo/htdocs/apratas925.com

# Instalar dependências de produção conforme composer.lock usando PHP 8.4
/usr/bin/php8.4 $(which composer) install --no-dev --prefer-dist --optimize-autoloader --no-interaction

# Instalar pacotes npm exatamente conforme package-lock.json e compilar o bundle Vite
npm ci
npm run build

# Garantir que não exista arquivo de hot-reload local
rm -f public/hot
```

**Verificação esperada:** o comando `ls -la public/build/manifest.json` mostra o arquivo gerado com sucesso.

---

### 4.3 Configurar o `.env` de Produção e gerar a `APP_KEY` (somente na 1ª instalação)

```bash
cd /home/apratas925-novo/htdocs/apratas925.com
cp .env.production.example .env
chmod 600 .env
```

Gere a chave criptográfica única da aplicação (**execute este comando APENAS nesta primeira instalação**):

```bash
/usr/bin/php8.4 artisan key:generate --force
```

Edite o arquivo `.env` (`nano .env`) e preencha:
- `DB_PASSWORD=` *(a senha criada no Passo 2.2 para o usuário MySQL `apratas925`)*
- `MAIL_HOST=`, `MAIL_PORT=`, `MAIL_USERNAME=`, `MAIL_PASSWORD=`, `MAIL_FROM_ADDRESS=` *(credenciais reais do seu servidor SMTP transacional)*
- `STORE_WHATSAPP_NUMBER=55DD9XXXXXXXX` *(número oficial de atendimento da loja apenas com dígitos, ex.: `5511987654321` — nunca use números fictícios com `0000` ou `999999999`, pois são bloqueados em produção)*
- Confirme que permanecem exatamente assim nesta etapa inicial:
  - `APP_ENV=production`
  - `APP_DEBUG=false`
  - `APP_URL=https://apratas925.com`
  - `STORE_SEED_DEMO_CATALOG=false`
  - `CHECKOUT_WHATSAPP_ENABLED=false` *(será mudado para `true` no Passo 4.7 após validar o painel e o número)*
  - `CHECKOUT_MERCADO_PAGO_ENABLED=false`

> [!WARNING]
> **Importante sobre `APP_KEY` e rotação futura:**
> Guarde uma cópia segura da linha `APP_KEY=base64:...` em seu cofre de senhas e **nunca rode `key:generate` novamente em atualizações futuras**. Embora links de acompanhamento visitante já entregues às clientes continuem funcionando após rotação (pois são validados via `SHA-256` direto no banco), a variável `APP_PREVIOUS_KEYS` do Laravel aplica-se apenas ao `Encrypter` nativo de sessões/cookies e **não** resolve automaticamente a recuperação `HMAC-SHA256` customizada de uma tentativa de checkout visitante que esteja em andamento no exato instante da troca. Se algum dia precisar rotacionar a `APP_KEY` por incidente de segurança, faça isso exclusivamente com o site em manutenção (`artisan down`).

---

### 4.4 Ajustar permissões compatíveis com CloudPanel (sem `chmod 777`)

No CloudPanel, o PHP-FPM do site executa com o próprio usuário `apratas925-novo`:

```bash
cd /home/apratas925-novo/htdocs/apratas925.com

find . -type d -exec chmod 755 {} \;
find . -type f -exec chmod 644 {} \;
chmod -R 775 storage bootstrap/cache
chmod 600 .env
```

---

### 4.5 Executar migrations incrementais, `StoreSettingSeeder` e `storage:link`

```bash
cd /home/apratas925-novo/htdocs/apratas925.com

# Testar conexão com o banco e aplicar todas as migrations de forma incremental
/usr/bin/php8.4 artisan migrate --force

# Inicializar o registro único de configurações da loja (usa STORE_WHATSAPP_NUMBER do .env)
/usr/bin/php8.4 artisan db:seed --class=StoreSettingSeeder --force

# Garantir diretório persistente de imagens de produtos e criar o link simbólico public/storage
mkdir -p storage/app/public/products
/usr/bin/php8.4 artisan storage:link
```

**Verificação esperada:** `/usr/bin/php8.4 artisan migrate:status` exibe todas as migrations como `Ran` e `ls -l public/storage` aponta para `.../storage/app/public`.

---

### 4.6 Criar a conta administrativa via CLI (`app:create-admin`)

Por segurança, o `AdminUserSeeder` é bloqueado automaticamente quando `APP_ENV=production`. Utilize o comando interativo dedicado (que oculta a digitação da senha e não grava credenciais no histórico do terminal):

```bash
cd /home/apratas925-novo/htdocs/apratas925.com
/usr/bin/php8.4 artisan app:create-admin
```

Informe interativamente:
1. Nome completo do administrador;
2. E-mail administrativo real (não utilizado por outra conta);
3. Senha forte com **no mínimo 12 caracteres, contendo letras e números** (e confirme a digitação).

**Verificação esperada:** mensagem `Administrador [seu-email] criado com sucesso`.

---

### 4.7 Configurar e validar WhatsApp real, SMTP e habilitar o Checkout WhatsApp

1. Acesse `https://apratas925.com/login` no navegador e entre com o administrador recém-criado.
2. No painel administrativo (`/admin`), confirme:
   - A abertura do modal de boas-vindas da versão `v0.2.0` e o rodapé lateral exibindo `Versão v0.2.0`;
   - Em **Configurações** (`/admin/configuracoes`), confira o número oficial de WhatsApp (`55` + DDD + número) e o texto de frete grátis, clicando em **Salvar**.
3. Teste a recuperação de senha (`/esqueci-minha-senha`) em aba anônima para confirmar que o e-mail via **SMTP real** chega na caixa de entrada sem cair em spam (verifique registros SPF/DKIM no DNS do seu provedor de e-mail).
4. Após confirmar o número de WhatsApp real e cadastrar ao menos 1 categoria, 1 produto com foto real e 1 variação com estoque:
   - Edite o `.env` (`nano /home/apratas925-novo/htdocs/apratas925.com/.env`) e altere:
     ```dotenv
     CHECKOUT_WHATSAPP_ENABLED=true
     ```
   - Mantenha `CHECKOUT_MERCADO_PAGO_ENABLED=false`.

---

### 4.8 Agendar o Scheduler no CloudPanel (Cron Job a cada minuto)

A rotina `orders:expire-reservations` libera automaticamente o estoque de reservas não pagas após 24h. Configure no CloudPanel:

1. No CloudPanel -> site `apratas925.com` -> aba **Cron Jobs** -> **Add Cron Job**:
   - **Template / Schedule:** `* * * * *` (a cada minuto — **Minute:** `*`, **Hour:** `*`, **Day:** `*`, **Month:** `*`, **Weekday:** `*`)
   - **Command:**
     ```bash
     cd /home/apratas925-novo/htdocs/apratas925.com && /usr/bin/php8.4 artisan schedule:run >> /dev/null 2>&1
     ```

**Verificação via SSH:**
```bash
/usr/bin/php8.4 /home/apratas925-novo/htdocs/apratas925.com/artisan schedule:list
```
Deve listar `* * * * * php artisan orders:expire-reservations`.

---

### 4.9 Endurecimento de Nginx (Logs Sanitizados e Arquivos Privados) e `TrustProxies`

No CloudPanel -> site `apratas925.com` -> aba **Vhost**, revise o bloco do site (sem afetar outros vhosts):

1. **Bloqueio de arquivos sensíveis e proibição de execução PHP em `/storage`:** dentro do bloco `server { ... }` do site `apratas925.com`, garanta a presença de:
   ```nginx
   location ~ /\.(?!well-known).* {
       deny all;
   }

   location ~* ^/storage/.*\.(php|phar|phtml|sh|pl|py|cgi)$ {
       deny all;
   }
   ```
   E no bloco `location ~ \.php$`: inclua `fastcgi_param HTTP_PROXY "";`.

2. **Sanitização de tokens em Access Logs:** os links `/pedidos/acompanhar/{token}` e `/redefinir-senha/{token}` contêm tokens no caminho da URL. Para não gravá-los em texto puro nos logs de acesso do Nginx, caso utilize log customizado no Nginx do servidor, aplique um `map` no contexto `http` (ou mantenha os logs de acesso com permissão restrita `640` e rotação curta, sem jamais expor logs publicamente):
   ```nginx
   map $request_uri $apratas_sanitized_uri {
       ~^(/pedidos/acompanhar/)[A-Za-z0-9_-]+(.*)$   $1[REDACTED]$2;
       ~^(/redefinir-senha/)[A-Za-z0-9_-]+(.*)$      $1[REDACTED]$2;
       default                                       $request_uri;
   }
   ```
   *(Os logs internos da aplicação Laravel em `storage/logs/` já sanitizam tokens, senhas e PII automaticamente.)*

3. **Topologia `TrustProxies` no CloudPanel:**
   - Na topologia padrão do CloudPanel sem Varnish e sem Cloudflare/Load Balancer externo, o Nginx entrega `$remote_addr` diretamente ao PHP-FPM via FastCGI (`REMOTE_ADDR` real do visitante): **nenhuma alteração em `TrustProxies` é necessária**.
   - Caso futuramente você ative um proxy reverso local em `127.0.0.1` na frente do Nginx, configure apenas IPs confiáveis específicos (`['127.0.0.1', '::1']`), **nunca** `'*'` se o servidor aceitar conexões diretas, preservando os limites de proteção contra força bruta por IP.

---

### 4.10 Compilar Caches de Produção

Sempre que finalizar edições no `.env` ou uma implantação:

```bash
cd /home/apratas925-novo/htdocs/apratas925.com

/usr/bin/php8.4 artisan optimize:clear
/usr/bin/php8.4 artisan config:cache
/usr/bin/php8.4 artisan route:cache
/usr/bin/php8.4 artisan view:cache
```

**Resultados esperados:** `Configuration cached successfully`, `Routes cached successfully` e `Blade templates cached successfully`.

---

### 4.11 Configurar Backup Completo e Testar a Restauração

Crie uma pasta privada fora do `htdocs` (`/home/apratas925-novo/backups`, inacessível pela web):

```bash
mkdir -p /home/apratas925-novo/backups
chmod 700 /home/apratas925-novo/backups
```

**Comando manual de backup completo (banco + fotos + `.env`):**
```bash
TIMESTAMP=$(date +%Y%m%d-%H%M%S)
BACKUP_DIR="/home/apratas925-novo/backups/${TIMESTAMP}"
mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

# 1. Dump consistente do MySQL sem travar tabelas InnoDB (solicitará a senha do banco)
mysqldump --single-transaction --quick --routines -h 127.0.0.1 -P 3306 -u apratas925 -p apratas925 | gzip > "${BACKUP_DIR}/db-apratas925.sql.gz"

# 2. Cópia das fotografias enviadas no painel
tar -czf "${BACKUP_DIR}/storage-public.tar.gz" -C /home/apratas925-novo/htdocs/apratas925.com/storage/app/public .

# 3. Cópia protegida do .env (contém APP_KEY)
cp /home/apratas925-novo/htdocs/apratas925.com/.env "${BACKUP_DIR}/env.backup"
chmod 600 "${BACKUP_DIR}/env.backup"

ls -lh "${BACKUP_DIR}"
```

- Copie periodicamente os arquivos gerados em `~/backups` para armazenamento externo seguro fora da VPS (além dos backups automáticos do CloudPanel/Hostinger).
- **Teste obrigatório de restauração:** valide ao menos uma vez a descompactação (`gunzip -t db-apratas925.sql.gz` e `tar -tzf storage-public.tar.gz`) e restaure em banco temporário de teste para comprovar que o dump é íntegro antes do lançamento.

---

### 4.12 Smoke Tests e Liberação para o Público

Com a proteção Basic Auth ainda ativa, valide ponta a ponta:
- [ ] `https://apratas925.com` abre com cadeado HTTPS válido, estilos e imagens carregando sem erros no console.
- [ ] `https://apratas925.com/.env` retorna **403 / 404** (nunca exibe conteúdo).
- [ ] `https://apratas925.com/_design-system` retorna **404** em produção.
- [ ] `https://apratas925.com/ajuda` e `https://apratas925.com/sitemap.xml` carregam normalmente e não exibem versão do sistema.
- [ ] Realizar 1 pedido de teste completo em celular real (iOS/Android e abertura via link no Instagram/WhatsApp), confirmar abertura da mensagem no WhatsApp oficial da loja, cancelar o pedido de teste em `/admin/pedidos` e verificar retorno automático da unidade ao estoque.
- [ ] Tudo aprovado: desative o **Basic Authentication** em **Security** no CloudPanel para abrir a loja ao público.

---

## 5. Procedimento de Atualizações Futuras (Por Tags Git)

O proprietário confirmou a implantação manual da v0.2.0. A atualização manual prevista segue diretamente para `v0.3.1`. O [roteiro](docs/TASKS.md) reúne as verificações operacionais pendentes.

A atualização direta executa as migrations incrementais das duas versões. Confirme que PHP 8.4 tem XMLReader, GD com WebP e cURL com certificados confiáveis. Preserve o banco e o armazenamento persistente antes de importar e mantenha `CHECKOUT_MERCADO_PAGO_ENABLED=false`. Depois de atualizar pela tag `v0.3.1`, use `--curated` conforme o [guia de importação](docs/WOOCOMMERCE-IMPORT.md).

Sempre que uma nova versão homologada (ex.: `v0.3.0`) for publicada no GitHub com sua respectiva tag Git, siga exatamente esta ordem via SSH com o usuário `apratas925-novo`:

### 5.1 Identificar versão atual, checar integridade local e fazer backup

```bash
cd /home/apratas925-novo/htdocs/apratas925.com

# 1. Conferir tag atualmente instalada e buscar novas tags do GitHub
git describe --tags --always
git fetch --tags origin
git tag -l --sort=-v:refname | head -n 5

# 2. Verificar se não há alterações manuais inesperadas em arquivos rastreados
git status
```
> Se `git status` apontar arquivos rastreados modificados manualmente no servidor, inspecione com `git diff` antes de prosseguir (**nunca execute `git reset --hard` nem `git clean -fd`**, pois `git clean -fd` com flags erradas pode afetar arquivos não rastreados).

Execute o bloco de **Backup Completo da Seção 4.11** antes de continuar.

### 5.2 Ativar manutenção, atualizar pela tag, compilar e migrar

Substitua `vX.Y.Z` abaixo pela nova tag publicada (ex.: `v0.3.0`):

```bash
cd /home/apratas925-novo/htdocs/apratas925.com

# 1. Colocar a loja brevemente em modo de manutenção (retorna 503 amigável)
/usr/bin/php8.4 artisan down

# 2. Atualizar o código para a nova tag homologada (preserva .env, APP_KEY, banco e storage/app/public)
git checkout vX.Y.Z

# 3. Instalar dependências exatas dos lockfiles e recompilar os assets
/usr/bin/php8.4 $(which composer) install --no-dev --prefer-dist --optimize-autoloader --no-interaction
npm ci
npm run build
rm -f public/hot

# 4. Aplicar apenas migrations novas (incrementais)
/usr/bin/php8.4 artisan migrate --force

# 5. Limpar e reconstruir todos os caches de produção
/usr/bin/php8.4 artisan optimize:clear
/usr/bin/php8.4 artisan config:cache
/usr/bin/php8.4 artisan route:cache
/usr/bin/php8.4 artisan view:cache

# 6. Retirar a loja de manutenção
/usr/bin/php8.4 artisan up
```

### 5.3 Verificação pós-atualização
1. Acesse `https://apratas925.com` e uma página de produto para confirmar carregamento normal.
2. Acesse `https://apratas925.com/admin`:
   - Confirme no rodapé da barra lateral a nova versão (`Versão vX.Y.Z`);
   - Caso a versão possua novidades administrativas (`show_modal: true`), o modal de atualização será apresentado automaticamente no Dashboard.

---

A recuperação seletiva da v0.3.2 usa os arquivos originais e o relatório privado de pendências. Faça backup do banco e das fotos antes de usar `--apply`. Consulte os limites e os passos no [guia de importação](docs/WOOCOMMERCE-IMPORT.md#recuperação-seletiva-de-fotos).

## 6. Procedimento de Rollback Seguro

Caso identifique falha grave imediatamente após atualizar para `vX.Y.Z`:

### Caso A — A atualização NÃO alterou estrutura de banco (sem novas migrations)
Basta retornar o código e os assets para a tag anterior (ex.: `v0.2.0`):

```bash
cd /home/apratas925-novo/htdocs/apratas925.com
/usr/bin/php8.4 artisan down

git checkout v0.2.0
/usr/bin/php8.4 $(which composer) install --no-dev --prefer-dist --optimize-autoloader --no-interaction
npm ci
npm run build

/usr/bin/php8.4 artisan optimize:clear
/usr/bin/php8.4 artisan config:cache
/usr/bin/php8.4 artisan route:cache
/usr/bin/php8.4 artisan view:cache

/usr/bin/php8.4 artisan up
```

### Caso B — A atualização executou migrations incompatíveis com a versão anterior
> [!IMPORTANT]
> Comandos destrutivos como `migrate:rollback`, `migrate:reset` e `migrate:fresh` são **propositalmente bloqueados em `APP_ENV=production`** pela aplicação para impedir perda acidental de pedidos ou clientes.

1. Mantenha a aplicação em manutenção (`/usr/bin/php8.4 artisan down`).
2. Se nenhuma venda nova ocorreu desde o início da manutenção, restaure o dump do banco criado imediatamente antes da atualização (`zcat ~/backups/<TIMESTAMP>/db-apratas925.sql.gz | mysql -h 127.0.0.1 -P 3306 -u apratas925 -p apratas925`) e execute o **Caso A** para voltar à tag anterior.
3. Se já houve pedidos novos após a atualização, mantenha `artisan down` para proteger o estoque e publique uma tag corretiva incremental (`vX.Y.Z+1`) compatível com o banco atual, preservando 100% dos pedidos registrados.
