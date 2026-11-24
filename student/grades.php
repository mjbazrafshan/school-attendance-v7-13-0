<?php
/**
 * راهنمای فایل: student/grades.php
 * مسئولیت: نمایش نمرات شخصی دانش‌آموز، بدون امکان ویرایش.
 * مسیر اجرا: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/course_grades.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: a, academic_years, course_assessments, course_grade_adjustments, course_marks, grades, majors, school_classes, students, subjects, teaching_assignments, the.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$user=require_student();require_once __DIR__.'/../includes/course_grades.php';
$pageTitle='نمرات من';$studentId=(int)$user['student_id'];
// Own student_id is from the authenticated session only; never accept one from a request.
$st=$pdo->prepare("SELECT DISTINCT ta.id,ta.class_id,sub.title subject_title,c.name class_name,g.name grade_name,m.title major_title,
  y.id year_id,y.name year_name,y.is_current
  FROM teaching_assignments ta JOIN subjects sub ON sub.id=ta.subject_id
  JOIN school_classes c ON c.id=ta.class_id JOIN academic_years y ON y.id=c.academic_year_id
  JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
  WHERE (ta.class_id=(SELECT s.class_id FROM students s WHERE s.id=? AND s.active=1)
     AND y.is_current=1 AND ta.active=1 AND c.active=1)
  OR EXISTS (SELECT 1 FROM course_marks cm JOIN course_assessments ca ON ca.id=cm.assessment_id
     WHERE ca.assignment_id=ta.id AND cm.student_id=?)
  OR EXISTS (SELECT 1 FROM course_grade_adjustments ga WHERE ga.assignment_id=ta.id AND ga.student_id=?)
  ORDER BY y.is_current DESC,y.name DESC,g.sort_order,sub.title");
$st->execute([$studentId,$studentId,$studentId]);$courses=$st->fetchAll();
$courseMap=array_column($courses,null,'id');
$selected=(int)($_GET['assignment_id']??($courses[0]['id']??0));
if($selected && !isset($courseMap[$selected])){http_response_code(403);exit('این درس متعلق به پرونده شما نیست.');}
$assessments=[];$marks=[];$adjustments=[];$summary=null;
if($selected){
 [$assessments,$marks,$adjustments]=course_grade_data($pdo,$selected,[$studentId]);
 // For former classes (even within the current year), show only this student's recorded marks.
 $q=$pdo->prepare('SELECT class_id FROM students WHERE id=?');$q->execute([$studentId]);
 $currentClass=(int)($q->fetchColumn()?:0);
 if(!(int)$courseMap[$selected]['is_current'] || $currentClass!==(int)$courseMap[$selected]['class_id']){
   $assessments=array_values(array_filter($assessments,static fn($a)=>isset($marks[$studentId][(int)$a['id']])));
 }
 $adjustments=$adjustments[$studentId]??[];
 $summary=course_grade_calculate($assessments,$marks[$studentId]??[],$adjustments);
}
$types=course_grade_types();
require __DIR__.'/../includes/header.php';?>
<div class="student-view">
<header class="student-page-intro"><div><span class="student-section-kicker">ارزشیابی آموزشی</span><h1>نمرات من</h1><p>امتحان‌ها، فعالیت‌های کلاسی و امتیازهای مثبت یا منفی هر درس</p></div></header>
<?php if(!$courses):?><section class="student-panel"><p>هنوز درس یا نمره‌ای برای شما ثبت نشده است.</p></section><?php else:?>
<section class="student-panel"><form method="get" class="student-grade-select"><label for="student_course">انتخاب درس</label><select id="student_course" name="assignment_id" required><?php foreach($courses as $c):?><option value="<?=(int)$c['id']?>" <?=$selected===(int)$c['id']?'selected':''?>><?=e($c['subject_title'].' — '.course_grade_label($c))?></option><?php endforeach;?></select><button class="btn" type="submit">نمایش</button></form></section>
<?php if($summary):?>
<section class="student-panel"><h2><?=e($courseMap[$selected]['subject_title'])?></h2><div class="student-grade-summary"><div><small>میانگین آزمون‌ها</small><strong><?=e(course_grade_score_string($summary['average']))?></strong></div><div><small>امتیاز کلاسی</small><strong><?=e(course_grade_score_string((float)$summary['adjustment']))?></strong></div><div><small>نتیجه آموزشی از ۲۰</small><strong><?=e(course_grade_score_string($summary['total']))?></strong></div></div><p class="help-text">نتیجه فقط بر اساس نمره‌های ثبت‌شده محاسبه شده و نمره رسمی کارنامه نیست. ارزشیابی بدون نمره، صفر محسوب نمی‌شود.</p></section>
<section class="student-panel"><h2>امتحان‌ها و ارزشیابی‌ها</h2><?php if(!$assessments):?><p class="help-text">هنوز نمره‌ای برای این درس ثبت نشده است.</p><?php else:?>
<div class="student-grade-items"><?php foreach($assessments as $a):$score=$marks[$studentId][(int)$a['id']]??null;?><div class="student-grade-item"><div><strong><?=e($a['title'])?></strong><small><?=e(($types[$a['assessment_type']]??'ارزشیابی').' · '.jalali_date_display($a['held_on']))?></small></div><div class="student-grade-value"><strong><?=e(course_grade_score_string($score))?></strong><small><?= $score===null?'':e('از '.$a['max_score'].' · ضریب '.$a['weight'])?></small></div></div><?php endforeach;?></div><?php endif;?></section>
<section class="student-panel"><h2>امتیازهای فعالیت کلاسی</h2>
<?php $visible=array_values(array_filter($adjustments,static fn($a)=>$a['voided_at']===null));?>
<?php if(!$visible):?><p class="help-text">امتیاز مثبت یا منفی ثبت نشده است.</p><?php else:?><div class="student-grade-items"><?php foreach($visible as $a):?><div class="student-grade-item"><div><strong><?=e($a['reason'])?></strong><small><?=e(jalali_date_display($a['occurred_on']))?></small></div><div class="student-grade-value"><strong><?=e(((float)$a['delta']>0?'+':'').(string)$a['delta'])?></strong></div></div><?php endforeach;?></div><?php endif;?></section>
<?php endif;?>
<?php endif; ?>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
