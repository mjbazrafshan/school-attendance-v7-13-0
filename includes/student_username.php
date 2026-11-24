<?php
/**
 * راهنمای فایل: includes/student_username.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: /student_registration_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: but, student_accounts, students, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
require_once __DIR__.'/student_registration_helpers.php';
/** Transactional: call after students row update but before COMMIT. */
/**
 * تابع synchronize_student_username: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $studentId, $national (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_username.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function synchronize_student_username(PDO $pdo,int $studentId,?string $national): void {
    $q=$pdo->prepare('SELECT sa.user_id,u.username FROM student_accounts sa JOIN users u ON u.id=sa.user_id WHERE sa.student_id=? FOR UPDATE');
    $q->execute([$studentId]);$linked=$q->fetch();
    if(!$linked)return;
    $code=registration_national_code((string)$national);
    if($code===null)throw new RuntimeException('برای دانش‌آموز دارای حساب، کد ملی معتبر و غیرخالی الزامی است.');
    $q=$pdo->prepare('SELECT COUNT(*) FROM students WHERE national_code=? AND id<>?');$q->execute([$code,$studentId]);
    if((int)$q->fetchColumn()>0)throw new RuntimeException('کد ملی برای پرونده دانش‌آموز دیگری ثبت شده است.');
    $q=$pdo->prepare('SELECT id FROM users WHERE username=? AND id<>? LIMIT 1 FOR UPDATE');$q->execute([$code,(int)$linked['user_id']]);
    if($q->fetchColumn())throw new RuntimeException('کد ملی در نام کاربری شخص دیگری استفاده شده است.');
    if($linked['username']!==$code){
        $pdo->prepare("UPDATE users SET username=? WHERE id=? AND role='student'")->execute([$code,(int)$linked['user_id']]);
        // Password remains unchanged. Invalidate old logins after username change.
        $pdo->prepare('UPDATE student_accounts SET auth_version=auth_version+1 WHERE user_id=?')->execute([(int)$linked['user_id']]);
    }
}
