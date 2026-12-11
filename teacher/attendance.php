<?php
/**
 * راهنمای فایل: teacher/attendance.php
 * مسئولیت: فرم حضور و غیاب دانش‌آموز در جلسه درس و کنترل تخصیص دبیر.
 * مسیر اجرا: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/schedule_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: a, academic_years, attendance_change_log, attendance_policy_settings, attendance_records, attendance_session_revisions, attendance_sessions, grades, id, majors, school_classes, status, students, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/../includes/app.php';
require __DIR__ . '/../includes/schedule_helpers.php';
final class AttendanceValidationError extends RuntimeException {}

function attendance_read_unavailable(): never
{
    error_log('Attendance view: database read failure');
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('دریافت اطلاعات حضور و غیاب ممکن نشد. لطفاً دوباره تلاش کنید.');
}

try {
    $user = require_teacher();
    $assignmentId = (int)($_GET['assignment_id'] ?? $_POST['assignment_id'] ?? 0);
    $scheduleId = (int)($_GET['schedule_id'] ?? $_POST['schedule_id'] ?? 0);

    $assignmentStmt = $pdo->prepare("SELECT ta.id assignment_id,ta.class_id,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,ay.name year_name,ay.is_current,s.title subject_title
        FROM teaching_assignments ta
        JOIN school_classes c ON c.id=ta.class_id
        JOIN grades g ON g.id=c.grade_id
        JOIN majors m ON m.id=c.major_id
        JOIN academic_years ay ON ay.id=c.academic_year_id
        JOIN subjects s ON s.id=ta.subject_id
        WHERE ta.id=? AND (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) AND ta.active=1 AND c.active=1 AND s.active=1 AND ay.is_current=1 LIMIT 1");
    $assignmentStmt->execute([$assignmentId, $user['id'],$user['id']]);
    $assignment = $assignmentStmt->fetch();
    if (!$assignment) {
        http_response_code(404);
        exit('این کلاس به حساب شما تخصیص داده نشده یا غیرفعال است.');
    }

    // Attendance must be opened from a specific timetable slot. Do not accept a free-form date or period.
    if ($scheduleId < 1) {
        set_flash('warning', 'برای ثبت حضور و غیاب، زنگ مربوط به امروز را از برنامه هفتگی انتخاب کنید.');
        redirect('teacher/index.php');
    }

    $scheduleContextStmt = $pdo->prepare("SELECT ts.id,ts.weekday,ts.shift,ts.period_no
        FROM teaching_schedule ts
        JOIN teaching_assignments ta ON ta.id=ts.assignment_id
        WHERE ts.id=? AND ts.assignment_id=? AND ts.active=1 AND (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) AND ta.active=1
        LIMIT 1");
    $scheduleContextStmt->execute([$scheduleId, $assignmentId, $user['id'],$user['id']]);
    $scheduleContext = $scheduleContextStmt->fetch() ?: null;
    if (!$scheduleContext) {
        http_response_code(404);
        exit('زمان‌بندی انتخاب‌شده برای این درس معتبر نیست.');
    }

    $todayWeekday = current_school_weekday_index();
    $onlyScheduledDay = attendance_restrict_to_scheduled_day($pdo);
    $readOnly = !attendance_slot_editable($onlyScheduledDay, (int)$scheduleContext['weekday'], $todayWeekday);

    // Attendance date is always today. When the restriction is enabled, another weekday is view-only.
    $date = date('Y-m-d');
    $sessionNo = (int)$scheduleContext['period_no'];

    $legacyStmt=$pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE assignment_id=? AND session_date=? AND session_no=? AND schedule_id IS NULL');
    $legacyStmt->execute([$assignmentId,$date,$sessionNo]);
    $legacyConflict=(int)$legacyStmt->fetchColumn()>0;
    if ($legacyConflict) $readOnly=true;
} catch (PDOException) {
    attendance_read_unavailable();
}

if (is_post()) {
    verify_csrf();
    if (!isset($_POST['_attendance_date']) || !is_string($_POST['_attendance_date']) || $_POST['_attendance_date']!==date('Y-m-d')) {
        http_response_code(409);
        exit('تاریخ فرم تغییر کرده است. صفحه را تازه‌سازی کنید و اطلاعات امروز را مجدداً ثبت کنید.');
    }
    $expectedRevision=(string)($_POST['_session_revision'] ?? '');
    if (!ctype_digit($expectedRevision) || strlen($expectedRevision)>10) {
        http_response_code(422);exit('نسخه فرم نامعتبر است. لطفاً صفحه را تازه کنید.');
    }
    $statuses=$_POST['statuses'] ?? null;
    if (!is_array($statuses)) { http_response_code(422);exit('فهرست وضعیت‌ها ناقص است.'); }
    try {
        $pdo->beginTransaction();
        // The teacher assignment is the serialization boundary for schedule edits and attendance.
        $verify=$pdo->prepare("SELECT ta.active,c.active class_active,ay.is_current,ts.active slot_active,
            ts.weekday,s.active subject_active,u.active user_active
            FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id
            JOIN academic_years ay ON ay.id=c.academic_year_id JOIN subjects s ON s.id=ta.subject_id
            JOIN users u ON u.id=? AND u.role='teacher'
            JOIN teaching_schedule ts ON ts.assignment_id=ta.id
            WHERE ta.id=? AND ts.id=? AND (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) FOR UPDATE");
        $verify->execute([$user['id'],$assignmentId,$scheduleId,$user['id'],$user['id']]);
        $current=$verify->fetch();
        $policyStmt=$pdo->query('SELECT allow_only_scheduled_day FROM attendance_policy_settings WHERE id=1 FOR UPDATE');
        $policyValue=$policyStmt->fetchColumn();
        $restrict=$policyValue===false || (int)$policyValue===1;
        if (!$current || !(int)$current['active'] || !(int)$current['class_active'] ||
            !(int)$current['is_current'] || !(int)$current['subject_active'] ||
            !(int)$current['user_active'] || !(int)$current['slot_active'] ||
            !attendance_slot_editable($restrict,(int)$current['weekday'],current_school_weekday_index())) {
            throw new AttendanceValidationError('مجوز ثبت این کلاس یا زمان‌بندی تغییر کرده است. صفحه را تازه‌سازی کنید.');
        }
        if (date('Y-m-d')!==$date) throw new AttendanceValidationError('روز ثبت تغییر کرده است. فرم را مجدداً باز کنید.');
        $legacyStmt->execute([$assignmentId,$date,$sessionNo]);
        if ((int)$legacyStmt->fetchColumn()>0) {
            throw new AttendanceValidationError('برای این روز و زنگ سابقه قدیمی بدون ارتباط با برنامه هفتگی وجود دارد. مدیر باید آن را در بخش «سوابق قدیمی» بررسی کند.');
        }
        $roster=$pdo->prepare('SELECT id FROM students WHERE class_id=? AND active=1 ORDER BY id FOR UPDATE');
        $roster->execute([(int)$assignment['class_id']]);
        $rosterIds=array_map('intval',$roster->fetchAll(PDO::FETCH_COLUMN));
        if (!$rosterIds) throw new AttendanceValidationError('دانش‌آموز فعالی در این کلاس وجود ندارد.');
        if (count($statuses)!==count($rosterIds)) throw new AttendanceValidationError('فهرست دانش‌آموزان تغییر کرده یا فرم ناقص است؛ صفحه را دوباره باز کنید.');
        foreach ($rosterIds as $studentId) {
            if (!array_key_exists($studentId,$statuses) || !is_string($statuses[$studentId]) ||
                !in_array($statuses[$studentId],['present','absent','late'],true)) {
                throw new AttendanceValidationError('وضعیت همه دانش‌آموزان باید معتبر و تعیین‌شده باشد.');
            }
        }
        if (array_diff(array_map('intval',array_keys($statuses)),$rosterIds)) {
            throw new AttendanceValidationError('فرم شامل دانش‌آموز خارج از این کلاس است.');
        }
        $sessionInsert=$pdo->prepare('INSERT INTO attendance_sessions(assignment_id,session_date,session_no,schedule_id,created_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $sessionInsert->execute([$assignmentId,$date,$sessionNo,$scheduleId,$user['id']]);
        $sessionId=(int)$pdo->lastInsertId();
        if ($sessionId<1) throw new RuntimeException('Invalid attendance session identifier');
        $sessionInfo=$pdo->prepare('SELECT assignment_id FROM attendance_sessions WHERE id=? FOR UPDATE');
        $sessionInfo->execute([$sessionId]);
        if ((int)$sessionInfo->fetchColumn()!==$assignmentId) throw new RuntimeException('Attendance session does not match the assignment');
        $pdo->prepare('INSERT IGNORE INTO attendance_session_revisions(session_id,revision) VALUES(?,0)')->execute([$sessionId]);
        $revStmt=$pdo->prepare('SELECT revision FROM attendance_session_revisions WHERE session_id=? FOR UPDATE');
        $revStmt->execute([$sessionId]);$revision=(int)$revStmt->fetchColumn();
        if ($revision!==(int)$expectedRevision) {
            throw new AttendanceValidationError('در این فاصله حضور و غیاب توسط کاربر دیگری تغییر کرده است. برای جلوگیری از بازنویسی، صفحه را تازه‌سازی کنید.');
        }
        $prevStmt=$pdo->prepare('SELECT student_id,status FROM attendance_records WHERE session_id=? FOR UPDATE');
        $prevStmt->execute([$sessionId]);$previous=[];
        foreach ($prevStmt->fetchAll() as $record) $previous[(int)$record['student_id']]=$record['status'];
        $audit=$pdo->prepare('INSERT INTO attendance_change_log(session_id,student_id,old_status,new_status,changed_by) VALUES(?,?,?,?,?)');
        $save=$pdo->prepare('INSERT INTO attendance_records(session_id,student_id,status,note,marked_by) VALUES(?,?,?,NULL,?) ON DUPLICATE KEY UPDATE status=VALUES(status),marked_by=VALUES(marked_by),marked_at=CURRENT_TIMESTAMP');
        $changed=0;
        foreach ($rosterIds as $studentId) {
            $status=$statuses[$studentId];
            if (isset($previous[$studentId]) && $previous[$studentId]===$status) continue;
            $save->execute([$sessionId,$studentId,$status,$user['id']]);
            $audit->execute([$sessionId,$studentId,$previous[$studentId]??null,$status,$user['id']]);
            $changed++;
        }
        if ($changed>0) {
            $pdo->prepare('UPDATE attendance_session_revisions SET revision=revision+1,updated_by=? WHERE session_id=?')
                ->execute([$user['id'],$sessionId]);
        }
        $pdo->commit();
        set_flash('success',$changed>0?'حضور و غیاب با ثبت تاریخچه تغییرات ذخیره شد.':'همه وضعیت‌ها از قبل همین مقدار بوده‌اند؛ تغییری لازم نبود.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof AttendanceValidationError) {
            set_flash('error',$e->getMessage());
        } else {
            error_log($e instanceof PDOException ? 'Attendance submission: database failure' : 'Attendance submission: unexpected failure');
            set_flash('error',db_error_message($e));
        }
    }
    redirect('teacher/attendance.php?assignment_id='.$assignmentId.'&schedule_id='.$scheduleId);
}

try {
    $sessionStmt=$pdo->prepare('SELECT ses.id,COALESCE(rev.revision,0) revision FROM attendance_sessions ses LEFT JOIN attendance_session_revisions rev ON rev.session_id=ses.id WHERE ses.assignment_id=? AND ses.session_date=? AND ses.schedule_id=?');
    $sessionStmt->execute([$assignmentId,$date,$scheduleId]);
    $sessionRow=$sessionStmt->fetch()?:null;
    $sessionId=(int)($sessionRow['id']??0);
    $sessionRevision=(int)($sessionRow['revision']??0);

    $recordMap = [];
    if ($sessionId) {
        $recordStmt = $pdo->prepare('SELECT student_id,status FROM attendance_records WHERE session_id=?');
        $recordStmt->execute([$sessionId]);
        foreach ($recordStmt->fetchAll() as $record) $recordMap[(int)$record['student_id']] = $record['status'];
    }
    $rosterStmt = $pdo->prepare('SELECT id,student_code,first_name,last_name FROM students WHERE class_id=? AND active=1 ORDER BY last_name,first_name');
    $rosterStmt->execute([$assignment['class_id']]);
    $students = $rosterStmt->fetchAll();
} catch (PDOException) {
    attendance_read_unavailable();
}
$pageTitle = 'ثبت حضور و غیاب امروز';
require __DIR__ . '/../includes/header.php';
?>
<section class="card attendance-overview-card"><div class="actions" style="margin:0 0 9px"><a class="btn secondary" href="<?=e(url('teacher/index.php'))?>" style="font-weight:700">← بازگشت به برنامه هفتگی</a></div>
    <div class="attendance-overview-heading">
        <div>
            <h2><?= e($assignment['subject_title']) ?></h2>
            <p class="help-text"><?= e(school_class_label($assignment)) ?> · سال تحصیلی <?= e($assignment['year_name']) ?></p>
            <p class="help-text attendance-schedule-label"><?= e(school_slot_label((int)$scheduleContext['weekday'], (string)$scheduleContext['shift'], (int)$scheduleContext['period_no'])) ?></p>
        </div>
        <span class="badge <?= $sessionId ? 'success' : '' ?>"><?= $sessionId ? 'حضور و غیاب امروز ثبت شده' : 'ثبت حضور و غیاب امروز' ?></span>
    </div>
    <div class="report-summary attendance-overview-stats">
        <div class="summary-pill">تعداد دانش‌آموز <strong><?= persian_digits((string)count($students)) ?></strong></div>
        <div class="summary-pill">تاریخ امروز <strong><?= e(jalali_date_display($date)) ?></strong></div>
        <div class="summary-pill">زنگ برنامه <strong><?= e(session_period_label($sessionNo)) ?></strong></div>
    </div>
    <div class="alert alert-<?= $readOnly ? 'warning' : 'info' ?> attendance-day-policy"><?= $legacyConflict ? 'برای این درس و زنگ، جلسه قدیمیِ بدون شناسه برنامه هفتگی وجود دارد. برای جلوگیری از ثبت تکراری، ویرایش متوقف شده است؛ مدیر باید در بخش «سوابق قدیمی» آن را بررسی کند.' : ($readOnly ? 'امروز روز برگزاری این کلاس نیست. فهرست فقط برای مشاهده است و ثبت یا ویرایش مجاز نیست.' : 'تاریخ ثبت فقط امروز است؛ انتخاب روز و زنگ به‌صورت دستی غیرفعال است.') ?></div>
    <a class="btn secondary" href="<?= e(url('teacher/index.php')) ?>">بازگشت به برنامه هفتگی</a>
</section>

<section class="card">
    <div class="attendance-section-title">
        <h2>فهرست دانش‌آموزان</h2>
        <span class="badge <?= $readOnly ? '' : ($sessionId ? 'success' : '') ?>"><?= $readOnly ? 'فقط مشاهده' : ($sessionId ? 'اطلاعات امروز قابل اصلاح است' : 'آماده ثبت امروز') ?></span>
    </div>
    <div class="note">برای هر دانش‌آموز «حاضر»، «غایب» یا «تأخیر» را تعیین کنید. وضعیت جلسه فقط برای تاریخ امروز و همین زنگ ذخیره می‌شود.</div>
    <?php if (!$students): ?>
        <div class="attendance-empty">برای این کلاس دانش‌آموز فعالی ثبت نشده است.</div>
    <?php else: ?>
        <?php if (!$readOnly): ?>
        <form method="post" id="attendance-form" class="attendance-form">
            <?= csrf_field() ?>
            <input type="hidden" name="assignment_id" value="<?= $assignmentId ?>">
            <input type="hidden" name="schedule_id" value="<?= $scheduleId ?>">
            <input type="hidden" name="_attendance_date" value="<?= e($date) ?>">
            <input type="hidden" name="_session_revision" value="<?= $sessionRevision ?>">
            <div class="attendance-toolbar">
                <div class="attendance-counts" aria-live="polite">
                    <span class="count-chip present">حاضر: <strong id="present-count">۰</strong></span>
                    <span class="count-chip absent">غایب: <strong id="absent-count">۰</strong></span>
                    <span class="count-chip late">تأخیر: <strong id="late-count">۰</strong></span>
                </div>
                <button class="btn secondary" type="button" id="all-present">همه حاضر</button> <span class="help-text">تا تعیین وضعیت همه دانش‌آموزان، ذخیره ممکن نیست.</span>
            </div>
            <div class="attendance-list">
                <?php foreach ($students as $i => $student):
                    $studentId = (int)$student['id'];
                    $status = in_array(($recordMap[$studentId] ?? ''), ['present', 'absent', 'late'], true) ? $recordMap[$studentId] : '';
                ?>
                    <article class="student-attendance">
                        <div class="student-identity">
                            <span class="student-number"><?= persian_digits((string)($i + 1)) ?></span>
                            <div class="student-details">
                                <strong class="student-name"><?= e(full_name($student)) ?></strong>
                                <span class="student-code">کد: <?= e($student['student_code']) ?></span>
                            </div>
                        </div>
                        <div class="attendance-options" role="group" aria-label="وضعیت حضور <?= e(full_name($student)) ?>">
                            <label class="attendance-choice present-choice">
                                <input type="radio" name="statuses[<?= $studentId ?>]" value="present" <?= $status === 'present' ? 'checked' : '' ?>>
                                <span>✓ حاضر</span>
                            </label>
                            <label class="attendance-choice absent-choice">
                                <input type="radio" name="statuses[<?= $studentId ?>]" value="absent" <?= $status === 'absent' ? 'checked' : '' ?>>
                                <span>✕ غایب</span>
                            </label>
                            <label class="attendance-choice late-choice">
                                <input type="radio" name="statuses[<?= $studentId ?>]" value="late" <?= $status === 'late' ? 'checked' : '' ?>>
                                <span>◷ تأخیر</span>
                            </label>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="attendance-submit-bar">
                <div class="help-text"><?= e(jalali_date_display($date)) ?> · <?= e(session_period_label($sessionNo)) ?></div>
                <button class="btn" type="submit">ذخیره حضور و غیاب امروز</button>
            </div>
        </form>
        <?php else: ?>
            <div class="attendance-list attendance-readonly-list">
                <?php foreach ($students as $i => $student): ?>
                    <article class="student-attendance">
                        <div class="student-identity">
                            <span class="student-number"><?= persian_digits((string)($i + 1)) ?></span>
                            <div class="student-details">
                                <strong class="student-name"><?= e(full_name($student)) ?></strong>
                                <span class="student-code">کد: <?= e($student['student_code']) ?></span>
                            </div>
                        </div>
                        <span class="badge"><?= isset($recordMap[(int)$student['id']]) ? e(match ($recordMap[(int)$student['id']]) { 'present' => 'حاضر', 'absent' => 'غایب', 'late' => 'تأخیر', default => 'نامشخص' }) : 'ثبت نشده' ?></span>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
<script>
(function () {
    const form = document.getElementById('attendance-form');
    if (!form) return;
    const presentCount = document.getElementById('present-count');
    const absentCount = document.getElementById('absent-count');
    const lateCount = document.getElementById('late-count');
    const persianDigits = value => String(value).replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)]);
    /**
     * تابع updateCounts: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
     * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
     * خروجی/قرارداد: نوع بازگشت صریح در امضای تابع تعریف نشده است؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
     * فایل و ارتباطات: teacher/attendance.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
     */
    function updateCounts() {
        presentCount.textContent = persianDigits(form.querySelectorAll('input[type="radio"][value="present"]:checked').length);
        absentCount.textContent = persianDigits(form.querySelectorAll('input[type="radio"][value="absent"]:checked').length);
        lateCount.textContent = persianDigits(form.querySelectorAll('input[type="radio"][value="late"]:checked').length);
    }
    form.addEventListener('change', updateCounts);
    form.addEventListener('submit', event => {
        const total = form.querySelectorAll('.student-attendance').length;
        const selected = form.querySelectorAll('input[type="radio"]:checked').length;
        if (total !== selected) { event.preventDefault(); alert('وضعیت همه دانش‌آموزان را تعیین کنید.'); }
    });
    document.getElementById('all-present')?.addEventListener('click', function () {
        form.querySelectorAll('input[type="radio"][value="present"]').forEach(input => { input.checked = true; });
        updateCounts();
    });
    updateCounts();
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
