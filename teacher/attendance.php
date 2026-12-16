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
require __DIR__ . '/../includes/attendance_history.php';

function attendance_read_unavailable(): never
{
    error_log('Attendance view: database read failure');
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('دریافت اطلاعات حضور و غیاب ممکن نشد. لطفاً دوباره تلاش کنید.');
}

try {
    $user = require_teacher();
    $actor = (int)$user['id'];
    $assignmentId = (int)($_GET['assignment_id'] ?? $_POST['assignment_id'] ?? 0);
    $scheduleId = (int)($_GET['schedule_id'] ?? $_POST['schedule_id'] ?? 0);
    $slotId = (int)($_GET['confirmed_slot'] ?? 0);
    $historical = $slotId > 0;
    $today = date('Y-m-d');
    $date = $historical ? attendance_history_date($_GET['date'] ?? null) : $today;
    if ($date === null || $date > $today) {
        http_response_code(422);
        exit('تاریخ جلسه معتبر نیست یا در آینده است.');
    }
    if (!$historical) $policy = attendance_restrict_to_scheduled_day($pdo);
    $backRoute = $historical ? 'teacher/index.php?date='.rawurlencode($date) : 'teacher/index.php';
    $guidance = '';
    $mismatchMessage = 'مغایرت فهرست هنرجویان با ثبت‌های این جلسه. اصلاح متوقف شد. برای بررسی مدارک به مدیر مراجعه کنید.';
    if ($historical) {
        require_once __DIR__.'/../includes/attendance_history_access.php';
        // Render permission, revision and marks from the same committed snapshot.
        if (!is_post()) {
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->beginTransaction();
        }
        $assignment = attendance_history_known_slot($pdo,$slotId,$actor,$date);
        if (!$assignment) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(404);
            exit('زنگ تأییدشده برای این تاریخ و حساب در دسترس نیست.');
        }
        $scheduleContext = $assignment;
        $assignmentId = (int)$assignment['assignment_id'];
        $route = 'teacher/attendance.php?confirmed_slot='.$slotId.'&date='.rawurlencode($date);
        if (!is_post()) {
            $students = attendance_history_roster($pdo,(int)$assignment['class_id'],$date);
            if ($assignment['cancelled']) $guidance = 'این زنگ با تأیید مدیر لغو شده است.';
            elseif ($students===null) $guidance = 'نیازمند بررسی فهرست. تا تطبیق مدارک توسط مدیر، ثبت و اصلاح این تاریخ ممکن نیست.';
            elseif (!$students) $guidance = 'فهرست تأییدشده در این تاریخ هنرجویی ندارد. ثبت حضور و غیاب ممکن نیست.';
        }
    } else {
        $q = $pdo->prepare("SELECT ta.id assignment_id,ta.class_id,c.name class_name,c.code class_code,
            g.name grade_name,m.title major_title,ay.id year_id,ay.name year_name,s.title subject_title
            FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id
            JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
            JOIN academic_years ay ON ay.id=c.academic_year_id JOIN subjects s ON s.id=ta.subject_id
            WHERE ta.id=? AND (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) AND ta.active=1
                AND c.active=1 AND s.active=1 AND ay.is_current=1");
        $q->execute([$assignmentId,$actor,$actor]);
        $assignment = $q->fetch();
        if (!$assignment) {
            http_response_code(404);
            exit('این کلاس به حساب شما تخصیص داده نشده یا غیرفعال است.');
        }
        if ($scheduleId < 1) {
            set_flash('warning','برای ثبت حضور و غیاب، زنگ مربوط به امروز را از برنامه هفتگی انتخاب کنید.');
            redirect('teacher/index.php');
        }
        $q = $pdo->prepare('SELECT id schedule_id,weekday,shift,period_no FROM teaching_schedule
            WHERE id=? AND assignment_id=? AND active=1');
        $q->execute([$scheduleId,$assignmentId]);
        $scheduleContext = $q->fetch();
        if (!$scheduleContext) {
            http_response_code(404);
            exit('زمان‌بندی انتخاب‌شده برای این درس معتبر نیست.');
        }
        if (!attendance_slot_editable($policy,(int)$scheduleContext['weekday'],attendance_history_day($date))) {
            $guidance = 'امروز روز برگزاری این کلاس نیست. فهرست فقط برای مشاهده است.';
        }
        $route = 'teacher/attendance.php?assignment_id='.$assignmentId.'&schedule_id='.$scheduleId;
        $q = $pdo->prepare('SELECT id,student_code,first_name,last_name FROM students WHERE class_id=? AND active=1
            ORDER BY last_name,first_name,id');
        $q->execute([$assignment['class_id']]);
        $students = $q->fetchAll();
    }
    $context = $scheduleContext + $assignment + ['actor'=>$actor];
    $sessionNo = (int)$context['period_no'];
    $sessionRow = null;
    try {
        if (!$historical) $context = attendance_history_current_slot($pdo,$context,$date);
        if (!$historical || !is_post()) $sessionRow = attendance_bell_session($pdo,$context,$date);
    } catch (AttendanceHistoryError $error) {
        if ($guidance === '') $guidance = $error->getMessage();
    }
    $readOnly = $guidance !== '';
} catch (PDOException) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    attendance_read_unavailable();
}

if (is_post()) {
    verify_csrf();
    if (($_POST['_attendance_date'] ?? null) !== $date || (!$historical && date('Y-m-d') !== $date)) {
        http_response_code(409);
        exit('تاریخ فرم تغییر کرده است. صفحه را تازه‌سازی کنید.');
    }
    $revisionInput = $_POST['_session_revision'] ?? null;
    $statuses = $_POST['statuses'] ?? null;
    if (!is_string($revisionInput) || !ctype_digit($revisionInput) || strlen($revisionInput)>10 || !is_array($statuses)) {
        http_response_code(422);
        exit('نسخهٔ فرم یا وضعیت‌ها معتبر نیست.');
    }
    try {
        if ($historical) $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $pdo->beginTransaction();
        if ($historical) {
            $decision=AttendanceHistoryAccess::decisionForWrite($pdo,$actor,$slotId,$date,
                (int)$assignment['class_id'],(int)$assignment['year_id']);
            if (!$decision['allowed']) throw new AttendanceHistoryError(attendance_teacher_status($pdo,$decision));
            $context = attendance_history_known_slot($pdo,$slotId,$actor,$date);
            if (!$context || $context['cancelled'] || (int)$context['class_id']!==$decision['class_id']
                || (int)$context['assignment_id']!==$assignmentId) {
                throw new AttendanceHistoryError('هویت زنگ تغییر کرده است. صفحه را تازه‌سازی کنید.');
            }
            // The decision already reviewed the exact roster under this transaction's locks.
            $ids=$decision['roster_ids'];
            $params=implode(',',array_fill(0,count($ids),'?'));
            $q=$pdo->prepare("SELECT id FROM students WHERE id IN ($params) ORDER BY last_name,first_name,id FOR UPDATE");
            $q->execute($ids);
            $rosterIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
            if (!attendance_roster_ids_match($ids,$rosterIds)) throw new AttendanceHistoryError($mismatchMessage);
        } else {
            attendance_lock_class($pdo,(int)$assignment['class_id'],(int)$assignment['year_id']);
            $q = $pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' AND active=1 FOR UPDATE");
            $q->execute([$actor]);
            if (!$q->fetchColumn()) throw new AttendanceHistoryError('حساب دبیر فعال نیست.');
            $policy = $pdo->query('SELECT allow_only_scheduled_day FROM attendance_policy_settings WHERE id=1 FOR UPDATE')->fetchColumn();
            $restrict = $policy === false || (int)$policy === 1;
            $q = $pdo->prepare("SELECT ts.id schedule_id,ts.weekday,ts.shift,ts.period_no,ta.id assignment_id,ta.class_id
                FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id
                JOIN school_classes c ON c.id=ta.class_id JOIN subjects s ON s.id=ta.subject_id
                WHERE ts.id=? AND ta.id=? AND c.id=? AND ta.active=1 AND ts.active=1 AND c.active=1 AND s.active=1
                    AND (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) FOR UPDATE");
            $q->execute([$scheduleId,$assignmentId,$assignment['class_id'],$actor,$actor]);
            $context = $q->fetch();
            if (!$context || date('Y-m-d') !== $date
                || !attendance_slot_editable($restrict,(int)$context['weekday'],attendance_history_day($date))) {
                throw new AttendanceHistoryError('مجوز ثبت، برنامه یا روز جلسه تغییر کرده است.');
            }
            $context = attendance_history_current_slot($pdo,$context+['actor'=>$actor],$date);
            $q = $pdo->prepare('SELECT id FROM students WHERE class_id=? AND active=1 ORDER BY id FOR UPDATE');
            $q->execute([$context['class_id']]);
            $rosterIds = array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
        }
        if (!$rosterIds || count($statuses) !== count($rosterIds)) {
            throw new AttendanceHistoryError('فهرست دانش‌آموزان تغییر کرده یا فرم ناقص است؛ صفحه را دوباره باز کنید.');
        }
        foreach ($rosterIds as $studentId) {
            if (!in_array($statuses[$studentId] ?? null,['present','absent','late'],true)) {
                throw new AttendanceHistoryError('وضعیت همه دانش‌آموزان باید معتبر و تعیین‌شده باشد.');
            }
        }
        $sessionId = attendance_bind_bell($pdo,$context,$date,$actor);
        $pdo->prepare('INSERT IGNORE INTO attendance_session_revisions(session_id,revision) VALUES(?,0)')->execute([$sessionId]);
        $q = $pdo->prepare('SELECT revision FROM attendance_session_revisions WHERE session_id=? FOR UPDATE');
        $q->execute([$sessionId]);
        if ((int)$q->fetchColumn() !== (int)$revisionInput) {
            throw new AttendanceHistoryError('در این فاصله حضور و غیاب توسط کاربر دیگری تغییر کرده است. برای جلوگیری از بازنویسی، صفحه را تازه‌سازی کنید.');
        }
        $q = $pdo->prepare('SELECT student_id,status FROM attendance_records WHERE session_id=? FOR UPDATE');
        $q->execute([$sessionId]);
        $previous = $q->fetchAll(PDO::FETCH_KEY_PAIR);
        // Recheck the locked rows even on a direct POST. Roll back any provisional bell link too.
        if ($historical && attendance_roster_mismatch($pdo,$sessionId,$rosterIds,array_keys($previous),true)) {
            throw new AttendanceHistoryError($mismatchMessage);
        }
        if ($historical && (($decision['session_id']!==null && $decision['session_id']!==$sessionId)
            || $decision['session_revision']!==(int)$revisionInput
            || $decision['operation']!==($previous?'correct':'enter'))) {
            throw new AttendanceHistoryError('جلسه تغییر کرده است. صفحه را تازه‌سازی کنید.');
        }
        $changes=[];
        foreach ($rosterIds as $studentId) {
            $status=$statuses[$studentId];
            if (($previous[$studentId]??null)!==$status) $changes[$studentId]=$status;
        }
        $changed=count($changes);
        $fields=$historical?',history_policy_id,history_slot_id,session_revision':'';
        $event=$historical?'(?,?,?,?,?,?,?,?)':'(?,?,?,?,?)';
        $size=0;
        // Reuse ordinary single-row statements. Historical batches share a session and revision.
        foreach (array_chunk($changes,$historical?100:1,true) as $batch) {
            if ($size!==count($batch)) {
                $size=count($batch);
                $values=implode(',',array_fill(0,$size,'(?,?,?,NULL,?)'));
                $save=$pdo->prepare("INSERT INTO attendance_records(session_id,student_id,status,note,marked_by) VALUES $values
                    ON DUPLICATE KEY UPDATE status=VALUES(status),marked_by=VALUES(marked_by),marked_at=CURRENT_TIMESTAMP");
                $values=implode(',',array_fill(0,$size,$event));
                $audit=$pdo->prepare("INSERT INTO attendance_change_log(session_id,student_id,old_status,new_status,changed_by$fields)
                    VALUES $values");
            }
            $marks=$events=[];
            foreach ($batch as $studentId=>$status) {
                array_push($marks,$sessionId,$studentId,$status,$actor);
                array_push($events,$sessionId,$studentId,$previous[$studentId]??null,$status,$actor);
                if ($historical) array_push($events,$decision['history_policy_id'],$decision['history_slot_id'],$decision['session_revision']+1);
            }
            $save->execute($marks);
            $audit->execute($events);
        }
        if ($changed) {
            $pdo->prepare('UPDATE attendance_session_revisions SET revision=revision+1,updated_by=? WHERE session_id=?')
                ->execute([$actor,$sessionId]);
        }
        // Also cover expiry during any waits for the bell, record or audit writes.
        if ($historical && $decision['expires_at_utc']!==null
            && $decision['expires_at_utc'] <= $pdo->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn()) {
            throw new AttendanceHistoryError('مهلت ثبت این زنگ به پایان رسیده است.');
        }
        $pdo->commit();
        set_flash('success',$changed ? 'حضور و غیاب با ثبت تاریخچه تغییرات ذخیره شد.' : 'همه وضعیت‌ها از قبل همین مقدار بوده‌اند؛ تغییری لازم نبود.');
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof AttendanceHistoryError) {
            set_flash('error',$error->getMessage());
        } else {
            error_log($error instanceof PDOException ? 'Attendance submission: database failure' : 'Attendance submission: unexpected failure');
            set_flash('error',db_error_message($error));
        }
    }
    redirect($route);
}

try {
    if ($historical) {
        $decision=AttendanceHistoryAccess::decision($pdo,$actor,$slotId,$date);
        if (!$decision['allowed']) {
            $guidance=$guidance ?: attendance_teacher_status($pdo,$decision);
            $readOnly=true;
        }
    }
    $sessionId = (int)($sessionRow['id'] ?? 0);
    $sessionRevision = (int)($sessionRow['revision'] ?? 0);
    $recordMap = [];
    if ($sessionId) {
        $q = $pdo->prepare('SELECT student_id,status FROM attendance_records WHERE session_id=?');
        $q->execute([$sessionId]);
        $recordMap = $q->fetchAll(PDO::FETCH_KEY_PAIR);
        if ($historical && !$assignment['cancelled'] && $students!==null
            && attendance_roster_mismatch($pdo,$sessionId,array_column($students,'id'),array_keys($recordMap))) {
            $guidance = $mismatchMessage;
            $readOnly = true;
        }
    }
    if ($historical) $pdo->commit();
} catch (PDOException) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    attendance_read_unavailable();
}
$saved = !$readOnly && !empty($recordMap);
$guidance = $guidance ?: ($historical ? attendance_teacher_status($pdo,$decision).' · تاریخ درس و زمان واقعی ثبت جداگانه حفظ می‌شوند.' : 'ثبت این فرم برای تاریخ امروز است.');
$pageTitle = $historical ? 'ثبت حضور و غیاب گذشته' : 'ثبت حضور و غیاب امروز';
require __DIR__ . '/../includes/header.php';
?>
<section class="card attendance-overview-card"><div class="actions" style="margin:0 0 9px"><a class="btn secondary" href="<?=e(url($backRoute))?>" style="font-weight:700">← بازگشت به برنامه هفتگی</a></div>
    <div class="attendance-overview-heading">
        <div>
            <h2><?= e($assignment['subject_title']) ?></h2>
            <p class="help-text"><?= e($assignment['class_label'] ?? school_class_label($assignment)) ?> · سال تحصیلی <?= e($assignment['year_name']) ?></p>
            <p class="help-text attendance-schedule-label"><?= e(school_slot_label((int)$scheduleContext['weekday'], (string)$scheduleContext['shift'], (int)$scheduleContext['period_no'])) ?></p>
        </div>
        <span class="badge <?= $saved ? 'success' : '' ?>"><?= $readOnly ? 'فقط مشاهده' : ($saved ? 'حضور و غیاب ثبت شده' : 'ثبت حضور و غیاب') ?></span>
    </div>
    <div class="report-summary attendance-overview-stats">
        <div class="summary-pill">تعداد دانش‌آموز <strong><?= $students===null ? 'نیازمند بررسی' : persian_digits((string)count($students)) ?></strong></div>
        <div class="summary-pill">تاریخ جلسه <strong><?= e(jalali_date_display($date)) ?></strong></div>
        <div class="summary-pill">زنگ برنامه <strong><?= e(session_period_label($sessionNo)) ?></strong></div>
    </div>
    <div class="alert alert-<?= $readOnly ? 'warning' : 'info' ?> attendance-day-policy"><?= e($guidance) ?></div>
    <a class="btn secondary" href="<?= e(url($backRoute)) ?>">بازگشت به برنامه هفتگی</a>
</section>

<section class="card">
    <div class="attendance-section-title">
        <h2>فهرست دانش‌آموزان</h2>
        <span class="badge <?= $saved ? 'success' : '' ?>"><?= $readOnly ? 'فقط مشاهده' : ($saved ? 'اطلاعات جلسه قابل اصلاح است' : 'آماده ثبت') ?></span>
    </div>
    <?php if (!$readOnly): ?><div class="note">برای هر دانش‌آموز «حاضر»، «غایب» یا «تأخیر» را تعیین کنید. وضعیت جلسه فقط برای تاریخ و زنگ نمایش‌داده‌شده ذخیره می‌شود.</div><?php endif; ?>
    <?php if ($students===null): ?>
        <div class="attendance-empty">فهرست این تاریخ قابل تأیید نیست. برای تطبیق مدارک به مدیر مراجعه کنید.</div>
    <?php elseif (!$students): ?>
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
                <button class="btn" type="submit"><?= $historical
                    ? e(($recordMap ? 'ذخیرهٔ اصلاح حضور و غیاب ' : 'ثبت حضور و غیاب ').jalali_date_display($date))
                    : 'ذخیره حضور و غیاب امروز' ?></button>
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
