<?php
/**
 * راهنمای فایل: includes/login_captcha.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
/** Server-side arithmetic CAPTCHA; stored only in the visitor's PHP session. */
/**
 * تابع login_captcha_issue: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $session (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/login_captcha.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function login_captcha_issue(array &$session): array
{
    $first=random_int(2,9);$second=random_int(1,9);
    $session['_login_captcha']=['answer'=>$first+$second,'expires'=>time()+600];
    return [$first,$second];
}
/**
 * تابع login_captcha_check: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $session, $submitted (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/login_captcha.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function login_captcha_check(array &$session,string $submitted): bool
{
    $challenge=$session['_login_captcha']??null;
    unset($session['_login_captcha']); // single use regardless of outcome
    $submitted=normalize_digits(trim($submitted));
    return is_array($challenge)
      && (int)($challenge['expires']??0)>=time()
      && (int)($challenge['answer']??-1)>=0
      && preg_match('/^[0-9]{1,2}$/D',$submitted)===1
      && hash_equals((string)$challenge['answer'],$submitted);
}
