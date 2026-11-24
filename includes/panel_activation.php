<?php
/**
 * راهنمای فایل: includes/panel_activation.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: panel_activation_settings.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
/** Central switch: administrator may independently enable student and staff enrolment. */
/**
 * تابع panel_activation_flags: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/panel_activation.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function panel_activation_flags(PDO $pdo): array
{
    try {
        $row=$pdo->query('SELECT student_enabled,staff_enabled FROM panel_activation_settings WHERE id=1')->fetch();
        return ['student'=>(int)($row['student_enabled']??0)===1,'staff'=>(int)($row['staff_enabled']??0)===1];
    } catch (PDOException $e) { return ['student'=>false,'staff'=>false]; }
}
/**
 * تابع panel_sms_ready: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $cfg (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/panel_activation.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function panel_sms_ready(array $cfg): bool
{
    return strlen((string)($cfg['registration_otp_pepper']??''))>=32
        && strlen(trim((string)($cfg['limosms_api_key']??'')))>=16
        && (int)($cfg['limosms_otp_id']??0)>0;
}
/**
 * تابع panel_activation_enabled: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $cfg, $kind (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/panel_activation.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function panel_activation_enabled(PDO $pdo, array $cfg, string $kind): bool
{
    if (!in_array($kind,['student','staff'],true) || !panel_sms_ready($cfg)) return false;
    return panel_activation_flags($pdo)[$kind];
}
