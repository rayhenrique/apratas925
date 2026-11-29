#!/usr/bin/env bash
set +x
set -Eeuo pipefail
umask 077
export LC_ALL=C GIT_OPTIONAL_LOCKS=0 GIT_TERMINAL_PROMPT=0

readonly site_user=apratas925-novo
readonly site_home=/home/apratas925-novo
readonly app_dir="$site_home/htdocs/apratas925.com"
readonly php=/usr/bin/php8.4
readonly origin_url=https://github.com/rayhenrique/apratas925.git
readonly backup_root="$site_home/backups/apratas925"
readonly storage_dir="$app_dir/storage/app/public"
readonly down_file="$app_dir/storage/framework/down"
readonly semver='^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$'
readonly sha_pattern='^[0-9a-f]{40}$'

phase=preflight
log_file=
db_options=
mutation=0
success=0

usage() {
    cat <<'HELP'
Uso:
  bash deploy.sh
  bash deploy.sh --dry-run
  bash deploy.sh --check
  bash deploy.sh vX.Y.Z
  bash deploy.sh vX.Y.Z --dry-run
  bash deploy.sh --help

Sem tag explícita, usa a última tag estável anotada. Executar no diretório
da loja como apratas925-novo. O deploy exige confirmação interativa.
HELP
}

record() {
    printf '%s\n' "$*"
    if [[ -n "$log_file" ]]; then
        printf '%s %s\n' "$(date -u +%FT%TZ)" "$*" >> "$log_file"
    fi
}

fail() {
    record "$*" >&2
    exit 1
}

hold_maintenance() {
    local marker
    if [[ -s "$down_file" ]]; then
        return 0
    fi
    marker=$(mktemp -- "$app_dir/storage/framework/.deploy-down.XXXXXXXX") || return 1
    printf '%s\n' '{"except":[],"redirect":null,"retry":60,"refresh":null,"secret":null,"status":503,"template":null}' > "$marker" &&
        mv -fT -- "$marker" "$down_file"
}

finish() {
    local status=$1
    trap - EXIT
    if [[ -n "$db_options" ]]; then
        rm -f -- "$db_options" || { record 'Remova o arquivo temporário de acesso ao banco no diretório privado.' >&2 || :; status=1; }
    fi
    if (( mutation && ! success )); then
        if hold_maintenance; then
            record 'Falha após início da manutenção. Loja mantida em manutenção.' >&2 || :
        else
            record 'Falha crítica. O marcador de manutenção não pôde ser garantido; bloqueie o acesso pelo CloudPanel.' >&2 || :
        fi
        record "Consulte DEPLOY.md. Diretório desta tentativa: ${log_file%/*}" >&2 || :
    fi
    exit "$status"
}

trap 'status=$?; record "Falha na etapa $phase (saída $status)." >&2 || :; exit "$status"' ERR
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP
trap 'finish "$?"' EXIT

step() {
    phase=$1
    shift
    record "$phase"
    local status
    if "$@" >/dev/null 2>&1; then
        return 0
    else
        status=$?
    fi
    record "Falha na etapa $phase (saída $status)." >&2
    exit "$status"
}

build_command() (
    # Nginx must be able to read the public assets. Backup files keep umask 077.
    umask 022
    "$@"
)


# Keep the dotenv parser independent of Laravel boot, which can generate files.
inspect_environment() {
    "$php" -d display_errors=0 -d log_errors=0 /dev/stdin "$@" 2>/dev/null <<'PHP'
<?php

$failure = 'Não foi possível carregar o autoload ou ler o .env.';
ob_start();
try {
    require 'vendor/autoload.php';
    $env = Dotenv\Dotenv::createArrayBacked(getcwd())->load();
    $check = static function (bool $condition, string $message) use (&$failure): void {
        if (! $condition) {
            $failure = $message;
            throw new RuntimeException();
        }
    };
    $isDisabled = static fn (string $value): bool => in_array(strtolower($value),
        ['', '0', 'false', '(false)', 'empty', '(empty)', 'null', '(null)'], true);
    $nullable = static fn (?string $value): ?string => in_array(strtolower($value ?? ''),
        ['null', '(null)'], true) ? null : $value;

    $defaults = [
        'APP_ENV' => '', 'APP_DEBUG' => 'false', 'APP_KEY' => '', 'APP_MAINTENANCE_DRIVER' => 'file',
        'DB_CONNECTION' => '', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_DATABASE' => '',
        'DB_USERNAME' => '', 'DB_PASSWORD' => '', 'DB_URL' => '', 'DB_SOCKET' => '',
        'CACHE_STORE' => 'database', 'DB_CACHE_CONNECTION' => '', 'DB_CACHE_LOCK_CONNECTION' => '',
        'DB_CACHE_TABLE' => 'cache', 'DB_CACHE_LOCK_TABLE' => null,
        'CHECKOUT_MERCADO_PAGO_ENABLED' => 'false',
    ];
    $values = array_intersect_key($env, $defaults) + $defaults;
    foreach ($values as $name => $value) {
        $external = getenv($name);
        $check($external === false || $external === $value, "Variável exportada diverge do .env: $name.");
    }
    foreach (['APP_CONFIG_CACHE', 'APP_SERVICES_CACHE', 'APP_PACKAGES_CACHE', 'APP_ROUTES_CACHE',
        'APP_EVENTS_CACHE', 'LARAVEL_STORAGE_PATH', 'VIEW_COMPILED_PATH', 'APP_BASE_PATH'] as $name) {
        $check(!isset($env[$name]) && getenv($name) === false, "Sobrescrita de caminho incompatível: $name.");
    }

    $check($values['APP_ENV'] === 'production', 'APP_ENV precisa ser production no .env.');
    $check($isDisabled($values['APP_DEBUG']), 'APP_DEBUG precisa estar desativado no .env.');
    $check($values['APP_KEY'] !== '' && $nullable($values['APP_KEY']) !== null, 'APP_KEY precisa estar definida no .env.');
    $check($values['APP_MAINTENANCE_DRIVER'] === 'file', 'A manutenção precisa usar o driver file.');
    $check($isDisabled($values['CHECKOUT_MERCADO_PAGO_ENABLED']), 'Mercado Pago precisa estar desativado no .env.');
    $check($values['DB_CONNECTION'] === 'mysql' && $values['DB_HOST'] === '127.0.0.1' && $values['DB_PORT'] === '3306'
        && $values['DB_DATABASE'] === 'apratas925' && ($nullable($values['DB_URL']) ?? '') === ''
        && ($nullable($values['DB_SOCKET']) ?? '') === '', 'A configuração MySQL precisa usar o banco dedicado por TCP local, sem URL ou socket alternativo.');
    $check($values['DB_USERNAME'] !== '' && $values['DB_PASSWORD'] !== '', 'Usuário ou senha do MySQL ausente no .env.');
    $check(in_array($values['CACHE_STORE'], ['database', 'file'], true), 'CACHE_STORE precisa ser database ou file.');
    foreach (['DB_CACHE_CONNECTION', 'DB_CACHE_LOCK_CONNECTION'] as $name) {
        $check(in_array($nullable($values[$name]), [null, '', 'mysql'], true), "Conexão de cache incompatível no .env: $name.");
    }
    $check($values['DB_CACHE_TABLE'] === 'cache', 'DB_CACHE_TABLE precisa usar a tabela cache.');
    $check(($nullable($values['DB_CACHE_LOCK_TABLE']) ?? 'cache_locks') === 'cache_locks',
        'DB_CACHE_LOCK_TABLE precisa usar a tabela cache_locks ou o padrão do Laravel.');

    if (is_file('bootstrap/cache/config.php')) {
        $failure = 'Não foi possível ler o cache de configuração do Laravel.';
        $cache = require 'bootstrap/cache/config.php';
        $db = $cache['database']['connections']['mysql'];
        $check($cache['app']['env'] === 'production' && $cache['app']['debug'] === false,
            'O cache de configuração precisa indicar produção com depuração desativada.');
        $check($cache['app']['maintenance']['driver'] === 'file', 'O cache de configuração precisa indicar manutenção em arquivo.');
        $check($cache['app']['key'] === $values['APP_KEY'], 'APP_KEY do cache de configuração diverge do .env.');
        $check($cache['database']['default'] === 'mysql' && empty($db['url']) && empty($db['unix_socket']),
            'O cache de configuração precisa indicar MySQL por TCP local, sem URL ou socket alternativo.');
        foreach (['host', 'port', 'database', 'username', 'password'] as $field) {
            $name = 'DB_'.strtoupper($field);
            $check((string) $db[$field] === $values[$name], "O cache de configuração diverge do .env em $name.");
        }
        $check(in_array($cache['cache']['default'], ['file', 'database'], true), 'O cache de configuração precisa indicar um cache database ou file.');
        $check($cache['store']['checkout']['mercado_pago_enabled'] === false, 'O cache de configuração precisa indicar Mercado Pago desativado.');
        if ($cache['cache']['default'] === 'database') {
            $store = $cache['cache']['stores']['database'];
            $check(in_array($store['connection'], [null, '', 'mysql'], true)
                && in_array($store['lock_connection'], [null, '', 'mysql'], true), 'O cache e seus locks precisam usar a conexão MySQL dedicada.');
            $check($store['table'] === 'cache', 'O cache de configuração precisa indicar a tabela cache.');
            // CacheManager::createDatabaseDriver applies this fallback before creating the store.
            $check(($store['lock_table'] ?? 'cache_locks') === 'cache_locks',
                'O cache de configuração precisa indicar a tabela cache_locks ou o padrão do Laravel.');
        } else {
            $check(str_replace(DIRECTORY_SEPARATOR, '/', $cache['cache']['stores']['file']['path'])
                === str_replace(DIRECTORY_SEPARATOR, '/', getcwd()).'/storage/framework/cache/data',
                'O cache em arquivo precisa estar no diretório de storage da aplicação.');
        }
    }

    if (($argv[1] ?? '') === 'mysql-options') {
        $quote = static fn (string $value): string => '"'.strtr($value, [
            "\\" => "\\\\", '"' => '\\"', "\n" => '\n', "\r" => '\r', "\t" => '\t',
        ]).'"';
        $check(!str_contains($values['DB_PASSWORD'], "\0") && !str_contains($values['DB_USERNAME'], "\0"),
            'As credenciais MySQL não podem ser representadas no arquivo privado do cliente.');
        ob_end_clean();
        printf("[client]\nuser=%s\npassword=%s\n", $quote($values['DB_USERNAME']), $quote($values['DB_PASSWORD']));
        exit;
    }

    $failure = 'Não foi possível conectar ao MySQL local com a configuração do .env.';
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=apratas925', $values['DB_USERNAME'], $values['DB_PASSWORD']);
    $failure = 'Não foi possível verificar o banco e a versão do MySQL.';
    [$schema, $version] = $pdo->query('SELECT DATABASE(), VERSION()')->fetch(PDO::FETCH_NUM);
    $check($schema === 'apratas925', 'O banco conectado precisa ser apratas925.');
    $check((int) $version >= 8 && stripos($version, 'mariadb') === false, 'O servidor precisa usar MySQL 8 ou superior.');
    $failure = 'Não foi possível consultar as tabelas do banco dedicado.';
    $row = $pdo->query("SELECT CEIL(COALESCE(SUM(data_length + index_length),0)/1024),
        SUM(engine <> 'InnoDB'), COUNT(*) FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'")->fetch(PDO::FETCH_NUM);
    $check((int) $row[2] > 0, 'O banco dedicado precisa conter as tabelas da aplicação.');
    $check((int) $row[1] === 0, 'Todas as tabelas do banco dedicado precisam usar InnoDB.');
    ob_end_clean();
    echo (int) $row[0];
} catch (Throwable) {
    ob_end_clean();
    echo $failure;
    exit(42);
}
PHP
}

read_environment() {
    local output status
    if output=$(inspect_environment "$@"); then
        printf '%s\n' "$output"
    else
        status=$?
        if [[ $status -eq 42 && -n "$output" ]]; then
            fail "$output"
        fi
        fail 'A verificação do ambiente PHP terminou de forma inesperada.'
    fi
}

validate_release() {
    local label=$1 sha=$2 repository=$3
    local declared
    # shellcheck disable=SC2016
    declared=$(git -C "$repository" show "$sha:resources/releases.json" 2>/dev/null |
        "$php" -r '$data=json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR); echo $data["current_version"] ?? "";' 2>/dev/null)
    [[ "$declared" == "$label" ]] || fail "A versão declarada no commit não corresponde a $label."
}

validate_target() {
    local repository=${1:-.} local_object local_sha object_type protected_path
    local_object=$(git -C "$repository" rev-parse --verify "$target_ref" 2>/dev/null)
    local_sha=$(git -C "$repository" rev-parse --verify "$target_ref^{commit}" 2>/dev/null) ||
        fail 'A tag de destino precisa apontar para um commit.'
    object_type=$(git -C "$repository" for-each-ref --format='%(objecttype) %(*objecttype) %(tag)' "$target_ref")
    [[ "$local_object" == "$remote_object" && "$local_sha" == "$remote_sha" && "$object_type" == "tag commit $target" ]] ||
        fail 'A tag local diverge da tag anotada verificada no origin.'
    git -C "$repository" merge-base --is-ancestor "$previous_sha" "$local_sha" ||
        fail 'O commit atual não é ancestral do destino.'
    validate_release "$target" "$local_sha" "$repository"
    for protected_path in .env public/storage public/hot storage/framework/down storage/framework/maintenance.php; do
        if git -C "$repository" cat-file -e "$local_sha:$protected_path" 2>/dev/null; then
            fail 'A tag contém um caminho operacional que deve permanecer fora do Git.'
        fi
    done
    [[ $(git -C "$repository" ls-tree -r --name-only "$local_sha" -- storage/app/public) == storage/app/public/.gitignore ]] ||
        fail 'A tag precisa preservar o disco público e seu .gitignore.'
}

check_storage_link() {
    if [[ -L public/storage ]]; then
        [[ $(realpath -e -- public/storage) == "$(realpath -e -- "$storage_dir")" ]] ||
            fail 'public/storage não aponta para o disco público da loja.'
    elif [[ -e public/storage ]]; then
        fail 'public/storage já existe e não é um link simbólico.'
    fi
}

final_checks() {
    "$php" /dev/stdin "$target" <<'PHP'
<?php

try {
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $check = static function (bool $condition): void {
        if (!$condition) {
            throw new RuntimeException();
        }
    };

    $check($app->environment('production') && $app->maintenanceMode()->active());
    $check(Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS schema_name')->schema_name === 'apratas925');
    $check($app->make(App\Services\Admin\ReleaseService::class)->currentVersion() === $argv[1]);
    $migrator = $app->make('migrator');
    $files = $migrator->getMigrationFiles([...$migrator->paths(), $app->databasePath('migrations')]);
    $check($migrator->repositoryExists() && !array_diff(array_keys($files), $migrator->getRepository()->getRan()));

    $root = realpath('public/build');
    $check($root !== false && is_file($root.'/manifest.json'));
    $manifest = json_decode(file_get_contents($root.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach (['resources/css/app.css', 'resources/js/app.js', 'resources/js/admin.js'] as $entry) {
        $check(isset($manifest[$entry]) && ($manifest[$entry]['isEntry'] ?? false) === true);
    }
    foreach ($manifest as $entry) {
        $check(is_string($entry['file'] ?? null));
        foreach ([$entry['file'], ...($entry['css'] ?? []), ...($entry['assets'] ?? [])] as $asset) {
            $check(is_string($asset) && !str_contains($asset, '\\'));
            $path = realpath($root.'/'.$asset);
            $check($path !== false && str_starts_with($path, $root.'/') && is_file($path) && filesize($path) > 0);
        }
        foreach ([...($entry['imports'] ?? []), ...($entry['dynamicImports'] ?? [])] as $import) {
            $check(isset($manifest[$import]));
        }
    }
} catch (Throwable) {
    exit(1);
}
PHP
}

discover_target() {
    local listing hash ref label candidates
    local -A objects=() peeled=()
    listing=$(git -c credential.helper= ls-remote --tags "$origin_url" 2>/dev/null) ||
        fail 'Não foi possível consultar as tags no origin.'
    while read -r hash ref; do
        [[ "$ref" == refs/tags/* ]] || continue
        label=${ref#refs/tags/}
        label=${label%'^{}'}
        [[ "$label" =~ $semver ]] || continue
        [[ "$hash" =~ $sha_pattern ]] || fail 'O origin retornou um SHA inválido.'
        if [[ "$ref" == "refs/tags/$label^{}" ]]; then
            peeled[$label]=$hash
        else
            objects[$label]=$hash
        fi
    done <<< "$listing"

    if [[ -z "$target" ]]; then
        candidates=$(
            for label in "${!peeled[@]}"; do
                if [[ -n ${objects[$label]:-} && "${objects[$label]}" != "${peeled[$label]}" ]]; then
                    printf '%s\n' "$label"
                fi
            done
        )
        [[ -n "$candidates" ]] || fail 'Nenhuma tag estável anotada foi encontrada no origin.'
        target=$(sort -V <<< "$candidates" | tail -n 1)
    fi
    target_ref="refs/tags/$target"
    remote_object=${objects[$target]:-}
    remote_sha=${peeled[$target]:-}
    [[ -n "$remote_object" && -n "$remote_sha" && "$remote_object" != "$remote_sha" ]] ||
        fail 'A tag remota precisa ser anotada e apontar para um commit.'
}

bootstrap_target() (
    local temporary script entry
    temporary=$(mktemp -d -- "$site_home/.deploy-target.XXXXXXXX")
    trap 'rm -rf -- "$temporary"' EXIT
    script="$temporary/deploy.sh"
    git init --bare --quiet "$temporary/repo" 2>/dev/null
    git -C "$temporary/repo" -c credential.helper= fetch --quiet --no-tags --no-auto-gc "$origin_url" \
        "$target_ref:$target_ref" 2>/dev/null || fail 'Falha ao buscar a tag no bootstrap privado.'
    validate_target "$temporary/repo"
    entry=$(git -C "$temporary/repo" ls-tree "$remote_sha" -- deploy.sh)
    [[ "$entry" == '100644 blob '* || "$entry" == '100755 blob '* ]] || fail 'A release precisa conter deploy.sh como arquivo regular.'
    git -C "$temporary/repo" show "$remote_sha:deploy.sh" > "$script" 2>/dev/null ||
        fail 'A release não contém deploy.sh.'
    [[ -s "$script" &&
        $(git -C "$temporary/repo" hash-object --no-filters "$script") == "$(git -C "$temporary/repo" rev-parse "$remote_sha:deploy.sh")" ]] ||
        fail 'O conteúdo do script da release diverge do Git.'
    bash -n "$script" 2>/dev/null || fail 'O script da release tem sintaxe inválida.'
    # The child inherits the open directory descriptor. The parent keeps it until the child exits.
    bash "$script" --apply-pinned "$target" "$remote_sha" "$remote_object" "$previous_sha" "$lock_fd"
)

if [[ ${1:-} == --help && $# -eq 1 ]]; then
    usage
    exit 0
fi
target=
mode=deploy
pinned=0
case ${1:-} in
    '') [[ $# -eq 0 ]] || fail 'Argumentos inválidos. Veja --help.' ;;
    --check | --dry-run)
        [[ $# -eq 1 ]] || fail 'Argumentos inválidos. Veja --help.'
        mode=$1
        ;;
    --apply-pinned)
        [[ $# -eq 6 && $2 =~ $semver && $3 =~ $sha_pattern && $4 =~ $sha_pattern &&
            $5 =~ $sha_pattern && $6 =~ ^[1-9][0-9]*$ ]] || fail 'Bootstrap inválido.'
        pinned=1
        target=$2 expected_sha=$3 expected_object=$4 expected_previous=$5 lock_fd=$6
        ;;
    *)
        [[ $1 =~ $semver && ( $# -eq 1 || ( $# -eq 2 && $2 == --dry-run ) ) ]] ||
            fail 'Informe uma tag estável vX.Y.Z seguida, opcionalmente, de --dry-run. Veja --help.'
        target=$1
        mode=${2:-deploy}
        ;;
esac
explicit=$target

[[ $(id -u) != 0 && $(id -un) == "$site_user" ]] || fail "Execute como $site_user."
[[ $(pwd -P) == "$app_dir" ]] || fail "Execute em $app_dir."
for dependency in git flock realpath sort tail; do
    command -v "$dependency" >/dev/null || fail "Dependência ausente: $dependency."
done
[[ -x "$php" ]] || fail 'PHP do site indisponível.'
if (( pinned )); then
    [[ . -ef /dev/fd/$lock_fd ]] || fail 'O bootstrap precisa herdar o lock do diretório da loja.'
    script_path=$(realpath -e -- "${BASH_SOURCE[0]}")
    bootstrap_repo="${script_path%/*}/repo"
    [[ "$script_path" == "$site_home"/.deploy-target.????????/deploy.sh && -O "${script_path%/*}" && -d "$bootstrap_repo" ]] ||
        fail 'O deploy fixado precisa executar a cópia privada da release.'
else
    exec {lock_fd}< .
fi
flock -n "$lock_fd" || fail 'Já existe um deploy ou uma verificação em andamento.'
[[ $(realpath -e -- "$(git rev-parse --show-toplevel 2>/dev/null)") == "$app_dir" && $(git remote get-url origin 2>/dev/null) == "$origin_url" ]] ||
    fail 'Repositório ou origin incompatível com a loja.'
[[ $(git rev-parse --is-shallow-repository) == false ]] || fail 'O histórico local precisa estar completo.'

previous_sha=$(git rev-parse --verify HEAD)
# shellcheck disable=SC2016
current=$("$php" -r '$v=json_decode(file_get_contents("resources/releases.json"),true,512,JSON_THROW_ON_ERROR);echo $v["current_version"]??"";' 2>/dev/null)
[[ "$current" =~ $semver && $(git cat-file -t "refs/tags/$current" 2>/dev/null) == tag
    && $(git rev-parse --verify "refs/tags/$current^{commit}" 2>/dev/null) == "$previous_sha" ]] ||
    fail 'HEAD precisa corresponder à tag SemVer anotada declarada na instalação.'
if [[ -n "$target" && $(printf '%s\n' "$current" "$target" | sort -V | tail -n 1) != "$target" ]]; then
    fail "Downgrade bloqueado: $current → $target."
fi
discover_target
[[ $(printf '%s\n' "$current" "$target" | sort -V | tail -n 1) == "$target" ]] ||
    fail "Downgrade bloqueado: $current → $target."
[[ -z ${DEPLOY_EXPECTED_SHA:-} || "$DEPLOY_EXPECTED_SHA" == "$remote_sha" ]] ||
    fail 'O SHA do destino diverge do valor fornecido no bootstrap.'
if (( pinned )); then
    [[ "$previous_sha" == "$expected_previous" && "$remote_sha" == "$expected_sha" && "$remote_object" == "$expected_object" ]] ||
        fail 'A instalação ou a tag mudou desde o bootstrap.'
    [[ $(git -C "$bootstrap_repo" hash-object --no-filters "$script_path") == "$(git -C "$bootstrap_repo" rev-parse "$remote_sha:deploy.sh" 2>/dev/null)" ]] ||
        fail 'A cópia privada diverge do script da release.'
else
    record "Origem $current ($previous_sha) → destino $target ($remote_sha)"
fi
if git show-ref --verify --quiet "$target_ref"; then
    validate_target
elif [[ "$mode" == --dry-run ]]; then
    record 'Tag ausente no Git local. O bootstrap de deploy verifica a ancestralidade e o conteúdo.'
fi
if [[ "$current" == "$target" && ( -z "$explicit" || ! -s "$down_file" || "$mode" == --check ) ]]; then
    record 'A instalação já está na versão selecionada.'
    exit 0
fi
if [[ "$mode" == --check ]]; then
    record 'Atualização disponível.'
    exit 0
fi
for dependency in bash stat df du awk grep sleep date cp cmp tar gzip sha256sum mktemp mkdir mv rm composer node npm mysqldump; do
    command -v "$dependency" >/dev/null || fail "Dependência ausente: $dependency."
done
[[ -f artisan && -f vendor/autoload.php && -f .env && ! -L .env && -r .env
    && -d "$storage_dir" && -w storage/framework && -w bootstrap/cache && -w public ]] ||
    fail 'Aplicação instalada, .env ou diretórios graváveis indisponíveis.'
tree_status=$(git -c core.fsmonitor=false -c core.untrackedCache=false status --porcelain=v1 --untracked-files=all 2>/dev/null) ||
    fail 'Não foi possível verificar a árvore Git.'
[[ -z "$tree_status" ]] ||
    fail 'A árvore Git precisa estar limpa, incluindo arquivos não rastreados.'
[[ ! -e public/hot && ! -L public/hot && ! -L "$down_file" && ! -L storage/framework/maintenance.php ]] ||
    fail 'Há um marcador Vite de desenvolvimento ou um link inesperado na manutenção.'
check_storage_link
[[ $(realpath -m -- "$backup_root") == "$backup_root" && -w "$site_home" ]] ||
    fail 'O destino dos backups precisa ser privado e ficar na home do usuário do site.'
if [[ -e "$backup_root" ]]; then
    [[ -d "$backup_root" && -O "$backup_root" && $(stat -c '%a' -- "$backup_root") == 700 ]] ||
        fail 'O diretório de backups existente deve pertencer ao usuário do site e ter modo 700.'
fi

# shellcheck disable=SC2016
"$php" -r '
    if (PHP_MAJOR_VERSION !== 8 || PHP_MINOR_VERSION !== 4) exit(1);
    foreach (["pdo_mysql","mbstring","openssl","intl","curl","gd","fileinfo","zip","bcmath","exif","xmlreader"] as $extension)
        if (!extension_loaded($extension)) exit(1);
    foreach (["JPEG Support","PNG Support","WebP Support"] as $format)
        if (empty(gd_info()[$format])) exit(1);
' >/dev/null 2>&1 || fail 'PHP 8.4 ou extensões/formatos necessários indisponíveis.'
node -e 'const [major,minor]=process.versions.node.split(".").map(Number);
    if (!(major===20 && minor>=19 || major===22 && minor>=12 || major>22)) process.exit(1)' >/dev/null 2>&1 ||
    fail 'Node incompatível com o build do Vite.'
composer_path=$(command -v composer)
[[ -f "$composer_path" ]] || fail 'Composer deve ser um executável PHP ou PHAR.'

db_kb=$(read_environment) || exit 1
storage_kb=$(du -sk -- "$(realpath -e -- "$storage_dir")" | awk '{print $1}')
app_free_kb=$(df -Pk -- "$app_dir" | awk 'END {print $4}')
backup_free_kb=$(df -Pk -- "$site_home" | awk 'END {print $4}')
for space_value in "$db_kb" "$storage_kb" "$app_free_kb" "$backup_free_kb"; do
    [[ "$space_value" =~ ^[0-9]+$ ]] || fail 'Falha ao estimar espaço.'
done
# Reserve workspace and backup space even when both paths share one filesystem.
required_kb=$((1048576 + storage_kb + 3 * db_kb))
(( app_free_kb >= required_kb && backup_free_kb >= required_kb )) ||
    fail "Espaço insuficiente para build e backup. Estimativa mínima: $required_kb KiB."

if [[ "$mode" == --dry-run ]]; then
    record 'Simulação concluída. Espaço, configuração, banco local e tag remota conferidos.'
    exit 0
fi

[[ -t 0 && -t 1 ]] || fail 'O deploy exige um terminal interativo.'
if (( ! pinned )); then
    phase='Validando o bootstrap privado da release'
    bootstrap_target
    exit 0
fi
read -r -p "Digite $target para confirmar o deploy: " confirmation || fail 'Deploy cancelado.'
[[ "$confirmation" == "$target" ]] || fail 'Deploy cancelado.'

phase='Preparando backup privado'
mkdir -p -- "$backup_root"
run_dir=$(mktemp -d -- "$backup_root/$(date -u +%Y%m%dT%H%M%SZ)-$target.XXXXXXXX")
log_file="$run_dir/deploy.log"
record "Deploy confirmado de $current ($previous_sha) para $target ($remote_sha)."
db_options=$(mktemp -- "$run_dir/.mysql.XXXXXXXX")
read_environment mysql-options > "$db_options"

phase='Ativando manutenção'
mutation=1
step "$phase" "$php" artisan down --retry=60 --no-interaction
[[ -s "$down_file" ]] || fail 'O marcador de manutenção não foi criado.'
# Allow already-running local HTTP/CLI work to drain; the operator pauses external writers beforehand.
sleep 5

phase='Gravando backup consistente'
record "$phase"
cp -- .env "$run_dir/env.backup"
printf '%s\n' "$previous_sha" > "$run_dir/previous-sha"
printf '%s\n' "$current" > "$run_dir/previous-tag"
dump_help=$(mysqldump --no-defaults --help 2>/dev/null)
dump_flags=(--single-transaction --quick --skip-lock-tables --triggers)
for flag in --no-tablespaces --column-statistics --set-gtid-purged; do
    if grep -Fq -- "$flag" <<< "$dump_help"; then
        case "$flag" in
            --column-statistics) dump_flags+=(--column-statistics=0) ;;
            --set-gtid-purged) dump_flags+=(--set-gtid-purged=OFF) ;;
            *) dump_flags+=("$flag") ;;
        esac
    fi
done
mysqldump --defaults-file="$db_options" --protocol=TCP --host=127.0.0.1 --port=3306 \
    "${dump_flags[@]}" apratas925 2>/dev/null | gzip -c > "$run_dir/db-apratas925.sql.gz"
rm -f -- "$db_options"
db_options=
tar -czf "$run_dir/storage-public.tar.gz" -C "$storage_dir" . 2>/dev/null

phase='Conferindo arquivos do backup'
record "$phase"
gzip -t -- "$run_dir/db-apratas925.sql.gz"
gzip -dc -- "$run_dir/db-apratas925.sql.gz" | tail -n 12 | grep -q '^-- Dump completed'
tar -tzf "$run_dir/storage-public.tar.gz" >/dev/null
tar -dzf "$run_dir/storage-public.tar.gz" -C "$storage_dir" >/dev/null 2>&1
cmp -s -- .env "$run_dir/env.backup"
(
    cd "$run_dir"
    sha256sum -- db-apratas925.sql.gz storage-public.tar.gz env.backup previous-sha previous-tag > SHA256SUMS
    sha256sum -c -- SHA256SUMS >/dev/null
)
record "Backup verificado: $run_dir"

step 'Buscando exclusivamente a tag confirmada' git -c credential.helper= fetch --no-tags --no-auto-gc origin "$target_ref:$target_ref"
phase='Validando destino para checkout'
validate_target
step 'Fazendo checkout do commit da tag confirmada' build_command git -c core.hooksPath=/dev/null checkout --detach --no-overwrite-ignore "$remote_sha"
[[ $(git rev-parse HEAD) == "$remote_sha" ]] || fail 'O checkout não resultou no SHA esperado.'

step 'Instalando dependências PHP' build_command "$php" "$composer_path" install --no-dev --prefer-dist --optimize-autoloader --no-interaction
step 'Conferindo requisitos da plataforma PHP' "$php" "$composer_path" check-platform-reqs --no-dev --no-interaction
step 'Instalando dependências do frontend' build_command npm ci --include=dev --no-progress
step 'Compilando assets Vite' build_command npm run build
step 'Limpando cache de configuração antigo' "$php" artisan config:clear --no-interaction
step 'Aplicando migrations incrementais' "$php" artisan migrate --force --no-interaction
step 'Limpando caches do Laravel' "$php" artisan optimize:clear --no-interaction
if [[ ! -e public/storage && ! -L public/storage ]]; then
    step 'Criando link para o disco público' "$php" artisan storage:link --no-interaction
fi
check_storage_link
[[ -L public/storage && ! -e public/hot && ! -L public/hot ]] || fail 'Link de fotos ou estado do Vite inválido.'
step 'Gerando cache de configuração' "$php" artisan config:cache --no-interaction
step 'Gerando cache de rotas' "$php" artisan route:cache --no-interaction
step 'Gerando cache de views' "$php" artisan view:cache --no-interaction
phase='Conferindo ambiente com os caches novos'
record "$phase"
read_environment >/dev/null
step 'Validando migrations, versão e manifesto' final_checks
if [[ $(git rev-parse HEAD) != "$remote_sha" ]] || ! cmp -s -- .env "$run_dir/env.backup"; then
    fail 'O SHA ou o .env mudou durante o deploy.'
fi
step 'Liberando a loja' "$php" artisan up --no-interaction
[[ ! -e "$down_file" && ! -e storage/framework/maintenance.php ]] || fail 'A loja continua em manutenção.'
record "Deploy concluído: $target ($remote_sha). Backup: $run_dir"
success=1
