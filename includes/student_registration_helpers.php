<?php
/**
 * راهنمای فایل: includes/student_registration_helpers.php
 * مسئولیت: اعتبارسنجی داده‌های ثبت‌نام، کد ملی، تلفن و کد پیامکی.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
/** Helpers with no database, session or network side effects. */
/**
 * تابع registration_national_code: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $input (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_national_code(string $input): ?string
{
    $code = normalize_digits(trim($input));
    if (!preg_match('/^[0-9]{10}$/D', $code) || preg_match('/^(\d)\1{9}$/D', $code)) return null;
    $sum = 0;
    for ($i = 0; $i < 9; $i++) $sum += ((int)$code[$i]) * (10 - $i);
    $rem = $sum % 11;
    $check = $rem < 2 ? $rem : 11 - $rem;
    return $check === (int)$code[9] ? $code : null;
}
/**
 * تابع registration_mobile: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $input (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_mobile(string $input): ?string
{
    $value = normalize_digits(trim($input));
    // Some parents enter +98 or 0098; persist exactly one normalized local format.
    if (str_starts_with($value, '+98')) $value = '0' . substr($value, 3);
    if (str_starts_with($value, '0098')) $value = '0' . substr($value, 4);
    if (preg_match('/^9[0-9]{9}$/D', $value)) $value = '0' . $value;
    return preg_match('/^09[0-9]{9}$/D', $value) ? $value : null;
}
/** Both roles must have a verified, independently reachable and different mobile number. */
/**
 * تابع registration_distinct_mobile_pair: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $studentMobile, $guardianMobile (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_distinct_mobile_pair(?string $studentMobile, ?string $guardianMobile): bool
{
    $student = registration_mobile((string)$studentMobile);
    $guardian = registration_mobile((string)$guardianMobile);
    return $student !== null && $guardian !== null && !hash_equals($student, $guardian);
}
/**
 * تابع registration_mask_mobile: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $mobile (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_mask_mobile(string $mobile): string
{
    return substr($mobile, 0, 4) . '•••' . substr($mobile, -3);
}
/**
 * تابع registration_otp: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_otp(): string
{
    return (string)random_int(100000, 999999);
}
/**
 * تابع registration_otp_digest: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pepper, $registrationId, $mobile, $otp (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_otp_digest(string $pepper, int $registrationId, string $mobile, string $otp): string
{
    return hash_hmac('sha256', $registrationId . ':' . $mobile . ':' . $otp, $pepper);
}
/**
 * تابع registration_key_digest: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $rawKey (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_key_digest(string $rawKey): string
{
    return hash('sha256', $rawKey);
}
/**
 * تابع registration_valid_name: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $value, $min, $max (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_valid_name(string $value, int $min = 2, int $max = 100): bool
{
    if (preg_match('//u', $value)!==1 || preg_match('/[\x00-\x1F\x7F<>]/u', $value)) return false;
    $len = preg_match_all('/./us', trim($value), $unused);
    return $len !== false && $len >= $min && $len <= $max;
}
/**
 * تابع registration_configured: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $cfg (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_configured(array $cfg): bool
{
    return ($cfg['registration_enabled'] ?? false) === true &&
        is_string($cfg['registration_otp_pepper'] ?? null) && strlen($cfg['registration_otp_pepper']) >= 32 &&
        is_string($cfg['limosms_api_key'] ?? null) && strlen(trim($cfg['limosms_api_key'])) >= 16 &&
        (int)($cfg['limosms_otp_id'] ?? 0) > 0;
}
/**
 * تابع registration_username: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $studentId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function registration_username(int $studentId): string
{
    // The numeric internal ID is unique, avoids disclosing national codes in account usernames.
    return 'stu_' . $studentId;
}

/** Four-digit OTP for optional student login ONLY; registration still uses six digits. */
/**
 * تابع student_login_otp_code: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_login_otp_code(): string
{
    return (string)random_int(1000, 9999);
}
/**
 * تابع student_login_otp_digest: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pepper, $userId, $sessionKey, $otp (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_registration_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_login_otp_digest(string $pepper, int $userId, string $sessionKey, string $otp): string
{
    return hash_hmac('sha256', 'student-login:' . $userId . ':' . $sessionKey . ':' . $otp, $pepper);
}
