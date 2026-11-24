<?php
/** V7.8.2: staff enrolment recovery and cancellation — DB-free regression tests. */
declare(strict_types=1);
date_default_timezone_set('Asia/Tehran');
$root=dirname(__DIR__);
require $root.'/includes/version.php';
function normalize_digits(string $text): string {return strtr($text,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);}
require $root.'/includes/staff_registration_service.php';
$checks=0;
function ok782(bool $condition,string $label): void
{
    global $checks;
    $checks++;
    if (!$condition) {fwrite(STDERR,"FAIL V7.8.2: $label\n");exit(1);}
}
ok782(version_compare(APP_VERSION,'7.8.2','>='),'patch release');
$now=strtotime('2026-11-17 12:00:00');
$fmt=static fn(int $t): string=>date('Y-m-d H:i:s',$t);
$fields=['mobile'=>'09121234567'];
$fresh=['status'=>'otp_sent','mobile'=>$fields['mobile'],'created_at'=>$fmt($now-30),
       'otp_sent_at'=>$fmt($now-30),'expires_at'=>$fmt($now+1700),'otp_expires_at'=>$fmt($now+270)];
ok782(!staff_registration_can_reopen($fresh,$fields,$now),'do not invalidate a recently sent OTP');
$fresh['otp_sent_at']=$fmt($now-89);
ok782(!staff_registration_can_reopen($fresh,$fields,$now),'89-second cooldown');
$fresh['otp_sent_at']=$fmt($now-90);
ok782(staff_registration_can_reopen($fresh,$fields,$now),'same phone at 90-second cooldown');
ok782(!staff_registration_can_reopen($fresh,['mobile'=>'09129999999'],$now),'different phone cannot hijack an active challenge');
$fresh['expires_at']=$fmt($now-1);
ok782(staff_registration_can_reopen($fresh,['mobile'=>'09129999999'],$now),'expired unfinished record can restart with corrected phone');
$fresh['status']='verified';$fresh['expires_at']=$fmt($now+1200);
ok782(!staff_registration_can_reopen($fresh,$fields,$now),'verified active request not reclaimed by stranger');
$fresh['expires_at']=$fmt($now-1);
ok782(staff_registration_can_reopen($fresh,$fields,$now),'verified expired can restart');
foreach(['pending','approved'] as $locked) {
    $fresh['status']=$locked;
    ok782(!staff_registration_can_reopen($fresh,$fields,$now),'final status '.$locked.' never reopened');
}
$fresh['status']='rejected';
ok782(staff_registration_can_reopen($fresh,$fields,$now),'cancelled/rejected record can restart');
$fresh['status']='otp_sent';$fresh['expires_at']=$fmt($now+1300);$fresh['otp_sent_at']=null;
$fresh['created_at']=$fmt($now-100);
ok782(staff_registration_can_reopen($fresh,$fields,$now),'retry when initial SMS failed or was not dispatched');
$fresh['created_at']=$fmt($now-25);
ok782(!staff_registration_can_reopen($fresh,$fields,$now),'prevent immediate reset when initial SMS did not send');
ok782(staff_registration_review_label(['status'=>'otp_sent','expires_at'=>$fmt($now+1800),'otp_sent_at'=>$fmt($now-120),'otp_expires_at'=>$fmt($now-1)],$now)==='کد منقضی؛ قابل ارسال مجدد','expired code label');
ok782(staff_registration_review_label(['status'=>'otp_sent','expires_at'=>$fmt($now-1),'otp_sent_at'=>$fmt($now-130),'otp_expires_at'=>$fmt($now-130)],$now)==='درخواست منقضی‌شده','expired request label');
ok782(staff_registration_review_label(['status'=>'otp_sent','expires_at'=>$fmt($now+1800),'otp_sent_at'=>null,'otp_expires_at'=>null],$now)==='در انتظار ارسال پیامک','SMS failure/unsent state label');
ok782(staff_registration_review_label(['status'=>'otp_sent','expires_at'=>$fmt($now+1800),'otp_sent_at'=>$fmt($now-50),'otp_expires_at'=>$fmt($now+250)],$now)==='در انتظار کد','active OTP status label');
ok782(staff_registration_review_label(['status'=>'verified','expires_at'=>$fmt($now+1800)],$now)==='در انتظار تعیین رمز','verified state label');
ok782(staff_registration_review_label(['status'=>'rejected','reviewed_note'=>'لغو توسط متقاضی پیش از تکمیل ثبت‌نام'],$now)==='لغوشده','self-cancelled state label');
ok782(staff_registration_review_label(['status'=>'rejected','reviewed_note'=>'لغو توسط مدیر؛ درخواست ناتمام'],$now)==='لغوشده','admin-cancelled state label');
ok782(staff_registration_review_label(['status'=>'pending'],$now)==='در انتظار مدیر','pending untouched');
$service=file_get_contents($root.'/includes/staff_registration_service.php');
$page=file_get_contents($root.'/staff_register.php');
$admin=file_get_contents($root.'/admin/staff_registrations.php');
ok782(str_contains($service,'WHERE national_code=? OR personnel_code=? FOR UPDATE'),'unique keys locked for reopening');
ok782(str_contains($service,'staff_registration_can_reopen($old,$d,time())'),'reopen policy enforced in transaction');
ok782(str_contains($service,'staff_registration_cancel_current(PDO $pdo)'),'self cancellation API exists');
ok782(str_contains($service,'staff_registration_cancel_by_admin(PDO $pdo'),'admin cancellation API exists');
ok782(str_contains($service,"!in_array(" . '$row[\'status\']' . ",['otp_sent','verified'],true)"),'pending/approved not cancellable');
ok782(str_contains($service,"session_digest=?"),'old session invalidated on cancellation');
ok782(str_contains($service,"otp_digest=NULL"),'cancel clears OTP digest');
ok782(str_contains($page,'staff_registration_cancel_current($pdo)'),'restart clears DB record');
ok782(!str_contains($page,'unset($_SESSION[\'_staff_registration\']);' . "\n            if(!staff_signup_fields"),'start does not destroy recoverable state first');
ok782(str_contains($page,'staff_registration_send($pdo,$config)'),'resend route retained');
ok782(str_contains($admin,"$"."action==='cancel_incomplete'"),'admin action exposed');
ok782(str_contains($admin,'staff_registration_cancel_by_admin($pdo'),'admin action invokes lock-checked service');
ok782(str_contains($admin,'staff_registration_review_label($r,time())'),'admin sees expiry states');
ok782(str_contains($admin,'require_real_admin()') && str_contains($admin,'verify_csrf()'),'admin action authentication and CSRF');
ok782(str_contains($admin,"['otp_sent','verified']"),'admin cancel only displayed for incomplete requests');
echo "PASS $checks V7.8.2 recovery checks\n";
