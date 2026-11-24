<?php
/** V7.3 regression checks that run without MySQL or SMS, on shared-host CLI. */
declare(strict_types=1);
function normalize_digits(string $value): string {return strtr($value,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);}
require __DIR__.'/../includes/student_registration_helpers.php';
require __DIR__.'/../includes/student_portal_helpers.php';
$assertions=0;
function check73(bool $ok,string $msg):void {global $assertions;$assertions++;if (!$ok){fwrite(STDERR,"FAIL V7.3: $msg\n");exit(1);}}
for ($i=0;$i<100;$i++) check73(preg_match('/^[0-9]{4}$/D',student_login_otp_code())===1,'four-digit login code');
check73(student_login_otp_digest('secret',45,'browser1','1111')!==student_login_otp_digest('secret',45,'browser2','1111'),'session-bound code');
check73(student_login_otp_digest('secret',45,'browser1','1111')!==student_login_otp_digest('secret',46,'browser1','1111'),'user-bound code');
check73(student_login_otp_digest('secret',45,'browser1','1111')!==student_login_otp_digest('secret',45,'browser1','2222'),'code-bound hash');
check73(student_password_error('hello123','stu_9','999')===null,'8-char student password');
check73(student_password_error('longenough','stu_9','999')===null,'simple letters accepted');
check73(student_password_error('12345678','stu_9','999')!==null,'common password blocked');
check73(student_password_error('a1','stu_9','999')!==null,'short password blocked');
$root=dirname(__DIR__);
$reg=file_get_contents($root.'/includes/student_registration_service.php');
check73(str_contains($reg,'!$first[\'guardian_verified_at\']'),'account creation requires guardian verification');
check73(str_contains($reg,'registration_guardian_verify('),'guardian OTP verification required');
check73(str_contains($reg,'guardian_otp_attempts=guardian_otp_attempts+1'),'guardian guess limit');
check73(str_contains($reg,'registration_edit_primary_phone('),'edit original mobile without repeating identity');
check73(str_contains($reg,'guardian_name_pending'),'guardian draft persisted');
check73(str_contains($reg,'guardian_mobile_pending'),'guardian mobile persisted');
$login=file_get_contents($root.'/includes/student_login_otp_service.php');
check73(str_contains($login,"u.role='student'"),'student-only OTP role');
check73(str_contains($login,'guardian_mobile_verified_at'),'guardian verified condition');
check73(str_contains($login,'sa.must_change_password=0'),'first-login password change not bypassed');
check73(str_contains($login,'otp_expires_at'),'OTP login expiry');
check73(str_contains($login,"$".'challenge[\'attempts\']>=3'),'OTP login max three tries');
check73(str_contains($login,'registration_rate_take('),'OTP login rate-limited');
$register=file_get_contents($root.'/register.php');
check73(str_contains($register,'data-resend-timer'),'registration resend timer wired');
check73(str_contains($register,'guardian_start'),'parent name and mobile entry');
check73(str_contains($register,'guardian_verify'),'parent OTP verification form');
check73(str_contains($register,'registration_draft'),'registration draft retained on error');
check73(str_contains($register,'minlength="8"'),'registration password UI relaxed');
$admin=file_get_contents($root.'/admin/student_login_settings.php');
check73((str_contains($admin,'require_admin()') || str_contains($admin,'require_real_admin()')),'admin-only settings');
check73(str_contains($admin,'verify_csrf()'),'settings protected by CSRF');
$student=file_get_contents($root.'/student/guardian_contact.php');
check73(str_contains($student,'require_student()'),'student-only parent contact');
$schema=file_get_contents($root.'/database/schema.sql');
$migration=file_get_contents($root.'/database/upgrade_student_experience_v7_3.sql');
foreach(['guardian_verified_at','guardian_mobile_verified_at','student_login_settings','student_login_otp_requests','student_guardian_verifications'] as $name) {
  check73(str_contains($schema,$name),'fresh schema '.$name);
  check73(str_contains($migration,$name),'upgrade schema '.$name);
}
check73(str_contains($migration,'UPDATE student_contact_profiles'),'legacy guardian metadata migrated conservatively');
echo "PASS $assertions V7.3 checks\n";
