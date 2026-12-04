#!/usr/bin/env python3
"""Build a full 7.11.4 tree from the authenticated 7.10.1 source and this overlay.
Never overwrites the original base tree. Requires local base source.
"""
from pathlib import Path
import argparse, shutil, sys

ROOT=Path(__file__).resolve().parents[1]

def replace_once(s,old,new,path):
    if s.count(old)!=1: raise SystemExit(f'Integration anchor mismatch in {path}: {old[:72]!r}; refusing to build.')
    return s.replace(old,new,1)

def main():
    ap=argparse.ArgumentParser()
    ap.add_argument('--base',required=True,help='Extracted complete school-attendance-v7-10-1 source')
    ap.add_argument('--output',required=True,help='New directory for full integrated release')
    a=ap.parse_args(); base=Path(a.base).resolve(); dest=Path(a.output).resolve()
    if not (base/'includes/version.php').is_file() or not (base/'includes/data_transfer.php').is_file():
        raise SystemExit('The supplied base is not the complete v7.10.1 source.')
    ver=(base/'includes/version.php').read_text()
    if "APP_VERSION = '7.10.1'" not in ver:raise SystemExit('Only the verified base version 7.10.1 is supported.')
    if dest.exists():raise SystemExit('Output directory must not already exist.')
    if dest == base or base in dest.parents or dest in base.parents:raise SystemExit('Output must be separate from base source.')
    shutil.copytree(base,dest,ignore=shutil.ignore_patterns('.git','__pycache__'))
    for folder in ('admin','student','includes','database','tests','docs'):
        for f in (ROOT/folder).glob('*'):
            if f.is_file():
                (dest/folder).mkdir(parents=True,exist_ok=True)
                shutil.copy2(f,dest/folder/f.name)
    version_file=dest/'includes/version.php';s=version_file.read_text()
    version_file.write_text(replace_once(s,"APP_VERSION = '7.10.1'","APP_VERSION = '7.11.4'",version_file))

    header=dest/'includes/header.php';s=header.read_text()
    marker="$teacherCurrentPage=basename((string)($_SERVER['SCRIPT_NAME']??''));"
    s=replace_once(s,marker,marker+"\nrequire_once __DIR__.'/finance_visibility.php';\n$studentFinanceEnabled=$isStudentView && finance_student_enabled($pdo);",header)
    marker=" 'ابزارهای سامانه' => ["
    new=" 'امور مالی' => [\n   ['admin/finance_rules.php','تعرفه‌ها و انتشار هزینه'],\n   ['admin/finance_student.php','پرونده مالی'],\n   ['admin/finance_payments.php','دریافت‌ها'],\n   ['admin/finance_receipt.php','رسیدهای مالی'],\n   ['admin/finance_adjustments.php','تخفیف و معافیت'],\n   ['admin/finance_refunds.php','استرداد'],\n   ['admin/finance_reports.php','گزارش‌های مالی'],\n   ['admin/finance_settings.php','نمایش مالی دانش‌آموزان'],\n ],\n"
    s=replace_once(s,marker,new+marker,header)
    # Student link should be generated only if finance settings gate is turned on.
    marker='''            <a href="<?= e(url('student/subjects.php')) ?>"'''
    new='''            <?php if ($studentFinanceEnabled): ?><a href="<?=e(url('student/finance.php'))?>" <?= $studentCurrentPage==='finance.php'?'aria-current="page"':'' ?>>وضعیت مالی من</a><?php endif; ?>\n'''
    s=replace_once(s,marker,new+marker,header)
    # Finance is intentionally non-delegable in this release: admin pages use require_real_admin().
    header.write_text(s)
    transfer=dest/'includes/data_transfer.php';s=transfer.read_text()
    marker="function transfer_section(string $table): array"
    if s.count(marker)!=1:raise SystemExit('Backup grouping anchor missing.')
    anchor="    if (isset($named[$table])) return $named[$table];"
    s=replace_once(s,anchor,anchor+"\n    if (str_starts_with($table,'finance_')) return ['امور مالی',str_replace('_',' ',$table)];",transfer)
    transfer.write_text(s)
    print('SUCCESS:',dest)
    print('Important: this is a build output, NOT proof of MySQL migration, restore, or production readiness.')

if __name__=='__main__':main()
