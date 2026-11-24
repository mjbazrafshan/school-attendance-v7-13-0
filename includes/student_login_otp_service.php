<?php
/**
 * راهنمای فایل: includes/student_login_otp_service.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: /auth_security.php, /student_registration_service.php.
 * جدول‌های اشاره‌شده در SQL این فایل: POST, session_digest, student_accounts, student_contact_profiles, student_login_otp_requests, student_login_settings, students, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
require_once __DIR__.'/student_registration_service.php';
require_once __DIR__.'/auth_security.php';

/**
 * تابع student_otp_login_enabled: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $cfg (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_login_otp_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_otp_login_enabled(PDO $pdo, array $cfg): bool
{
    if (strlen((string)($cfg['registration_otp_pepper']??''))<32 ||
        strlen(trim((string)($cfg['limosms_api_key']??'')))<16 || (int)($cfg['limosms_otp_id']??0)<1) return false;
    return (int)$pdo->query('SELECT otp_login_enabled FROM student_login_settings WHERE id=1')->fetchColumn()===1;
}

/** Always returns the same user-facing result, even if the username is unknown. */
/**
 * تابع student_otp_login_request: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $cfg, $username (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_login_otp_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_otp_login_request(PDO $pdo, array $cfg, string $username): void
{
    if (!student_otp_login_enabled($pdo,$cfg)) return;
    $ip=registration_ip();
    if (!registration_rate_take($pdo,'login_otp_ip_hour',$ip,40,3600) ||
        !registration_rate_take($pdo,'login_otp_identity_hour',strtolower($username),5,3600)) return;
    $q=$pdo->prepare("SELECT u.id,cp.mobile,cp.mobile_owner,cp.guardian_phone,cp.mobile_verified_at,cp.guardian_mobile_verified_at
        FROM users u JOIN student_accounts sa ON sa.user_id=u.id
        JOIN students s ON s.id=sa.student_id
        JOIN student_contact_profiles cp ON cp.student_id=s.id
        WHERE u.username=? AND u.active=1 AND u.role='student' AND s.active=1 AND sa.must_change_password=0 LIMIT 1");
    $q->execute([$username]);$record=$q->fetch();
    if (!$record || $record['mobile_owner']!=='student' || !$record['mobile_verified_at'] || !$record['guardian_mobile_verified_at'] ||
        !registration_distinct_mobile_pair((string)$record['mobile'],(string)$record['guardian_phone'])) return;
    $uid=(int)$record['id']; $mobile=(string)$record['mobile'];
    if (!registration_rate_take($pdo,'login_otp_phone_day',$mobile,12,86400)) return;
    $secret=bin2hex(random_bytes(24));
    $code=student_login_otp_code();
    $digest=student_login_otp_digest((string)$cfg['registration_otp_pepper'],$uid,$secret,$code);
    $pdo->beginTransaction();
    try {
        // The primary key (user_id) ensures concurrent requests cannot create two valid challenges.
        $q=$pdo->prepare('SELECT otp_sent_at FROM student_login_otp_requests WHERE user_id=? FOR UPDATE');
        $q->execute([$uid]);$existing=$q->fetch();
        if ($existing && strtotime((string)$existing['otp_sent_at']) > time()-90) { $pdo->rollBack();return; }
        $pdo->prepare('INSERT INTO student_login_otp_requests(user_id,session_digest,mobile,otp_digest,otp_sent_at,otp_expires_at,attempts)
            VALUES(?,?,?,?,NOW(),DATE_ADD(NOW(),INTERVAL 3 MINUTE),0)
            ON DUPLICATE KEY UPDATE session_digest=VALUES(session_digest),mobile=VALUES(mobile),otp_digest=VALUES(otp_digest),otp_sent_at=VALUES(otp_sent_at),otp_expires_at=VALUES(otp_expires_at),attempts=0')
            ->execute([$uid,registration_key_digest($secret),$mobile,$digest]);
        $pdo->commit();
    } catch (Throwable $ex) {if ($pdo->inTransaction()) $pdo->rollBack();throw $ex;}
    $ok=limosms_send_pattern($cfg,$mobile,$code);
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT otp_digest FROM student_login_otp_requests WHERE user_id=? FOR UPDATE');
        $q->execute([$uid]);$active=$q->fetch();
        if ($active && hash_equals($digest,(string)$active['otp_digest']) && !$ok) {
            $pdo->prepare('DELETE FROM student_login_otp_requests WHERE user_id=?')->execute([$uid]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {if ($pdo->inTransaction()) $pdo->rollBack();throw $ex;}
    if ($ok) $_SESSION['_student_login_otp']=['uid'=>$uid,'secret'=>$secret];
}

/** Returns login details, never accepts a user_id from POST/GET. */
/**
 * تابع student_otp_login_verify: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $cfg, $code (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_login_otp_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_otp_login_verify(PDO $pdo, array $cfg, string $code): ?array
{
    if (!preg_match('/^[0-9]{4}$/D',$code) || !student_otp_login_enabled($pdo,$cfg)) return null;
    $state=$_SESSION['_student_login_otp']??null;
    if (!is_array($state) || !is_int($state['uid']??null) || !is_string($state['secret']??null)) return null;
    $uid=$state['uid'];
    if (!registration_rate_take($pdo,'login_otp_verify_ip',registration_ip(),50,3600)) return null;
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT * FROM student_login_otp_requests WHERE user_id=? FOR UPDATE');
        $q->execute([$uid]);$challenge=$q->fetch();
        if (!$challenge || !hash_equals((string)$challenge['session_digest'],registration_key_digest($state['secret'])) ||
            strtotime((string)$challenge['otp_expires_at']) <= time() || (int)$challenge['attempts']>=3) {
            $pdo->rollBack();return null;
        }
        $expect=student_login_otp_digest((string)$cfg['registration_otp_pepper'],$uid,$state['secret'],$code);
        if (!hash_equals((string)$challenge['otp_digest'],$expect)) {
            $pdo->prepare('UPDATE student_login_otp_requests SET attempts=attempts+1 WHERE user_id=?')->execute([$uid]);
            $pdo->commit();return null;
        }
        $q=$pdo->prepare("SELECT u.id,sa.auth_version,cp.mobile,cp.mobile_owner,cp.guardian_phone,cp.mobile_verified_at,cp.guardian_mobile_verified_at
            FROM users u JOIN student_accounts sa ON sa.user_id=u.id
            JOIN students s ON s.id=sa.student_id
            JOIN student_contact_profiles cp ON cp.student_id=s.id
            WHERE u.id=? AND u.active=1 AND u.role='student' AND s.active=1 AND sa.must_change_password=0 FOR UPDATE");
        $q->execute([$uid]);$student=$q->fetch();
        if (!$student || $student['mobile_owner']!=='student' || !$student['mobile_verified_at'] || !$student['guardian_mobile_verified_at'] ||
            !registration_distinct_mobile_pair((string)$student['mobile'],(string)$student['guardian_phone']) ||
            $student['mobile']!==$challenge['mobile']) { $pdo->rollBack();return null; }
        $pdo->prepare('DELETE FROM student_login_otp_requests WHERE user_id=?')->execute([$uid]);
        $pdo->commit();
        unset($_SESSION['_student_login_otp']);
        return ['user_id'=>(int)$student['id'],'auth_version'=>(int)$student['auth_version']];
    } catch (Throwable $ex) {if ($pdo->inTransaction()) $pdo->rollBack();throw $ex;}
}
