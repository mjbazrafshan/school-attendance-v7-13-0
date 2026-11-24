<?php
declare(strict_types=1);
$root=dirname(__DIR__);
require $root.'/includes/version.php';
require $root.'/includes/admin_permissions.php';
if (!function_exists('normalize_digits')) {
    function normalize_digits(string $s): string { return strtr($s,['۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','۰'=>'0']); }
}
require $root.'/includes/login_captcha.php';
$count=0;
$assert=function(bool $value,string $message)use(&$count):void{
    $count++;
    if (!$value) { fwrite(STDERR,"FAIL $message\n");exit(1); }
};
$assert(version_compare(APP_VERSION,'7.8.3','>='),'release');
$session=[];[$a,$b]=login_captcha_issue($session);
$assert($a>=2 && $a<=9 && $b>=1 && $b<=9,'random operands range');
$assert(isset($session['_login_captcha']),'captcha session');
$assert(login_captcha_check($session,(string)($a+$b)),'valid challenge');
$assert(!login_captcha_check($session,(string)($a+$b)),'single use');
[$a,$b]=login_captcha_issue($session);
$assert(!login_captcha_check($session,'99'),'wrong answer');
[$a,$b]=login_captcha_issue($session);
$session['_login_captcha']['expires']=time()-1;
$assert(!login_captcha_check($session,(string)($a+$b)),'expired challenge');
[$a,$b]=login_captcha_issue($session);
$assert(login_captcha_check($session,strtr((string)($a+$b),['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹'])),'persian digits accepted');
$catalog=admin_permission_catalog();
$assert(isset($catalog['students'],$catalog['teachers'],$catalog['assignments']),'expected grants');
$assert(admin_permission_for_path('/admin/students.php')==='students','student route');
$assert(admin_permission_for_path('/attendance/admin/teacher_profile.php')==='assignments','profile route');
foreach(['admin/data_cleanup.php','admin/access_control.php','admin/school_settings.php','admin/unknown.php','teacher/index.php','/admin/students.php/other'] as $blocked) {
    $assert(admin_permission_for_path($blocked)===null,'deny '.$blocked);
}
$assert(str_contains(file_get_contents($root.'/includes/app.php'),'admin_can_access('),'server auth');
$assert(str_contains(file_get_contents($root.'/admin/teachers.php'),'personnel_has_delegated_rights('),'staff privilege guard');
$assert(str_contains(file_get_contents($root.'/admin/import.php'),'$importActor[\'role\']!==\'admin\''),'staff bulk import protection');
$login=file_get_contents($root.'/login.php');
$assert(str_contains($login,'login_captcha_check('),'captcha server verification');
$assert(str_contains($login,'$adminMissing'),'conditional missing admin');
$assert(str_contains($login,'$otpStudentEnabled'),'conditional student otp');
$assert(str_contains($login,'فعال سازی پنل دانش آموز'),'student CTA');
foreach(['admin/access_control.php','admin/school_settings.php'] as $path){
    $assert(str_contains(file_get_contents($root.'/'.$path),'require_real_admin()'),'protected '.$path);
}
$assert(str_contains(file_get_contents($root.'/includes/header.php'),'school_brand_title($pdo)'),'dynamic school branding');
$assert(!str_contains($login,'<div class="brand-mark" style="margin-bottom:16px">ح</div>'),'no old letter badge');
foreach(['school_settings','admin_position_permissions','admin_user_permissions','admin_permission_audit'] as $table){
    $assert(str_contains(file_get_contents($root.'/database/upgrade_school_access_v7_7.sql'),'CREATE TABLE IF NOT EXISTS '.$table),'migration '.$table);
    $assert(str_contains(file_get_contents($root.'/database/schema.sql'),'CREATE TABLE IF NOT EXISTS '.$table),'fresh schema '.$table);
}
echo "PASS $count V7.7 offline checks\n";
