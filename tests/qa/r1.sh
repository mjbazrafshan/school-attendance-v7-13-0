#!/usr/bin/env bash
# Focused launcher and preflight regressions against a container owned by this script.
set -euo pipefail
umask 077

root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)
cd "$root"
export QA_R1_PHP=${QA_PHP_BIN:-php}
export QA_R1_DOCKER
QA_R1_DOCKER=$(command -v docker)
image=$(sed -n "s/^image='\([^']*\)'$/\1/p" tools/qa_disposable.sh)
base=$(cd -- "${TMPDIR:-/tmp}" && pwd -P)
export QA_R1_TEMP
QA_R1_TEMP=$(mktemp -d "$base/school-qa-r1.XXXXXXXX")
export QA_R1_SERVICE=''
cleanup() {
    local launcher_pid
    for launcher_pid in $(jobs -pr); do
        kill -TERM "$launcher_pid" 2>/dev/null || true
        wait "$launcher_pid" 2>/dev/null || true
    done
    if [[ -n $QA_R1_SERVICE ]]; then "$QA_R1_DOCKER" rm -fv "$QA_R1_SERVICE" >/dev/null; fi
    rm -rf -- "$QA_R1_TEMP"
}
trap cleanup EXIT
export QA_R1_SERVICE
QA_R1_SERVICE=$("$QA_R1_DOCKER" run --detach --label org.school.qa=qa001 \
    --tmpfs /var/lib/mysql --publish 127.0.0.1::3306 \
    --env MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 --env MARIADB_ROOT_HOST=localhost "$image")
case "${1:-all}" in all|timeout|cleanup) ;; *) echo 'Usage: r1.sh [all|timeout|cleanup]' >&2; exit 2 ;; esac

r1_sql() {
    "$QA_R1_DOCKER" exec "$QA_R1_SERVICE" mariadb --protocol=socket -NB -e "$1"
}
for ((i=0; i<60; i++)); do
    if "$QA_R1_DOCKER" exec "$QA_R1_SERVICE" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 \
        && r1_sql 'SELECT 1' >/dev/null 2>&1; then
        break
    fi
    sleep 1
done
(( i<60 ))

# Only this test process can inject a failure into its own explicitly disposable service.
mkdir "$QA_R1_TEMP/bin"
cat > "$QA_R1_TEMP/bin/docker" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
if [[ ${1:-} == exec && ${2:-} == -i && ${3:-} == "${QA_R1_SERVICE:-}" ]]; then
    statement=0
    for arg in "$@"; do
        if [[ ${QA_R1_MODE:-} == cleanup_fault* && $arg == "DROP USER IF EXISTS 'qa_"* ]]; then
            exit 97
        fi
        if [[ $arg == -e ]]; then statement=1; fi
    done
    if (( statement )); then exec "$QA_R1_DOCKER" "$@"; fi
    if [[ ${QA_R1_MODE:-} == partial ]]; then
        input=$(cat)
        if [[ $input == 'CREATE TABLE `qa_meta_'* ]]; then exit 97; fi
        printf '%s\n' "$input" | "$QA_R1_DOCKER" "$@"
        exit
    fi
fi
exec "$QA_R1_DOCKER" "$@"
STUB
chmod +x "$QA_R1_TEMP/bin/docker"
export PATH="$QA_R1_TEMP/bin:$PATH"

r1_php() {
    local arg configuration='' marker run blocker n result
    for arg in "$@"; do case "$arg" in --environment=*) configuration=${arg#--environment=} ;; esac; done
    case "${QA_R1_MODE:-}" in
        concurrent)
            touch "$QA_R1_TEMP/ready.$BASHPID"
            for ((n=0; n<200; n++)); do
                local -a ready=("$QA_R1_TEMP"/ready.*)
                if (( ${#ready[@]} == 2 )); then break; fi
                sleep .05
            done
            (( n<200 )) || return 90
            ;;
        identity|cleanup_fault_identity|timeout|terminate|unavailable)
            run=$(sed -n 's/.*"run":"\([a-f0-9]\{16\}\)".*/\1/p' "$configuration/database.json")
            [[ $run =~ ^[a-f0-9]{16}$ ]] || return 90
            marker=qa_meta_$run
            case "$QA_R1_MODE" in
                identity|cleanup_fault_identity)
                    r1_sql "UPDATE $marker.ownership SET proof=REPEAT('0',64)" || return 90
                    ;;
                unavailable)
                    "$QA_R1_PHP" -r '
                        $file = $argv[1];
                        $settings = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
                        $socket = stream_socket_server("tcp://127.0.0.1:0");
                        $settings["port"] = (int) substr(strrchr(stream_socket_get_name($socket, false), ":"), 1);
                        fclose($socket);
                        file_put_contents($file, json_encode($settings, JSON_THROW_ON_ERROR));
                    ' "$configuration/database.json" || return 90
                    ;;
                terminate)
                    r1_sql "CREATE DATABASE qa_${run}_abandoned" || return 90
                    touch "$QA_R1_TEMP/terminate-ready"
                    exec sleep 30
                    ;;
                timeout)
                    r1_sql "LOCK TABLES $marker.ownership WRITE; DO SLEEP(8); UNLOCK TABLES;" &
                    blocker=$!
                    for ((n=0; n<100; n++)); do
                        if [[ $(r1_sql "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE INFO='DO SLEEP(8)'") == 1 ]]; then
                            break
                        fi
                        sleep .05
                    done
                    (( n<100 )) || return 90
                    result=0
                    "$QA_R1_PHP" -r '
                        $args = array_slice($argv, 1);
                        $directory = substr($args[count($args) - 1], strlen("--environment="));
                        $child = proc_open([PHP_BINARY, ...$args], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes);
                        $probe = null;
                        $start = hrtime(true);
                        do {
                            $status = proc_get_status($child);
                            if (!$status["running"]) break;
                            if ($probe === null) {
                                foreach (glob("/proc/[0-9]*/cmdline") as $path) {
                                    $cmdline = explode("\0", (string) @file_get_contents($path));
                                    if (in_array(dirname($args[0], 2) . "/tools/qa/database_preflight.php", $cmdline, true)
                                        && in_array($directory, $cmdline, true)) {
                                        $probe = $path;
                                        break;
                                    }
                                }
                            }
                            usleep(10000);
                        } while ((hrtime(true) - $start) / 1e9 < 6);
                        if ($status["running"]) proc_terminate($child, SIGTERM);
                        proc_close($child);
                        $duration = (hrtime(true) - $start) / 1e9;
                        if ($status["exitcode"] !== 1 || $probe === null || is_file($probe) || $duration > 5.5) {
                            fwrite(STDERR, "FAIL: preflight deadline, status, or worker cleanup\n");
                            exit(90);
                        }
                        fprintf(STDERR, "PASS: bounded marker query and preflight child reaped in %.2f seconds\n", $duration);
                        exit(1);
                    ' -- "$@" || result=$?
                    wait "$blocker" || return 90
                    return "$result"
                    ;;
            esac
            ;;
    esac
    "$QA_R1_PHP" "$@"
}
export -f r1_php r1_sql

launch() {
    local mode=$1 selection=$2 expected=$3 code=0
    QA_R1_MODE="$mode" QA_PHP_BIN=r1_php TMPDIR="$QA_R1_TEMP" \
        ./tools/qa_disposable.sh --service "$QA_R1_SERVICE" "$selection" "--json=$QA_R1_TEMP/$mode.json" \
        >"$QA_R1_TEMP/$mode.log" 2>&1 || code=$?
    if [[ $code != "$expected" ]]; then
        cat -- "$QA_R1_TEMP/$mode.log" >&2
        echo "FAIL: $mode returned $code, expected $expected" >&2
        return 1
    fi
}

report_is() {
    "$QA_R1_PHP" -r '
        $result = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
        $expected = $argv[2];
        $row = $result["tests"][0] ?? [];
        $ok = match ($expected) {
            "pass" => $result["passed"] === true,
            "cleanup_failed" => !$result["passed"] && $result["launcher_error"] === $expected
                && $result["original_exit_code"] === (int) $argv[3],
            default => !$result["passed"] && $row["status"] === "BLOCKED" && $row["reason"] === $expected,
        };
        if (!$ok) exit(1);
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        foreach (["database.json", "\"password\"", "\"proof\"", "school-qa-env."] as $forbidden) {
            if (str_contains($json, $forbidden)) exit(1);
        }
    ' "$QA_R1_TEMP/$1.json" "$2" "${3:-0}"
}

assert_clean() {
    local schemas users
    schemas=$(r1_sql "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE BINARY SCHEMA_NAME REGEXP '^qa_(meta_[a-f0-9]{16}|[a-f0-9]{16}_)';")
    users=$(r1_sql "SELECT COUNT(*) FROM mysql.user WHERE BINARY User REGEXP '^qa_[a-f0-9]{16}$';")
    if [[ $schemas != 0 || $users != 0 ]] \
        || [[ -n $(find "$QA_R1_TEMP" -maxdepth 1 -type d -name 'school-qa-env.*' -print -quit) ]]; then
        echo "FAIL: borrowed run left $schemas QA schemas, $users QA users, or private launcher files" >&2
        return 1
    fi
}

openssl() {
    if [[ ${QA_R1_MODE:-} == collision_* && $# == 3 && $1 == rand && $2 == -hex && $3 == 8 ]]; then
        echo 'cccccccccccccccc'
    else
        command openssl "$@"
    fi
}
export -f openssl

if [[ ${1:-all} != timeout ]]; then
    r1_sql "CREATE DATABASE qa_unrelated; CREATE TABLE qa_unrelated.sentinel (id INT); INSERT INTO qa_unrelated.sentinel VALUES (7);
        CREATE USER 'qa_unrelated'@'%' IDENTIFIED VIA unix_socket;"
    launch success v74_staging_smoke 0
    report_is success pass
    assert_clean
    launch failed unknown-test-for-r1 2
    rg -q 'Unknown test or suite' "$QA_R1_TEMP/failed.log"
    assert_clean
    launch partial v74_staging_smoke 2
    rg -q 'Could not initialize the disposable marker and grants' "$QA_R1_TEMP/partial.log"
    assert_clean

    r1_sql "CREATE DATABASE qa_meta_cccccccccccccccc; CREATE TABLE qa_meta_cccccccccccccccc.sentinel (id INT);
        INSERT INTO qa_meta_cccccccccccccccc.sentinel VALUES (11);"
    launch collision_marker v74_staging_smoke 2
    rg -q 'Could not reserve a disposable marker schema' "$QA_R1_TEMP/collision_marker.log"
    [[ $(r1_sql 'SELECT id FROM qa_meta_cccccccccccccccc.sentinel;') == 11 ]]
    r1_sql 'DROP DATABASE qa_meta_cccccccccccccccc;'
    r1_sql "CREATE USER 'qa_cccccccccccccccc'@'%' IDENTIFIED VIA unix_socket;"
    launch collision_account v74_staging_smoke 2
    rg -q 'Could not create an exclusive synthetic account' "$QA_R1_TEMP/collision_account.log"
    [[ $(r1_sql "SELECT plugin FROM mysql.user WHERE User='qa_cccccccccccccccc' AND Host='%';") == unix_socket ]]
    r1_sql "DROP USER 'qa_cccccccccccccccc'@'%';"
    assert_clean

    QA_R1_MODE=concurrent QA_PHP_BIN=r1_php TMPDIR="$QA_R1_TEMP" \
        ./tools/qa_disposable.sh --service "$QA_R1_SERVICE" v74_staging_smoke >/dev/null &
    first=$!
    QA_R1_MODE=concurrent QA_PHP_BIN=r1_php TMPDIR="$QA_R1_TEMP" \
        ./tools/qa_disposable.sh --service "$QA_R1_SERVICE" v75_staging_smoke >/dev/null &
    second=$!
    wait "$first"
    wait "$second"
    assert_clean

    QA_R1_MODE=terminate QA_PHP_BIN=r1_php TMPDIR="$QA_R1_TEMP" \
        ./tools/qa_disposable.sh --service "$QA_R1_SERVICE" v75_staging_smoke >/dev/null &
    pid=$!
    for ((i=0; i<200; i++)); do
        [[ ! -f $QA_R1_TEMP/terminate-ready ]] || break
        sleep .05
    done
    (( i<200 ))
    kill -TERM "$pid"
    code=0
    wait "$pid" || code=$?
    [[ $code == 143 ]]
    assert_clean

    for case_name in cleanup_fault cleanup_fault_identity; do
        original=0
        expected=2
        if [[ $case_name == cleanup_fault_identity ]]; then original=1; expected=1; fi
        launch "$case_name" v74_staging_smoke "$expected"
        report_is "$case_name" cleanup_failed "$original"
        rg -Fq "QA launcher cleanup failed (original exit $original)" "$QA_R1_TEMP/$case_name.log"
        left=$(r1_sql "SELECT User FROM mysql.user WHERE BINARY User REGEXP '^qa_[a-f0-9]{16}$' AND Host='%';")
        [[ $left =~ ^qa_[a-f0-9]{16}$ ]]
        r1_sql "DROP USER '$left'@'%';"
        assert_clean
    done
    [[ $(r1_sql "SELECT id FROM qa_unrelated.sentinel; SELECT COUNT(*) FROM mysql.user WHERE User='qa_unrelated' AND Host='%';") == $'7\n1' ]]
    echo 'PASS: borrowed service success, controlled failure, partial init, name collisions, concurrency, TERM, unrelated resources, cleanup-failure reporting'
fi

if [[ ${1:-all} != cleanup ]]; then
    code=0
    "$QA_R1_PHP" tools/test_runner.php sec001_personnel "--json=$QA_R1_TEMP/missing.json" >/dev/null || code=$?
    [[ $code == 1 ]]
    report_is missing database_configuration_missing

    launch identity v74_staging_smoke 1
    report_is identity database_identity_unverified
    assert_clean
    launch unavailable v74_staging_smoke 1
    report_is unavailable database_unavailable
    assert_clean
    launch timeout v74_staging_smoke 1
    report_is timeout database_preflight_timeout
    rg 'PASS: bounded marker query and preflight child reaped' "$QA_R1_TEMP/timeout.log"
    assert_clean
    echo 'PASS: missing configuration, identity mismatch, unavailable database, marker deadline, clean BLOCKED reports'
fi
