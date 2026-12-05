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

    base = "fix/personnel-integrity-a3"
    work = "chore/qa-infrastructure-a4"
    scenarios = [
        ("push", work, True, "first push to the QA working branch"),
        ("push", base, True, "push to the approved base branch"),
        ("push", "main", False, "push to main"),
        ("push", "chore/unapproved", False, "push to an unapproved branch"),
        ("pull_request", base, True, "PR targeting the approved base"),
        ("pull_request", work, False, "PR targeting the QA working branch"),
        ("pull_request", "main", False, "PR targeting main"),
    ]
    for event, ref, expected, description in scenarios:
        if (ref in branches.get(event, set())) != expected:
            raise SystemExit(f"FAIL: {description}")
    if not re.search(r"^  workflow_dispatch:\s*$", events, re.MULTILINE):
        raise SystemExit("FAIL: manual dispatch")
    if "pull_request_target:" in events:
        raise SystemExit("FAIL: privileged PR event")

    group = next(line for line in workflow.splitlines() if line.startswith("  group: qa-"))
    if not all(token in group for token in ("github.event_name", "github.ref", "github.run_id")):
        raise SystemExit("FAIL: concurrency must distinguish event, ref, and manual run")
    print("PASS: seven branch/event cases, manual dispatch, and concurrency key")


if __name__ == "__main__":
    main()
