<?php
/**
 * راهنمای فایل: includes/auth_security.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: login_rate_limits.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
/** Rate-limit by the origin IP and by username+IP. Never trust client X-Forwarded-For. */
/**
 * تابع login_rate_keys: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $username, $ip (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/auth_security.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function login_rate_keys(string $username, string $ip): array
{
    return [hash('sha256','ip:'.$ip),hash('sha256','account:'.$ip.'|'.strtolower($username))];
}
/** 60 failures/IP and 8 failures/account/IP within 15 minutes; blocked for 15 minutes. */
/**
 * تابع login_rate_check: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $keys (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/auth_security.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function login_rate_check(PDO $pdo, array $keys): bool
{
    $now = gmdate('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try {
        foreach ($keys as $key) {
            $pdo->prepare('INSERT IGNORE INTO login_rate_limits(rate_key,window_started) VALUES(?,?)')->execute([$key,$now]);
            $q = $pdo->prepare('SELECT attempts,window_started,locked_until FROM login_rate_limits WHERE rate_key=? FOR UPDATE');
            $q->execute([$key]);
            $row=$q->fetch();
            if ($row['locked_until'] !== null && $row['locked_until'] > $now) { $pdo->commit();return false; }
            if (strtotime($row['window_started'].' UTC') <= time() - 900) {
                $pdo->prepare('UPDATE login_rate_limits SET attempts=0,window_started=?,locked_until=NULL WHERE rate_key=?')->execute([$now,$key]);
            }
        }
        $pdo->commit();return true;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack();throw $e; }
}
/**
 * تابع login_rate_failure: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $keys (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/auth_security.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function login_rate_failure(PDO $pdo, array $keys): void
{
    $now=gmdate('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try {
        foreach ($keys as $i=>$key) {
            $pdo->prepare('INSERT IGNORE INTO login_rate_limits(rate_key,window_started) VALUES(?,?)')->execute([$key,$now]);
            $q=$pdo->prepare('SELECT attempts,window_started FROM login_rate_limits WHERE rate_key=? FOR UPDATE');
            $q->execute([$key]);$row=$q->fetch();
            $attempts=(strtotime($row['window_started'].' UTC')<=time()-900)?1:((int)$row['attempts']+1);
            $blocked=$attempts>=($i===0?60:8)?gmdate('Y-m-d H:i:s',time()+900):null;
            $pdo->prepare('UPDATE login_rate_limits SET attempts=?,window_started=?,locked_until=? WHERE rate_key=?')
                ->execute([$attempts,$attempts===1?$now:$row['window_started'],$blocked,$key]);
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack();throw $e; }
}
/**
 * تابع login_rate_clear: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $keys (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/auth_security.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function login_rate_clear(PDO $pdo, array $keys): void
{
    // Successful authentication clears only this account/IP. Keep the IP spray counter.
    $pdo->prepare('DELETE FROM login_rate_limits WHERE rate_key=?')->execute([$keys[1]]);
}
