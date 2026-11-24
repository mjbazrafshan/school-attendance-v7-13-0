<?php
/**
 * راهنمای فایل: includes/student_registration_service.php
 * مسئولیت: مراحل ثبت‌نام دانش‌آموز، تطبیق هویت اولیه و ایجاد حساب مرتبط با پرونده.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: /sms_limosms.php, /student_portal_helpers.php, /student_registration_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, majors, mobile, school_classes, student_account_events, student_accounts, student_contact_profiles, student_registration_events, student_registration_rate_limits, student_registration_requests, students, the, unavailable, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
require_once __DIR__ . '/student_registration_helpers.php';
require_once __DIR__ . '/student_portal_helpers.php';
require_once __DIR__ . '/sms_limosms.php';

/**
 * تابع registration_ip: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_ip(): string
{
    // Never trust arbitrary forwarding headers on shared hosting.
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 100);
}
/** Transaction-safe, DB-backed abuse limiter. The attempt counts even on failed verification. */
/**
 * تابع registration_rate_take: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $category, $rawValue, $max, $windowSeconds (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_rate_take(PDO $pdo, string $category, string $rawValue, int $max, int $windowSeconds): bool
{
    global $config;
    $key = hash_hmac('sha256', $category . ':' . $rawValue, (string)$config['registration_otp_pepper']);
    $now = time();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT IGNORE INTO student_registration_rate_limits(rate_key,window_start,attempts) VALUES(?,NOW(),0)')->execute([$key]);
        $q=$pdo->prepare('SELECT attempts,UNIX_TIMESTAMP(window_start) AS window_time FROM student_registration_rate_limits WHERE rate_key=? FOR UPDATE');
        $q->execute([$key]);
        $row=$q->fetch();
        if (!$row) throw new RuntimeException('Rate-limit table unavailable');
        $attempts = ($now-(int)$row['window_time'] >= $windowSeconds) ? 0 : (int)$row['attempts'];
        if ($attempts >= $max) { $pdo->commit(); return false; }
        if ($attempts === 0) {
            $pdo->prepare('UPDATE student_registration_rate_limits SET attempts=1,window_start=NOW() WHERE rate_key=?')->execute([$key]);
        } else {
            $pdo->prepare('UPDATE student_registration_rate_limits SET attempts=attempts+1 WHERE rate_key=?')->execute([$key]);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
/** Fetch only a request proven to belong to this browser session. */
/**
 * تابع registration_state: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $forUpdate (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_state(PDO $pdo, bool $forUpdate = false): ?array
{
    $session = $_SESSION['_student_registration'] ?? null;
    if (!is_array($session) || !is_int($session['id'] ?? null) || !is_string($session['key'] ?? null)) return null;
    $q=$pdo->prepare('SELECT * FROM student_registration_requests WHERE id=?' . ($forUpdate ? ' FOR UPDATE' : ''));
    $q->execute([$session['id']]);
    $row=$q->fetch();
    if (!$row || !hash_equals((string)$row['session_digest'], registration_key_digest($session['key']))) return null;
    if (strtotime((string)$row['expires_at']) <= time() || $row['status'] === 'completed') return null;
    return $row;
}
/**
 * تابع registration_event: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $requestId, $studentId, $event (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_event(PDO $pdo, int $requestId, int $studentId, string $event): void
{
    global $config;
    $pdo->prepare('INSERT INTO student_registration_events(request_id,student_id,event_type,ip_digest) VALUES(?,?,?,?)')
        ->execute([$requestId,$studentId,$event,hash_hmac('sha256',registration_ip(),(string)$config['registration_otp_pepper'])]);
}
/** Starts a new browser-bound registration; returns false without telling which identity matched. */
/**
 * تابع registration_start: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $national, $gradeId, $majorId, $pepper (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_start(PDO $pdo, string $national, int $gradeId, int $majorId, string $pepper): bool
{
    // School databases may contain legacy mixed Persian/Arabic/ASCII digits.
    // Compare normalized values for all records so duplicate identities across any grade/year
    // fail closed, not just those represented by the same exact byte sequence.
    $matches=[];
    $scan=$pdo->query("SELECT id,national_code FROM students WHERE national_code IS NOT NULL AND national_code<>''");
    while ($row=$scan->fetch()) {
        if (normalize_digits(trim((string)$row['national_code'])) === $national) {
            $matches[]=(int)$row['id'];
            if (count($matches)>1) break;
        }
    }
    $scan->closeCursor();
    if (count($matches)!==1) return false;
    $id=$matches[0];
    $q=$pdo->prepare('SELECT s.id,s.national_code,s.active,c.grade_id,c.major_id,c.active AS class_active,
       ay.is_current,m.active AS major_active,sa.student_id AS existing_account
       FROM students s LEFT JOIN school_classes c ON c.id=s.class_id
       LEFT JOIN academic_years ay ON ay.id=c.academic_year_id
       LEFT JOIN majors m ON m.id=c.major_id
       LEFT JOIN student_accounts sa ON sa.student_id=s.id WHERE s.id=? LIMIT 1');
    $q->execute([$id]);
    $match=$q->fetch();
    if (!$match || registration_national_code((string)$match['national_code']) !== $national ||
        (int)$match['active']!==1 || (int)$match['class_active']!==1 || (int)$match['is_current']!==1 ||
        (int)$match['major_active']!==1 || (int)$match['grade_id']!==$gradeId ||
        (int)$match['major_id']!==$majorId || $match['existing_account']!==null) return false;
    // Multiple academic years marked current are a configuration error: do not guess.
    if ((int)$pdo->query('SELECT COUNT(*) FROM academic_years WHERE is_current=1')->fetchColumn()!==1) return false;
    $secret=bin2hex(random_bytes(32));
    $identityDigest=hash_hmac('sha256','national:'.$national,$pepper);
    $pdo->beginTransaction();
    try {
        // One registration per student; serialize with manual administrative account provisioning.
        $s=$pdo->prepare('SELECT id,active FROM students WHERE id=? FOR UPDATE');$s->execute([$id]);
        if ((int)($s->fetch()['active'] ?? 0)!==1) { $pdo->rollBack(); return false; }
        $linked=$pdo->prepare('SELECT student_id FROM student_accounts WHERE student_id=? FOR UPDATE');$linked->execute([$id]);
        if ($linked->fetch()) { $pdo->rollBack(); return false; }
        $q=$pdo->prepare('SELECT id,status,expires_at FROM student_registration_requests WHERE student_id=? FOR UPDATE');$q->execute([$id]);$existing=$q->fetch();
        if ($existing && $existing['status'] === 'verified' && strtotime((string)$existing['expires_at']) > time()) {
            $pdo->rollBack();return false;
        }
        if ($existing) {
            $requestId=(int)$existing['id'];
            $pdo->prepare("UPDATE student_registration_requests SET session_digest=?,identity_digest=?,grade_id=?,major_id=?,status='identified',mobile=NULL,mobile_owner=NULL,otp_digest=NULL,otp_expires_at=NULL,otp_sent_at=NULL,otp_attempts=0,verified_at=NULL,guardian_name_pending=NULL,guardian_mobile_pending=NULL,guardian_otp_digest=NULL,guardian_otp_expires_at=NULL,guardian_otp_sent_at=NULL,guardian_otp_attempts=0,guardian_verified_at=NULL,expires_at=DATE_ADD(NOW(),INTERVAL 30 MINUTE),completed_at=NULL,updated_at=NOW() WHERE id=?")
                ->execute([registration_key_digest($secret),$identityDigest,$gradeId,$majorId,$requestId]);
        } else {
            $pdo->prepare("INSERT INTO student_registration_requests(student_id,session_digest,identity_digest,grade_id,major_id,status,expires_at) VALUES(?,?,?,?,?,'identified',DATE_ADD(NOW(),INTERVAL 30 MINUTE))")
                ->execute([$id,registration_key_digest($secret),$identityDigest,$gradeId,$majorId]);
            $requestId=(int)$pdo->lastInsertId();
        }
        registration_event($pdo,$requestId,$id,'identified');
        $pdo->commit();
        session_regenerate_id(true);
        $_SESSION['_student_registration']=['id'=>$requestId,'key'=>$secret];
        return true;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
/** Reserve one SMS attempt before the remote call; do not keep a DB transaction open across a network request. */
/**
 * تابع registration_send_otp: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $config, $mobile, $owner (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_send_otp(PDO $pdo, array $config, string $mobile, string $owner): bool
{
    if ($owner !== 'student' || !registration_mobile($mobile)) return false;
    $row=registration_state($pdo);
    if (!$row || !in_array($row['status'],['identified','otp_sent'],true)) return false;
    if ($row['otp_sent_at'] !== null && strtotime((string)$row['otp_sent_at']) > time()-90) return false;
    $id=(int)$row['id'];$studentId=(int)$row['student_id'];
    $ip=registration_ip();
    if (!registration_rate_take($pdo,'sms_phone_hour',$mobile,6,3600) ||
        !registration_rate_take($pdo,'sms_phone_day',$mobile,12,86400) ||
        !registration_rate_take($pdo,'sms_ip_hour',$ip,120,3600) ||
        !registration_rate_take($pdo,'sms_student_day',(string)$studentId,5,86400)) return false;
    $otp=registration_otp();
    $pdo->beginTransaction();
    try {
        $state=registration_state($pdo,true);
        if (!$state || !in_array($state['status'],['identified','otp_sent'],true)) { $pdo->rollBack();return false; }
        if ($state['otp_sent_at'] !== null && strtotime($state['otp_sent_at']) > time()-90) { $pdo->rollBack();return false; }
        $digest=registration_otp_digest((string)$config['registration_otp_pepper'],$id,$mobile,$otp);
        $pdo->prepare("UPDATE student_registration_requests SET status='otp_sent',mobile=?,mobile_owner=?,otp_digest=?,otp_attempts=0,otp_expires_at=DATE_ADD(NOW(),INTERVAL 5 MINUTE),otp_sent_at=NOW(),verified_at=NULL,updated_at=NOW() WHERE id=?")
            ->execute([$mobile,$owner,$digest,$id]);
        registration_event($pdo,$id,$studentId,'sms_requested');
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    $ok=limosms_send_pattern($config,$mobile,$otp);
    $pdo->beginTransaction();
    try {
        $state=registration_state($pdo,true);
        // An older response must not modify a more recent attempt.
        if ($state && hash_equals((string)($state['otp_digest'] ?? ''),$digest)) {
            if ($ok) {
                registration_event($pdo,$id,$studentId,'sms_accepted');
            } else {
                $pdo->prepare("UPDATE student_registration_requests SET status='identified',otp_digest=NULL,otp_expires_at=NULL,updated_at=NOW() WHERE id=?")->execute([$id]);
                registration_event($pdo,$id,$studentId,'sms_failed');
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return $ok;
}
/**
 * تابع registration_verify_otp: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $pepper, $code (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_verify_otp(PDO $pdo, string $pepper, string $code): bool
{
    if (!preg_match('/^[0-9]{6}$/D',$code)) return false;
    $pdo->beginTransaction();
    try {
        $row=registration_state($pdo,true);
        if (!$row || $row['status']!=='otp_sent' || $row['mobile_owner']!=='student' || $row['otp_digest']===null ||
            strtotime((string)$row['otp_expires_at']) <= time() || (int)$row['otp_attempts']>=5) {
            $pdo->rollBack();return false;
        }
        $id=(int)$row['id'];$studentId=(int)$row['student_id'];
        $expected=registration_otp_digest($pepper,$id,(string)$row['mobile'],$code);
        if (!hash_equals((string)$row['otp_digest'],$expected)) {
            $pdo->prepare('UPDATE student_registration_requests SET otp_attempts=otp_attempts+1 WHERE id=?')->execute([$id]);
            registration_event($pdo,$id,$studentId,'otp_rejected');
            $pdo->commit();return false;
        }
        $pdo->prepare("UPDATE student_registration_requests SET status='verified',otp_digest=NULL,otp_expires_at=NULL,verified_at=NOW(),updated_at=NOW() WHERE id=?")
            ->execute([$id]);
        registration_event($pdo,$id,$studentId,'phone_verified');
        $pdo->commit();return true;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack();throw $e; }
}
/** Allows editing the primary mobile without losing the verified student identity. */
/**
 * تابع registration_edit_primary_phone: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_edit_primary_phone(PDO $pdo): bool
{
    $pdo->beginTransaction();
    try {
        $row=registration_state($pdo,true);
        if (!$row || !in_array($row['status'],['otp_sent','verified'],true)) { $pdo->rollBack();return false; }
        $pdo->prepare("UPDATE student_registration_requests SET status='identified',otp_digest=NULL,otp_expires_at=NULL,verified_at=NULL,
          guardian_name_pending=NULL,guardian_mobile_pending=NULL,guardian_verified_at=NULL,
          guardian_otp_digest=NULL,guardian_otp_expires_at=NULL,guardian_otp_sent_at=NULL,guardian_otp_attempts=0,
          expires_at=DATE_ADD(NOW(),INTERVAL 30 MINUTE) WHERE id=?")
          ->execute([(int)$row['id']]);
        $pdo->commit();return true;
    } catch (Throwable $ex) {if ($pdo->inTransaction()) $pdo->rollBack();throw $ex;}
}

/** Reopen guardian details while preserving the already verified primary mobile. */
/**
 * تابع registration_edit_guardian: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_edit_guardian(PDO $pdo): bool
{
    $pdo->beginTransaction();
    try {
        $row=registration_state($pdo,true);
        if (!$row || $row['status']!=='verified') { $pdo->rollBack();return false; }
        $pdo->prepare('UPDATE student_registration_requests SET guardian_verified_at=NULL,guardian_otp_digest=NULL,
           guardian_otp_expires_at=NULL,guardian_otp_attempts=0,
           expires_at=DATE_ADD(NOW(),INTERVAL 30 MINUTE) WHERE id=?')->execute([(int)$row['id']]);
        $pdo->commit();return true;
    } catch (Throwable $ex) {if ($pdo->inTransaction()) $pdo->rollBack();throw $ex;}
}

/** Guardian mobile must differ from the separately verified student mobile. */
/**
 * تابع registration_guardian_start: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $config, $guardianName, $guardianPhone (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_guardian_start(PDO $pdo, array $config, string $guardianName, string $guardianPhone): string
{
    $normalizedPhone=registration_mobile($guardianPhone);
    if (!registration_valid_name($guardianName) || $normalizedPhone===null) return 'invalid';
    $guardianPhone=$normalizedPhone;
    $state=registration_state($pdo);
    if (!$state || $state['status'] !== 'verified' || $state['mobile_owner'] !== 'student') return 'invalid';
    if (!registration_distinct_mobile_pair((string)$state['mobile'], $guardianPhone)) return 'same_mobile';
    if ($state['guardian_otp_sent_at'] && strtotime((string)$state['guardian_otp_sent_at']) > time()-90) return 'cooldown';
    if (!registration_rate_take($pdo,'guardian_phone_hour',$guardianPhone,6,3600) ||
        !registration_rate_take($pdo,'guardian_student_day',(string)$state['student_id'],8,86400) ||
        !registration_rate_take($pdo,'guardian_ip_hour',registration_ip(),120,3600)) return 'limited';
    $otp=registration_otp();
    $pdo->beginTransaction();
    try {
        $locked=registration_state($pdo,true);
        if (!$locked || $locked['status']!=='verified' || $locked['mobile_owner']!=='student' ||
            !registration_distinct_mobile_pair((string)$locked['mobile'], $guardianPhone)) { $pdo->rollBack(); return 'same_mobile'; }
        if ($locked['guardian_otp_sent_at'] && strtotime((string)$locked['guardian_otp_sent_at'])>time()-90) { $pdo->rollBack(); return 'cooldown'; }
        $digest=registration_otp_digest((string)$config['registration_otp_pepper'],(int)$locked['id'],$guardianPhone,$otp);
        $pdo->prepare('UPDATE student_registration_requests SET guardian_name_pending=?,guardian_mobile_pending=?,guardian_otp_digest=?,guardian_otp_expires_at=DATE_ADD(NOW(),INTERVAL 5 MINUTE),guardian_otp_sent_at=NOW(),guardian_otp_attempts=0,guardian_verified_at=NULL,expires_at=DATE_ADD(NOW(),INTERVAL 30 MINUTE) WHERE id=?')
            ->execute([$guardianName,$guardianPhone,$digest,(int)$locked['id']]);
        registration_event($pdo,(int)$locked['id'],(int)$locked['student_id'],'guardian_sms_requested');
        $pdo->commit();
    } catch (Throwable $e) {if ($pdo->inTransaction()) $pdo->rollBack();throw $e;}
    $sent=limosms_send_pattern($config,$guardianPhone,$otp);
    $pdo->beginTransaction();
    try {
        $locked=registration_state($pdo,true);
        if ($locked && hash_equals((string)($locked['guardian_otp_digest']??''),$digest)) {
            if ($sent) registration_event($pdo,(int)$locked['id'],(int)$locked['student_id'],'guardian_sms_accepted');
            else {
                $pdo->prepare('UPDATE student_registration_requests SET guardian_otp_digest=NULL,guardian_otp_expires_at=NULL WHERE id=?')->execute([(int)$locked['id']]);
                registration_event($pdo,(int)$locked['id'],(int)$locked['student_id'],'guardian_sms_failed');
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {if ($pdo->inTransaction()) $pdo->rollBack();throw $e;}
    return $sent?'sent':'failed';
}
/**
 * تابع registration_guardian_verify: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $pepper, $otp (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_guardian_verify(PDO $pdo, string $pepper, string $otp): bool
{
    if (!preg_match('/^[0-9]{6}$/D',$otp)) return false;
    $pdo->beginTransaction();
    try {
        $row=registration_state($pdo,true);
        if (!$row || $row['status']!=='verified' || $row['mobile_owner']!=='student' ||
            !registration_distinct_mobile_pair((string)$row['mobile'], (string)$row['guardian_mobile_pending']) ||
            !$row['guardian_otp_digest'] ||
            !$row['guardian_otp_expires_at'] || strtotime((string)$row['guardian_otp_expires_at'])<=time() || (int)$row['guardian_otp_attempts']>=5) {
            $pdo->rollBack();return false;
        }
        $expected=registration_otp_digest($pepper,(int)$row['id'],(string)$row['guardian_mobile_pending'],$otp);
        if (!hash_equals((string)$row['guardian_otp_digest'],$expected)) {
            $pdo->prepare('UPDATE student_registration_requests SET guardian_otp_attempts=guardian_otp_attempts+1 WHERE id=?')->execute([(int)$row['id']]);
            registration_event($pdo,(int)$row['id'],(int)$row['student_id'],'guardian_otp_rejected');
            $pdo->commit();return false;
        }
        $pdo->prepare('UPDATE student_registration_requests SET guardian_verified_at=NOW(),guardian_otp_digest=NULL,guardian_otp_expires_at=NULL,expires_at=DATE_ADD(NOW(),INTERVAL 30 MINUTE) WHERE id=?')
            ->execute([(int)$row['id']]);
        registration_event($pdo,(int)$row['id'],(int)$row['student_id'],'guardian_phone_verified');
        $pdo->commit();return true;
    } catch (Throwable $e) {if ($pdo->inTransaction()) $pdo->rollBack();throw $e;}
}
/** Atomic, exactly-once account creation linked to the existing student record. */
/**
 * تابع registration_complete: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $pepper, $password, $emergencyPhone (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_complete(PDO $pdo, string $pepper, string $password, ?string $emergencyPhone): ?array
{
    $pdo->beginTransaction();
    try {
        $first=registration_state($pdo,true);
        if (!$first || $first['status'] !== 'verified' || !$first['verified_at'] || strtotime((string)$first['verified_at']) <= time()-3600 ||
            !$first['guardian_verified_at'] || strtotime((string)$first['guardian_verified_at']) <= time()-1800 ||
            !registration_valid_name((string)$first['guardian_name_pending']) || $first['mobile_owner']!=='student' ||
            !registration_distinct_mobile_pair((string)$first['mobile'], (string)$first['guardian_mobile_pending'])) {
            $pdo->rollBack();return null;
        }
        $id=(int)$first['id'];$studentId=(int)$first['student_id'];
        // Recheck active class/year and lock students to serialize with admin provisioning.
        $q=$pdo->prepare('SELECT s.id,s.student_code,s.first_name,s.last_name,s.national_code,s.active,c.grade_id,c.major_id,c.active AS class_active,ay.is_current
           FROM students s JOIN school_classes c ON c.id=s.class_id JOIN academic_years ay ON ay.id=c.academic_year_id
           WHERE s.id=? FOR UPDATE');$q->execute([$studentId]);$student=$q->fetch();
        if (!$student || (int)$student['active']!==1 || (int)$student['class_active']!==1 || (int)$student['is_current']!==1 ||
            (int)$student['grade_id']!==(int)$first['grade_id'] || (int)$student['major_id']!==(int)$first['major_id'] ||
            !hash_equals((string)$first['identity_digest'], hash_hmac('sha256','national:'.normalize_digits(trim((string)$student['national_code'])),$pepper))) { $pdo->rollBack();return null; }
        $q=$pdo->prepare('SELECT user_id FROM student_accounts WHERE student_id=? FOR UPDATE');$q->execute([$studentId]);
        if ($q->fetch()) { $pdo->rollBack();return null; }
        $username=registration_national_code((string)$student['national_code']);
        if($username===null)throw new RuntimeException('کد ملی پرونده دانش‌آموز معتبر نیست.');
        $q=$pdo->prepare('SELECT id FROM users WHERE username=? FOR UPDATE');$q->execute([$username]);
        if($q->fetchColumn())throw new RuntimeException('نام کاربری کد ملی قبلاً استفاده شده؛ به مسئول مدرسه مراجعه کنید.');
        $error=student_password_error($password,$username,(string)$student['student_code']);
        if ($error!==null) { $pdo->rollBack();throw new InvalidArgumentException($error); }
        $pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,phone,active) VALUES(?,?,'student',?,?,?,1)")
            ->execute([$username,password_hash($password,PASSWORD_DEFAULT),$student['first_name'],$student['last_name'],$first['mobile']]);
        $userId=(int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO student_accounts(student_id,user_id,must_change_password,provisioned_by,provisioning_source) VALUES(?,?,0,NULL,'self_registration')")
            ->execute([$studentId,$userId]);
        $pdo->prepare('INSERT INTO student_contact_profiles(student_id,mobile,mobile_owner,mobile_verified_at,guardian_name,guardian_phone,guardian_mobile_verified_at,emergency_phone,consent_at)
            VALUES(?,?,?,NOW(),?,?,?, ?,NOW()) ON DUPLICATE KEY UPDATE mobile=VALUES(mobile),mobile_owner=VALUES(mobile_owner),mobile_verified_at=VALUES(mobile_verified_at),guardian_name=VALUES(guardian_name),guardian_phone=VALUES(guardian_phone),guardian_mobile_verified_at=VALUES(guardian_mobile_verified_at),emergency_phone=VALUES(emergency_phone),consent_at=NOW()')
            ->execute([$studentId,$first['mobile'],$first['mobile_owner'],$first['guardian_name_pending'],$first['guardian_mobile_pending'],$first['guardian_verified_at'],$emergencyPhone]);
        $pdo->prepare("INSERT INTO student_account_events(student_id,user_id,event_type,actor_user_id) VALUES(?,?,'self_registered',NULL)")
            ->execute([$studentId,$userId]);
        $pdo->prepare("UPDATE student_registration_requests SET status='completed',session_digest=?,completed_at=NOW(),updated_at=NOW() WHERE id=?")
            ->execute([registration_key_digest(bin2hex(random_bytes(32))),$id]);
        registration_event($pdo,$id,$studentId,'completed');
        $pdo->commit();
        unset($_SESSION['_student_registration']);
        return ['user_id'=>$userId,'username'=>$username,'auth_version'=>1];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack();throw $e; }
}
