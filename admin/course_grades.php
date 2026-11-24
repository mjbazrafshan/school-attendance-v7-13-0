<?php
/**
 * راهنمای فایل: admin/course_grades.php
 * مسئولیت: امتیازهای آزمون و فعالیت کلاسی، محاسبات آموزشی و کنترل مجوز دبیر.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/course_grades.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: course_assessments, course_grade_adjustments, course_grade_audit, course_marks, students, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$actor=require_admin();require_once __DIR__.'/../includes/course_grades.php';
$pageTitle='گزارش نمرات درسی';
$allowed=course_grade_allowed_assignments($pdo,$actor);$map=array_column($allowed,null,'id');
$selected=(int)($_GET['assignment_id']??($allowed[0]['id']??0));
if($selected && !isset($map[$selected])){http_response_code(404);exit('درس فعال یافت نشد.');}
$students=[];$assessments=[];$marks=[];$adjustments=[];
if($selected){
 $q=$pdo->prepare('SELECT DISTINCT s.id,s.first_name,s.last_name,s.student_code
    FROM students s WHERE (s.class_id=? AND s.active=1)
      OR EXISTS (SELECT 1 FROM course_marks cm JOIN course_assessments ca ON ca.id=cm.assessment_id WHERE cm.student_id=s.id AND ca.assignment_id=?)
      OR EXISTS (SELECT 1 FROM course_grade_adjustments ga WHERE ga.student_id=s.id AND ga.assignment_id=?)
    ORDER BY s.last_name,s.first_name,s.id');
 $q->execute([(int)$map[$selected]['class_id'],$selected,$selected]);$students=$q->fetchAll();
 [$assessments,$marks,$adjustments]=course_grade_data($pdo,$selected,array_column($students,'id'));
}
$types=course_grade_types();
$actions=['assessment_create'=>'تعریف ارزشیابی','assessment_update'=>'اصلاح ارزشیابی','mark_set'=>'ثبت یا تغییر نمره','mark_clear'=>'پاک‌کردن نمره','adjustment_add'=>'ثبت امتیاز کلاسی','adjustment_void'=>'ابطال امتیاز کلاسی'];
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>گزارش ارزشیابی دروس سال جاری</h2>
<p class="help-text">این صفحه برای مدیر فقط خواندنی است. ثبت یا اصلاح نمره توسط دبیر همان کلاس و درس انجام می‌شود.</p>
<?php if($allowed):?><form method="get" class="filters"><div class="filter-item"><label>درس و کلاس</label><select name="assignment_id"><?php foreach($allowed as $a):?><option value="<?=(int)$a['id']?>" <?=$selected===(int)$a['id']?'selected':''?>><?=e($a['subject_title'].' — '.course_grade_label($a).' — '.$a['teacher_name'])?></option><?php endforeach;?></select></div><button class="btn">نمایش</button></form><?php else:?><p>درس تخصیص‌یافته‌ای برای سال جاری وجود ندارد.</p><?php endif;?></section>
<?php if($selected):?>
<section class="card"><h2>جدول نمرات کلاس</h2><p class="help-text">«ثبت‌نشده» با نمره صفر فرق دارد. میانگین محاسبه‌شده رسمی نیست و فقط برای پیگیری آموزشی نمایش داده می‌شود.</p>
<div class="table-wrap"><table><thead><tr><th>دانش‌آموز</th><?php foreach($assessments as $a):?><th><?=e($a['title'])?><small class="table-subtext">از <?=e((string)$a['max_score'])?> / ضریب <?=e((string)$a['weight'])?></small></th><?php endforeach;?><th>میانگین از ۲۰</th><th>امتیاز کلاسی</th><th>نتیجه آموزشی</th></tr></thead><tbody>
<?php foreach($students as $s):$sid=(int)$s['id'];$summary=course_grade_calculate($assessments,$marks[$sid]??[],$adjustments[$sid]??[]);?><tr><td><?=e($s['first_name'].' '.$s['last_name'])?><small class="table-subtext"><?=e($s['student_code'])?></small></td><?php foreach($assessments as $a):?><td><?=e(course_grade_score_string($marks[$sid][(int)$a['id']]??null))?></td><?php endforeach;?><td><?=e(course_grade_score_string($summary['average']))?></td><td><?=e(course_grade_score_string((float)$summary['adjustment']))?></td><td><strong><?=e(course_grade_score_string($summary['total']))?></strong></td></tr><?php endforeach;?>
<?php if(!$students):?><tr><td colspan="<?=count($assessments)+4?>">دانش‌آموز فعالی در کلاس وجود ندارد.</td></tr><?php endif;?></tbody></table></div></section>
<section class="card"><h2>تاریخچه آخرین اصلاحات نمرات</h2>
<?php $q=$pdo->prepare('SELECT a.*,u.first_name,u.last_name,s.first_name student_first,s.last_name student_last FROM course_grade_audit a JOIN users u ON u.id=a.actor_user_id LEFT JOIN students s ON s.id=a.student_id WHERE a.assignment_id=? ORDER BY a.id DESC LIMIT 100');$q->execute([$selected]);$history=$q->fetchAll(); ?>
<div class="table-wrap"><table><thead><tr><th>زمان</th><th>دانش‌آموز</th><th>رویداد</th><th>مقدار قبلی</th><th>مقدار جدید</th><th>انجام‌دهنده</th></tr></thead><tbody>
<?php foreach($history as $h):?><tr><td><?=e((string)$h['happened_at'])?></td><td><?=e(trim(($h['student_first']??'').' '.($h['student_last']??''))?:'—')?></td><td><?=e($actions[$h['action']]??$h['action'])?><?php if($h['explanation']):?><small class="table-subtext"><?=e($h['explanation'])?></small><?php endif;?></td><td><?=e($h['old_value']===null?'—':(string)$h['old_value'])?></td><td><?=e($h['new_value']===null?'—':(string)$h['new_value'])?></td><td><?=e($h['first_name'].' '.$h['last_name'])?></td></tr><?php endforeach; ?>
<?php if(!$history):?><tr><td colspan="6">تغییری ثبت نشده است.</td></tr><?php endif;?></tbody></table></div></section>
<?php endif;?>
<?php require __DIR__.'/../includes/footer.php'; ?>
