<?php
require __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/attendance_confirmation.php';
$admin = require_real_admin();
$pageTitle = 'فعال‌سازی ثبت حضور و غیاب گذشته';
$view = ($_GET['view'] ?? '')==='cancellations' ? 'cancellations' : 'activation';
$year = attendance_history_year($pdo);
$input = is_post() ? $_POST : $_GET;
$from = attendance_history_date($input['from'] ?? null);
$last = attendance_history_date($input['last'] ?? null);
$selected = [];
$yearSelected = !isset($input['year']) || ($year && (string)$year['id'] === $input['year']);
$structured = array_key_exists('review_data',$_POST);
$draft = $structured && is_string($_POST['review_data']) && strlen($_POST['review_data'])<=500000
    ? json_decode($_POST['review_data'],true,32) : null;
$kind = post_string('kind',16) ?: 'both';
$sourceType = post_string('source_type',20) ?: 'review';
$sourceRef = post_string('source_ref',180);
$reasonType = post_string('reason_type',20) ?: 'activation';
if (is_array($input['classes'] ?? null)) {
    foreach ($input['classes'] as $value) {
        if (is_string($value) && ctype_digit($value) && (int)$value>0) $selected[(int)$value] = true;
    }
}
if (is_post()) {
    verify_csrf();
    try {
        $pdo->beginTransaction();
        if (($_POST['action'] ?? '') === 'cancel') {
            $day = attendance_history_date($_POST['lesson_date'] ?? null);
            if (!$day) throw new AttendanceHistoryError('تاریخ لغو معتبر نیست.');
            attendance_confirm_cancel($pdo,(int)($_POST['slot'] ?? 0),$day,
                post_string('reason'),post_string('evidence'),(int)$admin['id']);
        } else {
            if (!$from || !$last || !$yearSelected || ($_POST['reviewed'] ?? '')!=='yes'
                || !$year || (int)$year['id'] !== (int)($_POST['year'] ?? 0)) {
                throw new AttendanceHistoryError('سال، تاریخ و تأیید بررسی شواهد لازم‌اند.');
            }
            if ($structured) {
                [$inputs,$evidence,$reason] = attendance_confirmation_form($pdo,$selected,$_POST['review_data'],$kind,$sourceType,$sourceRef,$reasonType);
            } else {
                $inputs = [];
                foreach ($selected as $id=>$unused) {
                    $plan = $_POST['plan'][$id] ?? null;
                    $members = $_POST['members'][$id] ?? null;
                    if (!is_string($plan) || !is_string($members) || strlen($plan)>12000 || strlen($members)>80000) {
                        throw new AttendanceHistoryError('فرم کامل نیست یا اندازهٔ داده بیش از حد مجاز است.');
                    }
                    $inputs[$id] = ['plan'=>$plan,'members'=>$members];
                }
                $kind = post_string('kind',16);
                $evidence = post_string('evidence',250);
                $reason = post_string('reason',250);
            }
            attendance_confirm_ranges($pdo,$inputs,$from,$last,$kind,$evidence,$reason,(int)$admin['id']);
        }
        $pdo->commit();
        set_flash('success','شواهد بررسی‌شده ثبت شدند.');
        redirect('admin/attendance_history.php'.(($_POST['action'] ?? '')==='cancel' ? '?view=cancellations' : ''));
    } catch (AttendanceHistoryError $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('error',$error->getMessage());
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Historical attendance confirmation: write failed');
        set_flash('error','ثبت شواهد ممکن نشد. هم‌پوشانی، تکرار و ارتباط داده‌ها را بررسی کنید.');
    }
}
$classes = $preview = $confirmed = [];
if ($year) {
    $q = $pdo->prepare('SELECT c.id,c.name class_name,c.code class_code,g.name grade_name,m.title major_title
        FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
        WHERE c.academic_year_id=? ORDER BY g.sort_order,m.title,c.name');
    $q->execute([$year['id']]);
    $classes = $q->fetchAll();
}
if ($view==='activation' && $selected && (!$from || !$last || !$yearSelected)) {
    set_flash('error','سال جاری و دو تاریخ معتبر را برای پیش‌نمایش انتخاب کنید.');
}
if ($view==='activation' && $yearSelected && $year && $year['starts_on'] && $from && $last && $selected) {
    try {
        [, $until] = attendance_confirmation_dates($pdo,$from,$last);
        $schedules = $pdo->prepare("SELECT t.weekday,t.shift,t.period_no,a.id,a.co_teacher_user_id,s.title,
                CONCAT_WS(' ',u.first_name,u.last_name) teacher,CONCAT_WS(' ', co.first_name,co.last_name) co_teacher
            FROM teaching_schedule t JOIN teaching_assignments a ON a.id=t.assignment_id
            JOIN subjects s ON s.id=a.subject_id JOIN users u ON u.id=a.teacher_user_id
            LEFT JOIN users co ON co.id=a.co_teacher_user_id
            WHERE a.class_id=? AND a.active=1 AND t.active=1 ORDER BY t.weekday,t.shift,t.period_no");
        $assignments = $pdo->prepare("SELECT a.id,s.title,CONCAT(u.first_name,' ',u.last_name) teacher
            FROM teaching_assignments a JOIN subjects s ON s.id=a.subject_id JOIN users u ON u.id=a.teacher_user_id
            WHERE a.class_id=? ORDER BY a.active DESC,s.title,a.id");
        $students = $pdo->prepare('SELECT s.id,s.first_name,s.last_name,s.student_code,s.active,h.valid_from,h.valid_until
            FROM students s LEFT JOIN student_class_history h ON h.student_id=s.id AND h.class_id=?
                AND h.valid_from<? AND (h.valid_until IS NULL OR h.valid_until>?)
            WHERE h.id IS NOT NULL OR s.class_id=? ORDER BY s.last_name,s.first_name,s.id,h.valid_from');
        foreach ($classes as $row) {
            $id = (int)$row['id'];
            if (!isset($selected[$id])) continue;
            $schedules->execute([$id]);
            $assignments->execute([$id]);
            $students->execute([$id,$until,$from,$id]);
            $people = $students->fetchAll();
            $preview[] = ['class'=>$row, 'assignments'=>$assignments->fetchAll(), 'plan'=>$schedules->fetchAll(), 'people'=>$people];
        }
    } catch (AttendanceHistoryError $error) {
        set_flash('error',$error->getMessage());
    }
}
if ($view==='cancellations' && $year && $year['starts_on']) {
    $q = $pdo->prepare('SELECT z.id,z.weekday,z.shift,z.period_no,z.subject_label,r.class_label,r.valid_from,r.valid_until
        FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
        WHERE r.academic_year_id=? ORDER BY r.valid_from DESC,r.class_label,z.weekday,z.shift,z.period_no');
    $q->execute([$year['id']]);
    $confirmed = $q->fetchAll();
}
$teachers = $preview ? $pdo->query("SELECT id,first_name,last_name FROM users WHERE role='teacher' ORDER BY last_name,first_name,id")->fetchAll() : [];
$years = $pdo->query('SELECT id,name,is_current FROM academic_years ORDER BY is_current DESC,id DESC')->fetchAll();
require __DIR__.'/../includes/header.php';
require __DIR__.'/../includes/attendance_confirmation_view.php';
require __DIR__.'/../includes/footer.php';
