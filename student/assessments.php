<?php
/** Read-only published assessments for the authenticated student's current class. */
require __DIR__.'/../includes/app.php';
$user=require_student();
$pageTitle='تقویم آزمون‌ها و ارزشیابی‌ها';
$st=$pdo->prepare("SELECT a.title,a.assessment_type,a.held_on,a.max_score,
        p.starts_at,p.duration_minutes,p.venue,p.instructions,p.status,
        sub.title subject_title,CONCAT_WS(' ',u.first_name,u.last_name) teacher_name
 FROM student_accounts sa
 JOIN students s ON s.id=sa.student_id
 JOIN school_classes c ON c.id=s.class_id AND c.active=1
 JOIN academic_years y ON y.id=c.academic_year_id AND y.is_current=1
 JOIN teaching_assignments ta ON ta.class_id=c.id AND ta.active=1
 JOIN subjects sub ON sub.id=ta.subject_id
 JOIN users u ON u.id=ta.teacher_user_id
 JOIN course_assessments a ON a.assignment_id=ta.id
 JOIN course_assessment_plans p ON p.assessment_id=a.id
 WHERE sa.user_id=? AND s.active=1 AND p.published_at IS NOT NULL AND p.status IN ('published','cancelled')
 ORDER BY a.held_on DESC, p.starts_at ASC, a.id DESC LIMIT 100");
$st->execute([(int)$user['id']]);$items=$st->fetchAll();
$types=['exam'=>'امتحان','quiz'=>'آزمون کوتاه','classwork'=>'ارزشیابی کلاسی'];
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>برنامه ارزشیابی‌های من</h2>
<p class="help-text">فقط آزمون‌هایی نمایش داده می‌شوند که مدیر مدرسه برای کلاس فعلی شما منتشر کرده باشد. برای مشاهده نمره‌ها به بخش «نمرات من» مراجعه کنید.</p>
<div class="table-wrap"><table><thead><tr><th>عنوان و درس</th><th>تاریخ شمسی</th><th>زمان / مکان</th><th>نمره کامل</th><th>توضیحات</th></tr></thead><tbody>
<?php foreach($items as $item):?><tr><td><strong><?=e($item['title'])?></strong><small class="table-subtext"><?=e(($types[$item['assessment_type']]??$item['assessment_type']).' · '.$item['subject_title'])?></small></td>
<td><?=e(jalali_date_display($item['held_on']))?><?=($item['status']==='cancelled')?' (لغوشده)':''?></td>
<td><?=e($item['starts_at']?substr((string)$item['starts_at'],0,5):'تعیین‌نشده')?><?=!empty($item['duration_minutes'])?' · '.e(persian_digits((string)$item['duration_minutes'])).' دقیقه':''?><?=!empty($item['venue'])?' · '.e($item['venue']):''?></td>
<td><?=e((string)$item['max_score'])?></td><td><?=e($item['instructions']?:'—')?></td></tr><?php endforeach;?>
<?php if(!$items):?><tr><td colspan="5">در حال حاضر آزمون منتشرشده‌ای برای کلاس شما وجود ندارد.</td></tr><?php endif;?></tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php';
