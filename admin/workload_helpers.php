<?php
/**
 * راهنمای فایل: admin/workload_helpers.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: بازگشت با نشست، بسته به نقش و مجوزهای تعریف‌شده.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, active, majors, program_subjects, school_classes, subjects, teaching_assignments.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);

/** @return array{employed_hours:float,non_employed_hours:float,total_hours:float} */
/**
 * تابع teacher_workload_totals: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $teacherId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/workload_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function teacher_workload_totals(PDO $pdo, int $teacherId): array
{
    $stmt = $pdo->prepare("SELECT
        COALESCE(SUM(CASE WHEN ta.workload_type='employed' THEN s.weekly_hours ELSE 0 END),0) AS employed_hours,
        COALESCE(SUM(CASE WHEN ta.workload_type='non_employed' THEN s.weekly_hours ELSE 0 END),0) AS non_employed_hours
        FROM teaching_assignments ta
        JOIN subjects s ON s.id=ta.subject_id
        JOIN school_classes c ON c.id=ta.class_id
        JOIN academic_years ay ON ay.id=c.academic_year_id
        WHERE (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) AND ta.active=1 AND ay.is_current=1");
    $stmt->execute([$teacherId,$teacherId]);
    $row = $stmt->fetch() ?: [];
    $employed = (float)($row['employed_hours'] ?? 0);
    $nonEmployed = (float)($row['non_employed_hours'] ?? 0);
    return [
        'employed_hours' => $employed,
        'non_employed_hours' => $nonEmployed,
        'total_hours' => $employed + $nonEmployed,
    ];
}

/**
 * تابع teacher_category_hours: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $teacherId, $category, $excludeAssignmentId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: float؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/workload_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function teacher_category_hours(PDO $pdo, int $teacherId, string $category, ?int $excludeAssignmentId = null): float
{
    $sql = "SELECT COALESCE(SUM(s.weekly_hours),0)
        FROM teaching_assignments ta JOIN subjects s ON s.id=ta.subject_id
        JOIN school_classes c ON c.id=ta.class_id
        JOIN academic_years ay ON ay.id=c.academic_year_id
        WHERE (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) AND ta.active=1 AND ay.is_current=1 AND ta.workload_type=?";
    $params = [$teacherId, $teacherId, $category];
    if ($excludeAssignmentId !== null) {
        $sql .= ' AND ta.id<>?';
        $params[] = $excludeAssignmentId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (float)$stmt->fetchColumn();
}

/**
 * تابع ensure_teacher_workload_capacity: بررسی پیش‌شرط و اعلام نتیجه یا پرتاب استثنا هنگام نامعتبر بودن ورودی.
 * ورودی‌ها: $pdo, $teacherId, $category, $additionalHours, $excludeAssignmentId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/workload_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function ensure_teacher_workload_capacity(PDO $pdo, int $teacherId, string $category, float $additionalHours, ?int $excludeAssignmentId = null): void
{
    if (!in_array($category, ['employed', 'non_employed'], true)) {
        throw new RuntimeException('نوع ساعت تدریس معتبر نیست.');
    }
    $current = teacher_category_hours($pdo, $teacherId, $category, $excludeAssignmentId);
    if ($current + $additionalHours > 24.00001) {
        $label = $category === 'employed' ? 'موظف' : 'غیرموظف';
        throw new RuntimeException('ساعت ' . $label . ' این دبیر با این تخصیص از سقف ۲۴ ساعت عبور می‌کند. ساعت فعلی: ' . format_weekly_hours($current) . '، ساعت درس: ' . format_weekly_hours($additionalHours) . '.');
    }
}

/**
 * تابع workload_category_label: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $category (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/workload_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function workload_category_label(string $category): string
{
    return $category === 'non_employed' ? 'غیرموظف' : 'موظف';
}

/**
 * تابع format_weekly_hours: آماده‌سازی متن یا محتوای نمایشی برای رابط کاربری.
 * ورودی‌ها: $hours (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/workload_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function format_weekly_hours(mixed $hours): string
{
    $value = (float)$hours;
    $formatted = abs($value - round($value)) < 0.00001
        ? number_format($value, 0, '.', ',')
        : number_format($value, 1, '.', ',');
    return function_exists('persian_digits') ? persian_digits($formatted) : $formatted;
}

/** Keep program_subjects synchronized with a subject's general/specialty scope. */
/**
 * تابع sync_subject_program_mappings: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $subjectId, $subjectType, $gradeId, $majorId, $reset (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/workload_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function sync_subject_program_mappings(PDO $pdo, int $subjectId, string $subjectType, int $gradeId, ?int $majorId, bool $reset = true): void
{
    if (!in_array($subjectType, ['general', 'specialty'], true)) {
        throw new RuntimeException('نوع درس معتبر نیست.');
    }
    if ($subjectType === 'specialty' && (!$majorId || $majorId < 1)) {
        throw new RuntimeException('برای درس تخصصی باید رشته مشخص شود.');
    }

    if ($reset) {
        $pdo->prepare('UPDATE program_subjects SET active=0 WHERE subject_id=?')->execute([$subjectId]);
    }
    $pairs = [];
    if ($subjectType === 'general') {
        $majors = $pdo->query('SELECT id FROM majors WHERE active=1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($majors as $activeMajorId) $pairs[] = [(int)$gradeId, (int)$activeMajorId];
    } else {
        $pairs[] = [(int)$gradeId, (int)$majorId];
    }

    $upsert = $pdo->prepare('INSERT INTO program_subjects(grade_id,major_id,subject_id,active) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE active=1');
    foreach ($pairs as [$pairGrade, $pairMajor]) {
        $upsert->execute([$pairGrade, $pairMajor, $subjectId]);
    }
}

/** Check whether a subject belongs to the grade/major curriculum before assigning a teacher. */
/**
 * تابع subject_is_assigned_to_program: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $gradeId, $majorId, $subjectId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/workload_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function subject_is_assigned_to_program(PDO $pdo, int $gradeId, int $majorId, int $subjectId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM program_subjects WHERE grade_id=? AND major_id=? AND subject_id=? AND active=1 LIMIT 1');
    $stmt->execute([$gradeId, $majorId, $subjectId]);
    return (bool)$stmt->fetchColumn();
}
