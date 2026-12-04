#!/usr/bin/env python3
"""Produce a FULL integrated archive using the verified complete 7.10.1 archive.
Run offline on a trusted workstation. Never deploy this helper to public_html.
"""
import argparse
import hashlib
import shutil
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]

def safe_extract(archive: Path, destination: Path):
    with zipfile.ZipFile(archive) as z:
        members = z.infolist()
        for m in members:
            name = m.filename.replace('\\', '/')
            parts = Path(name).parts
            if name.startswith('/') or '..' in parts or ':' in name or m.is_dir() and not name.endswith('/'):
                raise ValueError(f'Unsafe ZIP member: {name!r}')
            # Avoid Unix symlinks, even if uploaded in archives.
            if ((m.external_attr >> 16) & 0o170000) == 0o120000:
                raise ValueError(f'Symlink not supported: {name!r}')
        z.extractall(destination)

def find_base(root: Path):
    matches = list(root.rglob('includes/version.php'))
    valid = [p.parent.parent for p in matches if (p.parent.parent/'includes/data_transfer.php').is_file()]
    if len(valid) != 1:
        raise RuntimeError(f'Expected exactly one full 7.10.1 source root; found {len(valid)}')
    return valid[0]

def archive_tree(tree: Path, output: Path):
    with zipfile.ZipFile(output, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for f in sorted(tree.rglob('*')):
            if f.is_file():
                z.write(f, f.relative_to(tree).as_posix())
    with zipfile.ZipFile(output) as z:
        bad = z.testzip()
        if bad:
            raise RuntimeError(f'Corrupt archive member: {bad}')

def main():
    ap=argparse.ArgumentParser()
    ap.add_argument('--base-zip', type=Path, required=True, help='Original full 7.10.1 ZIP from GitHub')
    ap.add_argument('--full-zip', type=Path, required=True, help='Output FULL 7.11.4 ZIP')
    args=ap.parse_args()
    input_zip=args.base_zip.resolve()
    output=args.full_zip.resolve()
    if not input_zip.is_file():
        raise SystemExit('Base ZIP does not exist.')
    if output.exists():
        raise SystemExit('Refusing to overwrite output ZIP.')
    with tempfile.TemporaryDirectory(prefix='school-finance-integration-') as d:
        tmp=Path(d)
        safe_extract(input_zip,tmp/'base')
        base=find_base(tmp/'base')
        out=tmp/'integrated'
        subprocess.run([sys.executable,str(ROOT/'tools/build_integrated_release.py'),'--base',str(base),'--output',str(out)],check=True)
        archive_tree(out,output)
        print('FULL ARCHIVE CREATED:',output)
        print('SHA256:',hashlib.sha256(output.read_bytes()).hexdigest())
        print('CAUTION: production deployment still needs MySQL/staging tests.')
if __name__=='__main__':
    main()
