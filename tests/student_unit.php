<?php
declare(strict_types=1);
/** DB-free tests for student portal identity/password helpers and static RBAC guardrails. */
require dirname(__DIR__).'/includes/student_portal_helpers.php';
$tests=0;
function expect_same(mixed $a,mixed $b,string $name): void {
    global $tests;$tests++;
    if($a!==$b) {fwrite(STDERR,"FAIL: $name expected ".var_export($a,true)." got ".var_export($b,true)."\n");exit(1);}
}
function expect_true(bool $ok,string $name):void {expect_same(true,$ok,$name);}
expect_true(student_login_name_valid('stu_3214'),'ASCII student username');
expect_true(student_login_name_valid('student.2026-15'),'allowed account syntax');
expect_same(false,student_login_name_valid('stu دانش‌آموز'),'reject non-ASCII usernames');
expect_same(false,student_login_name_valid('a b'),'reject spaces');
expect_same(false,student_login_name_valid('a'),'reject too short');
expect_same(false,student_login_name_valid(str_repeat('x',81)),'reject too long');
expect_same(false,student_login_name_valid('stu_123;DROP TABLE users'),'reject SQL characters');
expect_same('stu_0123',student_login_suggestion(88,'0123'),'preserve leading zeros');
expect_same('stu_88',student_login_suggestion(88,'کد ۱۲'),'fallback non-ASCII code');
expect_same(null,student_password_error('CorrectHorse839!', 'stu_88', '1234'),'accept complex password');
expect_true(student_password_error('short1', 'stu_88', '1234')!==null,'reject short password');
expect_same(null,student_password_error('easyPass8', 'stu_88', '1234'),'accept 8-char student password');
expect_true(student_password_error('12345678','stu_88','1234')!==null,'reject common password');
expect_same(null,student_password_error('onlyletterspassword', 'stu_88', '1234'),'letters-only valid student password');
expect_same(null,student_password_error('849276138495726', 'stu_88', '1234'),'numbers-only valid student password');
expect_true(student_password_error('stu_88password123!', 'stu_88', '1234')!==null,'reject username reused');
expect_true(student_password_error('code123456789ABC', 'stu_88', 'code1234')!==null,'reject code reused');
expect_true(student_password_error("SomePwd12345\n", 'stu_88', '1234')!==null,'reject control chars');
expect_true(student_password_error(str_repeat('A',260).'1', 'stu_88', '1234')!==null,'reject huge password');
expect_same('حاضر',student_attendance_status_label('present'),'status present');
expect_same('غایب',student_attendance_status_label('absent'),'status absent');
expect_same('با تأخیر',student_attendance_status_label('late'),'status late');
expect_same('نامشخص',student_attendance_status_label('other'),'status unknown');
expect_same('صبح',student_schedule_shift_label('morning'),'shift morning');
expect_same('عصر',student_schedule_shift_label('afternoon'),'shift afternoon');
expect_same('نامشخص',student_schedule_shift_label(null),'legacy unknown shift');
foreach(range(1,100) as $i){
    $pwd=student_random_password();
    expect_same(20,strlen($pwd),'random password size '.$i);
    expect_same(null,student_password_error($pwd,'stu_777','1234'),'random password follows policy '.$i);
}
$root=dirname(__DIR__);
foreach(['student/index.php','student/subjects.php','student/schedule.php','student/attendance.php'] as $path){
    $src=file_get_contents($root.'/'.$path);
    expect_true(str_contains($src,'require_student()'),'student guard '.$path);
    expect_same(false,preg_match('/\$_(?:GET|POST)\s*\[\s*[\'\"]student_id[\'\"]/', $src)===1,'no client-selected student_id '.$path);
}
$src=file_get_contents($root.'/index.php');
expect_true(str_contains($src,"if (\$user['role'] === 'student') redirect('student/index.php');"),'student role redirected to own dashboard');
$src=file_get_contents($root.'/includes/app.php');
expect_true(str_contains($src,'_student_auth_version'),'student auth session checked');
expect_true(str_contains($src,'function require_student('),'server RBAC function exists');
$src=file_get_contents($root.'/admin/student_accounts.php');
expect_true(str_contains($src,'require_admin()'),'account issuance requires admin');
$src=file_get_contents($root.'/student/attendance.php');
expect_true(str_contains($src,'ar.student_id=?'),'attendance query bound to own student ID');
$src=file_get_contents($root.'/student/password.php');
expect_true(str_contains($src,'verify_csrf()'),'password change CSRF');
expect_true(str_contains($src,'auth_version=auth_version+1'),'password change revokes other sessions');
echo "PASS $tests student DB-free checks\n";
