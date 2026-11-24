<?php
/**
 * راهنمای فایل: student/schedule.php
 * مسئولیت: کنترل و نمایش عملیات در پنل دانش‌آموز.
 * مسیر اجرا: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/schedule_helpers.php, /../includes/student_portal_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, grades, majors, school_buildings, school_classes, school_spaces, students, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$user=require_student();
require __DIR__.'/../includes/schedule_helpers.php';
require __DIR__.'/../includes/student_portal_helpers.php';
$pageTitle='برنامه هفتگی من';$studentId=(int)$user['student_id'];
$q=$pdo->prepare('SELECT s.class_id,c.name class_name,g.name grade_name,m.title major_title,ay.name year_name
 FROM students s JOIN school_classes c ON c.id=s.class_id JOIN academic_years ay ON ay.id=c.academic_year_id
 JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
 WHERE s.id=? AND s.active=1 AND c.active=1 AND ay.is_current=1');
$q->execute([$studentId]);$schoolClass=$q->fetch()?:null;$rows=[];$byDay=[];
if($schoolClass){
 $q=$pdo->prepare("SELECT ts.weekday,ts.shift,ts.period_no,sub.title subject_title,
 u.first_name teacher_first,u.last_name teacher_last,co.first_name co_first,co.last_name co_last,sp.name space_name,b.name building_name
 FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id
 JOIN subjects sub ON sub.id=ta.subject_id JOIN users u ON u.id=ta.teacher_user_id AND u.role='teacher' LEFT JOIN users co ON co.id=ta.co_teacher_user_id
 LEFT JOIN school_spaces sp ON sp.id=ts.space_id LEFT JOIN school_buildings b ON b.id=sp.building_id
 WHERE ta.class_id=? AND ta.active=1 AND ts.active=1 AND sub.active=1
 ORDER BY ts.weekday,FIELD(ts.shift,'morning','afternoon'),ts.period_no");
 $q->execute([(int)$schoolClass['class_id']]);$rows=$q->fetchAll();
 foreach($rows as $r) $byDay[(int)$r['weekday']][]=$r;
}
$days=school_week_days();$today=current_school_weekday_index();
$openedDay=($today<=5 && isset($byDay[$today]))?$today:(array_key_first($byDay)??null);
require __DIR__.'/../includes/header.php';
?>
<div class="student-view">
<header class="student-page-intro"><div><span class="student-section-kicker">برنامه کلاسی</span><h1>برنامه هفتگی من</h1><p><?= $schoolClass?e(school_class_label($schoolClass)):'برای شما کلاس فعالی ثبت نشده است.' ?></p></div><span class="student-count-badge"><?=number_format(count($rows))?> زنگ</span></header>
<?php if(!$rows): ?><div class="student-panel student-empty"><p>هنوز برنامه هفتگی برای کلاس فعلی ثبت نشده است.</p></div><?php else: ?>
<p class="student-tiny-hint">روی نام هر روز بزنید تا ساعت، درس، دبیر و محل کلاس را ببینید.</p>
<div class="student-days">
<?php foreach($days as $dayNo=>$dayName): $dayRows=$byDay[$dayNo]??[]; ?>
<details id="school-day-<?=$dayNo?>" class="student-day<?= $dayNo===$today?' is-today':'' ?>"<?= $openedDay===$dayNo?' open':'' ?>>
 <summary><span class="student-day-label"><strong><?=e($dayName)?></strong><?php if($dayNo===$today): ?><em>امروز</em><?php endif; ?></span><span class="student-day-end"><span><?= $dayRows ? number_format(count($dayRows)).' زنگ' : 'بدون کلاس' ?></span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></span></summary>
 <?php if(!$dayRows): ?><div class="student-day-empty">برای این روز کلاس ثبت نشده است.</div><?php else: ?>
 <div class="student-day-lessons">
 <?php foreach($dayRows as $slot): $clock=school_period_details((string)$slot['shift'],(int)$slot['period_no']); ?>
 <article class="student-lesson">
  <div class="student-lesson-time"><strong><?=e(session_period_label((int)$slot['period_no']))?></strong><span><?=e(student_schedule_shift_label($slot['shift']))?></span><?php if($clock): ?><small dir="ltr"><?=e($clock['start'].'–'.$clock['end'])?></small><?php endif; ?></div>
  <div class="student-lesson-body"><h3><?=e($slot['subject_title'])?></h3><p>دبیر: <?=e(trim($slot['teacher_first'].' '.$slot['teacher_last']).(!empty($slot['co_first'])?' و '.trim($slot['co_first'].' '.$slot['co_last']):''))?></p><?php if($slot['space_name']): ?><p>مکان: <?=e(($slot['building_name']?$slot['building_name'].' / ':'').$slot['space_name'])?></p><?php else: ?><p class="student-muted">مکان هنوز مشخص نشده است.</p><?php endif; ?></div>
 </article><?php endforeach; ?>
 </div><?php endif; ?>
</details>
<?php endforeach; ?>
</div>
<?php endif; ?>
<p class="student-safe-note">زمان‌ها بر اساس برنامه ثبت‌شده هنرستان است. تغییرات برنامه تنها توسط مدیر انجام می‌شود.</p>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
