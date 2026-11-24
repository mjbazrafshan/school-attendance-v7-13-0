<?php
declare(strict_types=1);
function normalize_digits(string $value): string {
    return strtr($value, [
    '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
    '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
}
function persian_digits(string $value): string {
    return strtr($value,['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
}
require dirname(__DIR__).'/includes/student_registration_helpers.php';
$count=0;
function assure(bool $ok, string $label): void {
    global $count;
    $count++;
    if (!$ok) { fwrite(STDERR,"FAILED: $label\n"); exit(1); }
}
function validSample(string $prefix): string {
    $sum=0;for($i=0;$i<9;$i++)$sum+=(int)$prefix[$i]*(10-$i);
    $rem=$sum%11;
    return $prefix.($rem<2?$rem:11-$rem);
}
foreach(['123456789','002345678','987654321','123400000'] as $prefix){
    $valid=validSample($prefix);
    assure(registration_national_code($valid)===$valid,'national-code checksum');
    assure(registration_national_code(persian_digits($valid))===$valid,'Persian national digits');
    assure(registration_national_code(strtr($valid,['0'=>'٠','1'=>'١','2'=>'٢','3'=>'٣','4'=>'٤','5'=>'٥','6'=>'٦','7'=>'٧','8'=>'٨','9'=>'٩']))===$valid,'Arabic national digits');
    assure(registration_national_code(substr($valid,0,9).(((int)$valid[9]+1)%10))===null,'invalid checksum');
}
foreach(['0000000000','1111111111','000000000','abcdefg','12345678901','','۱۲۳۴۵۶۷۸۹'] as $bad){
    assure(registration_national_code($bad)===null,'invalid national string');
}
$phones=['09123456789','۹۱۲۳۴۵۶۷۸۹','+989123456789','00989123456789','9123456789'];
foreach ($phones as $phone) assure(registration_mobile($phone)==='09123456789','phone normalization');
foreach(['02112345678','0912345678','091234567890','0912345678a','+4900000000',''] as $phone) assure(registration_mobile($phone)===null,'bad phone');
assure(registration_mask_mobile('09123456789')==='0912•••789','mask');
$one=registration_otp_digest(str_repeat('x',40),1,'09123456789','123456');
assure(strlen($one)===64,'otp digest length');
assure($one!==registration_otp_digest(str_repeat('x',40),2,'09123456789','123456'),'otp request binding');
assure($one!==registration_otp_digest(str_repeat('x',40),1,'09123456780','123456'),'otp phone binding');
assure($one!==registration_otp_digest(str_repeat('x',40),1,'09123456789','123457'),'otp code binding');
assure(strlen(registration_key_digest(bin2hex(random_bytes(32))))===64,'browser token hash');
for($i=0;$i<30;$i++)assure(preg_match('/^[0-9]{6}$/D',registration_otp())===1,'otp random format');
assure(registration_valid_name('نام آزمون'),'guardian name');
assure(!registration_valid_name('<script>'),'guardian injection');
assure(registration_username(1234)==='stu_1234','stable account name');
assure(!registration_configured([]),'default disabled');
assure(registration_configured(['registration_enabled'=>true,'registration_otp_pepper'=>str_repeat('x',32),'limosms_api_key'=>str_repeat('y',16),'limosms_otp_id'=>2840]),'enabled config');
assure(!registration_configured(['registration_enabled'=>true,'registration_otp_pepper'=>'bad','limosms_api_key'=>'key','limosms_otp_id'=>2840]),'weak config rejected');
for($i=0;$i<50;$i++) assure(preg_match('/^[0-9]{4}$/D',student_login_otp_code())===1,'four-digit login otp');
assure(student_login_otp_digest('pepper',1,'session','1234')!==student_login_otp_digest('pepper',1,'session','1235'),'login otp binds code');
assure(student_login_otp_digest('pepper',1,'session','1234')!==student_login_otp_digest('pepper',1,'other','1234'),'login otp binds browser');
echo "OK: $count assertions\n";
