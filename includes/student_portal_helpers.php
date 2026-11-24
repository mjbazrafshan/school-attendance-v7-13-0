<?php
/**
 * راهنمای فایل: includes/student_portal_helpers.php
 * مسئولیت: خواندن درس‌ها، برنامه و سابقهٔ حضور اختصاصی دانش‌آموز احرازشده.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);

/** These pure functions can be tested without a database. */
/**
 * تابع student_login_name_valid: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $username (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_portal_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_login_name_valid(string $username): bool
{
    return (bool)preg_match('/^[a-zA-Z0-9._-]{4,80}$/D', $username);
}

/**
 * تابع student_login_suggestion: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $studentId, $studentCode (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_portal_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_login_suggestion(int $studentId, string $studentCode): string
{
    $candidate = 'stu_' . trim($studentCode);
    return student_login_name_valid($candidate) ? $candidate : 'stu_' . $studentId;
}

/**
 * تابع student_password_error: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $password, $username, $studentCode (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_portal_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_password_error(string $password, string $username, string $studentCode): ?string
{
    // Student-only policy: memorable passwords, no required character classes.
    if (preg_match('//u',$password)!==1 || strlen($password)>256 ||
        preg_match_all('/./us',$password,$chars)<8 || count($chars[0])>128) {
        return 'رمز عبور باید حداقل ۸ نویسه و حداکثر ۱۲۸ نویسه باشد.';
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $password)) return 'رمز نباید نویسه کنترلی داشته باشد.';
    $clean = strtolower(trim($password));
    if (in_array($clean, ['password','password123','12345678','123456789','11111111','00000000','qwerty123','abcdefgh'], true) ||
        preg_match('/^(.)\1{7,}$/us', $password)) return 'این رمز خیلی ساده و قابل حدس است؛ رمز دیگری انتخاب کنید.';
    if (strlen($username) >= 4 && stripos($password, $username) !== false) return 'نام کاربری نباید داخل رمز عبور باشد.';
    if (strlen($studentCode) >= 4 && stripos($password, $studentCode) !== false) return 'کد دانش‌آموزی نباید داخل رمز عبور باشد.';
    return null;
}

/**
 * تابع student_random_password: تولید رمز موقت تصادفی برای حساب دانش‌آموز.
 * ورودی‌ها: $length (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_portal_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_random_password(int $length = 20): string
{
    if ($length < 16 || $length > 64) throw new InvalidArgumentException('Invalid random password length.');
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#%';
    $password = '';
    for ($i=0; $i<$length; $i++) $password .= $alphabet[random_int(0,strlen($alphabet)-1)];
    // guarantee both alphabetic and numeric characters, so first-login policy is consistent
    return 'A7' . substr($password,2);
}

/**
 * تابع student_attendance_status_label: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $status (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_portal_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_attendance_status_label(string $status): string
{
    return match ($status) {
        'present' => 'حاضر',
        'absent' => 'غایب',
        'late' => 'با تأخیر',
        default => 'نامشخص',
    };
}
/**
 * تابع student_attendance_status_class: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $status (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_portal_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_attendance_status_class(string $status): string
{
    return match ($status) {
        'present' => 'success',
        'absent' => 'danger',
        'late' => 'warning',
        default => '',
    };
}
/**
 * تابع student_schedule_shift_label: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $shift (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_portal_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function student_schedule_shift_label(?string $shift): string
{
    return match ($shift) {
        'morning' => 'صبح',
        'afternoon' => 'عصر',
        default => 'نامشخص',
    };
}
