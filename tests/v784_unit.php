<?php
/** V7.8.4: separately verified student and guardian mobile numbers. Pure/offline regression. */
declare(strict_types=1);
function normalize_digits(string $value): string { return strtr($value,[
    '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
    '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']); }
$root=dirname(__DIR__);
require $root.'/includes/version.php';
require $root.'/includes/student_registration_helpers.php';
$count=0;
function check784(bool $ok,string $message): void {global $count;$count++; if(!$ok){fwrite(STDERR,"FAIL V7.8.4: $message\n");exit(1);}}
check784(version_compare(APP_VERSION,'7.8.4','>='),'version');
check784(registration_distinct_mobile_pair('09123456789','09123456780'),'different verified-format numbers');
check784(registration_distinct_mobile_pair('۰۹۱۲۳۴۵۶۷۸۹','۰۹۱۲۳۴۵۶۷۸۰'),'different Persian-number strings');
check784(!registration_distinct_mobile_pair('09123456789','09123456789'),'identical numbers denied');
check784(!registration_distinct_mobile_pair('۰۹۱۲۳۴۵۶۷۸۹','09123456789'),'identical across scripts denied');
check784(!registration_distinct_mobile_pair('+989123456789','۹۱۲۳۴۵۶۷۸۹'),'international-local equivalent denied');
check784(!registration_distinct_mobile_pair('00989123456789','09123456789'),'international-0098 equivalent denied');
check784(!registration_distinct_mobile_pair('09123456789',''),'empty guardian denied');
check784(!registration_distinct_mobile_pair('','09123456789'),'empty student denied');
check784(!registration_distinct_mobile_pair('02133334444','09123456780'),'invalid student denied');
$service=file_get_contents($root.'/includes/student_registration_service.php');
check784(str_contains($service,"$"."owner !== 'student'"),'primary OTP rejects guardian as owner');
check784(str_contains($service,"$"."row['mobile_owner']!=='student'"),'primary OTP verify checks owner');
check784(str_contains($service,"return 'same_mobile'"),'guardian OTP never sent to same mobile');
check784(str_contains($service,'registration_distinct_mobile_pair('),'number separation used in registration');
check784(str_contains($service,'function registration_guardian_verify('),'second OTP verification present');
check784(str_contains($service,'function registration_complete('),'account creation present');
$register=file_get_contents($root.'/register.php');
check784(!str_contains($register,'<select name="mobile_owner"'),'no guardian option at first verification');
check784(!str_contains($register,'<select id="mobile_owner"'),'no guardian option on resend');
check784(str_contains($register,'name="mobile_owner" value="student"'),'student owner fixed in form');
check784(str_contains($register,'شماره موبایل ولی باید با شماره دانش‌آموز متفاوت باشد'),'explicit feedback on matching numbers');
$guardian=file_get_contents($root.'/includes/student_guardian_service.php');
check784(str_contains($guardian,'registration_distinct_mobile_pair('),'existing account guardian check');
check784(!str_contains($guardian,"VALUES(?, ?,\\'guardian\\',NOW()"),'never synthesizes primary mobile from guardian');
$login=file_get_contents($root.'/includes/student_login_otp_service.php');
check784(substr_count($login,'registration_distinct_mobile_pair(')>=2,'OTP login request and confirmation check');
$report=file_get_contents($root.'/admin/student_registrations.php');
check784(str_contains($report,'$duplicatePhones'),'legacy duplicated phone report');
echo "PASS $count V7.8.4 offline checks\n";
