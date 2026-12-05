#!/usr/bin/env bash
set -euo pipefail
umask 077

root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)
image='mariadb:10.11@sha256:aed943ea1f5904cc600bc1459fb25fe09b1a4cf76b6c1ef9a65af57a8b9f1738'
history='0c9ff35bd439757f2727d4d5fb6f5c745d9d6a01'
expected='833ad1f8c3962ac0b384003b4879c05d9d4210e046929fd0d106c668828f57e5'
service=''
owned=''
runner=''
marker_owned=0
account_owned=0
tests_started=0
signal_status=0
report=''
arguments=()

fail() { echo "$1" >&2; exit 2; }
check_signal() { if (( signal_status != 0 )); then exit "$signal_status"; fi; }

if [[ ${1:-} == --service ]]; then
    service=${2:-}
    [[ $service =~ ^[0-9a-f]{64}$ ]] || fail 'Invalid service container ID.'
    shift 2
fi
if [[ $# == 0 || $1 == --* ]]; then set -- full "$@"; fi
for option in "$@"; do
    case "$option" in
        --environment=*) fail 'The disposable launcher owns the test environment.' ;;
        --json=*)
            [[ -z $report && $option != --json= ]] || fail 'Provide one nonempty JSON output path.'
            report=${option#--json=}
            ;;
        *) arguments+=("$option") ;;
    esac
done

sql() {
    timeout --kill-after=2s 10s docker exec -i "$service" \
        mariadb --protocol=socket --user=root --connect-timeout=3 --batch --skip-column-names "$@"
}

remove_sql_resources() {
    local failed=0 database databases
    if (( tests_started )); then
        if databases=$(sql -e "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA
            WHERE BINARY SCHEMA_NAME REGEXP '^qa_${run}_[a-z0-9_]+$';" </dev/null 2>/dev/null); then
            while IFS= read -r database; do
                [[ -n $database ]] || continue
                if [[ $database =~ ^qa_${run}_[a-z0-9_]+$ ]] \
                    && sql -e "DROP DATABASE IF EXISTS \`$database\`;" </dev/null >/dev/null 2>&1; then
                    continue
                fi
                echo 'QA cleanup failed while removing a run-scoped test database.' >&2
                failed=1
            done <<< "$databases"
        else
            echo 'QA cleanup could not enumerate the run-scoped test databases.' >&2
            failed=1
        fi
    fi
    if (( account_owned )) && ! sql -e "DROP USER IF EXISTS 'qa_${run}'@'%';" </dev/null >/dev/null 2>&1; then
        echo 'QA cleanup could not remove the synthetic account.' >&2
        failed=1
    fi
    if (( marker_owned )) && ! sql -e "DROP DATABASE IF EXISTS \`qa_meta_${run}\`;" </dev/null >/dev/null 2>&1; then
        echo 'QA cleanup could not remove the marker schema.' >&2
        failed=1
    fi
    return "$failed"
}

publish_report() {
    local payload=$1 staging
    if [[ $report == '-' ]]; then
        printf '%s\n' "$payload"
    else
        staging=$(mktemp -- "$(dirname -- "$report")/.qa-report.XXXXXXXX") || return 1
        if ! printf '%s\n' "$payload" > "$staging" || ! mv -fT -- "$staging" "$report"; then
            rm -f -- "$staging"
            return 1
        fi
    fi
}

tmp_parent=$(cd -- "${TMPDIR:-/tmp}" && pwd -P)
case "$tmp_parent/" in "$root/"*) fail 'Temporary storage must be outside the checkout.' ;; esac
work=$(mktemp -d "$tmp_parent/school-qa-env.XXXXXXXX")

cleanup() {
    local code=$? final cleanup_failed=0 payload=''
    trap - EXIT
    trap '' INT TERM HUP

    if [[ -n $runner ]]; then
        kill -TERM "$runner" 2>/dev/null || true
        wait "$runner" 2>/dev/null || true
    fi
    remove_sql_resources || cleanup_failed=1
    if [[ -z $owned && -f $work/container.id ]]; then read -r owned < "$work/container.id" || true; fi
    if [[ $owned =~ ^[0-9a-f]{64}$ ]] && ! docker rm -fv "$owned" >/dev/null 2>&1; then
        echo 'Could not remove the QA container. Check containers labeled org.school.qa=qa001.' >&2
        cleanup_failed=1
    fi
    if [[ -n $report && -f $work/report.json ]] && ! payload=$(cat -- "$work/report.json"); then
        echo 'Could not read the QA runner report.' >&2
        cleanup_failed=1
    fi
    if ! rm -rf -- "$work"; then
        echo 'Could not clear the QA launcher temporary directory.' >&2
        cleanup_failed=1
    fi

    final=$code
    if (( cleanup_failed )); then
        echo "QA launcher cleanup failed (original exit $code)." >&2
        if (( final == 0 )); then final=2; fi
        printf -v payload '{"schema_version":1,"passed":false,"launcher_error":"cleanup_failed","original_exit_code":%d}' "$code"
    elif (( signal_status != 0 )); then
        printf -v payload '{"schema_version":1,"passed":false,"launcher_error":"interrupted","original_exit_code":%d}' "$code"
    fi
    if [[ -n $report && -n $payload ]] && ! publish_report "$payload"; then
        echo 'Could not publish the QA JSON report.' >&2
        if (( final == 0 )); then final=2; fi
    fi
    exit "$final"
}
trap cleanup EXIT
# Defer handled interrupts until the result of an in-flight CREATE has been recorded.
trap 'signal_status=130' INT
trap 'signal_status=143' TERM
trap 'signal_status=129' HUP

if [[ -z $service ]]; then
    owned=$(docker run --detach --cidfile "$work/container.id" --label org.school.qa=qa001 \
        --tmpfs /var/lib/mysql --publish 127.0.0.1::3306 \
        --env MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 --env MARIADB_ROOT_HOST=localhost "$image")
    service=$owned
fi
check_signal

identity=$(docker inspect --type container --format '{{.Id}} {{.Config.Image}} {{index .Config.Labels "org.school.qa"}} {{with index .HostConfig.Tmpfs "/var/lib/mysql"}}{{.}}{{end}}' "$service")
read -r id used_image label tmpfs <<< "$identity"
if [[ $id != "$service" || $used_image != "$image" || $label != qa001 ]]; then
    fail 'Refusing a container without the expected QA identity and image.'
fi
if [[ -z $tmpfs ]] && [[ $(docker inspect --format '{{json .HostConfig.Tmpfs}}' "$service") != *'"/var/lib/mysql":""'* ]]; then
    fail 'Refusing database storage that is not QA tmpfs.'
fi
bindings=$(docker port "$service")
[[ $bindings =~ ^3306/tcp\ -\>\ 127\.0\.0\.1:([0-9]+)$ ]] || fail 'Refusing a MariaDB service without an exclusive loopback binding.'
port=${BASH_REMATCH[1]}

for ((attempt=0; attempt<60; attempt++)); do
    check_signal
    if docker exec "$service" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 \
        && sql -e 'SELECT 1' </dev/null >/dev/null 2>&1; then
        break
    fi
    sleep 1
done
(( attempt < 60 )) || fail 'Disposable MariaDB failed its readiness check.'
server=$(sql -e 'SELECT VERSION(), CURRENT_USER();' </dev/null)
[[ $server == 10.11.*MariaDB*$'\t'root@localhost ]] \
    || fail 'Refusing a database server with unexpected version or socket identity.'
check_signal

run=$(openssl rand -hex 8)
password=$(openssl rand -hex 32)
proof=$(openssl rand -hex 32)
[[ $run =~ ^[a-f0-9]{16}$ && $password =~ ^[a-f0-9]{64}$ && $proof =~ ^[a-f0-9]{64}$ ]] \
    || fail 'Could not generate disposable database identity.'

# Exclusive creation reserves the run ID. Never adopt a pre-existing schema or account.
sql -e "CREATE DATABASE \`qa_meta_${run}\`;" </dev/null >/dev/null 2>&1 \
    || fail 'Could not reserve a disposable marker schema.'
marker_owned=1
check_signal
count=$(sql -e "SELECT COUNT(*) FROM information_schema.SCHEMATA
    WHERE BINARY SCHEMA_NAME REGEXP '^qa_${run}_';" </dev/null 2>/dev/null)
[[ $count == 0 ]] || fail 'Refusing to use a pre-existing run namespace.'
check_signal

# Supply passwords over stdin and suppress SQL diagnostics that may show them.
if ! sql >/dev/null 2>&1 <<SQL
CREATE USER 'qa_${run}'@'%' IDENTIFIED BY '$password';
SQL
then
    fail 'Could not create an exclusive synthetic account.'
fi
account_owned=1
check_signal

if ! sql >/dev/null 2>&1 <<SQL
CREATE TABLE \`qa_meta_${run}\`.ownership (id INT PRIMARY KEY, proof CHAR(64) NOT NULL);
INSERT INTO \`qa_meta_${run}\`.ownership VALUES (1, '$proof');
GRANT PROCESS ON *.* TO 'qa_${run}'@'%';
GRANT SELECT ON \`qa_meta_${run}\`.ownership TO 'qa_${run}'@'%';
GRANT ALL ON \`qa\\_${run}\\_%\`.* TO 'qa_${run}'@'%';
SQL
then
    fail 'Could not initialize the disposable marker and grants.'
fi
check_signal

printf '{"disposable":true,"host":"127.0.0.1","port":%s,"run":"%s","password":"%s","proof":"%s"}\n' \
    "$port" "$run" "$password" "$proof" > "$work/database.json"

if GIT_NO_LAZY_FETCH=1 GIT_NO_REPLACE_OBJECTS=1 git -C "$root" show "$history:database/schema.sql" > "$work/historical.sql" 2>/dev/null \
    && printf '%s  %s\n' "$expected" "$work/historical.sql" | sha256sum --check --status; then
    :
else
    rm -f -- "$work/historical.sql"
    echo 'Historical schema unavailable. The STAB-001 quality gate will be blocked.' >&2
fi
check_signal

if [[ -n $report ]]; then arguments+=(--json="$work/report.json"); fi
tests_started=1
if [[ $report == '-' ]]; then
    "${QA_PHP_BIN:-php}" "$root/tools/test_runner.php" "${arguments[@]}" --environment="$work" >&2 &
else
    "${QA_PHP_BIN:-php}" "$root/tools/test_runner.php" "${arguments[@]}" --environment="$work" &
fi
runner=$!
check_signal
if wait "$runner"; then result=0; else result=$?; fi
check_signal
runner=''
exit "$result"
