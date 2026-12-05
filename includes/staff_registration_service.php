<?php
/**
 * راهنمای فایل: includes/staff_registration_service.php
 * مسئولیت: مراحل ثبت‌نام همکار، تأیید پیامک و اتصال درخواست به پرونده پرسنلی.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: /panel_activation.php, /student_registration_helpers.php, /student_registration_service.php.
 * جدول‌های اشاره‌شده در SQL این فایل: admin_position_permissions, personnel_positions, personnel_profiles, staff_registration_events, staff_registration_requests, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
require_once __DIR__.'/student_registration_helpers.php';
require_once __DIR__.'/student_registration_service.php';
require_once __DIR__.'/panel_activation.php';
require_once __DIR__.'/personnel_password_service.php';
require_once __DIR__.'/personnel_profile_service.php';

/**
 * تابع staff_personnel_code: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $raw (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_personnel_code(string $raw): ?string
{
    $code=trim(normalize_digits($raw));
    return preg_match('/^[a-zA-Z0-9_-]{3,60}$/D',$code) ? $code : null;
}
/**
 * تابع staff_signup_fields: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $fields (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_signup_fields(array $fields): ?array
{
    $first=trim((string)($fields['first_name']??''));$last=trim((string)($fields['last_name']??''));
    $national=registration_national_code((string)($fields['national_code']??''));
    $code=staff_personnel_code((string)($fields['personnel_code']??''));
    $position=filter_var($fields['position_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $mobile=registration_mobile((string)($fields['mobile']??''));
    $emergency=registration_mobile((string)($fields['emergency_mobile']??''));
    if (!registration_valid_name($first) || !registration_valid_name($last) || !$national || !$code || !$position || !$mobile || !$emergency || $mobile===$emergency) return null;
    return compact('first','last','national','code','position','mobile','emergency');
}
/**
 * Reclaim ONLY an unfinished, unapproved request.  A pending or approved account
 * must never be reset by public registration.  While the 30-minute request is
 * active, recovery requires the SAME phone number and the 90-second resend
 * cooldown; after expiry a corrected phone number is permitted.
 *
 * Identity (national and personnel codes) is checked in the locked caller.
 */
/**
 * تابع staff_registration_can_reopen: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $old, $fields, $now (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_can_reopen(array $old, array $fields, int $now): bool
{
    $status=(string)($old['status']??'');
    if ($status==='rejected') return true;
    if (!in_array($status,['otp_sent','verified'],true)) return false;
    $expiry=strtotime((string)($old['expires_at']??''));
    if ($expiry!==false && $expiry<=$now) return true;
    if ($status!=='otp_sent' || !hash_equals((string)($old['mobile']??''),(string)($fields['mobile']??''))) return false;
    $last=strtotime((string)($old['otp_sent_at'] ?: ($old['created_at']??'')));
    return $last!==false && $last<=$now-90;
}

/** Explain incomplete request status without exposing identity to public visitors. */
/**
 * تابع staff_registration_review_label: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $row, $now (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_review_label(array $row, int $now): string
{
    $status=(string)($row['status']??'');
    if ($status==='rejected' && str_starts_with((string)($row['reviewed_note']??''),'لغو توسط')) return 'لغوشده';
    if (in_array($status,['otp_sent','verified'],true)) {
        $deadline=strtotime((string)($row['expires_at']??''));
        if ($deadline!==false && $deadline<=$now) return 'درخواست منقضی‌شده';
        if ($status==='otp_sent') {
            $otpDeadline=strtotime((string)($row['otp_expires_at']??''));
            if ($otpDeadline!==false && $otpDeadline<=$now) return 'کد منقضی؛ قابل ارسال مجدد';
            if (empty($row['otp_sent_at'])) return 'در انتظار ارسال پیامک';
            return 'در انتظار کد';
        }
        return 'در انتظار تعیین رمز';
    }
    return ['pending'=>'در انتظار مدیر','approved'=>'تأییدشده','rejected'=>'ردشده'][$status]??$status;
}

/**
 * تابع staff_registration_state: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $lock (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_state(PDO $pdo, bool $lock=false): ?array
{
    $s=$_SESSION['_staff_registration']??null;
    if (!is_array($s) || !is_int($s['id']??null) || !is_string($s['key']??null)) return null;
    $q=$pdo->prepare('SELECT r.*,p.title AS position_title FROM staff_registration_requests r JOIN personnel_positions p ON p.id=r.position_id WHERE r.id=?'.($lock?' FOR UPDATE':''));
    $q->execute([$s['id']]);$r=$q->fetch();
    if (!$r || !hash_equals((string)$r['session_digest'],registration_key_digest($s['key']))) return null;
    if (in_array($r['status'],['otp_sent','verified'],true) && strtotime((string)$r['expires_at'])<=time()) return null;
    return $r;
}
/**
 * تابع staff_registration_event: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $id, $event, $actor (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_event(PDO $pdo,int $id,string $event,?int $actor=null): void
{
    $pdo->prepare('INSERT INTO staff_registration_events(request_id,event_type,actor_user_id) VALUES(?,?,?)')->execute([$id,$event,$actor]);
}
/** A public application is NOT a personnel account until an administrator approves it. */
/**
 * تابع staff_registration_begin: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $cfg, $fields (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_begin(PDO $pdo,array $cfg,array $fields): bool
{
    if (!panel_activation_enabled($pdo,$cfg,'staff')) return false;
    $d=staff_signup_fields($fields);if ($d===null) return false;
    if (!registration_rate_take($pdo,'staff_start_ip',registration_ip(),50,3600)
       || !registration_rate_take($pdo,'staff_start_identity',$d['national'],5,3600)) return false;
    $secret=bin2hex(random_bytes(32));
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT id FROM personnel_positions WHERE id=? AND active=1 FOR UPDATE');
        $q->execute([$d['position']]);if (!$q->fetchColumn()) {$pdo->rollBack();return false;}
        // Do not expose which of the supplied identifiers is already used by a request.
        $q=$pdo->prepare('SELECT id,status,national_code,personnel_code,mobile,otp_sent_at,otp_expires_at,expires_at,created_at FROM staff_registration_requests WHERE national_code=? OR personnel_code=? FOR UPDATE');
        $q->execute([$d['national'],$d['code']]);$rows=$q->fetchAll();
        if (count($rows)>1) {$pdo->rollBack();return false;}
        $old=$rows[0]??null;
        // Existing pending/approved applications are immutable through the public form.
        // Unfinished applications can be recovered without a database DELETE.
        if ($old && ($old['national_code']!==$d['national'] || $old['personnel_code']!==$d['code']
              || !staff_registration_can_reopen($old,$d,time()))) {
            $pdo->rollBack();return false;
        }
        if ($old) {
            $id=(int)$old['id'];
            $q=$pdo->prepare("UPDATE staff_registration_requests SET first_name=?,last_name=?,position_id=?,mobile=?,emergency_mobile=?,session_digest=?,status='otp_sent',otp_digest=NULL,otp_sent_at=NULL,otp_expires_at=NULL,otp_attempts=0,mobile_verified_at=NULL,password_hash=NULL,expires_at=DATE_ADD(NOW(),INTERVAL 30 MINUTE),reviewed_by=NULL,reviewed_at=NULL,reviewed_note=NULL,linked_user_id=NULL WHERE id=?");
            $q->execute([$d['first'],$d['last'],$d['position'],$d['mobile'],$d['emergency'],registration_key_digest($secret),$id]);
        } else {
            $q=$pdo->prepare("INSERT INTO staff_registration_requests(first_name,last_name,national_code,personnel_code,position_id,mobile,emergency_mobile,session_digest,expires_at) VALUES(?,?,?,?,?,?,?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))");
            $q->execute([$d['first'],$d['last'],$d['national'],$d['code'],$d['position'],$d['mobile'],$d['emergency'],registration_key_digest($secret)]);
            $id=(int)$pdo->lastInsertId();
        }
        staff_registration_event($pdo,$id,'started');
        $pdo->commit();
        session_regenerate_id(true);
        $_SESSION['_staff_registration']=['id'=>$id,'key'=>$secret];
        return true;
    } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack();throw $e; }
}
/** Persist a new OTP before network I/O; stale SMS responses cannot overwrite a newer challenge. */
/**
 * تابع staff_registration_send: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $cfg (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_send(PDO $pdo,array $cfg): bool
{
    if (!panel_activation_enabled($pdo,$cfg,'staff')) return false;
    $state=staff_registration_state($pdo);if(!$state || $state['status']!=='otp_sent') return false;
    $mobile=(string)$state['mobile'];$id=(int)$state['id'];
    if ($state['otp_sent_at'] && strtotime((string)$state['otp_sent_at'])>time()-90) return false;
    if (!registration_rate_take($pdo,'staff_sms_phone_hour',$mobile,6,3600)
        || !registration_rate_take($pdo,'staff_sms_phone_day',$mobile,12,86400)
        || !registration_rate_take($pdo,'staff_sms_ip_hour',registration_ip(),100,3600)
        || !registration_rate_take($pdo,'staff_sms_identity_day',$state['national_code'],6,86400)) return false;
    $otp=registration_otp();$digest=registration_otp_digest((string)$cfg['registration_otp_pepper'],$id,$mobile,$otp);
    $pdo->beginTransaction();
    try {
        $r=staff_registration_state($pdo,true);
        if (!$r || $r['status']!=='otp_sent' || ($r['otp_sent_at'] && strtotime((string)$r['otp_sent_at'])>time()-90)) {$pdo->rollBack();return false;}
        $pdo->prepare('UPDATE staff_registration_requests SET otp_digest=?,otp_sent_at=NOW(),otp_expires_at=DATE_ADD(NOW(),INTERVAL 5 MINUTE),otp_attempts=0 WHERE id=?')->execute([$digest,$id]);
        $pdo->commit();
    } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    $sent=limosms_send_pattern($cfg,$mobile,$otp);
    $pdo->beginTransaction();
    try {
        $r=staff_registration_state($pdo,true);
        if ($r && hash_equals($digest,(string)($r['otp_digest']??''))) {
            staff_registration_event($pdo,$id,$sent?'sms_accepted':'sms_failed');
            if (!$sent) $pdo->prepare('UPDATE staff_registration_requests SET otp_digest=NULL,otp_expires_at=NULL,otp_sent_at=NULL WHERE id=?')->execute([$id]);
        }
        $pdo->commit();
    } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    return $sent;
}
/**
 * تابع staff_registration_verify: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $pepper, $code (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_verify(PDO $pdo,string $pepper,string $code): bool
{
    $code=normalize_digits($code);
    if (!preg_match('/^[0-9]{6}$/D',$code)) return false;
    if (!registration_rate_take($pdo,'staff_verify_ip',registration_ip(),80,3600)) return false;
    $pdo->beginTransaction();
    try {
        $r=staff_registration_state($pdo,true);
        if (!$r || $r['status']!=='otp_sent' || !$r['otp_digest'] || !$r['otp_expires_at'] || strtotime((string)$r['otp_expires_at'])<=time() || (int)$r['otp_attempts']>=5) { $pdo->rollBack();return false; }
        $digest=registration_otp_digest($pepper,(int)$r['id'],(string)$r['mobile'],$code);
        if (!hash_equals((string)$r['otp_digest'],$digest)) {
            $pdo->prepare('UPDATE staff_registration_requests SET otp_attempts=otp_attempts+1 WHERE id=?')->execute([(int)$r['id']]);
            staff_registration_event($pdo,(int)$r['id'],'sms_rejected');
            $pdo->commit();return false;
        }
        $pdo->prepare("UPDATE staff_registration_requests SET status='verified',mobile_verified_at=NOW(),otp_digest=NULL,otp_expires_at=NULL,expires_at=DATE_ADD(NOW(),INTERVAL 30 MINUTE) WHERE id=?")->execute([(int)$r['id']]);
        staff_registration_event($pdo,(int)$r['id'],'sms_verified');
        $pdo->commit();return true;
    } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
/**
 * تابع staff_registration_submit: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $password, $confirmation (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_submit(PDO $pdo,string $password,string $confirmation): bool
{
    if (!hash_equals($password,$confirmation)) return false;
    try { personnel_password_validate($password,false); } catch (RuntimeException $error) { return false; }
    $hash=password_hash($password,PASSWORD_DEFAULT);
    $pdo->beginTransaction();
    try {
        $r=staff_registration_state($pdo,true);
        if (!$r || $r['status']!=='verified' || empty($r['mobile_verified_at'])) {$pdo->rollBack();return false;}
        $q=$pdo->prepare('SELECT active FROM personnel_positions WHERE id=? FOR UPDATE');$q->execute([(int)$r['position_id']]);
        if ((int)$q->fetchColumn()!==1) {$pdo->rollBack();return false;}
        $pdo->prepare("UPDATE staff_registration_requests SET status='pending',password_hash=?,otp_digest=NULL WHERE id=?")->execute([$hash,(int)$r['id']]);
        staff_registration_event($pdo,(int)$r['id'],'submitted');
        $pdo->commit();return true;
    } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
/** Shared, auditable cancellation; do not remove the row because identifiers are unique. */
/**
 * تابع staff_registration_mark_cancelled: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $id, $adminId, $reason (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_mark_cancelled(PDO $pdo, int $id, ?int $adminId, string $reason): void
{
    $digest=registration_key_digest(bin2hex(random_bytes(32)));
    $q=$pdo->prepare("UPDATE staff_registration_requests SET status='rejected',session_digest=?,
         otp_digest=NULL,otp_sent_at=NULL,otp_expires_at=NULL,otp_attempts=0,
         mobile_verified_at=NULL,password_hash=NULL,expires_at=NOW(),
         reviewed_by=?,reviewed_at=NOW(),reviewed_note=? WHERE id=?");
    $q->execute([$digest,$adminId,$reason,$id]);
    staff_registration_event($pdo,$id,'rejected',$adminId);
}

/** Applicant cancels a partly completed application in the SAME verified session. */
/**
 * تابع staff_registration_cancel_current: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_cancel_current(PDO $pdo): bool
{
    $pdo->beginTransaction();
    try {
        $row=staff_registration_state($pdo,true);
        if (!$row || !in_array($row['status'],['otp_sent','verified'],true)) {$pdo->rollBack();return false;}
        staff_registration_mark_cancelled($pdo,(int)$row['id'],null,'لغو توسط متقاضی پیش از تکمیل ثبت‌نام');
        $pdo->commit();
        unset($_SESSION['_staff_registration']);
        return true;
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/** Admin release for abandoned/incorrect OTP forms; NEVER cancels pending/approved. */
/**
 * تابع staff_registration_cancel_by_admin: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $requestId, $adminId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_cancel_by_admin(PDO $pdo,int $requestId,int $adminId): bool
{
    if ($requestId<1 || $adminId<1) return false;
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT id,status FROM staff_registration_requests WHERE id=? FOR UPDATE');
        $q->execute([$requestId]);$row=$q->fetch();
        if (!$row || !in_array($row['status'],['otp_sent','verified'],true)) {$pdo->rollBack();return false;}
        staff_registration_mark_cancelled($pdo,$requestId,$adminId,'لغو توسط مدیر؛ درخواست ناتمام');
        $pdo->commit();return true;
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/** Only a real admin can promote an OTP-verified request to an actual personnel account. */
/**
 * تابع staff_registration_review: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $requestId, $adminId, $approve, $note, $privilegedConfirmed (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/staff_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function staff_registration_review(PDO $pdo,int $requestId,int $adminId,bool $approve,string $note,bool $privilegedConfirmed=false): array
{
    if ($requestId<1) throw new RuntimeException('درخواست معتبر نیست.');
    $pdo->beginTransaction();
    try {
        personnel_password_require_admin($pdo,$adminId);
        $q=$pdo->prepare('SELECT * FROM staff_registration_requests WHERE id=? FOR UPDATE');$q->execute([$requestId]);$r=$q->fetch();
        if (!$r || $r['status']!=='pending' || !$r['mobile_verified_at']) throw new RuntimeException('درخواست در انتظار تأیید یافت نشد.');
        $result=['approved'=>false,'username'=>''];
        if ($approve) {
            if(!is_string($r['password_hash']) || $r['password_hash']==='' || !password_get_info((string)$r['password_hash'])['algo']) throw new RuntimeException('رمز ثبت‌شده معتبر نیست؛ درخواست مجدداً ثبت شود.');
            $q=$pdo->prepare('SELECT id FROM personnel_positions WHERE id=? AND active=1 LOCK IN SHARE MODE');$q->execute([(int)$r['position_id']]);
            if(!$q->fetchColumn()) throw new RuntimeException('سمت غیرفعال شده است؛ درخواست را رد و مجدداً ثبت کنید.');
            $q=$pdo->prepare('SELECT COUNT(*) FROM admin_position_permissions WHERE position_id=?');$q->execute([(int)$r['position_id']]);
            if((int)$q->fetchColumn()>0 && !$privilegedConfirmed) throw new RuntimeException('این سمت دسترسی مدیریتی دارد؛ تأیید صریح سطح دسترسی لازم است.');
            $q=$pdo->prepare("SELECT u.id,u.role,u.first_name,u.last_name,u.username,pp.position_id,pp.national_code,pp.personnel_code
                FROM personnel_profiles pp JOIN users u ON u.id=pp.user_id
                WHERE pp.personnel_code=? OR pp.national_code=?");
            $q->execute([$r['personnel_code'],$r['national_code']]);$matches=$q->fetchAll();
            if(count($matches)>1) throw new RuntimeException('کد ملی و کد پرسنلی به دو پرونده متفاوت اشاره دارند. ابتدا اطلاعات را اصلاح کنید.');
            $existing=$matches[0]??null;
            if ($existing) {
                personnel_profile_target($pdo,(int)$existing['id']);
                personnel_profile_locked($pdo,(int)$existing['id']);
                $q=$pdo->prepare('SELECT u.id,u.role,u.first_name,u.last_name,u.username,pp.position_id,pp.national_code,pp.personnel_code FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id WHERE u.id=? FOR UPDATE');
                $q->execute([(int)$existing['id']]);$existing=$q->fetch();
                if(!$existing)throw new RuntimeException('پرونده هم‌زمان تغییر کرده است؛ بررسی دستی لازم است.');
                if ($existing['role']!=='teacher' || trim($existing['first_name'])!==trim($r['first_name']) || trim($existing['last_name'])!==trim($r['last_name'])
                   || ($existing['national_code']!==null && $existing['national_code']!==$r['national_code'])
                   || (int)($existing['position_id']??0)!==(int)$r['position_id']
                   || (string)$existing['personnel_code']!==(string)$r['personnel_code'])
                    throw new RuntimeException('اطلاعات پرونده موجود با درخواست مطابقت ندارد. بررسی دستی لازم است.');
                $uid=(int)$existing['id'];
                personnel_password_registration_activate($pdo,$adminId,$uid,(string)$r['password_hash']);
                personnel_profile_phone($pdo,$uid,(string)$r['mobile']);
                personnel_profile_save($pdo,$uid,['national_code'=>$r['national_code'],'emergency_mobile'=>$r['emergency_mobile'],'mobile_verified_at'=>$pdo->query('SELECT NOW()')->fetchColumn()]);
                $username=(string)$existing['username'];
            } else {
                $username=$r['national_code'];
                $q=$pdo->prepare('SELECT id FROM users WHERE username=? FOR UPDATE');$q->execute([$username]);
                if ($q->fetchColumn()) throw new RuntimeException('نام کاربری کد ملی قبلاً استفاده شده است؛ پرونده را دستی بررسی کنید.');
                $pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,phone,active) VALUES(?,?,'teacher',?,?,?,1)")
                    ->execute([$username,$r['password_hash'],$r['first_name'],$r['last_name'],$r['mobile']]);
                $uid=(int)$pdo->lastInsertId();
                personnel_profile_save($pdo,$uid,['position_id'=>(int)$r['position_id'],'personnel_code'=>$r['personnel_code'],'national_code'=>$r['national_code'],'emergency_mobile'=>$r['emergency_mobile'],'mobile_verified_at'=>$pdo->query('SELECT NOW()')->fetchColumn(),'registration_source'=>'self_registration']);
            }
            $pdo->prepare("UPDATE staff_registration_requests SET status='approved',linked_user_id=?,password_hash=NULL,reviewed_by=?,reviewed_at=NOW(),reviewed_note=? WHERE id=?")
                ->execute([$uid,$adminId,$note,$requestId]);
            staff_registration_event($pdo,$requestId,'approved',$adminId);
            $result=['approved'=>true,'username'=>$username];
        } else {
            $pdo->prepare("UPDATE staff_registration_requests SET status='rejected',password_hash=NULL,otp_digest=NULL,reviewed_by=?,reviewed_at=NOW(),reviewed_note=? WHERE id=?")
                ->execute([$adminId,$note,$requestId]);
            staff_registration_event($pdo,$requestId,'rejected',$adminId);
        }
        $pdo->commit();return $result;
    } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
