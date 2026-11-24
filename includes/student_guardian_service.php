<?php
/**
 * راهنمای فایل: includes/student_guardian_service.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: /student_registration_service.php.
 * جدول‌های اشاره‌شده در SQL این فایل: session_digest, student_accounts, student_contact_profiles, student_guardian_verifications, students, the, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
require_once __DIR__.'/student_registration_service.php';

/**
 * تابع student_guardian_request: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $config, $user, $name, $phone (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_guardian_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_guardian_request(PDO $pdo, array $config, array $user, string $name, string $phone): bool
{
    $normalizedPhone=registration_mobile($phone);
    if (!registration_valid_name($name) || $normalizedPhone===null ||
        strlen((string)($config['registration_otp_pepper']??''))<32) return false;
    $phone=$normalizedPhone;
    $sid=(int)$user['student_id'];$uid=(int)$user['id'];
    $q=$pdo->prepare('SELECT mobile,mobile_verified_at FROM student_contact_profiles WHERE student_id=?');
    $q->execute([$sid]);$profile=$q->fetch();
    if (!$profile || !$profile['mobile_verified_at'] ||
        !registration_distinct_mobile_pair((string)$profile['mobile'], $phone)) return false;
    if (!registration_rate_take($pdo,'guardian_update_user_day',(string)$uid,8,86400) ||
        !registration_rate_take($pdo,'guardian_update_phone_hour',$phone,6,3600) ||
        !registration_rate_take($pdo,'guardian_update_ip_hour',registration_ip(),90,3600)) return false;
    $secret=bin2hex(random_bytes(24));
    $otp=registration_otp();
    $digest=registration_otp_digest((string)$config['registration_otp_pepper'],$uid,$phone,$otp);
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT otp_sent_at FROM student_guardian_verifications WHERE user_id=? FOR UPDATE');
        $q->execute([$uid]);$old=$q->fetch();
        if ($old && strtotime((string)$old['otp_sent_at']) > time()-90) { $pdo->rollBack();return false; }
        $pdo->prepare('INSERT INTO student_guardian_verifications(user_id,student_id,session_digest,guardian_name,guardian_phone,otp_digest,otp_expires_at,otp_sent_at,attempts)
           VALUES(?,?,?,?,?,?,DATE_ADD(NOW(),INTERVAL 5 MINUTE),NOW(),0)
           ON DUPLICATE KEY UPDATE session_digest=VALUES(session_digest),guardian_name=VALUES(guardian_name),guardian_phone=VALUES(guardian_phone),otp_digest=VALUES(otp_digest),otp_expires_at=VALUES(otp_expires_at),otp_sent_at=VALUES(otp_sent_at),attempts=0')
           ->execute([$uid,$sid,registration_key_digest($secret),$name,$phone,$digest]);
        $pdo->commit();
    } catch (Throwable $ex) {if ($pdo->inTransaction()) $pdo->rollBack();throw $ex;}
    $ok=limosms_send_pattern($config,$phone,$otp);
    if (!$ok) {
        $pdo->prepare('DELETE FROM student_guardian_verifications WHERE user_id=? AND otp_digest=?')->execute([$uid,$digest]);
        return false;
    }
    $_SESSION['_student_guardian_verify']=['user_id'=>$uid,'secret'=>$secret];
    return true;
}

/**
 * تابع student_guardian_verify: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $config, $user, $otp (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_guardian_service.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_guardian_verify(PDO $pdo, array $config, array $user, string $otp): bool
{
    if (!preg_match('/^[0-9]{6}$/D',$otp)) return false;
    $state=$_SESSION['_student_guardian_verify']??null;
    $uid=(int)$user['id'];$sid=(int)$user['student_id'];
    if (!is_array($state) || ($state['user_id']??null)!==$uid || !is_string($state['secret']??null)) return false;
    if (!registration_rate_take($pdo,'guardian_update_verify_ip',registration_ip(),80,3600)) return false;
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT * FROM student_guardian_verifications WHERE user_id=? FOR UPDATE');
        $q->execute([$uid]);$row=$q->fetch();
        if (!$row || (int)$row['student_id']!==$sid ||
            !hash_equals($row['session_digest'],registration_key_digest($state['secret'])) ||
            strtotime((string)$row['otp_expires_at'])<=time() || (int)$row['attempts']>=5) {
            $pdo->rollBack();return false;
        }
        $expected=registration_otp_digest((string)$config['registration_otp_pepper'],$uid,(string)$row['guardian_phone'],$otp);
        if (!hash_equals($row['otp_digest'],$expected)) {
            $pdo->prepare('UPDATE student_guardian_verifications SET attempts=attempts+1 WHERE user_id=?')->execute([$uid]);
            $pdo->commit();return false;
        }
        $q=$pdo->prepare('SELECT s.id,u.id AS uid FROM students s JOIN student_accounts sa ON sa.student_id=s.id JOIN users u ON u.id=sa.user_id WHERE s.id=? AND u.id=? AND s.active=1 AND u.active=1 AND u.role=\'student\' FOR UPDATE');
        $q->execute([$sid,$uid]);
        if (!$q->fetch()) {$pdo->rollBack();return false;}
        $q=$pdo->prepare('SELECT mobile,mobile_verified_at FROM student_contact_profiles WHERE student_id=? FOR UPDATE');
        $q->execute([$sid]);$contact=$q->fetch();
        if (!$contact || !$contact['mobile_verified_at'] ||
            !registration_distinct_mobile_pair((string)$contact['mobile'],(string)$row['guardian_phone'])) {
            $pdo->rollBack();return false;
        }
        // Preserve the actual primary student mobile; never synthesize one from the guardian number.
        $pdo->prepare('UPDATE student_contact_profiles
           SET guardian_name=?,guardian_phone=?,guardian_mobile_verified_at=NOW() WHERE student_id=?')
           ->execute([$row['guardian_name'],$row['guardian_phone'],$sid]);
        $pdo->prepare('DELETE FROM student_guardian_verifications WHERE user_id=?')->execute([$uid]);
        $pdo->commit();
        unset($_SESSION['_student_guardian_verify']);
        return true;
    } catch (Throwable $ex) {if ($pdo->inTransaction()) $pdo->rollBack();throw $ex;}
}
