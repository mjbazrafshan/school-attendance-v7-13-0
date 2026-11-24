<?php
/**
 * راهنمای فایل: admin/report_lib.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: بازگشت با نشست، بسته به نقش و مجوزهای تعریف‌شده.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, attendance_records, attendance_sessions, grades, majors, school_classes, students, subjects, teaching_assignments, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

/**
 * تابع attendance_report_filters: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/report_lib.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function attendance_report_filters(): array
{
    $status = (string)($_GET['status'] ?? '');
    if (!in_array($status, ['', 'present', 'absent', 'late'], true)) $status = '';
    $rawDateFrom = trim((string)($_GET['date_from'] ?? ''));
    $rawDateTo = trim((string)($_GET['date_to'] ?? ''));
    $dateFrom = $rawDateFrom === '' ? '' : ui_date_to_gregorian($rawDateFrom);
    $dateTo = $rawDateTo === '' ? '' : ui_date_to_gregorian($rawDateTo);
    if ($dateFrom===null || $dateTo===null) { http_response_code(422); exit('تاریخ فیلتر گزارش معتبر نیست.'); }
    if ($dateFrom!=='' && $dateTo!=='' && $dateFrom>$dateTo) { http_response_code(422); exit('تاریخ شروع نباید بعد از تاریخ پایان باشد.'); }
    return [
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'class_id' => max(0, (int)($_GET['class_id'] ?? 0)),
        'teacher_id' => max(0, (int)($_GET['teacher_id'] ?? 0)),
        'status' => $status,
        'q' => trim(substr((string)($_GET['q'] ?? ''), 0, 120)),
    ];
}

/**
 * تابع attendance_report_query: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $filters (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/report_lib.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function attendance_report_query(array $filters): array
{
    $sql = " FROM attendance_records ar
        JOIN attendance_sessions ses ON ses.id=ar.session_id
        JOIN teaching_assignments ta ON ta.id=ses.assignment_id
        JOIN school_classes c ON c.id=ta.class_id
        JOIN grades g ON g.id=c.grade_id
        JOIN majors m ON m.id=c.major_id
        JOIN academic_years ay ON ay.id=c.academic_year_id
        JOIN subjects sub ON sub.id=ta.subject_id
        JOIN users u ON u.id=ta.teacher_user_id
        JOIN students st ON st.id=ar.student_id";
    $where = ['ay.is_current=1'];
    $params = [];
    if ($filters['date_from'] !== '') { $where[] = 'ses.session_date >= ?'; $params[] = $filters['date_from']; }
    if ($filters['date_to'] !== '') { $where[] = 'ses.session_date <= ?'; $params[] = $filters['date_to']; }
    if ($filters['class_id'] > 0) { $where[] = 'c.id = ?'; $params[] = $filters['class_id']; }
    if ($filters['teacher_id'] > 0) { $where[] = '(ta.teacher_user_id = ? OR ta.co_teacher_user_id = ?)'; $params[] = $filters['teacher_id'];$params[]=$filters['teacher_id']; }
    if ($filters['status'] !== '') { $where[] = 'ar.status = ?'; $params[] = $filters['status']; }
    if ($filters['q'] !== '') {
        $where[] = '(st.student_code LIKE ? OR st.first_name LIKE ? OR st.last_name LIKE ? OR st.national_code LIKE ?)';
        $needle = '%' . $filters['q'] . '%';
        array_push($params, $needle, $needle, $needle, $needle);
    }
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    return [$sql, $params];
}

/**
 * تابع attendance_status_label: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $status (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/report_lib.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function attendance_status_label(string $status): string
{
    return match ($status) {
        'present' => 'حاضر',
        'absent' => 'غایب',
        'late' => 'تأخیر',
        'excused' => 'غیبت موجه',
        default => 'نامشخص',
    };
}
