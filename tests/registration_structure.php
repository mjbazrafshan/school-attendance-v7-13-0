<?php
/** Database-free regression checks; these are NOT a substitute for a MySQL integration test. */
declare(strict_types=1);
$root=dirname(__DIR__);
$count=0;
function check_registration(bool $condition,string $message): void { global $count; $count++;if(!$condition){fwrite(STDERR,"FAIL: $message\n");exit(1);} }
$sql=file_get_contents($root.'/database/upgrade_student_registration_v7_2.sql');
$fresh=file_get_contents($root.'/database/schema.sql');
$service=file_get_contents($root.'/includes/student_registration_service.php');
$register=file_get_contents($root.'/register.php');
$config=file_get_contents($root.'/config/config.example.php');
$provider=file_get_contents($root.'/includes/sms_limosms.php');
$admin=file_get_contents($root.'/admin/student_registrations.php');
foreach(['student_registration_requests','student_contact_profiles','student_registration_events','student_registration_rate_limits'] as $table){
    check_registration(str_contains($sql,'CREATE TABLE '.$table),'upgrade table: '.$table);
    check_registration(str_contains($fresh,'CREATE TABLE '.$table),'fresh table: '.$table);
}
foreach(['identity_digest','session_digest','grade_id','major_id','otp_digest','otp_attempts','verified_at','consent_at','provisioning_source'] as $column){
    check_registration(str_contains($sql,$column),'migration field: '.$column);
}
foreach(['FOR UPDATE','beginTransaction','commit','rollBack','hash_hmac','hash_equals','student_accounts','registration_state','otp_sent','verified','completed'] as $token){
    check_registration(str_contains($service,$token),'service token: '.$token);
}
check_registration(str_contains($register,'verify_csrf()'),'CSRF on registration POST');
check_registration(str_contains($register,"session_regenerate_id(true)"),'session rotation');
check_registration(str_contains($register,'registration_national_code'),'national check');
check_registration(str_contains($register,'registration_mobile'),'mobile normalization');
check_registration(str_contains($register,'registration_complete'),'atomic completion');
check_registration(str_contains($admin,'require_admin()'),'registration report RBAC');
check_registration(str_contains($provider,"'OtpId'"),'provider pattern code');
check_registration(str_contains($provider,"'ReplaceToken'"),'provider token');
check_registration(str_contains($provider,"'MobileNumber'"),'provider phone');
check_registration(str_contains($provider,'CURLOPT_SSL_VERIFYPEER'),'SSL verification enabled');
check_registration(str_contains($config,"'limosms_otp_id' => 2840"),'pattern identifier 2840');
check_registration(str_contains($config,"'registration_enabled' => false"),'safe disabled default');
check_registration(!str_contains($sql,'39f501cd'),'no exposed API key in migration');
check_registration(!str_contains($config,'39f501cd'),'no exposed API key in config');
check_registration(str_contains(file_get_contents($root.'/login.php'),'register.php'),'registration linked from login');
check_registration(str_contains(file_get_contents($root.'/includes/header.php'),'student_registrations.php'),'registration report in navigation');
echo "PASS $count registration structural checks\n";
