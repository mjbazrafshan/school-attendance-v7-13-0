#!/usr/bin/env python3
"""Build and validate deterministic, revision-pinned school attendance test packages."""
from __future__ import annotations

import argparse
from dataclasses import dataclass
import hashlib
import io
import json
import os
from pathlib import Path, PurePosixPath
import posixpath
import re
import stat
import subprocess
import sys
from urllib.parse import unquote, urlsplit
import zipfile
import zlib

ROOT = Path(__file__).resolve().parents[1]
LABEL = "TEST BUILD — NOT APPROVED FOR PRODUCTION"
PREVIOUS_RC = "7.12.0"
RC_VERSION = "7.13.0"
RC_LABEL = "INTERNAL RELEASE CANDIDATE — NOT APPROVED FOR PRODUCTION"
RC_GUIDES = {"docs/DEPLOYMENT_7.12.0_FA.md", "docs/RELEASE_NOTES_7.12.0_FA.md", "docs/HOST_PREFLIGHT_FA.md"}
FORMAT = 1
R35_BASE = "8720361b75131189f0542a9572d96a4072dd3ea8"
R35_SCHEMA = "4ea10933b474538736d157ad55ba91d7e6817bf5a37ed53b541f8418d940d77b"
R35_TARGET = "13ab250bc4e23e49f909596de0323c2d870ced1c1d00749273202eaa16424be5"
R35_SQL = "database/upgrade_att_r31.sql"
R35_SQL_HASH = "b2eaffbdc31e11ec607b9c90b20fd7843b942990be95c7995497a57e7feb004f"
R35_GUIDE = "docs/DEPLOYMENT_7.13.0_FA.md"
R35_ARCHIVE = "school-attendance-7.13.0-RC-MIGRATION.zip"
OLD_BASE = "524a0140025bd92a76c64ba34651e46f20bbbdb0"
SCHEMA = "database/schema.sql"
SCHEMA_HASH = "d43ec2312caee5cfaee70a6e13c098b4c0a7dad95537e5a85efc5a259effa9f3"
ATT001_SQL = "database/upgrade_att001.sql"
ATT001_MANIFEST = "tools/att001-schema.json"
ATT001_RUNNER = "tools/att001_migrate.php"
ATT001_GUIDE = "docs/ATTENDANCE_HISTORY_ADMIN_FA.md"
ATT001_TEACHER_GUIDE = "docs/ATTENDANCE_TEACHER_FA.md"
ATT001_SQL_HASH = "e6424cc9c998721111b2b51704a5a5017ec34c7ece4f36551613eb2bc0e6ee2e"
ATT001_TARGET_SCHEMA = "7863368efb2c844ff4d15ec9caf0a30176bad6cecdc684685f5bc51355da0e0b"
ATT001_TARGET_FINGERPRINT = "b45360f7bc36430f7186d5d9f5cb10ee97a540bc85a86bd773ab8c70f4c97dfa"
ATT001_ARTIFACT = "ATT-001-TEST-BUILD-MIGRATION.zip"
OLD_SCHEMA_HASH = "7b68fdff282d6cf3fb1789614eb5216d487f635e37287c4bebc1187d9780fbc2"
STAMP = (1980, 1, 1, 0, 0, 0)
MODE = stat.S_IFREG | 0o644
LIMIT = 16 * 1024 * 1024
TOTAL_LIMIT = 128 * 1024 * 1024
PROTECTIONS = {".htaccess", "includes/.htaccess", "config/.htaccess", "database/.htaccess", "docs/.htaccess"}
INSTALL = {"create_admin.php", "includes/initial_admin.php", "config/config.example.php", SCHEMA, "docs/INSTALL_FA.md"}
UPGRADE_GUIDE = "docs/UPGRADE_FA.md"
FINANCE_GUIDE = "docs/FINANCIAL_POLICY_FA.md"
RECOVERY_GUIDES = {"docs/BACKUP_RESTORE_FA.md", "docs/DISASTER_RECOVERY_FA.md"}
DEVELOPMENT_ROOTS = {".github", "deploy", "tests", "tools"}
PRIVATE_ROOTS = {".git", "backups", "config", "dumps", "logs", "uploads"}
PRIVATE_NAME = re.compile(
    r"\.env(?:\..*)?|config\.php|(?:credentials?|secrets?)(?:\..*)?|"
    r".*\.(?:bak|dump|key|log|p12|pem|pfx|sql|sqlite3?|zip)(?:\.gz)?",
    re.I,
)
REQUIRED = {
    "index.php", "login.php", "logout.php", "otp_login.php", "register.php", "staff_register.php",
    "includes/app.php", "includes/version.php", "includes/header.php", "includes/footer.php",
    "admin/teachers.php", "admin/personnel_attendance.php", "admin/finance_reports.php",
    "student/index.php", "teacher/index.php", "assets/css/app.css", "assets/js/registration.js",
    "assets/js/jalali-datepicker.js", "assets/js/persian-numerals.js",
    "assets/fonts/Vazirmatn-Light.woff2", "assets/fonts/Vazirmatn-Medium.woff2",
    "assets/fonts/vazirmatn-regular.woff2", "assets/fonts/vazirmatn-bold.woff2",
    "templates/students.csv", "templates/teachers.csv", "templates/personnel_comprehensive_v7_6.xlsx",
}
TEMPLATE_HEADERS = {
    "templates/students.csv": "student_code,first_name,last_name,national_code,class_code",
    "templates/teachers.csv": "username,password,first_name,last_name,phone",
    "templates/personnel_comprehensive_v7_6.xlsx": (
        "username,password,first_name,last_name,phone,position_title,manager_username,personnel_code,"
        "notes,attendance_shift,workdays,active"
    ),
}
REVIEWED_INPUTS = {
    "config/config.example.php": "ff0b6d02db3b9a0b79074b18d6aef14f1a4c0933257cbd45abc399e578ba9d08",
    "templates/personnel_comprehensive_v7_6.xlsx": "adae554951c6df01c10d017f56941de9b31f1179ef1d6a303630a70f54c53c17",
    "templates/students.csv": "4a69c54f291dfdd5a0e01a5f15609227faa8024c2852713d3bb1a6952769d23b",
    "templates/teachers.csv": "8726be6dd922381b5bc63550b3b748432e17707993f94adcf657ba6bf8d89188",
}


class ReleaseError(ValueError):
    pass


def sha(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def json_bytes(value) -> bytes:
    return (json.dumps(value, ensure_ascii=False, sort_keys=True, indent=2) + "\n").encode()


def git(*args: str) -> bytes:
    result = subprocess.run(
        ["git", "-C", str(ROOT), *args],
        env=dict(os.environ, GIT_NO_REPLACE_OBJECTS="1", GIT_NO_LAZY_FETCH="1"),
        stdout=subprocess.PIPE, stderr=subprocess.PIPE, check=False,
    )
    if result.returncode:
        raise ReleaseError(f"Git could not complete {args[0]} for the requested revision")
    return result.stdout


def revision(value: str, kind: str) -> str:
    if not re.fullmatch(r"[a-f0-9]{40}", value) or git("cat-file", "-t", value).strip() != kind.encode():
        raise ReleaseError(f"Provide an existing full Git {kind} SHA")
    return value


def check_path(path: str) -> None:
    parts = path.split("/")
    if not re.fullmatch(r"[A-Za-z0-9._/-]+", path) or any(
        p in {"", ".", ".."} or p.endswith(".") or re.fullmatch(
            r"(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\..*)?", p, re.I
        ) for p in parts
    ):
        raise ReleaseError(f"Unsafe package path {path!r}")


def check_paths(paths) -> None:
    files = set()
    parts_seen: dict[str, str] = {}
    dirs = set()
    for path in paths:
        check_path(path)
        key = path.lower()
        if key in files or key in dirs:
            raise ReleaseError(f"Duplicate or colliding path {path!r}")
        files.add(key)
        parts = path.split("/")
        for depth in range(1, len(parts) + 1):
            prefix = "/".join(parts[:depth])
            folded = prefix.lower()
            if parts_seen.setdefault(folded, prefix) != prefix:
                raise ReleaseError(f"Case-insensitive path collision {path!r}")
            if depth != len(parts):
                if folded in files:
                    raise ReleaseError(f"File used as a directory {path!r}")
                dirs.add(folded)


@dataclass
class Source:
    tree: str

    def __post_init__(self):
        self.entries = {}
        for record in git("ls-tree", "-r", "-z", "--full-tree", self.tree).split(b"\0"):
            if not record:
                continue
            fields, name = record.split(b"\t", 1)
            mode, kind, oid = fields.decode("ascii").split()
            path = name.decode("utf-8")
            self.entries[path] = (mode, kind, oid)
        self.bytes = {}

    def read(self, path: str) -> bytes:
        if path not in self.entries:
            raise ReleaseError(f"Missing required file {path!r}")
        mode, kind, oid = self.entries[path]
        if mode not in {"100644", "100755"} or kind != "blob":
            raise ReleaseError(f"Non-regular source file {path!r}")
        if oid not in self.bytes:
            self.bytes[oid] = git("cat-file", "blob", oid)
        data = self.bytes[oid]
        if not data or len(data) > LIMIT:
            raise ReleaseError(f"Invalid source file size {path!r}")
        return data


def zip_bytes(files: dict[str, bytes], *, ooxml=False) -> bytes:
    check_paths(path for path in files if not (ooxml and path == "[Content_Types].xml"))
    output = io.BytesIO()
    with zipfile.ZipFile(output, "w", allowZip64=False) as archive:
        for path, data in sorted(files.items()):
            info = zipfile.ZipInfo(path, date_time=STAMP)
            info.create_system = 3
            info.external_attr = MODE << 16
            archive.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    return output.getvalue()


def empty_workbook(header: str) -> bytes:
    sheet = "http://schemas.openxmlformats.org/spreadsheetml/2006/main"
    package = "http://schemas.openxmlformats.org/package/2006"
    office = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
    cells = "".join(
        f'<c r="{chr(65+i)}1" t="inlineStr"><is><t>{name}</t></is></c>'
        for i, name in enumerate(header.split(","))
    )
    parts = {
        "[Content_Types].xml": (
            f'<Types xmlns="{package}/content-types">'
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            '<Default Extension="xml" ContentType="application/xml"/>'
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            '</Types>'
        ),
        "_rels/.rels": (
            f'<Relationships xmlns="{package}/relationships"><Relationship Id="rId1" Type="{office}/officeDocument" '
            'Target="xl/workbook.xml"/></Relationships>'
        ),
        "xl/workbook.xml": (
            f'<workbook xmlns="{sheet}" xmlns:r="{office}"><sheets><sheet name="Personnel" sheetId="1" '
            'r:id="rId1"/></sheets></workbook>'
        ),
        "xl/_rels/workbook.xml.rels": (
            f'<Relationships xmlns="{package}/relationships"><Relationship Id="rId1" Type="{office}/worksheet" '
            'Target="worksheets/sheet1.xml"/></Relationships>'
        ),
        "xl/worksheets/sheet1.xml": f'<worksheet xmlns="{sheet}"><sheetData><row r="1">{cells}</row></sheetData></worksheet>',
    }
    # The OOXML standard requires the literal bracketed content-types member.
    return zip_bytes({path: value.encode() for path, value in parts.items()}, ooxml=True)


def payload_file(source: Source, path: str) -> bytes:
    data = source.read(path)
    if path in REVIEWED_INPUTS and sha(data) != REVIEWED_INPUTS[path]:
        raise ReleaseError(f"Input {path!r} changed since review; verify and update the package policy")
    if path in TEMPLATE_HEADERS:
        header = TEMPLATE_HEADERS[path]
        if path.endswith(".xlsx"):
            return empty_workbook(header)
        return b"\xef\xbb\xbf" + (header + "\r\n").encode()
    if path.endswith(".woff2"):
        if not data.startswith(b"wOF2"):
            raise ReleaseError(f"Invalid WOFF2 font {path!r}")
    elif re.search(
        rb"-----BEGIN [A-Z ]*PRIVATE KEY-----|mysql://\S+:\S+@|"
        rb"\b(?:gh[pousr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}|AKIA[A-Z0-9]{16}|sk_live_[A-Za-z0-9]{12,})\b|"
        rb"(?m:^-- (?:MariaDB|MySQL) dump)",
        data,
    ):
        raise ReleaseError(f"Prohibited secret or dump signature in {path!r}")
    return data


def classify_path(path: str, declared: set[str]) -> str:
    if path in PROTECTIONS:
        return "web protection"
    if path in INSTALL:
        return "installation"
    if path == UPGRADE_GUIDE or re.fullmatch(r"database/(?:upgrade|verify)_[^/]+\.sql", path):
        return "upgrade"

    parts = path.lower().split("/")
    if any(part in PRIVATE_ROOTS or PRIVATE_NAME.fullmatch(part) for part in parts):
        return "prohibited"
    if parts[0] == "docs" or re.fullmatch(r"(?:README|CHANGELOG|DEPLOY).*\.md", path):
        return "documentation"
    if parts[0] in DEVELOPMENT_ROOTS or path in {".gitignore", "AGENTS.md"} or re.fullmatch(
        r"MANIFEST_V[0-9_]+_SHA256\.txt", path,
    ):
        return "development"
    if path in declared:
        return "runtime"
    # Every remaining path, including any depth or extension under runtime roots, needs review.
    raise ReleaseError(f"Unclassified runtime or source path {path!r}; review the package policy")


def runtime(source: Source, *, historical=False) -> dict[str, bytes]:
    allowlist = (ROOT / "tools/release/runtime-files.txt").read_text().splitlines()
    check_paths(allowlist)
    declared = set(allowlist)
    for path in allowlist:
        category = classify_path(path, declared)
        if category != "runtime":
            raise ReleaseError(f"Runtime allowlist cannot include {category} path {path!r}")
    runtime_paths = [
        path for path in sorted(source.entries) if classify_path(path, declared) == "runtime"
    ]
    missing = REQUIRED - source.entries.keys()
    if missing:
        raise ReleaseError(f"Missing required runtime file {sorted(missing)[0]!r}")
    files = {path: payload_file(source, path) for path in runtime_paths}
    if not historical:
        check_dependencies(files)
    return files


def check_dependencies(files: dict[str, bytes]) -> None:
    pattern = rb"\b(?:require|include)(?:_once)?\s*\(?\s*(__DIR__|dirname\(__DIR__\))\s*\.\s*['\"](/[^'\"\n]+\.php)['\"]"
    for path, data in files.items():
        if not path.endswith(".php"):
            continue
        for match in re.finditer(pattern, data):
            parent = PurePosixPath(path).parent
            if match[1] != b"__DIR__":
                parent = parent.parent
            dependency = posixpath.normpath(f"{parent}{match[2].decode()}")
            if dependency != "config/config.php" and dependency not in files:
                raise ReleaseError(f"Missing PHP dependency {dependency!r} referenced by {path!r}")


def app_version(source: Source, expected: str | None) -> str:
    versions = re.findall(rb"(?m)^\s*const APP_VERSION\s*=\s*['\"]([0-9.]+)['\"]\s*;", source.read("includes/version.php"))
    if len(versions) != 1 or (expected is not None and versions[0] != expected.encode()):
        raise ReleaseError("Source APP_VERSION does not match the explicitly expected version")
    return versions[0].decode("ascii")


def release_label(version: str) -> str:
    return RC_LABEL if version == PREVIOUS_RC else LABEL


def attendance_migration(source: Source) -> tuple[dict, bytes]:
    if R35_SQL in source.entries:
        return r35_migration(source)
    sql = payload_file(source, ATT001_SQL)
    manifest = payload_file(source, ATT001_MANIFEST)
    plan = json.loads(manifest)
    states = plan.get("schema_sha256", [])
    if (sha(sql) != ATT001_SQL_HASH or plan.get("sql_sha256") != ATT001_SQL_HASH
        or plan.get("label") != LABEL or plan.get("update_base") != OLD_BASE
        or len(states) != 9 or len(set(states)) != 9 or states[-1] != ATT001_TARGET_FINGERPRINT
        or not all(re.fullmatch(r"[a-f0-9]{64}", state) for state in states)):
        raise ReleaseError("Unrecognized ATT-001 migration approval")
    version = app_version(source, None)
    label = release_label(version)
    files = {
        "upgrade_att001.sql": sql,
        "att001-schema.json": manifest,
        "att001_migrate.php": payload_file(source, ATT001_RUNNER),
        "att001_admission.php": payload_file(source, "tools/att001_admission.php"),
        **{Path(path).name: payload_file(source,path) for path in (
            "includes/att001_schema.php","includes/recovery_maintenance.php","includes/export_temp_files.php",
            "includes/data_transfer.php","includes/csv_export.php",
        )},
        "runtime-sha256.json": json_bytes({path: sha(data) for path,data in runtime(source).items()}),
        "ATTENDANCE_HISTORY_ADMIN_FA.md": payload_file(source, ATT001_GUIDE),
        "TEST-BUILD.txt": (label + "\n").encode(),
    }
    if version == PREVIOUS_RC:
        base = Source(OLD_BASE)
        files["source-runtime-sha256.json"] = json_bytes({path: sha(base.read(path)) for path in runtime(base, historical=True)})
    artifact = (f"school-attendance-{version}-MIGRATION.zip"
                if version == PREVIOUS_RC and git("cat-file", "-t", source.tree).strip() == b"commit" else ATT001_ARTIFACT)
    return seal_migration(source, files, OLD_BASE, version, label, states, sql, manifest, artifact)


def r35_migration(source: Source) -> tuple[dict, bytes]:
    base = Source(R35_BASE)
    sql = payload_file(source, R35_SQL)
    if sha(sql) != R35_SQL_HASH or sha(source.read(SCHEMA)) != R35_SCHEMA:
        raise ReleaseError("Unapproved R3.5 schema or DDL")
    before = runtime(base, historical=True)
    after = runtime(source)
    if before.keys() - after.keys() or set(after) != set((ROOT / "tools/release/runtime-files.txt").read_text().splitlines()):
        raise ReleaseError("Incomplete R3.5 runtime inventory")
    files = {
        Path(path).name: payload_file(source, path)
        for path in (R35_SQL, R35_GUIDE, "docs/RECOVERY_7.13.0_FA.md", "tools/att_r35_host.php", ATT001_RUNNER, "tools/att_r31_migrate.php", "tools/att_r35_migrate.php",
                     "includes/att001_schema.php", "includes/recovery_maintenance.php", "includes/export_temp_files.php",
                     "includes/data_transfer.php", "includes/csv_export.php", "includes/jalali_calendar.php",
                     "includes/attendance_history.php", "includes/schedule_helpers.php", "includes/attendance_history_access.php")
    }
    for prefix, inventory in (("source-", before), ("", after)):
        files[prefix+"runtime-sha256.json"] = json_bytes({name: sha(data) for name, data in inventory.items()})
    files["source-81.sql"] = payload_file(base, SCHEMA)
    if sha(files["source-81.sql"]) != ATT001_TARGET_SCHEMA:
        raise ReleaseError("Wrong recovery source")
    files["RELEASE-CANDIDATE.txt"] = (RC_LABEL + "\n").encode()
    return seal_migration(source, files, R35_BASE, app_version(source, RC_VERSION), RC_LABEL,
                          [ATT001_TARGET_FINGERPRINT, R35_TARGET], sql, files["att_r31_migrate.php"], R35_ARCHIVE)


def seal_migration(source, files, update_base, version, label, states, sql, manifest, artifact):
    is_commit = git("cat-file", "-t", source.tree).strip() == b"commit"
    source_tree = git("rev-parse", f"{source.tree}^{{tree}}").decode().strip()
    identity = {
        "label": label, "format_version": FORMAT, "package_type": "MIGRATION",
        "application_version": version,
        "source_kind": "git-commit" if is_commit else "candidate-tree",
        "source_commit": source.tree if is_commit else None, "source_tree": source_tree,
        "update_base_commit": update_base, "sql_sha256": sha(sql),
        "source_schema_sha256": states[0], "target_schema_sha256": states[-1],
    }
    files["RELEASE-METADATA.json"] = json_bytes(identity)
    files["PACKAGE-MANIFEST.json"] = json_bytes({
        "format_version": FORMAT, "label": label,
        "files": {path: {"sha256": sha(data), "size_bytes": len(data)} for path, data in files.items()},
    })
    data = zip_bytes(files)
    verify_archive(data, files)
    return {
        "artifact": artifact,
        "archive_sha256": sha(data),
        "source_commit": identity["source_commit"], "source_tree": source_tree,
        "sql_sha256": sha(sql), "metadata_sha256": sha(manifest),
        "source_schema_sha256": states[0], "target_schema_sha256": states[-1],
        "update_base_commit": update_base, "required_before_runtime_activation": True,
    }, data


def migration_policy(source: Source, base: Source, base_commit: str) -> str:
    def migrations(item):
        return {p: entry for p, entry in item.entries.items() if p.startswith("database/") and p.endswith(".sql") and p != SCHEMA}
    current, previous = migrations(source), migrations(base)
    new_hash, old_hash = sha(source.read(SCHEMA)), sha(base.read(SCHEMA))
    if R35_SQL in current:
        if (base_commit != R35_BASE or old_hash != ATT001_TARGET_SCHEMA or new_hash != R35_SCHEMA
                or {p: e for p, e in current.items() if p != R35_SQL} != previous):
            raise ReleaseError("R3.5 requires the exact 81-table release and only the approved DDL")
        return "r35-separate-required-migration"
    if (base_commit == OLD_BASE and old_hash == OLD_SCHEMA_HASH and new_hash == ATT001_TARGET_SCHEMA
        and ATT001_SQL in current and {p: e for p, e in current.items() if p != ATT001_SQL} == previous):
        attendance_migration(source)
        return "att001-separate-required-migration"
    if current != previous:
        raise ReleaseError("Changed migration inventory requires explicit owner review")
    # Keep every accepted upgrade file outside the UPDATE, even for the verified historical source.
    if new_hash == old_hash:
        return "unchanged-schema"
    if base_commit == OLD_BASE and old_hash == OLD_SCHEMA_HASH and new_hash == SCHEMA_HASH:
        return "historical-base-with-completed-7.11.4.4-migrations"
    raise ReleaseError("Changed schema requires explicit owner review")


def check_guide_links(files: dict[str, bytes], guide: str) -> None:
    for link in re.findall(r"\[[^\]\n]+\]\(([^\s)]+)\)", files[guide].decode("utf-8")):
        destination = urlsplit(link)
        if destination.scheme or destination.netloc or not destination.path:
            continue
        path = posixpath.normpath(posixpath.join(posixpath.dirname(guide), unquote(destination.path)))
        if path not in files:
            raise ReleaseError(f"Packaged guide {guide!r} references missing member {path!r}")


def package(args) -> tuple[dict, dict[str, bytes]]:
    commit = revision(args.source, "commit")
    tree = args.candidate_tree
    if tree:
        tree = revision(tree, "tree")
    source = Source(tree or commit)
    version = app_version(source, args.expect_version)
    r35 = R35_SQL in source.entries
    label = RC_LABEL if r35 else release_label(version)
    current = runtime(source)
    if version == RC_VERSION and not r35:
        raise ReleaseError("Missing required 7.13.0 migration")
    if r35:
        if version != RC_VERSION or sha(source.read(SCHEMA)) != R35_SCHEMA or sha(source.read(R35_SQL)) != R35_SQL_HASH:
            raise ReleaseError("R3.5 requires approved schema and version")
        if set(current) != set((ROOT / "tools/release/runtime-files.txt").read_text().splitlines()):
            raise ReleaseError("Missing R3.5 runtime member")
    base_commit = None
    obsolete = []
    review_protections = []
    if args.type == "full":
        if args.base:
            raise ReleaseError("FULL does not accept an update base")
        for path in sorted(PROTECTIONS | INSTALL):
            current[path] = payload_file(source, path)
        for path in PROTECTIONS:
            if b"Require all denied" not in current[path]:
                raise ReleaseError(f"Missing Apache deny rule in {path!r}")
        if re.search(rb"(?im)^\s*(USE|DROP DATABASE|CREATE DATABASE)\s", current[SCHEMA]):
            raise ReleaseError("Fresh schema must target only the caller's empty database")
        check_dependencies(current)
        migration = "fresh-schema-only"
    else:
        if not args.base:
            raise ReleaseError("UPDATE requires an explicit base commit")
        base_commit = revision(args.base, "commit")
        git("merge-base", "--is-ancestor", base_commit, commit)
        if base_commit == commit and not tree:
            raise ReleaseError("UPDATE base and target are identical")
        base = Source(base_commit)
        migration = migration_policy(source, base, base_commit)
        base_version = "7.11.4.4" if version == PREVIOUS_RC and migration == "att001-separate-required-migration" else version
        app_version(base, PREVIOUS_RC if r35 else base_version)
        previous = runtime(base, historical=True)
        if base_commit == OLD_BASE:
            previous.update({path: base.read(path) for path in TEMPLATE_HEADERS})
        obsolete = sorted(previous.keys() - current.keys())
        current = {path: data for path, data in current.items() if previous.get(path) != data}
        review_protections = sorted(path for path in PROTECTIONS if source.entries.get(path) != base.entries.get(path))
        if r35:
            current[UPGRADE_GUIDE] = payload_file(source, R35_GUIDE)
        elif UPGRADE_GUIDE in source.entries:
            current[UPGRADE_GUIDE] = payload_file(source, UPGRADE_GUIDE)

    if "includes/finance_approval_policy.php" in source.entries:
        current[FINANCE_GUIDE] = payload_file(source, FINANCE_GUIDE)
        check_guide_links(current, FINANCE_GUIDE)

    if ATT001_SQL in source.entries:
        current.update({path: payload_file(source,path) for path in (ATT001_GUIDE, ATT001_TEACHER_GUIDE)})
    if r35:
        for guide in (R35_GUIDE, "docs/ATTENDANCE_HISTORY_LIFECYCLE_FA.md", "docs/RECOVERY_7.13.0_FA.md",
                      "docs/OWNER_CHECKLIST_7.13.0_FA.md", "docs/RELEASE_NOTES_7.13.0_FA.md"):
            current[guide] = payload_file(source, guide)
        check_guide_links(current, ATT001_GUIDE)
    elif version == PREVIOUS_RC:
        current.update({path: payload_file(source, path) for path in RC_GUIDES})

    if "includes/recovery_maintenance.php" in source.entries or RECOVERY_GUIDES & source.entries.keys():
        guide = "docs/INSTALL_FA.md" if args.type == "full" else UPGRADE_GUIDE
        for path in sorted(RECOVERY_GUIDES | {guide}):
            if path not in current:
                current[path] = payload_file(source, path)
        for path in sorted(RECOVERY_GUIDES | {guide}):
            check_guide_links(current, path)

    metadata = {
        "format_version": FORMAT, "label": label, "package_type": args.type.upper(),
        "application_version": version, "source_kind": "candidate-tree" if tree else "git-commit",
        "source_commit": None if tree else commit, "candidate_parent_commit": commit if tree else None,
        "source_tree": tree or git("rev-parse", f"{commit}^{{tree}}").decode().strip(),
        "source_inventory_sha256": sha(json_bytes(source.entries)),
        "update_base_commit": base_commit, "migration_policy": migration, "obsolete_runtime_files": obsolete,
        "protection_files_requiring_manual_review": review_protections,
        "deployed_source_provenance": "UNVERIFIED" if base_commit else None,
        "excluded_operational_paths": ["config/config.php", "uploads/", "logs/", "backups/"],
        "template_policy": "column-headers-only", "file_mode": "0644",
    }
    if r35:
        metadata.update(source_schema_sha256=ATT001_TARGET_FINGERPRINT if base_commit else None,
                        target_schema_sha256=R35_TARGET, target_tables=83)
        if base_commit:
            metadata["required_migration"], _ = r35_migration(source)
    elif ATT001_SQL in source.entries:
        if sha(source.read(SCHEMA)) != ATT001_TARGET_SCHEMA:
            raise ReleaseError("Unrecognized ATT-001 target schema")
        if args.type == "update":
            metadata["required_migration"], _ = attendance_migration(source)
        if version == PREVIOUS_RC:
            states = json.loads(source.read(ATT001_MANIFEST))["schema_sha256"]
            metadata.update(source_schema_sha256=states[0], target_schema_sha256=states[-1],
                            historical_update_base_commit=OLD_BASE)
    if r35:
        for path in current:
            if path.startswith("docs/"):
                check_guide_links(current, path)
    current["RELEASE-METADATA.json"] = json_bytes(metadata)
    current["RELEASE-CANDIDATE.txt" if r35 else "TEST-BUILD.txt"] = (
        f"{label}\n\nPackage type: {args.type.upper()}\n"
        "Read RELEASE-METADATA.json and follow the installation or upgrade guide for synthetic staging only.\n"
        "Verify the archive SHA256 before extracting. Review obsolete files separately; do not delete them automatically.\n"
    ).encode()
    manifest = {path: {"sha256": sha(data), "size_bytes": len(data)} for path, data in sorted(current.items())}
    current["PACKAGE-MANIFEST.json"] = json_bytes({"format_version": FORMAT, "label": label, "files": manifest})
    check_paths(current)
    return metadata, current


def verify_archive(data: bytes, expected: dict[str, bytes], expected_sha256: str | None = None) -> dict[str, bytes]:
    if len(data) > TOTAL_LIMIT:
        raise ReleaseError("Archive exceeds the validation limit")
    if expected_sha256 is not None:
        if not re.fullmatch(r"[a-fA-F0-9]{64}", expected_sha256):
            raise ReleaseError("Expected archive SHA256 must be a 64-digit hexadecimal digest")
        if sha(data) != expected_sha256.lower():
            raise ReleaseError("Archive SHA256 differs from the independently supplied expected digest")
    with zipfile.ZipFile(io.BytesIO(data)) as archive:
        if archive.comment:
            raise ReleaseError("Unexpected ZIP comment")
        infos = archive.infolist()
        names = [entry.orig_filename for entry in infos]
        check_paths(names)
        if names != sorted(expected):
            raise ReleaseError("Archive inventory or ordering differs from the approved package")
        if sum(entry.file_size for entry in infos) > TOTAL_LIMIT:
            raise ReleaseError("Extracted size exceeds the validation limit")
        for entry in infos:
            if (
                entry.orig_filename != entry.filename or entry.is_dir() or entry.date_time != STAMP
                or entry.create_system != 3 or entry.external_attr != MODE << 16
                or entry.compress_type != zipfile.ZIP_DEFLATED or entry.file_size > LIMIT
                or entry.extra or entry.comment or entry.flag_bits
            ):
                raise ReleaseError(f"Unexpected ZIP member metadata for {entry.filename!r}")
        actual = {name: archive.read(name) for name in names}  # Reading each member verifies its CRC.
    manifest = json.loads(actual["PACKAGE-MANIFEST.json"])
    fingerprints = {p: {"sha256": sha(b), "size_bytes": len(b)} for p, b in actual.items() if p != "PACKAGE-MANIFEST.json"}
    label = json.loads(expected["RELEASE-METADATA.json"])["label"]
    if manifest != {"format_version": FORMAT, "label": label, "files": fingerprints}:
        raise ReleaseError("Package manifest is incomplete or a member checksum differs")
    if actual != expected:
        raise ReleaseError("Archive bytes differ from the approved revision inventory")
    # ZipFile accepts some bytes outside member data and ignores some header fields.
    # Compare the complete canonical encoding, including both headers and the end record.
    if data != zip_bytes(expected):
        raise ReleaseError("Unexpected ZIP bytes or metadata; archive differs from the complete canonical ZIP")
    return actual


def new_directory(path: Path) -> Path:
    path = Path(os.path.abspath(path))
    if path.parent.resolve() != path.parent or path == ROOT or ROOT in path.parents:
        raise ReleaseError("Output must be outside the checkout with a real, existing parent directory")
    path.mkdir(mode=0o700, exist_ok=False)
    return path


def write_extracted(path: Path, files: dict[str, bytes]) -> None:
    destination = new_directory(path)
    for name, data in files.items():
        target = destination / name
        target.parent.mkdir(parents=True, exist_ok=True)
        with target.open("xb") as handle:
            handle.write(data)
        target.chmod(0o644)


def main() -> int:
    cli = argparse.ArgumentParser(description=__doc__)
    cli.set_defaults(expected_sha256=None)
    commands = cli.add_subparsers(dest="command", required=True)
    for action in ("inventory", "build", "validate"):
        parser = commands.add_parser(action)
        parser.add_argument("--type", choices=("full", "update"), required=True)
        parser.add_argument("--source", required=True, help="Full commit SHA, or parent commit for candidate")
        parser.add_argument("--base", help="Full update-base commit SHA")
        parser.add_argument("--candidate-tree", help="Tree SHA from an explicitly isolated candidate index")
        parser.add_argument("--expect-version", required=True)
        if action == "build":
            parser.add_argument("--output-dir", required=True, type=Path)
        elif action == "validate":
            parser.add_argument("--archive", required=True, type=Path)
            parser.add_argument("--expected-sha256", help="Trusted expected SHA256 for the complete ZIP")
            parser.add_argument("--extract-to", type=Path, help="Extract verified bytes to a new directory")
    args = cli.parse_args()
    try:
        metadata, files = package(args)
        result = {"metadata": metadata, "file_count": len(files), "inventory": sorted(files)}
        if args.command == "inventory":
            print(json_bytes(result).decode(), end="")
            return 0
        if args.command == "build":
            data = zip_bytes(files)
        else:
            if args.archive.stat().st_size > TOTAL_LIMIT:
                raise ReleaseError("Archive exceeds the validation limit")
            data = args.archive.read_bytes()
        extracted = verify_archive(data, files, args.expected_sha256)
        result.update(
            archive_sha256=sha(data), archive_size_bytes=len(data), validated=True,
            build_environment={"python": sys.version.split()[0], "zlib": zlib.ZLIB_RUNTIME_VERSION, "deflate_level": 9},
        )
        if args.command == "build":
            identity = ("candidate-" + args.candidate_tree[:12]) if args.candidate_tree else ("commit-" + args.source[:12])
            name = f"school-attendance-{args.expect_version}-TEST-BUILD-{identity}-{args.type.upper()}.zip"
            if args.expect_version == RC_VERSION:
                name = f"school-attendance-{RC_VERSION}-RC-{args.type.upper()}.zip"
            elif metadata["label"] == RC_LABEL and not args.candidate_tree:
                name = f"school-attendance-{args.expect_version}-{args.type.upper()}.zip"
            target = new_directory(args.output_dir)
            outputs = {
                name: data, name + ".sha256": f"{sha(data)}  {name}\n".encode(),
                "PACKAGE-MANIFEST.json": files["PACKAGE-MANIFEST.json"],
                "RELEASE-METADATA.json": files["RELEASE-METADATA.json"],
                "VALIDATION.json": json_bytes(dict(result, archive_name=name)),
            }
            if "required_migration" in metadata:
                migration, artifact = attendance_migration(Source(args.candidate_tree or args.source))
                migration_name = migration["artifact"]
                outputs[migration_name] = artifact
                outputs[migration_name + ".sha256"] = f"{migration['archive_sha256']}  {migration_name}\n".encode()
                result["migration_archive"] = str(target / migration_name)
            for path, content in outputs.items():
                with (target / path).open("xb") as handle:
                    handle.write(content)
            result["archive"] = str(target / name)
        elif args.extract_to:
            write_extracted(args.extract_to, extracted)
        print(json_bytes(result).decode(), end="")
        return 0
    except (OSError, ValueError, zipfile.BadZipFile, zipfile.LargeZipFile, RuntimeError) as error:
        print(f"Release build refused: {error}", file=sys.stderr)
        return 2


if __name__ == "__main__":
    sys.exit(main())
