<?php
/**
 * راهنمای فایل: includes/school_profile.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: school_settings, yet.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
/** School display identity. Fallback supports upgrades before SQL has run. */
/**
 * تابع school_profile: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/school_profile.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_profile(PDO $pdo): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = ['name'=>'هنرستان فرصت شیرازی','address'=>'','phone'=>''];
    try {
        $row = $pdo->query('SELECT school_name,school_address,school_phone FROM school_settings WHERE id=1 LIMIT 1')->fetch();
        if ($row) {
            $cache = [
                'name'=>trim((string)$row['school_name']) ?: $cache['name'],
                'address'=>trim((string)($row['school_address']??'')),
                'phone'=>trim((string)($row['school_phone']??'')),
            ];
        }
    } catch (PDOException $e) { /* Setup/migration may not have created the table yet. */ }
    return $cache;
}
/**
 * تابع school_brand_title: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/school_profile.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_brand_title(PDO $pdo): string
{
    return 'سامانه حضور و غیاب '.school_profile($pdo)['name'];
}
/** Inline, locally rendered SVG; replaces the previous single-letter branding. */
/**
 * تابع school_brand_icon: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/school_profile.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_brand_icon(): string
{
    return '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m2.5 9.5 9.5-6 9.5 6"/><path d="M4.5 9v11h15V9M9 20v-6h6v6M7.5 10.5h1M15.5 10.5h1"/></svg>';
}
