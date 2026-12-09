"""Release packaging against isolated Git fixtures, with no external packages."""
from contextlib import redirect_stderr, redirect_stdout
import io
import json
from pathlib import Path
import subprocess
import sys
import tempfile
from unittest import TestCase, main
from unittest.mock import patch
import warnings
import zipfile

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "tools"))
import build_release as release


class Packaging(TestCase):
    @classmethod
    def setUpClass(cls):
        cls.fixture_directory = tempfile.TemporaryDirectory(prefix="release-qa-")
        cls.addClassCleanup(cls.fixture_directory.cleanup)
        cls.work = Path(cls.fixture_directory.name)
        cls.repo = cls.work / "source"
        cls.repo.mkdir()
        cls.patch_root = patch.object(release, "ROOT", cls.repo)
        cls.patch_root.start()
        cls.addClassCleanup(cls.patch_root.stop)
        cls.git("init", "-q")
        cls.git("config", "user.name", "Synthetic Fixture")
        cls.git("config", "user.email", "fixture@example.test")
        files = release.REQUIRED | release.PROTECTIONS | release.INSTALL | {"admin/obsolete.php", "admin/new.php"}
        for path in files:
            if path in release.PROTECTIONS:
                content = b"Require all denied\n"
            elif path.endswith(".woff2"):
                content = b"wOF2 synthetic bytes"
            elif path.endswith(".php"):
                content = b"<?php\nconst APP_VERSION = '7.11.4.4';\n" if path == "includes/version.php" else b"<?php echo 'fixture';\n"
            else:
                content = b"fixture\n"
            if path != "admin/new.php":
                cls.put(path, content)
        cls.put(release.SCHEMA, b"CREATE TABLE users (id INT);\n")
        cls.put("tools/release/runtime-files.txt", "\n".join(sorted(release.REQUIRED | {"admin/obsolete.php", "admin/new.php"})).encode())
        cls.patch_inputs = patch.object(release, "REVIEWED_INPUTS", {
            path: release.sha((cls.repo / path).read_bytes()) for path in release.REVIEWED_INPUTS
        })
        cls.patch_inputs.start()
        cls.addClassCleanup(cls.patch_inputs.stop)
        cls.git("add", "--all")
        cls.git("commit", "-qm", "Synthetic base")
        cls.base = cls.git("rev-parse", "HEAD")
        cls.put("admin/new.php", b"<?php echo 'new synthetic route';\n")
        cls.put("login.php", b"<?php require __DIR__ . '/includes/app.php';\n")
        cls.put("docs/UPGRADE_FA.md", b"fixture upgrade documentation\n")
        cls.put("tests/development.txt", b"excluded test fixture\n")
        cls.put("config/config.php", b"synthetic configuration sentinel\n")
        cls.put("uploads/fixture.txt", b"synthetic retained upload\n")
        cls.put(".env", b"synthetic environment sentinel\n")
        cls.put("logs/fixture.log", b"synthetic log\n")
        (cls.repo / "admin/obsolete.php").unlink()
        cls.git("add", "--all")
        cls.git("commit", "-qm", "Synthetic target")
        cls.target = cls.git("rev-parse", "HEAD")
        cls.put("student/untracked.php", b"<?php echo 'untracked';\n")
        cls.put("login.php", b"<?php echo 'working tree only';\n")

    @classmethod
    def put(cls, name, data):
        path = cls.repo / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_bytes(data)

    @classmethod
    def git(cls, *args, data=None):
        return subprocess.check_output(["git", "-C", str(cls.repo), *args], input=data, stderr=subprocess.PIPE).decode().strip()

    def temporary(self):
        directory = tempfile.TemporaryDirectory(dir=self.work)
        self.addCleanup(directory.cleanup)
        return Path(directory.name)

    def cli(self, action, package_type="full", *, source=None, base=None, version="7.11.4.4", extra=()):
        args = ["build_release.py", action, "--type", package_type, "--source", source or self.target, "--expect-version", version]
        if base:
            args += ["--base", base]
        args += list(extra)
        stdout, stderr = io.StringIO(), io.StringIO()
        with patch.object(sys, "argv", args), redirect_stdout(stdout), redirect_stderr(stderr):
            code = release.main()
        return code, json.loads(stdout.getvalue()) if stdout.getvalue() else None, stderr.getvalue()

    def build(self, package_type="full", *, tree=None):
        directory = self.temporary() / "bundle"
        extra = ("--output-dir", str(directory))
        if tree:
            extra += ("--candidate-tree", tree)
        code, result, error = self.cli("build", package_type, base=self.base if package_type == "update" else None,
                                       extra=extra)
        self.assertEqual(code, 0, error)
        return Path(result["archive"]), result

    def candidate(self, mode, path, value, *additional):
        index = self.temporary() / "index"
        with patch.dict("os.environ", {"GIT_INDEX_FILE": str(index)}):
            self.git("read-tree", self.target)
            for mode, path, value in ((mode, path, value), *additional):
                if value is None:
                    self.git("update-index", "--force-remove", path)
                else:
                    oid = self.git("hash-object", "-w", "--stdin", data=value)
                    self.git("update-index", "--add", "--cacheinfo", f"{mode},{oid},{path}")
            return self.git("write-tree")

    def test_full_and_extraction(self):
        path, report = self.build()
        destination = self.temporary() / "extract"
        code, validated, error = self.cli("validate", extra=("--archive", str(path), "--extract-to", str(destination)))
        self.assertEqual(code, 0, error)
        names = {p.relative_to(destination).as_posix() for p in destination.rglob("*") if p.is_file()}
        self.assertEqual(names, set(report["inventory"]))
        self.assertTrue((release.REQUIRED | release.PROTECTIONS | release.INSTALL) <= names)
        self.assertEqual((destination / "login.php").read_bytes(), b"<?php require __DIR__ . '/includes/app.php';\n")
        for excluded in ("tests/development.txt", "config/config.php", ".env", "logs/fixture.log",
                         "uploads/fixture.txt", "student/untracked.php", "tools/release/runtime-files.txt"):
            self.assertNotIn(excluded, names)
        self.assertEqual((destination / "templates/teachers.csv").read_bytes().count(b"\n"), 1)
        self.assertEqual(report["archive_sha256"], validated["archive_sha256"])

    def test_update_and_preservation(self):
        path, report = self.build("update")
        with zipfile.ZipFile(path) as archive:
            members = set(archive.namelist())
            self.assertTrue({"admin/new.php", "login.php", "docs/UPGRADE_FA.md"} <= members)
            self.assertFalse(members & (release.PROTECTIONS | release.INSTALL | {"config/config.php", "uploads/fixture.txt"}))
            self.assertEqual(report["metadata"]["obsolete_runtime_files"], ["admin/obsolete.php"])
            installed = release.runtime(release.Source(self.base), historical=True)
            sentinels = {
                "config/config.php": b"private synthetic configuration",
                "uploads/fixture.txt": b"synthetic upload",
                ".htaccess": b"host-specific rules",
            }
            installed.update(sentinels)
            for name in archive.namelist():
                installed[name] = archive.read(name)
        for name, value in release.runtime(release.Source(self.target)).items():
            self.assertEqual(installed[name], value, name)
        for name, value in sentinels.items():
            self.assertEqual(installed[name], value)
        self.assertIn("admin/obsolete.php", installed)

    def test_finance_policy_doc_in_full_and_update(self):
        service = "includes/finance_approval_policy.php"
        allowlist = self.repo / "tools/release/runtime-files.txt"
        original = allowlist.read_bytes()
        self.addCleanup(allowlist.write_bytes, original)
        allowlist.write_bytes(original + b"\n" + service.encode() + b"\n")
        missing = self.candidate("100644", service, b"<?php // synthetic policy service\n")
        code, _, error = self.cli("inventory", extra=("--candidate-tree", missing))
        self.assertEqual(code, 2)
        self.assertIn(release.FINANCE_GUIDE, error)
        guide = "# سیاست مالی آزمایشی\n".encode()
        tree = self.candidate("100644", service, b"<?php // synthetic policy service\n", ("100644", release.FINANCE_GUIDE, guide))
        for kind in ("full", "update"):
            archive, report = self.build(kind, tree=tree)
            self.assertIn(release.FINANCE_GUIDE, report["inventory"])
            with zipfile.ZipFile(archive) as bundle:
                self.assertEqual(bundle.read(release.FINANCE_GUIDE), guide)

    def test_required_recovery_guides_in_full_and_update(self):
        backup = "docs/BACKUP_RESTORE_FA.md"
        disaster = "docs/DISASTER_RECOVERY_FA.md"
        backup_contents = b"[Disaster recovery](DISASTER_RECOVERY_FA.md)\n"
        disaster_contents = b"[Backup and recovery](BACKUP_RESTORE_FA.md)\n"
        setup = (
            ("100644", "docs/INSTALL_FA.md", b"[Backup](BACKUP_RESTORE_FA.md)\n"),
            ("100644", "docs/UPGRADE_FA.md", b"[Disaster recovery](DISASTER_RECOVERY_FA.md)\n"),
        )
        tree = self.candidate("100644", backup, backup_contents, ("100644", disaster, disaster_contents), *setup)
        for kind in ("full", "update"):
            archive, _ = self.build(kind, tree=tree)
            with zipfile.ZipFile(archive) as bundle:
                self.assertIn(backup, bundle.namelist(), "required backup guide missing from actual ZIP")
                self.assertIn(disaster, bundle.namelist(), "required disaster guide missing from actual ZIP")
                files = {path: bundle.read(path) for path in bundle.namelist()}
            manifest = json.loads(files["PACKAGE-MANIFEST.json"])["files"]
            for name, content in ((backup, backup_contents), (disaster, disaster_contents)):
                self.assertEqual(files[name], content)
                self.assertEqual(manifest[name]["sha256"], release.sha(content))
                incomplete = self.temporary() / "missing-guide.zip"
                incomplete.write_bytes(release.zip_bytes({path: value for path, value in files.items() if path != name}))
                code, _, error = self.cli("validate", kind, base=self.base if kind == "update" else None,
                    extra=("--candidate-tree", tree, "--archive", str(incomplete)))
                self.assertEqual(code, 2)
                self.assertIn("Archive inventory", error)
            for remaining, content, omitted in ((backup, backup_contents, disaster), (disaster, disaster_contents, backup)):
                missing_tree = self.candidate("100644", remaining, content, *setup)
                code, _, error = self.cli("inventory", kind, base=self.base if kind == "update" else None,
                    extra=("--candidate-tree", missing_tree))
                self.assertEqual(code, 2)
                self.assertIn(omitted, error)
            broken = self.candidate("100644", backup, b"[Missing](MISSING.md)\n",
                                    ("100644", disaster, disaster_contents), *setup)
            code, _, error = self.cli("inventory", kind, base=self.base if kind == "update" else None,
                extra=("--candidate-tree", broken))
            self.assertEqual(code, 2)
            self.assertIn("docs/MISSING.md", error)

    def test_invalid_revisions_and_version(self):
        for kwargs in ({"source": "HEAD"}, {"source": "f" * 40}, {"version": "7.12.0"}):
            self.assertEqual(self.cli("inventory", **kwargs)[0], 2)
        self.assertEqual(self.cli("inventory", "update", base="f" * 40)[0], 2)
        self.assertEqual(self.cli("inventory", "update")[0], 2)
        self.assertEqual(self.cli("inventory", "update", source=self.base, base=self.target)[0], 2)

    def test_output_protection_and_reproducibility(self):
        for kind in ("full", "update"):
            with self.subTest(kind=kind):
                first, _ = self.build(kind)
                second, _ = self.build(kind)
                self.assertEqual(first.read_bytes(), second.read_bytes())
                code, _, _ = self.cli("build", kind, base=self.base if kind == "update" else None,
                                      extra=("--output-dir", str(first.parent)))
                self.assertEqual(code, 2)
                self.assertEqual(first.read_bytes(), second.read_bytes())

    def test_complete_archive_encoding_and_external_sha256(self):
        path, report = self.build()
        code, _, error = self.cli("validate", extra=(
            "--archive", str(path), "--expected-sha256", report["archive_sha256"],
        ))
        self.assertEqual(code, 0, error)
        code, _, error = self.cli("validate", extra=(
            "--archive", str(path), "--expected-sha256", "0" * 64,
        ))
        self.assertEqual(code, 2)
        self.assertIn("independently supplied expected digest", error)

        data = path.read_bytes()
        self.assertEqual(data[:4], b"PK\x03\x04")
        # Change only the first local header's DOS timestamp, leaving the central directory intact.
        local_metadata = data[:10] + b"\x01" + data[11:]
        for case, modified in (
            ("trailing bytes", data + b"synthetic padding"),
            ("leading bytes", b"synthetic padding" + data),
            ("local metadata", local_metadata),
        ):
            with self.subTest(case=case):
                copy = self.temporary() / "mutated.zip"
                copy.write_bytes(modified)
                code, _, error = self.cli("validate", extra=("--archive", str(copy)))
                self.assertEqual(code, 2)
                self.assertIn("complete canonical ZIP", error)

    def test_unclassified_nested_runtime_refused_by_build_and_validate(self):
        path = "includes/modules/nested.php"
        archive, _ = self.build()
        for additional in ((), (
            ("100644", "index.php", b"<?php $module = __DIR__ . '/includes/modules/nested.php'; require $module;"),
        )):
            with self.subTest(referenced=bool(additional)):
                tree = self.candidate("100644", path, b"<?php return true;", *additional)
                for kind in ("full", "update"):
                    destination = self.temporary() / "bundle"
                    code, _, error = self.cli(
                        "build", kind, base=self.base if kind == "update" else None,
                        extra=("--candidate-tree", tree, "--output-dir", str(destination)),
                    )
                    self.assertEqual(code, 2)
                    self.assertIn(f"Unclassified runtime or source path {path!r}", error)
                    self.assertFalse(destination.exists())
                code, _, error = self.cli("validate", extra=("--candidate-tree", tree, "--archive", str(archive)))
                self.assertEqual(code, 2)
                self.assertIn(path, error)

    def test_approved_nested_runtime_and_excluded_classes(self):
        path = "includes/modules/nested.php"
        prohibited = "includes/modules/.env"
        development = "tests/fixtures/nested.php"
        content = b"<?php return 'approved synthetic module';"
        tree = self.candidate("100644", path, content,
                              ("100644", prohibited, b"synthetic sensitive sentinel"),
                              ("100644", development, b"<?php return 'development only';"),
                              ("100644", "index.php", b"<?php require __DIR__ . '/includes/modules/nested.php';"))
        allowlist = self.repo / "tools/release/runtime-files.txt"
        original = allowlist.read_text()
        self.addCleanup(allowlist.write_text, original)
        allowlist.write_text(original + f"\n{path}\n")
        for kind in ("full", "update"):
            archive, _ = self.build(kind, tree=tree)
            with zipfile.ZipFile(archive) as bundle:
                self.assertEqual(bundle.read(path), content)
                self.assertNotIn(prohibited, bundle.namelist())
                self.assertNotIn(development, bundle.namelist())
        for blocked_path, category in ((prohibited, "prohibited"), (development, "development")):
            allowlist.write_text(original + f"\n{path}\n{blocked_path}\n")
            code, _, error = self.cli("inventory", extra=("--candidate-tree", tree))
            self.assertEqual(code, 2)
            self.assertIn(f"cannot include {category} path {blocked_path!r}", error)

    def test_candidate_metadata_and_missing_runtime(self):
        tree = self.candidate("100644", "index.php", b"<?php echo 'isolated';")
        code, result, error = self.cli("inventory", extra=("--candidate-tree", tree))
        self.assertEqual(code, 0, error)
        meta = result["metadata"]
        self.assertEqual(meta["source_kind"], "candidate-tree")
        self.assertIsNone(meta["source_commit"])
        self.assertEqual(meta["candidate_parent_commit"], self.target)
        self.assertEqual(meta["source_tree"], tree)
        self.assertEqual(len(meta["source_inventory_sha256"]), 64)
        for missing in ("index.php", "includes/.htaccess", "assets/fonts/vazirmatn-bold.woff2"):
            tree = self.candidate("100644", missing, None)
            self.assertEqual(self.cli("inventory", extra=("--candidate-tree", tree))[0], 2)

    def test_sensitive_data_symlink_and_migrations(self):
        for mode, name, data in (
            ("100644", "login.php", b"<?php /* ghp_" + b"A" * 32 + b" */"),
            ("100644", "config/config.example.php", b"<?php return ['db_pass'=>'synthetic'];"),
            ("120000", "login.php", b"config/config.php"),
        ):
            tree = self.candidate(mode, name, data)
            self.assertEqual(self.cli("inventory", extra=("--candidate-tree", tree))[0], 2)
        tree = self.candidate("100644", release.SCHEMA, b"CREATE TABLE modified (id INT);")
        self.assertEqual(self.cli("inventory", "update", base=self.base, extra=("--candidate-tree", tree))[0], 2)

    def test_unsafe_duplicate_and_case_colliding_members(self):
        path, _ = self.build()
        for bad in ("../escape.php", "/absolute.php", r"dir\escape", "LOGIN.php", "login.php", "CON.txt", "assets"):
            with self.subTest(bad=bad):
                copy = self.temporary() / "mutated.zip"
                copy.write_bytes(path.read_bytes())
                with warnings.catch_warnings(), zipfile.ZipFile(copy, "a") as archive:
                    warnings.simplefilter("ignore", UserWarning)
                    archive.writestr(bad, b"synthetic")
                self.assertEqual(self.cli("validate", extra=("--archive", str(copy)))[0], 2)

    def test_archive_symlink_mode_and_corrupt_zip(self):
        path, _ = self.build()
        copy = self.temporary() / "mutated.zip"
        with zipfile.ZipFile(path) as original, zipfile.ZipFile(copy, "w") as archive:
            for info in original.infolist():
                data = original.read(info)
                if info.filename == "index.php":
                    info.external_attr = 0o120777 << 16
                archive.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED)
        self.assertEqual(self.cli("validate", extra=("--archive", str(copy)))[0], 2)
        copy.write_bytes(path.read_bytes()[:-30])
        self.assertEqual(self.cli("validate", extra=("--archive", str(copy)))[0], 2)

    def test_manifest_and_modified_members(self):
        path, _ = self.build()
        with zipfile.ZipFile(path) as archive:
            original = {name: archive.read(name) for name in archive.namelist()}
        manifest = json.loads(original["PACKAGE-MANIFEST.json"])
        for files in (
            dict(original, **{"PACKAGE-MANIFEST.json": release.json_bytes({"format_version": 1, "files": {}})}),
            dict(original, **{"login.php": b"modified and no matching manifest"}),
        ):
            copy = self.temporary() / "mutated.zip"
            copy.write_bytes(release.zip_bytes(files))
            self.assertEqual(self.cli("validate", extra=("--archive", str(copy)))[0], 2)
        original["login.php"] = b"modified with internally consistent manifest"
        manifest["files"]["login.php"] = {"size_bytes": len(original["login.php"]), "sha256": release.sha(original["login.php"])}
        original["PACKAGE-MANIFEST.json"] = release.json_bytes(manifest)
        copy = self.temporary() / "rewritten.zip"
        copy.write_bytes(release.zip_bytes(original))
        self.assertEqual(self.cli("validate", extra=("--archive", str(copy)))[0], 2)


if __name__ == "__main__":
    main(verbosity=2)
