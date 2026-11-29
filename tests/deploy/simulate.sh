#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)
temp=$(realpath -e -- "${TMPDIR:-/tmp}")
if command -v cygpath >/dev/null; then
    temp=$(cygpath -u "$(cygpath -am "$temp")")
    export MSYS=winsymlinks:lnk
fi
sandbox=$(mktemp -d -- "$temp/apratas925-deploy-test.XXXXXXXX")
case "$sandbox" in "$temp"/apratas925-deploy-test.*) ;; *) exit 1 ;; esac
trap 'rm -rf -- "$sandbox"' EXIT
export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_SYSTEM=/dev/null
export MOCK_PHP="$sandbox/bin/mock-php"
mkdir -p -- "$sandbox/bin" "$sandbox/source"

mock() {
    local name=$1
    {
        printf '%s\n' '#!/usr/bin/env bash' 'set -Eeuo pipefail'
        cat
    } > "$sandbox/bin/$name"
    chmod +x "$sandbox/bin/$name"
}

mock id <<'SH'
case "$1" in
    -u) printf '%s\n' "${MOCK_UID:-1000}" ;;
    -un) printf '%s\n' apratas925-novo ;;
    *) exit 1 ;;
esac
SH

if command -v cygpath >/dev/null; then
    export MOCK_REALPATH
    MOCK_REALPATH=$(command -v realpath)
    mock realpath <<'SH'
result=$("$MOCK_REALPATH" "$@")
if [[ "$result" =~ ^[A-Z]:/ ]]; then
    cygpath -u "$result"
else
    printf '%s\n' "$result"
fi
SH
fi

mock flock <<'SH'
[[ $1 == -n && $2 =~ ^[0-9]+$ && ${MOCK_FAILURE:-} != lock ]]
SH

export MOCK_GIT
MOCK_GIT=$(command -v git)
mock git <<'SH'
if [[ ${MOCK_FAILURE:-} == network && " $* " == *" ls-remote "* ]]; then exit 128; fi
exec "$MOCK_GIT" "$@"
SH

mock node <<'SH'
[[ "$1" == -e ]]
SH

mock sleep <<'SH'
[[ "$1" == 5 ]]
SH

mock composer <<'SH'
exit 99
SH

mock npm <<'SH'
printf '%s\n' "npm $*" >> "$MOCK_TRACE"
if [[ "$*" == 'run build' ]]; then
    [[ ${MOCK_FAILURE:-} != build ]]
    mkdir -p -- public/build
    printf '%s\n' fixture > public/build/manifest.json
fi
SH

mock mysqldump <<'SH'
if [[ "$*" == '--no-defaults --help' ]]; then
    printf '%s\n' '--no-tablespaces --column-statistics --set-gtid-purged'
    exit
fi
[[ $1 == --defaults-file=* ]]
options=${1#--defaults-file=}
grep -q 'fixture-private-password' "$options"
for arg in --single-transaction --quick --skip-lock-tables --no-tablespaces --column-statistics=0 --set-gtid-purged=OFF apratas925; do
    [[ " $* " == *" $arg "* ]]
done
printf '%s\n' 'CREATE TABLE test_item (id int);'
if [[ ${MOCK_FAILURE:-} == dump ]]; then
    printf '%s\n' fixture-private-password >&2
    exit 11
fi
printf '%s\n' '-- Dump completed on fixture'
SH

mock mock-php <<'SH'
if [[ $1 == -d ]]; then shift 4; fi
if [[ $1 == -r ]]; then
    if [[ $2 == *stream_get_contents* ]]; then
        sed -nE 's/.*"current_version":"([^"]+)".*/\1/p'
    elif [[ $2 == *current_version* ]]; then
        sed -nE 's/.*"current_version":"([^"]+)".*/\1/p' resources/releases.json
    fi
elif [[ $1 == /dev/stdin ]]; then
    cat >/dev/null
    case "${2:-}" in
        '')
            if [[ ${MOCK_FAILURE:-} == environment ]] ||
                { [[ ${MOCK_FAILURE:-} == post-environment && -f "$MOCK_TRACE" ]] && grep -q 'artisan config:cache' "$MOCK_TRACE"; }; then
                printf '%s' 'Falha controlada de configuração.'
                printf '%s' fixture-private-password >&2
                exit 42
            fi
            printf '%s' 12
            ;;
        mysql-options) printf '%s\n' '[client]' 'user=fixture' 'password=fixture-private-password' ;;
        v*) [[ -s storage/framework/down && -s public/build/manifest.json && ${MOCK_FAILURE:-} != validation ]] ;;
        *) exit 12 ;;
    esac
elif [[ $1 == */composer ]]; then
    shift
    printf '%s\n' "composer $*" >> "$MOCK_TRACE"
else
    [[ $1 == artisan ]]
    shift
    printf '%s\n' "artisan $*" >> "$MOCK_TRACE"
    case "$1" in
        down) printf '%s\n' '{}' > storage/framework/down ;;
        migrate) [[ ${MOCK_FAILURE:-} != migration ]] ;;
        storage:link) ln -s -- "$(pwd -P)/storage/app/public" public/storage ;;
        up)
            rm -f -- storage/framework/down
            [[ ${MOCK_FAILURE:-} != up ]]
            ;;
    esac
fi
SH

# Windows Git may report drive-letter paths while Bash returns POSIX paths.
fixture="$sandbox/fixture.git"
git init --bare --quiet --initial-branch=main "$fixture"
git -C "$sandbox/source" init --quiet --initial-branch=main
cd "$sandbox/source"
git config user.name 'Deploy Fixture'
git config user.email 'deploy-fixture@example.test'
mkdir -p -- resources storage/app/public storage/framework public bootstrap/cache
for directory in storage/app/public storage/framework public bootstrap/cache; do
    printf '%s\n' '*' '!.gitignore' > "$directory/.gitignore"
done
printf '%s\n' 'vendor/' '.env' > .gitignore
printf '%s\n' '{"current_version":"v0.3.1"}' > resources/releases.json
printf '%s\n' fixture > artisan
git add .
git commit --quiet -m 'Fixture anterior'
git tag -a v0.3.1 -m anterior
old_sha=$(git rev-parse HEAD)
printf '%s\n' '{"current_version":"v0.3.2"}' > resources/releases.json
# The fixture release uses the same host substitutions as the installed runner.
# shellcheck disable=SC2016
sed -e 's|^readonly site_home=.*|readonly site_home="$MOCK_SITE_HOME"|' \
    -e 's|^readonly php=.*|readonly php="$MOCK_PHP"|' \
    -e 's|^readonly origin_url=.*|readonly origin_url="$MOCK_ORIGIN"|' \
    -e 's/^\[\[ -t 0 && -t 1 \]\]/[[ ${MOCK_TTY:-0} == 1 ]] || &/' \
    "$root/deploy.sh" > deploy.sh
# The fixture records each launch of the child in its private test directory.
# shellcheck disable=SC2016
sed -i '/^flock -n /a\if (( pinned )); then printf "%s\\n" "$0" >> "$MOCK_SITE_HOME/bootstrap-trace"; fi' deploy.sh
git add .
git commit --quiet -m 'Fixture destino'
git tag -a v0.3.2 -m destino
new_sha=$(git rev-parse HEAD)
git tag v0.3.3
git tag -a v9.0.0-rc.1 -m prerelease
git tag -a v09.0.0 -m invalida
git branch v10.0.0
git push --quiet "$fixture" main --tags
git push --quiet "$fixture" v10.0.0
git -C "$fixture" config user.name 'Deploy Fixture'
git -C "$fixture" config user.email 'deploy-fixture@example.test'
printf '%s\n' '{"current_version":"v0.3.4"}' > resources/releases.json
printf '%s\n' 'if' > deploy.sh
git add resources/releases.json deploy.sh
git commit --quiet -m 'Fixture com script inválido'
git tag -a v0.3.4 -m invalida
cd "$sandbox"
bootstrap="$sandbox/bootstrap"
git init --bare --quiet "$bootstrap"
git -C "$bootstrap" fetch --no-tags --quiet "$fixture" refs/tags/v0.3.2:refs/tags/v0.3.2
[[ $(git -C "$bootstrap" for-each-ref --format='%(objecttype) %(*objecttype) %(tag)' refs/tags/v0.3.2) == 'tag commit v0.3.2' ]]
[[ $(git -C "$bootstrap" rev-parse 'refs/tags/v0.3.2^{commit}') == "$new_sha" ]]
git -C "$bootstrap" merge-base --is-ancestor "$old_sha" "$new_sha"
git -C "$bootstrap" show "$new_sha:deploy.sh" > "$sandbox/extracted.sh"
[[ $(git -C "$bootstrap" hash-object "$sandbox/extracted.sh") == "$(git -C "$bootstrap" rev-parse "$new_sha:deploy.sh")" ]]
bash -n "$sandbox/extracted.sh"
export MOCK_ORIGIN="$fixture"
export PATH="$sandbox/bin:$PATH"

new_scenario() {
    local name=$1
    export MOCK_SITE_HOME="$sandbox/$name"
    export MOCK_TRACE="$MOCK_SITE_HOME/trace"
    mkdir -p -- "$MOCK_SITE_HOME/htdocs"
    git clone --no-tags --quiet "$fixture" "$MOCK_SITE_HOME/htdocs/apratas925.com"
    cd "$MOCK_SITE_HOME/htdocs/apratas925.com"
    git fetch --quiet origin refs/tags/v0.3.1:refs/tags/v0.3.1
    git checkout --quiet --detach v0.3.1
    # Normalize the fixture origin to the same path understood by the tested script.
    MOCK_ORIGIN=$(git remote get-url origin)
    printf '%s\n' 'APP_KEY=fixture-private-password' > .env
    mkdir -p -- vendor
    printf '%s\n' fixture > vendor/autoload.php
    printf '%s\n' foto > storage/app/public/foto.webp

    cp -- "$sandbox/extracted.sh" "$MOCK_SITE_HOME/runner.sh"
}

expect_refusal() {
    local message=$1
    shift
    if "$@" > "$MOCK_SITE_HOME/result" 2>&1; then
        printf 'Comando aceito indevidamente: %s\n' "$message" >&2
        exit 1
    fi
    if ! grep -Fq -- "$message" "$MOCK_SITE_HOME/result"; then
        cat "$MOCK_SITE_HOME/result"
        exit 1
    fi
}

confirm_deploy() {
    local confirmation=$1
    shift
    printf '%s\n' "$confirmation" | MOCK_TTY=1 bash "$MOCK_SITE_HOME/runner.sh" "$@"
}

new_scenario success
# Confirm that the dry-run leaves the checkout and the Git metadata unmodified.
snapshot() {
    find . -type f -print0 | sort -z | xargs -0 sha256sum
}
before=$(snapshot)
bash "$MOCK_SITE_HOME/runner.sh" --check > "$MOCK_SITE_HOME/result"
grep -Fq "destino v0.3.2 ($new_sha)" "$MOCK_SITE_HOME/result"
grep -Fq 'Atualização disponível' "$MOCK_SITE_HOME/result"
git -C "$fixture" tag -a v0.3.9 "$new_sha" -m ordenacao
git -C "$fixture" tag -a v0.3.10 "$new_sha" -m ordenacao
bash "$MOCK_SITE_HOME/runner.sh" --check > "$MOCK_SITE_HOME/result"
grep -Fq "destino v0.3.10 ($new_sha)" "$MOCK_SITE_HOME/result"
git -C "$fixture" update-ref -d refs/tags/v0.3.9
git -C "$fixture" update-ref -d refs/tags/v0.3.10
expect_refusal 'Não foi possível consultar as tags' env MOCK_FAILURE=network bash "$MOCK_SITE_HOME/runner.sh" --check
expect_refusal 'Não foi possível consultar as tags' env MOCK_FAILURE=network bash "$MOCK_SITE_HOME/runner.sh"
bash "$MOCK_SITE_HOME/runner.sh" --dry-run > "$MOCK_SITE_HOME/result"
grep -Fq "destino v0.3.2 ($new_sha)" "$MOCK_SITE_HOME/result"
DEPLOY_EXPECTED_SHA="$new_sha" bash "$MOCK_SITE_HOME/runner.sh" v0.3.2 --dry-run > "$MOCK_SITE_HOME/result"
[[ "$before" == "$(snapshot)" && ! -e "$MOCK_SITE_HOME/backups" && ! -e "$MOCK_TRACE" ]]
expect_refusal 'terminal interativo' bash "$MOCK_SITE_HOME/runner.sh" v0.3.2
expect_refusal 'SHA do destino diverge' env DEPLOY_EXPECTED_SHA="$old_sha" bash "$MOCK_SITE_HOME/runner.sh" v0.3.2 --dry-run
expect_refusal 'Já existe um deploy' env MOCK_FAILURE=lock bash "$MOCK_SITE_HOME/runner.sh" v0.3.2 --dry-run
expect_refusal 'Execute como' env MOCK_UID=0 bash "$MOCK_SITE_HOME/runner.sh" v0.3.2 --dry-run
expect_refusal 'Downgrade bloqueado' bash "$MOCK_SITE_HOME/runner.sh" v0.3.0 --dry-run
expect_refusal 'tag remota precisa ser anotada' bash "$MOCK_SITE_HOME/runner.sh" v0.3.3 --dry-run
expect_refusal 'Falha controlada de configuração.' env MOCK_FAILURE=environment bash "$MOCK_SITE_HOME/runner.sh" v0.3.2 --dry-run
if grep -Fq 'fixture-private-password' "$MOCK_SITE_HOME/result"; then exit 1; fi
expect_refusal 'precisa herdar o lock' bash "$MOCK_SITE_HOME/runner.sh" --apply-pinned v0.3.2 "$new_sha" "$new_sha" "$old_sha" 99
git -C "$sandbox/source" push --quiet "$fixture" refs/tags/v0.3.4
expect_refusal 'script da release tem sintaxe inválida' confirm_deploy v0.3.4 v0.3.4
git -C "$fixture" update-ref -d refs/tags/v0.3.4
expect_refusal 'Deploy cancelado' confirm_deploy cancelar
[[ "$before" == "$(snapshot)" && ! -e "$MOCK_SITE_HOME/backups" && ! -e "$MOCK_TRACE" ]]
printf '%s\n' dirty > unrelated
expect_refusal 'árvore Git precisa estar limpa' bash "$MOCK_SITE_HOME/runner.sh" v0.3.2 --dry-run
rm -- unrelated
confirm_deploy v0.3.2 > "$MOCK_SITE_HOME/result" 2>&1 || { cat "$MOCK_SITE_HOME/result"; exit 1; }
[[ $(git rev-parse HEAD) == "$new_sha" && ! -e storage/framework/down && -L public/storage ]]
# One invocation for the rejected confirmation and one for the successful deploy.
[[ $(wc -l < "$MOCK_SITE_HOME/bootstrap-trace") -eq 2 ]]
while read -r executed; do
    [[ "$executed" == "$MOCK_SITE_HOME"/.deploy-target.*/deploy.sh ]]
done < "$MOCK_SITE_HOME/bootstrap-trace"
before=$(snapshot)
for args in '' --check --dry-run v0.3.2; do
    arguments=()
    if [[ -n "$args" ]]; then arguments+=("$args"); fi
    bash "$MOCK_SITE_HOME/runner.sh" "${arguments[@]}" > "$MOCK_SITE_HOME/result"
    grep -Fq 'já está na versão selecionada' "$MOCK_SITE_HOME/result"
done
[[ "$before" == "$(snapshot)" && -z $(find "$MOCK_SITE_HOME" -name '.deploy-target.*' -print) ]]
grep -Fq 'fixture-private-password' .env
grep -Fxq 'foto' storage/app/public/foto.webp
for backup in "$MOCK_SITE_HOME"/backups/apratas925/*; do
    (cd "$backup"; sha256sum -c SHA256SUMS >/dev/null)
    [[ $(cat "$backup/previous-sha") == "$old_sha" ]]
    if grep -Fq 'fixture-private-password' "$backup/deploy.log"; then exit 1; fi
done
grep -Fq 'artisan migrate --force' "$MOCK_TRACE"
grep -Fq 'artisan up' "$MOCK_TRACE"
if grep -Eq 'seed|fresh|import' "$MOCK_TRACE"; then exit 1; fi
printf '%s\n' 'PASS: bootstrap isolado, dry-run imutável, recusas e deploy com backup íntegro'

for failure in dump build migration post-environment validation up; do
    new_scenario "$failure"
    export MOCK_FAILURE=$failure
    expect_refusal 'Loja mantida em manutenção' confirm_deploy v0.3.2 v0.3.2
    [[ -s storage/framework/down ]]
    if [[ "$failure" == dump ]]; then
        [[ $(git rev-parse HEAD) == "$old_sha" ]]
        [[ -z $(find "$MOCK_SITE_HOME/backups" -name SHA256SUMS -print) ]]
    else
        [[ $(git rev-parse HEAD) == "$new_sha" ]]
    fi
    [[ -z $(find "$MOCK_SITE_HOME/backups" -name '.mysql.*' -print) ]]
    if [[ "$failure" == post-environment ]]; then
        grep -Fq 'Falha controlada de configuração.' "$MOCK_SITE_HOME"/backups/apratas925/*/deploy.log
    fi
    if grep -Fq 'fixture-private-password' "$MOCK_SITE_HOME/result"; then exit 1; fi
    unset MOCK_FAILURE
    printf 'PASS: falha em %s mantém manutenção\n' "$failure"
    if [[ "$failure" == build ]]; then
        confirm_deploy v0.3.2 v0.3.2 > "$MOCK_SITE_HOME/result" 2>&1 || { cat "$MOCK_SITE_HOME/result"; exit 1; }
        [[ ! -e storage/framework/down ]]
        printf '%s\n' 'PASS: retomada explícita após checkout'
    fi
done
