<?php
require __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/attendance_confirmation.php';
$admin = require_real_admin();
$pageTitle = 'بررسی برنامه و فهرست کلاس‌های گذشته';
$view = match ($_GET['view'] ?? '') {
    'cancellations' => 'cancellations',
    'ranges' => 'ranges',
    default => 'activation',
};
$year = attendance_history_year($pdo);
$input = is_post() ? $_POST : $_GET;
$from = attendance_history_date($input['from'] ?? null);
$last = attendance_history_date($input['last'] ?? null);
$selected = [];
$yearSelected = !isset($input['year']) || ($year && (string)$year['id'] === $input['year']);
$draft = is_string($_POST['review_data'] ?? null) && strlen($_POST['review_data'])<=500000
    ? json_decode($_POST['review_data'],true,32) : null;
$kind = is_post() ? (post_string('kind',16) ?: 'both') : ($_GET['kind'] ?? 'both');
if (!is_post() && !in_array($kind,['both','timetable','roster'],true)) $kind = 'both';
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
            if (array_key_exists('plan',$_POST) || array_key_exists('members',$_POST)) {
                throw new AttendanceHistoryError('فرم قدیمی پذیرفته نمی‌شود. دوباره پیش‌نمایش بگیرید.');
            }
            [$inputs,$evidence,$reason] = attendance_confirmation_form($selected,$_POST['review_data'] ?? null,$kind,$sourceType,$sourceRef,$reasonType);
            $written = attendance_confirm_ranges($pdo,$inputs,$from,$last,$kind,$evidence,$reason,(int)$admin['id'],
                $sourceType!=='review',csrf_token(),is_array($_POST['coverage'] ?? null) ? $_POST['coverage'] : [],
                ($_POST['extension_reviewed'] ?? '')==='yes');
        }
        $pdo->commit();
        set_flash('success',isset($written) && $written===0
            ? 'این بازه با همین شواهد قبلاً تأیید شده است.'
            : 'شواهد بررسی‌شده ثبت شدند.');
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
$classes = $preview = $confirmed = $overview = [];
$extension = false;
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
if ($view==='ranges' && !isset($input['from'],$input['last']) && $year && $year['starts_on']) {
    $from = $year['starts_on'];
    $last = date('Y-m-d');
}
if ($view!=='cancellations' && $yearSelected && $year && $year['starts_on'] && $from && $last && ($selected || $view==='ranges')) {
    try {
        [, $until] = attendance_confirmation_dates($pdo,$from,$last);
        $assignments = $pdo->prepare("SELECT a.id,s.title,CONCAT(u.first_name,' ',u.last_name) teacher
            FROM teaching_assignments a JOIN subjects s ON s.id=a.subject_id JOIN users u ON u.id=a.teacher_user_id
            WHERE a.class_id=? ORDER BY a.active DESC,s.title,a.id");
        foreach ($classes as $row) {
            $id = (int)$row['id'];
            if ($selected && !isset($selected[$id])) continue;
            $plan = attendance_confirmation_plan($pdo,$id,$from,$until);
            $people = attendance_confirmation_people($pdo,$id,$year['starts_on'],$from,$until);
            $parts = [];
            foreach (['timetable'=>$plan,'roster'=>$people] as $part=>$proposed) {
                $coverage = attendance_confirmation_coverage($pdo,$id,$part,$from,$until);
                foreach ($coverage['ranges'] as &$range) {
                    $range['flags'] = attendance_confirmation_review_flags($part,$range,$proposed,$from,$until);
                }
                unset($range);
                $coverage['extension'] = $coverage['ranges'] && $coverage['gaps'];
                $coverage['key'] = attendance_confirmation_extension_key($id,$part,$from,$until,$coverage,csrf_token());
                $parts[$part] = $coverage;
            }
            $overview[$id] = ['class'=>$row,'parts'=>$parts,'pupils'=>array_column($people,null,'id')];
            if ($view==='activation') {
                $extension = $extension || $parts['timetable']['extension'] || $parts['roster']['extension'];
                $assignments->execute([$id]);
                $preview[] = ['class'=>$row,'assignments'=>$assignments->fetchAll(),'plan'=>$plan,'people'=>$people];
            }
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
