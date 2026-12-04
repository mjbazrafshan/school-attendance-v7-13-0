<?php
/**
 * راهنمای فایل: includes/cleanup_test_teacher.php
 * مسئولیت: بررسی و حذف کنترل‌شدهٔ داده‌های کاملاً آزمایشی یک دبیر.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: admin_user_permissions, administrative_deletions, assignment_co_teacher_events, attendance_change_log, attendance_records, attendance_session_revisions, attendance_sessions, course_assessments, course_grade_adjustments, course_grade_audit, course_marks, discipline_staff_classes, information_schema, legacy_session_link_log, personnel_attendance, personnel_attendance_change_log, personnel_attendance_event_log, personnel_profiles, personnel_workdays, staff_registration_events, staff_registration_requests, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);

/**
 * V7.8.3: Explicit, transactional removal of a DEMO teacher and only the
 * educational material exclusively attached to that teacher. Never use this
 * for a real employee. Shared/co-taught assignments are ineligible.
 *
 * No FK checks are disabled. All user IDs remain bound query parameters.
 */
/**
 * تابع cleanup_test_teacher_count: بررسی/حذف کنترل‌شدهٔ داده‌های وابسته مطابق قواعد تعریف‌شده.
 * ورودی‌ها: $pdo, $sql, $teacherId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: int؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/cleanup_test_teacher.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function cleanup_test_teacher_count(PDO $pdo, string $sql, int $teacherId): int
{
    $st = $pdo->prepare($sql);
    $st->execute([$teacherId]);
    return (int) $st->fetchColumn();
}

/**
 * تابع cleanup_test_teacher_preview: بررسی/حذف کنترل‌شدهٔ داده‌های وابسته مطابق قواعد تعریف‌شده.
 * ورودی‌ها: $pdo, $teacherId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/cleanup_test_teacher.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function cleanup_test_teacher_preview(PDO $pdo, int $teacherId): array
{
    if ($teacherId < 1) throw new RuntimeException('شناسه کاربر نامعتبر است.');
    $counts = [
        'تخصیص‌های تدریس اختصاصی' => 'SELECT COUNT(*) FROM teaching_assignments WHERE teacher_user_id=? AND co_teacher_user_id IS NULL',
        'زنگ‌های برنامه هفتگی اختصاصی' => 'SELECT COUNT(*) FROM teaching_schedule t JOIN teaching_assignments a ON a.id=t.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
        'جلسات حضور و غیاب وابسته' => 'SELECT COUNT(*) FROM attendance_sessions s JOIN teaching_assignments a ON a.id=s.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
        'ثبت حضور دانش‌آموزان' => 'SELECT COUNT(*) FROM attendance_records r JOIN attendance_sessions s ON s.id=r.session_id JOIN teaching_assignments a ON a.id=s.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
        'تاریخچه تغییر حضور وابسته' => 'SELECT COUNT(*) FROM attendance_change_log l JOIN attendance_sessions s ON s.id=l.session_id JOIN teaching_assignments a ON a.id=s.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
        'نسخه‌های کنترل هم‌زمانی جلسه' => 'SELECT COUNT(*) FROM attendance_session_revisions l JOIN attendance_sessions s ON s.id=l.session_id JOIN teaching_assignments a ON a.id=s.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
        'سابقه پیوند جلسات قدیمی' => 'SELECT COUNT(DISTINCT l.id) FROM legacy_session_link_log l LEFT JOIN attendance_sessions s ON s.id=l.session_id LEFT JOIN teaching_schedule t ON t.id=l.new_schedule_id LEFT JOIN teaching_assignments a ON a.id=s.assignment_id OR a.id=t.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
        'رویدادهای دبیر مشترک برای درس اختصاصی' => 'SELECT COUNT(*) FROM assignment_co_teacher_events e JOIN teaching_assignments a ON a.id=e.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
        'آزمون‌های وابسته' => 'SELECT COUNT(*) FROM course_assessments c JOIN teaching_assignments a ON a.id=c.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
        'نمره‌های وابسته' => 'SELECT COUNT(*) FROM course_marks m JOIN course_assessments c ON c.id=m.assessment_id JOIN teaching_assignments a ON a.id=c.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
        'امتیازهای کلاسی وابسته' => 'SELECT COUNT(*) FROM course_grade_adjustments j JOIN teaching_assignments a ON a.id=j.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
        'ممیزی‌های نمره وابسته' => 'SELECT COUNT(*) FROM course_grade_audit j JOIN teaching_assignments a ON a.id=j.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
        'تاریخچه تغییر حضور خود پرسنل' => 'SELECT COUNT(*) FROM personnel_attendance_change_log WHERE user_id=?',
        'رویدادهای حضور خود پرسنل' => 'SELECT COUNT(*) FROM personnel_attendance_event_log WHERE user_id=?',
        'ثبت‌های حضور پرسنل خود فرد' => 'SELECT COUNT(*) FROM personnel_attendance WHERE user_id=?',
        'درخواست‌های فعال‌سازی متصل به حساب' => 'SELECT COUNT(*) FROM staff_registration_requests WHERE linked_user_id=?',
    ];
    $out = [];
    foreach ($counts as $label => $sql) $out[$label] = cleanup_test_teacher_count($pdo, $sql, $teacherId);
    return $out;
}

/**
 * تابع cleanup_test_teacher_shared: بررسی/حذف کنترل‌شدهٔ داده‌های وابسته مطابق قواعد تعریف‌شده.
 * ورودی‌ها: $pdo, $teacherId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: int؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/cleanup_test_teacher.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function cleanup_test_teacher_shared(PDO $pdo, int $teacherId): int
{
    $st=$pdo->prepare('SELECT COUNT(*) FROM teaching_assignments WHERE (teacher_user_id=? AND co_teacher_user_id IS NOT NULL) OR co_teacher_user_id=?');
    $st->execute([$teacherId,$teacherId]);
    return (int)$st->fetchColumn();
}

/** Detect all remaining foreign-key references, including newly added tables. */
/**
 * تابع cleanup_test_teacher_remaining_references: بررسی/حذف کنترل‌شدهٔ داده‌های وابسته مطابق قواعد تعریف‌شده.
 * ورودی‌ها: $pdo, $teacherId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/cleanup_test_teacher.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function cleanup_test_teacher_remaining_references(PDO $pdo, int $teacherId): array
{
    $st=$pdo->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE()
          AND REFERENCED_TABLE_NAME='users' AND REFERENCED_COLUMN_NAME='id'");
    if ($st===false) throw new RuntimeException('بررسی کلیدهای خارجی دیتابیس ممکن نیست.');
    $refs=$st->fetchAll(PDO::FETCH_ASSOC);
    if (!$refs) throw new RuntimeException('اطلاعات کلیدهای خارجی کاربران قابل دریافت نیست؛ حذف متوقف شد.');
    $blocked=[];
    foreach ($refs as $ref) {
        $table=(string)$ref['TABLE_NAME'];$col=(string)$ref['COLUMN_NAME'];
        if (!preg_match('/^[a-zA-Z0-9_]+$/D',$table) || !preg_match('/^[a-zA-Z0-9_]+$/D',$col))
            throw new RuntimeException('شناسه نامعتبر در مشخصات کلیدهای خارجی.');
        $st=$pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE `$col`=?");
        $st->execute([$teacherId]);
        $n=(int)$st->fetchColumn();
        if($n>0)$blocked[$table.'.'.$col]=$n;
    }
    return $blocked;
}

/**
 * تابع cleanup_test_teacher_execute: بررسی/حذف کنترل‌شدهٔ داده‌های وابسته مطابق قواعد تعریف‌شده.
 * ورودی‌ها: $pdo, $adminId, $teacherId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/cleanup_test_teacher.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function cleanup_test_teacher_execute(PDO $pdo, int $adminId, int $teacherId): array
{
    if ($teacherId<1 || $teacherId===$adminId) throw new RuntimeException('حذف حساب فعلی مدیر مجاز نیست.');
    if ($pdo->inTransaction()) throw new RuntimeException('عملیات حذف نباید در تراکنش باز اجرا شود.');
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare("SELECT id,role FROM users WHERE id=? AND role='teacher' FOR UPDATE");
        $q->execute([$teacherId]);
        if (!$q->fetch()) throw new RuntimeException('کاربر پرسنلی پیدا نشد یا نقش او اجازه این عملیات را نمی‌دهد.');
        $q=$pdo->prepare('SELECT id,teacher_user_id,co_teacher_user_id FROM teaching_assignments WHERE teacher_user_id=? OR co_teacher_user_id=? FOR UPDATE');
        $q->execute([$teacherId,$teacherId]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ((int)$row['teacher_user_id']!==$teacherId || $row['co_teacher_user_id']!==null)
                throw new RuntimeException('این کاربر در یک درس دارای دبیر مشترک است. برای جلوگیری از حذف سوابق دبیر دیگر، حذف کامل مسدود شد.');
        }
        $counts=cleanup_test_teacher_preview($pdo,$teacherId);
        // Every affected educational record is scoped by the teacher's *sole*
        // teaching_assignments. Delete leaf tables first to satisfy FKs.
        $byAssignments=[
            'DELETE e FROM assignment_co_teacher_events e JOIN teaching_assignments a ON a.id=e.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE l FROM legacy_session_link_log l JOIN attendance_sessions s ON s.id=l.session_id JOIN teaching_assignments a ON a.id=s.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE l FROM legacy_session_link_log l JOIN teaching_schedule t ON t.id=l.new_schedule_id JOIN teaching_assignments a ON a.id=t.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE l FROM attendance_change_log l JOIN attendance_sessions s ON s.id=l.session_id JOIN teaching_assignments a ON a.id=s.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE l FROM attendance_session_revisions l JOIN attendance_sessions s ON s.id=l.session_id JOIN teaching_assignments a ON a.id=s.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE r FROM attendance_records r JOIN attendance_sessions s ON s.id=r.session_id JOIN teaching_assignments a ON a.id=s.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE j FROM course_grade_audit j JOIN teaching_assignments a ON a.id=j.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE m FROM course_marks m JOIN course_assessments c ON c.id=m.assessment_id JOIN teaching_assignments a ON a.id=c.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE j FROM course_grade_adjustments j JOIN teaching_assignments a ON a.id=j.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE p FROM course_assessment_plans p JOIN course_assessments c ON c.id=p.assessment_id JOIN teaching_assignments a ON a.id=c.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE c FROM course_assessments c JOIN teaching_assignments a ON a.id=c.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE s FROM attendance_sessions s JOIN teaching_assignments a ON a.id=s.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE t FROM teaching_schedule t JOIN teaching_assignments a ON a.id=t.assignment_id WHERE a.teacher_user_id=? AND a.co_teacher_user_id IS NULL',
            'DELETE FROM teaching_assignments WHERE teacher_user_id=? AND co_teacher_user_id IS NULL',
        ];
        foreach ($byAssignments as $sql) $pdo->prepare($sql)->execute([$teacherId]);
        // Only the teacher's own attendance and profile, not attendance
        // they may have recorded for other employees.
        foreach ([
            'DELETE FROM personnel_attendance_change_log WHERE user_id=?',
            'DELETE FROM personnel_attendance_event_log WHERE user_id=?',
            'DELETE FROM personnel_attendance WHERE user_id=?',
            'DELETE FROM personnel_workdays WHERE user_id=?',
            'DELETE FROM discipline_staff_classes WHERE user_id=?',
            'DELETE FROM admin_user_permissions WHERE user_id=?',
            'DELETE FROM personnel_profiles WHERE user_id=?',
            'DELETE FROM staff_registration_events WHERE request_id IN (SELECT id FROM staff_registration_requests WHERE linked_user_id=?)',
            'DELETE FROM staff_registration_requests WHERE linked_user_id=?',
        ] as $sql) $pdo->prepare($sql)->execute([$teacherId]);

        // If the teacher contributed to any *other* record (audit, grades,
        // disciplinary matters, other employees' attendance, school settings,
        // delegated access, etc.), the purge is rolled back in its entirety.
        $remaining=cleanup_test_teacher_remaining_references($pdo,$teacherId);
        // These two legacy audit columns were intentionally defined without
        // foreign keys. Never leave dangling historical teacher references.
        foreach (['old_teacher_id','new_teacher_id'] as $column) {
            $q=$pdo->prepare("SELECT COUNT(*) FROM assignment_co_teacher_events WHERE `$column`=?");
            $q->execute([$teacherId]);
            if (($n=(int)$q->fetchColumn())>0) $remaining['assignment_co_teacher_events.'.$column]=$n;
        }
        if ($remaining) {
            $names=array_map(static fn($k,$v)=>$k.' ('.$v.')',array_keys($remaining),array_values($remaining));
            throw new RuntimeException('حذف آزمایشی متوقف شد؛ این فرد در سوابق مستقل دیگری هم ثبت شده است: '.implode('، ',$names).' . هیچ داده‌ای حذف نشد.');
        }
        $st=$pdo->prepare("DELETE FROM users WHERE id=? AND role='teacher'");
        $st->execute([$teacherId]);
        if($st->rowCount()!==1)throw new RuntimeException('حساب پرسنل حذف نشد؛ تغییرات بازگردانده شدند.');
        $counts['نوع عملیات']='حذف تأییدشده کاربر کاملاً آزمایشی همراه با سوابق تدریس اختصاصی';
        $pdo->prepare('INSERT INTO administrative_deletions(entity_type,entity_id,operation,counts_summary,performed_by) VALUES(?,?,?,?,?)')
            ->execute(['teacher',$teacherId,'safe_delete',json_encode($counts,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$adminId]);
        $pdo->commit();
        return $counts;
    } catch (Throwable $e) {
        if($pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }
}
