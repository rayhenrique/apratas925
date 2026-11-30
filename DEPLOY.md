# Deploy da A. Pratas 925 no CloudPanel

A loja roda no CloudPanel. O proprietário opera as atualizações por tags estáveis e anotadas. Confirme a versão instalada no histórico administrativo ou com `git describe --tags --exact-match`.

| Item | Valor |
| --- | --- |
| Usuário SSH e PHP-FPM do site | `apratas925-novo` |
| Aplicação | `/home/apratas925-novo/htdocs/apratas925.com` |
| Document root | `/home/apratas925-novo/htdocs/apratas925.com/public` |
| PHP CLI | `/usr/bin/php8.4` |
| MySQL | `apratas925` em `127.0.0.1:3306` |
| GitHub | `https://github.com/rayhenrique/apratas925.git` |
| Backups | `/home/apratas925-novo/backups/apratas925` |

## Preflight do site

- Acesse a VPS como `apratas925-novo`. Use as configurações do próprio site no CloudPanel e preserve a disponibilidade dos demais domínios.
- Confirme HTTPS, PHP-FPM 8.4 e o document root em `public`. Mantenha Varnish desativado enquanto sessões, sacola e CSRF dependerem das respostas dinâmicas.
- Confirme Git, Bash, `flock`, utilitários GNU, Composer PHP/PHAR, cliente `mysqldump` compatível, Node 20.19+ na linha 20 ou Node 22.12+ e npm. O PHP precisa das extensões do projeto, XMLReader, cURL com certificados confiáveis e GD com JPEG, PNG e WebP.
- Deixe `APP_ENV=production`, `APP_DEBUG=false` e `APP_MAINTENANCE_DRIVER=file`. Preserve `APP_KEY`, as credenciais vigentes e `CHECKOUT_MERCADO_PAGO_ENABLED=false`. Use tabelas de cache próprias do site ou o cache em arquivo local.
- Mantenha o checkout exclusivamente via WhatsApp. A ativação de Mercado Pago depende de homologação futura com o proprietário.
- Com `CACHE_STORE=database`, mantenha as conexões de cache e de locks na conexão MySQL dedicada. `DB_CACHE_LOCK_TABLE` pode ficar ausente ou ser `cache_locks`. Quando a chave está ausente, o cache de configuração do Laravel pode mostrar `lock_table=null` e ainda usar a tabela `cache_locks`. Um valor vazio explícito não aciona esse padrão.
- Mantenha `.env` no modo 600. Confirme a gravação pelo usuário do site em `storage/framework` e `bootstrap/cache` e a leitura dos assets públicos pelo Nginx. Corrija a propriedade ou permissão somente do caminho com problema.
- Antes de confirmar, pare importações, workers ou outros escritores externos da loja e espere requisições e tarefas em andamento terminarem. A manutenção impede novas requisições da aplicação. Mantenha o backup fora do document root.

```bash
id -un
cd /home/apratas925-novo/htdocs/apratas925.com
pwd -P
git status --short
git describe --tags --exact-match
/usr/bin/php8.4 -v
node -v
df -h . /home/apratas925-novo
```

## Bootstrap seguro a partir da v0.3.1

Use este bloco na primeira atualização a partir de uma instalação sem descoberta automática. Execute como usuário do site e informe a **tag anotada e o SHA completo do commit** da release aprovada. A descoberta automática estará disponível depois de instalar uma release que inclua esse recurso.

O bootstrap baixa a tag para um repositório temporário privado, confere o objeto anotado, o commit, a versão declarada e a sintaxe do script. O preparo deixa a árvore e as referências do site intactas. A cópia temporária fica na home privada durante a execução.

```bash
(
    set -Eeuo pipefail
    umask 077
    test "$(id -u)" -ne 0
    test "$(id -un)" = apratas925-novo
    cd /home/apratas925-novo/htdocs/apratas925.com
    read -r -p 'Tag anotada da release a instalar: ' tag
    read -r -p "SHA completo do commit publicado para $tag: " expected_sha
    [[ "$tag" =~ ^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]]
    [[ "$expected_sha" =~ ^[0-9a-f]{40}$ ]]

    tmp=$(mktemp -d /home/apratas925-novo/.deploy-bootstrap.XXXXXXXX)
    trap 'rm -rf -- "$tmp"' EXIT
    ref="refs/tags/$tag"
    git init --bare --quiet "$tmp/repo"
    git -C "$tmp/repo" -c credential.helper= fetch --no-tags \
        https://github.com/rayhenrique/apratas925.git "$ref:$ref"
    test "$(git -C "$tmp/repo" for-each-ref --format='%(objecttype) %(*objecttype) %(tag)' "$ref")" = "tag commit $tag"
    test "$(git -C "$tmp/repo" rev-parse "$ref^{commit}")" = "$expected_sha"
    git -C "$tmp/repo" merge-base --is-ancestor "$(git rev-parse HEAD)" "$expected_sha"
    git -C "$tmp/repo" show "$expected_sha:resources/releases.json" |
        /usr/bin/php8.4 -r 'exit((json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR)["current_version"] ?? "") === $argv[1] ? 0 : 1);' "$tag"
    entry=$(git -C "$tmp/repo" ls-tree "$expected_sha" -- deploy.sh)
    [[ "$entry" == '100644 blob '* || "$entry" == '100755 blob '* ]]
    git -C "$tmp/repo" show "$expected_sha:deploy.sh" > "$tmp/deploy.sh"
    test "$(git -C "$tmp/repo" hash-object "$tmp/deploy.sh")" = "$(git -C "$tmp/repo" rev-parse "$expected_sha:deploy.sh")"
    bash -n "$tmp/deploy.sh"

    DEPLOY_EXPECTED_SHA="$expected_sha" bash "$tmp/deploy.sh" "$tag" --dry-run
    DEPLOY_EXPECTED_SHA="$expected_sha" bash "$tmp/deploy.sh" "$tag"
)
```

Os arquivos temporários acima pertencem ao preparo do bootstrap. Ao aplicar, digite a tag exata para confirmar.

## Uso com deploy.sh instalado

```bash
cd /home/apratas925-novo/htdocs/apratas925.com
bash deploy.sh --help
bash deploy.sh --check
bash deploy.sh --dry-run
bash deploy.sh
```

`--check` lista a instalação e o destino com seus SHAs, usando as referências remotas. `--dry-run` também verifica o ambiente quando há atualização. Os dois comandos deixam a instalação intacta. Sem argumentos, o script seleciona a última tag estável anotada em ordem numérica. Se a loja já estiver nessa versão, sai antes de criar backup ou entrar em manutenção.

Para escolher a versão, use `bash deploy.sh vX.Y.Z` ou `bash deploy.sh vX.Y.Z --dry-run`, substituindo `vX.Y.Z` pela tag publicada. O script trava o diretório, bloqueia downgrade e exige HEAD na tag anotada da versão instalada. O deploy exige árvore limpa e confere o banco, o espaço e `public/storage`. Para retomar uma atualização interrompida após o checkout, corrija a causa e informe explicitamente a tag instalada com a loja em manutenção. Preserve o backup original.

Quando o preflight falhar, a mensagem indica a configuração ou a verificação envolvida sem exibir os valores do `.env` nem erros brutos do MySQL. Se apontar divergência no cache de configuração, confira as variáveis e o cache da própria loja antes de tentar novamente. As correções em `main` chegam à VPS pela próxima tag anotada. O bootstrap continua usando o script contido na tag escolhida.

Para aplicar, o script extrai a cópia da release escolhida em um repositório temporário privado e valida o objeto anotado, o SHA, a ancestralidade, os metadados da release, o conteúdo do script e sua sintaxe. A cópia mantém o bloqueio da operação e pede a confirmação interativa. Depois de confirmar, ela ativa a manutenção e grava o backup. Em seguida, busca exclusivamente a tag escolhida no repositório da loja, confere os SHAs, instala os lockfiles, compila o Vite e executa as migrations incrementais. Antes de liberar, valida o ambiente, as migrations, o manifesto Vite, o link das fotos e a versão. A recuperação de fotos tem operação separada.

## Preparar uma futura mudança para repositório privado

O fluxo atual usa o origin público por HTTPS. Antes de o proprietário mudar a visibilidade, prepare uma release de transição que aceite uma URL SSH exata e autorizada para o mesmo repositório.

1. No usuário do site, gere um par SSH dedicado a este repositório. Mantenha a chave privada fora do checkout e do document root, com permissão `600`, dentro de `~/.ssh` com permissão `700`. Cadastre só a chave pública em **Settings → Deploy keys** e deixe **Allow write access** desmarcado. [Documentação do GitHub](https://docs.github.com/en/authentication/connecting-to-github-with-ssh/managing-deploy-keys).
2. Configure um alias SSH exclusivo para o GitHub, com `IdentityFile`, `IdentitiesOnly yes`, `BatchMode yes` e verificação da chave do host. Confira a chave do host com as [impressões digitais oficiais](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/githubs-ssh-key-fingerprints). Mantenha os valores reais no ambiente do operador.
3. Na release de transição, use a mesma URL SSH validada para a checagem de `origin`, `git ls-remote`, o bootstrap manual e o `fetch` do repositório temporário. O `fetch` no checkout deve continuar limitado à tag confirmada. Mantenha as verificações de SHA, ancestralidade e tipo da tag, o bloqueio e a confirmação antes de gravar.
4. Instale a release de transição pelo fluxo HTTPS vigente. Antes de mudar a visibilidade, teste a descoberta, a extração privada e o dry-run usando a chave somente leitura em ambiente isolado. Só então altere `origin` no servidor para a URL SSH aprovada e confirme o procedimento com o proprietário. Conserve um meio privado e autenticado de obter o script para futuras recuperações.

## Backup, falhas e recuperação operacional

Na atualização para a v0.6.0, o script aplica as migrations incrementais que acrescentam os dados empresariais à configuração da loja e os campos opcionais de registro dos documentos em usuários e pedidos. Preencha os dados autorizados em **Configurações da Loja → Dados empresariais**. Preencha o CNPJ quando tiver o número oficial e confira os cookies servidos por HTTPS antes de homologar as minutas. Siga o [guia de privacidade e SEO](docs/PRIVACIDADE-SEO.md).

A v0.7.0 aplica as migrations de totais e configurações de audiência pelo fluxo normal do deploy. A medição começa desativada. Após a homologação para o modo pretendido, um administrador pode ativá-lo ou interrompê-lo em **Configurações da Loja → Audiência da loja**, sem editar o `.env` ou repetir o deploy. Mantenha o agendador ativo para a limpeza diária. Consulte o [guia de privacidade e SEO](docs/PRIVACIDADE-SEO.md).

A v0.5.0 inclui a migration incremental da capa opcional de coleção. O fluxo de deploy aplica essa migration e continua usando o disco público existente para as fotos.

Cada tentativa confirmada recebe um diretório privado com o dump comprimido, o arquivo do storage público, `env.backup`, `previous-tag`, `previous-sha`, `SHA256SUMS` e `deploy.log`. O dump usa uma transação consistente InnoDB. O arquivo do storage é comparado com a origem ainda em manutenção. O log inclui etapas e resultado, com a saída bruta das ferramentas suprimida para proteger credenciais e dados.

Após falha em manutenção, consulte o log e mantenha a loja fechada durante o diagnóstico. Preserve o primeiro backup válido. No diretório de backup indicado, confira:

```bash
sha256sum -c SHA256SUMS
gzip -t db-apratas925.sql.gz
tar -tzf storage-public.tar.gz >/dev/null
cat previous-tag previous-sha
```

Se a falha impedir o uso do Artisan, o script mantém o marcador do Laravel em arquivo. Se o marcador falhar, bloqueie o acesso pelo CloudPanel até corrigir a situação. Corrigida a causa, execute a tag validada novamente.

1. Antes de restaurar, preserve um snapshot da situação atual. Copie backups para armazenamento externo privado e teste periodicamente a restauração em ambiente isolado.
2. Se o banco ainda for compatível com a versão anterior, o operador pode voltar somente o código para o SHA anterior, com o site em manutenção. Confira o SHA com `previous-tag` e repita instalação pelos lockfiles, build, caches e homologação antes de liberar.
3. Se migrations incompatíveis já tiverem sido aplicadas, restaure banco e fotos em um ambiente separado. Compare pedidos, estoque e cadastros posteriores ao snapshot e planeje a reconciliação antes de trocar a instalação ativa. Use `env.backup` apenas para recuperar os mesmos segredos, sob autorização do operador.
4. Libere a manutenção somente após conferência. A atualização usa migrations incrementais. Seeder, reconstrução de banco, limpeza destrutiva da árvore, rollback destrutivo automático e importação automática ficam fora do procedimento.

## Primeira instalação em um site vazio

No CloudPanel, prepare site, DNS, certificado TLS, usuário dedicado e banco vazio. Se houver arquivos no diretório, inventarie e arquive-os separadamente antes de escolher um diretório realmente vazio.

Depois de clonar, confira a tag anotada e compare seu commit ao SHA publicado. Faça checkout destacado, instale Composer com `/usr/bin/php8.4`, execute `npm ci --include=dev` e `npm run build`. Crie o primeiro `.env` privado a partir de `.env.production.example` e gere a chave apenas se a loja nunca teve `APP_KEY`. Execute `/usr/bin/php8.4 artisan migrate --force` e `/usr/bin/php8.4 artisan storage:link`. Crie o primeiro administrador com `/usr/bin/php8.4 artisan app:create-admin`. Informe WhatsApp e frete no painel, configure SMTP e gere os caches de configuração, rotas e views depois da validação.

No cron do próprio site, execute a cada minuto e confira a expiração de reservas com `/usr/bin/php8.4 artisan schedule:list`.

```bash
cd /home/apratas925-novo/htdocs/apratas925.com && /usr/bin/php8.4 artisan schedule:run >/dev/null 2>&1
```

## Nginx, logs e conferência final

No vhost da loja, exponha apenas a pasta `public`. Negue arquivos ocultos, salvo a exceção para validação de certificado. Bloqueie scripts em `/storage` antes das regras PHP e confirme que o FastCGI limpa `HTTP_PROXY`. Use apenas proxies efetivamente confiáveis na configuração de `TrustProxies`.

Configure os logs do vhost para omitir tokens dos caminhos `/pedidos/acompanhar/…` e `/redefinir-senha/…`, query strings e cabeçalhos que possam repeti-los. Encaminhe ajustes de contexto global do Nginx ao responsável pelo servidor. Mantenha logs privados e com rotação. Na implantação inicial, use Basic Auth no próprio site para homologar.

Após o deploy, confira HTTPS, Home, imagens, catálogo, sacola e painel. Verifique que `/.env` retorna 403 ou 404 e que a versão aparece somente no painel. Confirme cron, SMTP e WhatsApp. Faça pedidos de homologação com autorização e confira a devolução de estoque ao cancelar.

## Recuperação seletiva de imagens em produção

Use o CSV e XML originais e o relatório privado da última retomada. Prepare um backup privado do banco e do storage antes da gravação. Transfira os arquivos por SSH para a home privada do usuário do site. A inspeção abaixo baixa e verifica apenas os originais pendentes e gera um relatório. Acrescente `--uploads="$HOME/woocommerce-private/uploads"` se houver uma cópia local dos anexos.

```bash
cd /home/apratas925-novo/htdocs/apratas925.com
wc_args=(
    --csv="$HOME/woocommerce-private/produtos.csv"
    --xml="$HOME/woocommerce-private/wordpress.xml"
    --report="$HOME/woocommerce-private/pendencias.jsonl"
)
/usr/bin/php8.4 artisan catalog:recover-woocommerce-images "${wc_args[@]}"
/usr/bin/php8.4 artisan catalog:recover-woocommerce-images "${wc_args[@]}" --apply
```

Confirme a gravação após revisar o relatório. Um retorno diferente de zero acompanhado de resumo pode indicar fotos ainda bloqueadas pelos limites de segurança. A recuperação fica restrita às fotos pendentes e preserva a publicação, as galerias revisadas e a foto principal existente. Veja o [guia de importação](docs/WOOCOMMERCE-IMPORT.md#recuperação-seletiva-de-fotos).
