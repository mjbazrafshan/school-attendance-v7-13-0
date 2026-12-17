#!/usr/bin/env bash
# Synthetic staging only. Paths must be validated candidate ZIPs.
set -euo pipefail
umask 077

if [[ $# != 4 && $# != 5 ]]; then
    echo 'Usage: release_rehearsal.sh FULL.zip UPDATE.zip SOURCE_SHA CANDIDATE_TREE_SHA_OR_DASH [MIGRATION.zip]' >&2
    exit 2
fi
root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)
tmp_parent=$(cd -- "${TMPDIR:-/tmp}" && pwd -P)
case "$tmp_parent/" in "$root/"*) echo 'Use a temporary directory outside the checkout.' >&2; exit 2 ;; esac
export REL_WORK
REL_WORK=$(mktemp -d "$tmp_parent/school-release-rehearsal.XXXXXXXX")
trap 'rm -rf -- "$REL_WORK"' EXIT
export REL_ROOT="$root" REL_PHP="${QA_PHP_BIN:-php}"
python3 -B "$root/tests/qa/prepare_release_rehearsal.py" "$REL_WORK" "$@"

rel_php() {
    local config="${@: -1}"
    [[ $config == --environment=* ]] || return 2
    "$REL_PHP" "$REL_ROOT/tests/qa/release_rehearsal.php" "${config#--environment=}" "$REL_WORK"
}
export -f rel_php
service=()
if [[ -n ${QA_SERVICE:-} ]]; then service=(--service "$QA_SERVICE"); fi
QA_PHP_BIN=rel_php "$root/tools/qa_disposable.sh" "${service[@]}" release-rehearsal
