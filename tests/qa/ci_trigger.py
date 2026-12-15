"""Check the QA workflow's documented explicit branch allowlists."""
import re
import sys
from pathlib import Path


def main():
    path = Path(sys.argv[1] if len(sys.argv) > 1 else ".github/workflows/qa.yml")
    workflow = path.read_text()
    events = workflow.split("\non:\n", 1)[1].split("\n\n", 1)[0]
    branches = {
        event: set(branches.split(", "))
        for event, branches in re.findall(
            r"^  (\w+):\n    branches: \[([^\n]+)\]$", events, re.MULTILINE
        )
    }

    prior = "fix/personnel-integrity-a3"
    base = "chore/qa-infrastructure-a4"
    security = "fix/security-export-a5"
    work = "feat/release-builder-a6"
    recovery = "fix/backup-recovery-a7"
    finance = "fix/finance-integrity-a8"
    release = "release/v7.12.0-a9"
    attendance_ux = "fix/att-ux-001"
    scenarios = [
        ("push", attendance_ux, True, "push to the attendance UX review branch"),
        ("pull_request", attendance_ux, False, "unapproved PR base remains excluded"),
        ("push", release, True, "push to the release assessment branch"),
        ("pull_request", finance, True, "PR targeting the accepted finance baseline"),
        ("pull_request", release, False, "PR targeting the release assessment branch"),
        ("push", finance, True, "first push to the finance working branch"),
        ("push", recovery, True, "first push to the recovery working branch"),
        ("push", work, True, "first push to the release working branch"),
        ("push", security, True, "push to the security baseline"),
        ("push", base, True, "push to the approved base branch"),
        ("push", prior, True, "push to the prior approved branch"),
        ("push", "main", False, "push to main"),
        ("push", "chore/unapproved", False, "push to an unapproved branch"),
        ("pull_request", base, True, "PR targeting the approved base"),
        ("pull_request", security, True, "PR targeting the security baseline"),
        ("pull_request", work, True, "PR targeting the release baseline"),
        ("pull_request", recovery, True, "PR targeting the recovery baseline"),
        ("pull_request", prior, False, "PR targeting the former base"),
        ("pull_request", "main", False, "PR targeting main"),
        ("pull_request", "chore/unapproved", False, "PR targeting an unapproved branch"),
    ]
    for event, ref, expected, description in scenarios:
        if (ref in branches.get(event, set())) != expected:
            raise SystemExit(f"FAIL: {description}")
    approved = {"push": {prior, base, security, work, recovery, finance, release, attendance_ux}, "pull_request": {base, security, work, recovery, finance}}
    if branches != approved:
        raise SystemExit("FAIL: unexpected branch allowlist entries")
    if not re.search(r"^  workflow_dispatch:\s*$", events, re.MULTILINE):
        raise SystemExit("FAIL: manual dispatch")
    if "pull_request_target:" in events:
        raise SystemExit("FAIL: privileged PR event")

    group = next(line for line in workflow.splitlines() if line.startswith("  group: qa-"))
    if not all(token in group for token in ("github.event_name", "github.ref", "github.run_id")):
        raise SystemExit("FAIL: concurrency must distinguish event, ref, and manual run")
    print(f"PASS: {len(scenarios)} branch/event cases, manual dispatch, and concurrency key")


if __name__ == "__main__":
    main()
