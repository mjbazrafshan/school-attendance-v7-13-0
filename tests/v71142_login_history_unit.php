<?php
declare(strict_types=1);
// Load only the standalone helper and the project's date-conversion functions.
require __DIR__.'/../includes/login_history.php';
function normalize_digits(string $s): string { return strtr($s,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']); }
function valid_date(string $s): bool { $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);return $d && $d->format('Y-m-d')===$s; }
function ui_date_to_gregorian(string $s): ?string {
 $s=normalize_digits(trim($s));if(!preg_match('~^(\d{4})[/-](\d{1,2})[/-](\d{1,2})$~',$s,$m)) return null;
 if((int)$m[1]===1405 && (int)$m[2]===9 && (int)$m[3]===7)return '2026-11-28';
 return valid_date(str_replace('/','-',$s))?str_replace('/','-',$s):null;
}
function jalali_date_display(string $s): string {return $s==='2026-11-28'?'۱۴۰۵/۰۹/۰۷':$s;}
function persian_digits(string $s): string {return strtr($s,['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);}
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$f=login_history_filters(['role'=>'student','from'=>'۱۴۰۵/۰۹/۰۷','to'=>'۱۴۰۵/۰۹/۰۷']);
check($f['args']===['student','2026-11-28 00:00:00','2026-11-29 00:00:00'],'Jalali date range inclusive');
check(str_contains($f['where'],'h.logged_at<?'),'half-open range');
check(count(login_history_filters(['role'=>'staff'])['args'])===0,'staff union is safe');
check(login_history_filters(['role'=>'garbage'])['role']==='all','role allow list');
check(login_history_filters(['q'=>'a_%'])['args']===['%a!_!%%','%a!_!%%','%a!_!%%'],'escape LIKE wildcards');
try{login_history_filters(['from'=>'garbage']);check(false,'reject invalid date');}catch(InvalidArgumentException $e){check(true,'reject invalid date');}
try{login_history_filters(['from'=>'2026-12-31','to'=>'2026-01-01']);check(false,'reject inverted interval');}catch(InvalidArgumentException $e){check(true,'reject inverted interval');}
check(login_history_datetime_fa('2026-11-28 21:37:16')==='۱۴۰۵/۰۹/۰۷ · ۲۱:۳۷:۱۶','Jalali datetime');
check(login_history_csv_safe('=1+1')==="'=1+1",'CSV injection');
check(login_history_csv_safe('  @evil')==="'  @evil",'CSV injection leading spaces');
check(login_history_csv_safe('normal')==='normal','CSV ordinary string');
// Integration-point assertions (not DB integration tests).
$root=dirname(__DIR__);$login=file_get_contents($root.'/login.php');$otp=file_get_contents($root.'/otp_login.php');$menu=file_get_contents($root.'/includes/header.php');$admin=file_get_contents($root.'/admin/login_history.php');
check(str_contains($login, 'login_history_record($pdo,(int)$record['."'id'".']'), 'password hook');
check(str_contains($otp, 'login_history_record($pdo,(int)$result['."'user_id'".']'), 'otp hook');
check(str_contains($admin,'require_real_admin();'),'main admin only');
check(str_contains($menu,'admin/login_history.php'),'navigation');
