<?php
/**
 * راهنمای فایل: includes/class_labels.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);

/**
 * One canonical human-facing name for an educational class: grade + major + group.
 * The database `school_classes.name` stores only the group (e.g. "گروه A").
 * Never append the academic year to the class name; year is separate metadata.
 *
 * $prefix supports historical old_/new_ classes in audit events.
 * Partial labels are intentionally not displayed when grade/major are missing.
 */
/**
 * تابع school_class_label: ترکیب پایه، رشته و گروه برای نمایش یکنواخت نام کلاس.
 * ورودی‌ها: $row, $fallback, $prefix (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/class_labels.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_class_label(array $row, string $fallback = 'بدون کلاس', string $prefix = ''): string
{
    $group = trim((string)($row[$prefix.'class_name'] ?? $row[$prefix.'name'] ?? ''));
    $grade = trim((string)($row[$prefix.'grade_name'] ?? ''));
    $major = trim((string)($row[$prefix.'major_title'] ?? ''));
    if ($group === '') return $fallback;
    if ($grade === '' || $major === '') return 'کلاس نامشخص';

    $prefixName = $grade.' '.$major;
    // Legacy imports might already contain "grade + major"; don't display it twice.
    if ($group === $prefixName) return $prefixName;
    if (str_starts_with($group, $prefixName.' ')) {
        $group = trim(substr($group, strlen($prefixName)));
    }
    // The persisted group may be "A", "گروه A", or "کلاس A".
    $group = preg_replace('/^\s*(?:گروه|کلاس|group)\s*[:：\-–‌ ]*\s*/iu', '', $group) ?? $group;
    $group = trim($group);
    return $group === '' ? $prefixName : $prefixName.' '.$group;
}
