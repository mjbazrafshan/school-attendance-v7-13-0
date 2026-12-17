"""Validate the actual candidate ZIPs and prepare only disposable rehearsal inputs."""
import argparse
import hashlib
import io
from pathlib import Path
import sys
import zipfile
from types import SimpleNamespace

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


def check_upgrade_guide(files, label):
    guide = files.get(release.UPGRADE_GUIDE, b"").decode("utf-8")
    if label not in guide:
        raise release.ReleaseError("Packaged UPDATE guide lacks the release classification")
    release.check_guide_links(files, release.UPGRADE_GUIDE)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("work", type=Path)
    parser.add_argument("full", type=Path)
    parser.add_argument("update", type=Path)
    parser.add_argument("source")
    parser.add_argument("candidate")
    parser.add_argument("migration", type=Path, nargs="?")
    args = parser.parse_args()
    target = release.Source(args.source if args.candidate == "-" else args.candidate)
    version = release.app_version(target, None)
    r35 = release.R35_SQL in target.entries
    baseline = release.R35_BASE if r35 else release.OLD_BASE
    for package_type, archive in (("full", args.full), ("update", args.update)):
        metadata, expected = release.package(SimpleNamespace(
            type=package_type, source=args.source, candidate_tree=None if args.candidate == "-" else args.candidate,
            expect_version=version, base=baseline if package_type == "update" else None,
        ))
        if archive.stat().st_size > release.TOTAL_LIMIT:
            raise release.ReleaseError("Rehearsal archive exceeds the validation limit")
        files = release.verify_archive(archive.read_bytes(), expected)
        if release.RECOVERY_GUIDES & files.keys():
            guide = "docs/INSTALL_FA.md" if package_type == "full" else release.UPGRADE_GUIDE
            for path in sorted(release.RECOVERY_GUIDES | {guide}):
                release.check_guide_links(files, path)
            print(f"PASS {package_type.upper()} recovery guides and packaged relative links")
        if package_type == "update":
            check_upgrade_guide(files, metadata["label"])
            print("PASS packaged UPDATE documentation includes the release classification and has no missing relative links")
        for guide in release.RC_GUIDES & files.keys():
            release.check_guide_links(files, guide)
        release.write_extracted(args.work / package_type, files)
    base = release.Source(baseline)
    base_files = release.runtime(base, historical=True)
    for path in release.PROTECTIONS if r35 else release.TEMPLATE_HEADERS.keys() | release.PROTECTIONS:
        base_files[path] = base.read(path)
    release.write_extracted(args.work / "installed", base_files)
    if release.ATT001_SQL in target.entries:
        migration, expected = release.attendance_migration(target)
        if args.migration is None or args.migration.stat().st_size != len(expected):
            raise release.ReleaseError("The required separate migration archive is missing")
        data = args.migration.read_bytes()
        if data != expected or release.sha(data) != migration["archive_sha256"]:
            raise release.ReleaseError("The separate migration archive differs")
        with zipfile.ZipFile(io.BytesIO(data)) as archive:
            release.write_extracted(args.work / "migration", {name: archive.read(name) for name in archive.namelist()})
        print("PASS exact separate migration archive")
    elif args.migration is not None:
        raise release.ReleaseError("Unexpected migration archive")
    if r35:
        if release.sha(base.read(release.SCHEMA)) != release.ATT001_TARGET_SCHEMA:
            raise release.ReleaseError("Unexpected 81-table source")
        release.write_extracted(args.work / "sql", {"source.sql": base.read(release.SCHEMA)})
        (args.work / "runtime.json").write_bytes(release.json_bytes(sorted(release.runtime(target))))
        (args.work / "expected-version.txt").write_text(version + "\n")
        print("PASS 81-table source runtime and schema", baseline)
        return
    history = release.Source(HISTORY).read(release.SCHEMA)
    if hashlib.sha256(history).hexdigest() != HISTORY_SHA256:
        raise release.ReleaseError("Historical rehearsal schema failed its pinned checksum")
    release.write_extracted(args.work / "sql", {
        "00.sql": history,
        **{f"{index:02}.sql": target.read("database/" + name) for index, name in enumerate(MIGRATIONS, 1)},
    })
    (args.work / "runtime.json").write_bytes(release.json_bytes(sorted(release.runtime(target))))
    (args.work / "expected-version.txt").write_text(version + "\n")
    print("PASS validated actual FULL and UPDATE archives and prepared exact historical runtime")


if __name__ == "__main__":
    main()
