<?php
require __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/attendance_confirmation.php';
$admin = require_real_admin();
$pageTitle = 'تأیید جمعی شواهد حضور گذشته';
$year = attendance_history_year($pdo);
$input = is_post() ? $_POST : $_GET;
$from = attendance_history_date($input['from'] ?? null);
$last = attendance_history_date($input['last'] ?? null);
$selected = [];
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
            if (!$from || !$last || ($_POST['reviewed'] ?? '')!=='yes'
                || !$year || (int)$year['id'] !== (int)($_POST['year'] ?? 0)) {
                throw new AttendanceHistoryError('سال، تاریخ و تأیید بررسی شواهد لازم‌اند.');
            }
            $inputs = [];
            foreach ($selected as $id=>$unused) {
                $plan = $_POST['plan'][$id] ?? null;
                $members = $_POST['members'][$id] ?? null;
                if (!is_string($plan) || !is_string($members) || strlen($plan)>12000 || strlen($members)>80000) {
                    throw new AttendanceHistoryError('فرم کامل نیست یا اندازهٔ داده بیش از حد مجاز است.');
                }
                $inputs[$id] = ['plan'=>$plan,'members'=>$members];
            }
            attendance_confirm_ranges($pdo,$inputs,$from,$last,post_string('kind',16),
                post_string('evidence',250),post_string('reason',250),(int)$admin['id']);
        }
        $pdo->commit();
        set_flash('success','شواهد بررسی‌شده ثبت شدند.');
        redirect('admin/attendance_history.php');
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
if ($year && $year['starts_on'] && $from && $last && $selected) {
    try {
        [, $until] = attendance_confirmation_dates($pdo,$from,$last);
        $schedules = $pdo->prepare('SELECT t.weekday,t.shift,t.period_no,a.id,a.co_teacher_user_id
            FROM teaching_schedule t JOIN teaching_assignments a ON a.id=t.assignment_id
            WHERE a.class_id=? AND a.active=1 AND t.active=1 ORDER BY t.weekday,t.shift,t.period_no');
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
            $plan = [];
            foreach ($schedules as $slot) $plan[] = implode('|',[$slot['id'],$slot['weekday'],$slot['shift'],$slot['period_no'],$slot['co_teacher_user_id']]);
            $assignments->execute([$id]);
            $courses = $assignments->fetchAll();
            $students->execute([$id,$until,$from,$id]);
            $people = $students->fetchAll();
            $members = [];
            foreach ($people as $person) {
                if ($person['valid_from'] !== null) {
                    $members[] = implode('|',[$person['id'],max($from,$person['valid_from']),
                        min($until,$person['valid_until'] ?? $until),'عضویت موجود، فعالیت نیازمند بازبینی']);
                }
            }
            $preview[] = ['class'=>$row,'assignments'=>$courses,'people'=>$people,'plan'=>implode("\n",$plan),'members'=>implode("\n",$members)];
        }
    } catch (AttendanceHistoryError $error) {
        set_flash('error',$error->getMessage());
    }
}
if ($year && $year['starts_on']) {
    $q = $pdo->prepare('SELECT z.id,z.weekday,z.shift,z.period_no,z.subject_label,r.class_label,r.valid_from,r.valid_until
        FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
        WHERE r.academic_year_id=? ORDER BY r.valid_from DESC,r.class_label,z.weekday,z.shift,z.period_no');
    $q->execute([$year['id']]);
    $confirmed = $q->fetchAll();
}
require __DIR__.'/../includes/header.php';
?>
<section class="card">
<h2><?=e($pageTitle)?></h2>
<p>ابتدا بازهٔ یکسان کلاس‌ها را پیش‌نمایش کنید. برای برنامه یا عضویتِ متفاوت، بازه‌های جداگانه و بدون هم‌پوشانی تأیید کنید.</p>
<?php if (!$year || !$year['starts_on']): ?>
<a class="btn" href="<?=e(url('admin/academic_years.php'))?>">تأیید آغاز سال جاری</a>
<?php else: ?>
<p><?=e($year['name'])?> · آغاز <?=e(jalali_date_display($year['starts_on']))?></p>
<form method="get">
<div class="form-grid">
<label>کلاس‌ها <select name="classes[]" multiple required size="5"><?php foreach ($classes as $row): ?>
<option value="<?=(int)$row['id']?>" <?=isset($selected[(int)$row['id']])?'selected':''?>><?=e(school_class_label($row))?></option>
<?php endforeach; ?></select></label>
<label>اولین روز <input class="jalali-date" name="from" required value="<?=e(jalali_date_display($from ?? $year['starts_on']))?>"></label>
<label>آخرین روز، شامل این روز <input class="jalali-date" name="last" required value="<?=e(jalali_date_display($last ?? date('Y-m-d')))?>"></label>
</div><button class="btn" type="submit">پیش‌نمایش شواهد</button>
</form>
<?php endif; ?>
</section>
<?php if ($preview): ?>
<form method="post">
<?=csrf_field()?>
<input type="hidden" name="year" value="<?=(int)$year['id']?>">
<input type="hidden" name="from" value="<?=e($from)?>"><input type="hidden" name="last" value="<?=e($last)?>">
<?php foreach ($preview as $item): $id=(int)$item['class']['id']; ?>
<section class="card">
<input type="hidden" name="classes[]" value="<?=$id?>">
<h2><?=e(school_class_label($item['class']))?></h2>
<details><summary>شناسه‌های تخصیص و دانش‌آموزان</summary>
<ul><?php foreach ($item['assignments'] as $row): ?><li><?=e($row['id'].' · '.$row['title'].' · '.$row['teacher'])?></li><?php endforeach; ?></ul>
<ul><?php foreach ($item['people'] as $row): ?><li><?=e($row['id'].' · '.full_name($row).' · '.$row['student_code'])?>
<span><?=e($row['valid_from'] ? 'سابقهٔ تاریخ‌دار عضویت' : 'تاریخ عضویت نیازمند مدرک')?></span></li><?php endforeach; ?></ul>
</details>
<div class="form-grid">
<label>زنگ‌های بازبینی‌شده
<textarea name="plan[<?=$id?>]" rows="8" dir="ltr"><?=e(is_string($_POST['plan'][$id] ?? null) ? $_POST['plan'][$id] : $item['plan'])?></textarea>
<small>هر خط شناسه تخصیص | روز (شنبه ۰ تا پنجشنبه ۵) | morning یا afternoon | زنگ | شناسه هم‌دبیر یا خالی</small></label>
<label>عضویت‌های فعال بازبینی‌شده
<textarea name="members[<?=$id?>]" rows="8" dir="ltr"><?=e(is_string($_POST['members'][$id] ?? null) ? $_POST['members'][$id] : $item['members'])?></textarea>
<small>هر خط شناسه دانش‌آموز | آغاز | پایانِ غیرشامل | دلیل. وقفهٔ فعالیت را با دو بازهٔ جدا وارد کنید. عضویت بدون مدرک به بررسی نیاز دارد.</small></label>
</div>
<p class="help-text">برنامهٔ جاری پیشنهاد اولیه است. سابقهٔ عضویت، فعالیت در گذشته را به‌تنهایی اثبات نمی‌کند.</p>
</section>
<?php endforeach; ?>
<section class="card">
<div class="form-grid">
<label>دامنه <select name="kind"><option value="both">برنامه و فهرست</option><option value="timetable">فقط برنامه</option><option value="roster">فقط فهرست</option></select></label>
<label>مرجع شواهد <input name="evidence" required maxlength="250"></label>
<label>دلیل تأیید <input name="reason" required maxlength="250"></label>
</div>
<label><input name="reviewed" value="yes" type="checkbox" required> شواهد و استثناهای همه کلاس‌های انتخابی را بررسی کردم.</label>
<button class="btn" type="submit">تأیید جمعی</button>
</section>
</form>
<?php endif; ?>
<?php if ($confirmed): ?>
<section class="card"><h2>ثبت لغو زنگ یا تعطیلی</h2>
<form method="post" class="form-grid">
<?=csrf_field()?><input type="hidden" name="action" value="cancel">
<label>زنگ تأییدشده <select name="slot" required><?php foreach ($confirmed as $slot): ?>
<option value="<?=(int)$slot['id']?>"><?=e($slot['class_label'].' · '.$slot['subject_label'].' · '.school_slot_label((int)$slot['weekday'],$slot['shift'],(int)$slot['period_no']).' · '.jalali_date_display($slot['valid_from']))?></option>
<?php endforeach; ?></select></label>
<label>تاریخ لغو <input class="jalali-date" name="lesson_date" required></label>
<label>مرجع <input name="evidence" maxlength="250" required></label>
<label>دلیل <input name="reason" maxlength="250" required></label>
<button class="btn" type="submit">تأیید لغو</button>
</form></section>
<?php endif; ?>
<?php require __DIR__.'/../includes/footer.php'; ?>
