<?php
/** آزمون مستقل نسخه ۷.۱۰: بدون اتصال MySQL، برای اجرا با php tests/v710_transfer_unit.php */
declare(strict_types=1);
require __DIR__.'/../includes/data_transfer.php';
$n=0;
function check710(bool $yes,string $text): void { global $n; $n++; if(!$yes){fwrite(STDERR,"FAIL: $text\n");exit(1);} }
check710(TRANSFER_MAGIC==='FORSATBK1','Magic');
check710(transfer_identifier('users')==='`users`','identifier');
foreach(['users;DELETE','users`','x-y','a b','../x'] as $bad) {
    try{transfer_identifier($bad);check710(false,'identifier accepts unsafe value');}catch(RuntimeException $e){check710(true,'identifier blocked');}
}
check710(transfer_report_column_allowed('national_code'),'national code reportable');
foreach(['otp_hash','password_hash','secret','api_key','session_key','auth_version','token','recovery_code','guardian_otp','auth_generation'] as $bad) check710(!transfer_report_column_allowed($bad),'secret excluded '.$bad);
check710(transfer_csv_cell('=1+2')==="'=1+2",'formula guarded');
check710(transfer_csv_cell('  @SUM')==="'  @SUM",'space formula guarded');
check710(transfer_csv_cell('-3.50','decimal')==='-3.50','trusted negative decimal allowed');
check710(transfer_csv_cell('09123456789')==='09123456789','identifier bytes for text import');
check710(transfer_csv_cell(null)==='','null');
[$group,$label]=transfer_section('students');check710($group==='دانش‌آموزان' && $label==='دانش‌آموزان','section');
[$where,$params]=transfer_scope_sql('students',['id','class_id'],0,5);
check710(str_contains($where,'t.class_id=?') && $params===[5],'class filter');
[$where,$params]=transfer_scope_sql('attendance_records',['id','session_id'],2,5);
check710(str_contains($where,'attendance_sessions') && count($params)===2,'attendance joins filter');
[$where,$params]=transfer_scope_sql('users',['id','role'],2,5);
check710($where==='' && $params===[],'unrelated users unfiltered');
$snapshot=['format'=>TRANSFER_FORMAT,'created_at'=>'2026-11-23T10:00:00+00:00','schema_hash'=>str_repeat('a',64),'tables'=>['users'=>['columns'=>['id','first_name','password_hash'],'rows'=>[[1,'آزمایش','test_hash']]]],'total_rows'=>1];
$pass='Correct horse school 123';
$enc=transfer_encrypt($snapshot,$pass);
check710(substr($enc,0,9)===TRANSFER_MAGIC,'encrypted header');
check710(!str_contains($enc,'آزمایش') && !str_contains($enc,'test_hash'),'plaintext not exposed');
check710(transfer_decrypt($enc,$pass)===$snapshot,'encrypt decrypt roundtrip');
try{transfer_decrypt($enc,'invalid');check710(false,'bad password accepted');}catch(RuntimeException $e){check710(true,'bad password blocked');}
$bad=$enc;$bad[strlen($bad)-3]=chr(ord($bad[strlen($bad)-3]) ^ 1);
try{transfer_decrypt($bad,$pass);check710(false,'tamper accepted');}catch(RuntimeException $e){check710(true,'tamper rejected');}
try{transfer_decrypt('random data',$pass);check710(false,'bad format accepted');}catch(RuntimeException $e){check710(true,'bad format rejected');}
try{transfer_encrypt($snapshot,'short');check710(false,'weak pass accepted');}catch(RuntimeException $e){check710(true,'short pass rejected');}
// ZIP is stored (not compressed), standard readers must accept it without php-zip extension.
$a=tempnam(sys_get_temp_dir(),'csv710_');$b=tempnam(sys_get_temp_dir(),'zip710_');
try {
    file_put_contents($a,"id,name\n1,Test\n");
    transfer_zip_store(['students.csv'=>$a,'README_FA.txt'=>$a],$b);
    $zip=file_get_contents($b);
    check710(substr($zip,0,4)==="PK\x03\x04",'valid ZIP local header');
    check710(str_contains($zip,'students.csv'),'zip file included');
    check710(str_contains($zip,'README_FA.txt'),'zip readme included');
    check710(substr($zip,-22,4)==="PK\x05\x06",'zip end directory');
}finally{@unlink($a);@unlink($b);}
$root=dirname(__DIR__);
$header=file_get_contents($root.'/includes/header.php');
foreach(['admin/data_export.php','admin/data_backup.php'] as $route)check710(str_contains($header,$route),'admin menu includes '.$route);
foreach(['admin/data_export.php','admin/data_backup.php'] as $route){
    $text=file_get_contents($root.'/'.$route);
    check710(str_contains($text,'require_real_admin()'),'admin only '.$route);
    check710(str_contains($text,'verify_csrf()'),'csrf '.$route);
}
$app=file_get_contents($root.'/includes/app.php');
check710(str_contains($app,'_security_generation'),'auth revocation implemented');
foreach(['login.php','register.php','otp_login.php'] as $route){
    $text=file_get_contents($root.'/'.$route);
    check710(str_contains($text,'security_current_generation($pdo)'),'new login generation '.$route);
}
check710(str_contains(file_get_contents($root.'/database/schema.sql'),'CREATE TABLE IF NOT EXISTS data_transfer_events'),'fresh install table');
check710(str_contains(file_get_contents($root.'/database/upgrade_data_transfer_v7_10.sql'),'system_security_state'),'migration table');
echo "PASS: $n V7.10 transfer checks (no MySQL)\n";
