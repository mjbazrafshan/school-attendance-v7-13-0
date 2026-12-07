"""Validate the actual candidate ZIPs and prepare only disposable rehearsal inputs."""
import argparse
import hashlib
from pathlib import Path
import posixpath
import re
import sys
from types import SimpleNamespace
from urllib.parse import unquote, urlsplit

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "tools"))
import build_release as release

HISTORY = "0c9ff35bd439757f2727d4d5fb6f5c745d9d6a01"
HISTORY_SHA256 = "833ad1f8c3962ac0b384003b4879c05d9d4210e046929fd0d106c668828f57e5"
MIGRATIONS = [
    "upgrade_finance_v7_11_0.sql",
    "upgrade_finance_v7_11_1.sql",
    "upgrade_finance_v7_11_2.sql",
    "upgrade_finance_v7_11_3.sql",
    "upgrade_finance_v7_11_4.sql",
    "upgrade_personnel_password_reset_v7_11_4_1.sql",
    "upgrade_login_history_v7_11_4_2.sql",
    "upgrade_school_admin_v7_11_4_3.sql",
]


def check_upgrade_guide(files):
    guide = files.get(release.UPGRADE_GUIDE, b"").decode("utf-8")
    if release.LABEL not in guide:
        raise release.ReleaseError("Packaged UPDATE guide lacks the test-build designation")
    for link in re.findall(r"\[[^\]\n]+\]\(([^\s)]+)\)", guide):
        destination = urlsplit(link)
        if destination.scheme or destination.netloc or not destination.path:
            continue
        path = posixpath.normpath(posixpath.join("docs", unquote(destination.path)))
        if path not in files:
            raise release.ReleaseError(f"Packaged UPDATE guide references missing member {path!r}")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("work", type=Path)
    parser.add_argument("full", type=Path)
    parser.add_argument("update", type=Path)
    parser.add_argument("source")
    parser.add_argument("candidate")
    args = parser.parse_args()
    for package_type, archive in (("full", args.full), ("update", args.update)):
        _, expected = release.package(SimpleNamespace(
            type=package_type, source=args.source, candidate_tree=args.candidate,
            expect_version="7.11.4.4", base=release.OLD_BASE if package_type == "update" else None,
        ))
        if archive.stat().st_size > release.TOTAL_LIMIT:
            raise release.ReleaseError("Rehearsal archive exceeds the validation limit")
        files = release.verify_archive(archive.read_bytes(), expected)
        if package_type == "update":
            check_upgrade_guide(files)
            print("PASS packaged UPDATE documentation includes the test label and has no missing relative links")
        release.write_extracted(args.work / package_type, files)
    base = release.Source(release.OLD_BASE)
    base_files = release.runtime(base, historical=True)
    for path in release.TEMPLATE_HEADERS.keys() | release.PROTECTIONS:
        base_files[path] = base.read(path)
    release.write_extracted(args.work / "installed", base_files)
    target = release.Source(args.candidate)
    history = release.Source(HISTORY).read(release.SCHEMA)
    if hashlib.sha256(history).hexdigest() != HISTORY_SHA256:
        raise release.ReleaseError("Historical rehearsal schema failed its pinned checksum")
    release.write_extracted(args.work / "sql", {
        "00.sql": history,
        **{f"{index:02}.sql": target.read("database/" + name) for index, name in enumerate(MIGRATIONS, 1)},
    })
    (args.work / "runtime.json").write_bytes(release.json_bytes(sorted(release.runtime(target))))
    print("PASS validated actual FULL and UPDATE archives and prepared exact historical runtime")


if __name__ == "__main__":
    main()
