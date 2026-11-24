<?php
/**
 * راهنمای فایل: includes/student_history.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, attendance_records, attendance_sessions, school_classes, student_class_change_log, student_class_history, students.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);

/**
 * Change a student's current class with a date-effective membership record.
 * Caller MUST have an active transaction. The students row is the per-student write lock.
 * Changes involving an attendance record for the student today are rejected to avoid
 * retroactively changing which class the day's roster belonged to.
 */
/**
 * تابع set_student_class: اعتبارسنجی و ذخیره یا به‌روزرسانی داده‌های مربوط؛ کنترل خطا و تراکنش در بدنه مشخص است.
 * ورودی‌ها: $pdo, $studentId, $newClassId, $actorId, $source (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/student_history.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function set_student_class(PDO $pdo, int $studentId, ?int $newClassId, int $actorId, string $source = 'manual'): void
{
    if (!$pdo->inTransaction()) throw new LogicException('Class change requires a transaction.');
    if (!in_array($source, ['manual', 'import'], true)) throw new InvalidArgumentException('Invalid source.');
    $today = date('Y-m-d');
    $q = $pdo->prepare('SELECT class_id FROM students WHERE id=? FOR UPDATE');
    $q->execute([$studentId]);
    $old = $q->fetch();
    if (!$old) throw new RuntimeException('دانش‌آموز پیدا نشد.');
    $oldClass = $old['class_id'] === null ? null : (int)$old['class_id'];
    if ($oldClass === $newClassId) return;
    if ($newClassId !== null) {
        $q = $pdo->prepare('SELECT c.id FROM school_classes c JOIN academic_years ay ON ay.id=c.academic_year_id WHERE c.id=? AND c.active=1 AND ay.is_current=1 LIMIT 1');
        $q->execute([$newClassId]);
        if (!$q->fetchColumn()) throw new RuntimeException('کلاس مقصد باید فعال و متعلق به سال تحصیلی جاری باشد.');
    }
    $q = $pdo->prepare('SELECT COUNT(*) FROM attendance_records ar JOIN attendance_sessions ses ON ses.id=ar.session_id WHERE ar.student_id=? AND ses.session_date=?');
    $q->execute([$studentId,$today]);
    if ((int)$q->fetchColumn() > 0) {
        throw new RuntimeException('برای این دانش‌آموز امروز حضور و غیاب ثبت شده است؛ انتقال کلاس را از روز بعد انجام دهید یا موضوع را با مدیر هماهنگ کنید.');
    }
    $q = $pdo->prepare('SELECT id,valid_from,class_id FROM student_class_history WHERE student_id=? AND valid_until IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE');
    $q->execute([$studentId]);
    $open = $q->fetch() ?: null;
    if ($open && $open['valid_from'] === $today) {
        if ($newClassId === null) {
            $pdo->prepare('DELETE FROM student_class_history WHERE id=?')->execute([(int)$open['id']]);
        } else {
            $pdo->prepare('UPDATE student_class_history SET class_id=?,source=?,changed_by=? WHERE id=?')->execute([$newClassId,$source,$actorId,(int)$open['id']]);
        }
    } else {
        if ($open) $pdo->prepare('UPDATE student_class_history SET valid_until=? WHERE id=?')->execute([$today,(int)$open['id']]);
        if ($newClassId !== null) {
            $pdo->prepare('INSERT INTO student_class_history(student_id,class_id,valid_from,source,changed_by) VALUES(?,?,?,?,?)')
                ->execute([$studentId,$newClassId,$today,$source,$actorId]);
        }
    }
    $pdo->prepare('UPDATE students SET class_id=? WHERE id=?')->execute([$newClassId,$studentId]);
    $pdo->prepare('INSERT INTO student_class_change_log(student_id,old_class_id,new_class_id,effective_date,source,changed_by) VALUES(?,?,?,?,?,?)')
        ->execute([$studentId,$oldClass,$newClassId,$today,$source,$actorId]);
}
