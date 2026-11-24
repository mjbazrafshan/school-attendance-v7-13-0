<?php
declare(strict_types=1);
$root=dirname(__DIR__);
require $root.'/includes/version.php';
require $root.'/includes/admin_permissions.php';
function normalize_digits(string $s): string {return strtr($s,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);}
require $root.'/includes/staff_registration_service.php';
$count=0;
$check=static function(bool $condition,string $label) use (&$count): void {$count++;if(!$condition){fwrite(STDERR,"FAIL V7.8: $label\n");exit(1);}};
$check(version_compare(APP_VERSION,'7.8.3','>='),'version');
$check(staff_personnel_code('۱۲۳۴۵')==='12345','national digits staff code');
$check(staff_personnel_code('AB_102')==='AB_102','ascii personnel code');
$check(staff_personnel_code('  ')===null,'empty code');
$check(registration_mobile('+989121234567')==='09121234567','mobile normalization');
// Produce an internally valid national code using the published checksum algorithm.
$prefix='123456789';$sum=0;for($i=0;$i<9;$i++)$sum+=(int)$prefix[$i]*(10-$i);
$r=$sum%11;$national=$prefix.($r<2?$r:11-$r);
$good=['first_name'=>'علی','last_name'=>'احمدی','national_code'=>$national,'personnel_code'=>'123456','position_id'=>'3','mobile'=>'09121234567','emergency_mobile'=>'09331234567'];
$check(staff_signup_fields($good)!==null,'valid seven required fields');
foreach(['first_name','last_name','national_code','personnel_code','position_id','mobile','emergency_mobile'] as $key){$bad=$good;$bad[$key]='';$check(staff_signup_fields($bad)===null,'mandatory: '.$key);}
$bad=$good;$bad['mobile']=$good['emergency_mobile'];$check(staff_signup_fields($bad)===null,'separate emergency contact');
$bad=$good;$bad['position_id']='-1';$check(staff_signup_fields($bad)===null,'position invalid');
$bad=$good;$bad['national_code']='1111111111';$check(staff_signup_fields($bad)===null,'national checksum');
$check(!panel_sms_ready([]),'api fails closed');
$check(panel_sms_ready(['registration_otp_pepper'=>str_repeat('x',32),'limosms_api_key'=>str_repeat('y',16),'limosms_otp_id'=>2840]),'sms readiness');
$expected=['staff_register.php','admin/staff_registrations.php','admin/panel_activation.php','includes/panel_activation.php','database/upgrade_staff_registration_v7_8.sql'];
foreach($expected as $file)$check(is_file($root.'/'.$file),'asset '.$file);
foreach(['admin/staff_registrations.php','admin/panel_activation.php'] as $file)$check(str_contains(file_get_contents($root.'/'.$file),'require_real_admin()'),'admin gate '.$file);
$src=file_get_contents($root.'/includes/staff_registration_service.php');
$check(str_contains($src,"status='pending'"),'pending state not auto login');
$check(str_contains($src,'FOR UPDATE'),'transactional locking');
$check(str_contains($src,'admin_position_permissions'),'privileged role confirmation');
$check(str_contains(file_get_contents($root.'/staff_register.php'),'verify_csrf()'),'signup csrf');
$check(str_contains(file_get_contents($root.'/staff_register.php'),'panel_activation_enabled('),'staff gate');
$check(str_contains(file_get_contents($root.'/register.php'),'panel_activation_enabled('),'student gate');
$check(str_contains(file_get_contents($root.'/login.php'),'$staffSignupEnabled'),'button gate');
foreach(['panel_activation_settings','staff_registration_requests','staff_registration_events'] as $table){
 $check(str_contains(file_get_contents($root.'/database/schema.sql'),'CREATE TABLE IF NOT EXISTS '.$table),'fresh schema '.$table);
 $check(str_contains(file_get_contents($root.'/database/upgrade_staff_registration_v7_8.sql'),'CREATE TABLE IF NOT EXISTS '.$table),'upgrade schema '.$table);
}
echo "PASS $count V7.8 checks\n";
