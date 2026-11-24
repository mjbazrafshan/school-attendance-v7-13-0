<?php
/**
 * راهنمای فایل: student/subjects.php
 * مسئولیت: کنترل و نمایش عملیات در پنل دانش‌آموز.
 * مسیر اجرا: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/student_portal_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, grades, majors, school_classes, students, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$user=require_student();
require __DIR__.'/../includes/student_portal_helpers.php';
$pageTitle='درس‌های من';$studentId=(int)$user['student_id'];
$q=$pdo->prepare("SELECT s.class_id,c.name class_name,g.name grade_name,m.title major_title,ay.name year_name
 FROM students s JOIN school_classes c ON c.id=s.class_id JOIN academic_years ay ON ay.id=c.academic_year_id
 JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
 WHERE s.id=? AND s.active=1 AND c.active=1 AND ay.is_current=1");
$q->execute([$studentId]);$schoolClass=$q->fetch()?:null;$rows=[];
if($schoolClass){
 $q=$pdo->prepare("SELECT ta.id assignment_id,sub.title,sub.code,sub.weekly_hours,
 u.first_name teacher_first,u.last_name teacher_last,co.first_name co_first,co.last_name co_last,COUNT(ts.id) AS scheduled_bells
 FROM teaching_assignments ta JOIN subjects sub ON sub.id=ta.subject_id
 JOIN users u ON u.id=ta.teacher_user_id AND u.role='teacher' LEFT JOIN users co ON co.id=ta.co_teacher_user_id
 LEFT JOIN teaching_schedule ts ON ts.assignment_id=ta.id AND ts.active=1
 WHERE ta.class_id=? AND ta.active=1 AND sub.active=1
 GROUP BY ta.id,sub.title,sub.code,sub.weekly_hours,u.first_name,u.last_name,co.first_name,co.last_name ORDER BY sub.title");
 $q->execute([(int)$schoolClass['class_id']]);$rows=$q->fetchAll();
}
require __DIR__.'/../includes/header.php';
?>
<div class="student-view">
<header class="student-page-intro"><div><span class="student-section-kicker">سال تحصیلی جاری</span><h1>درس‌های من <span class="student-title-count"><?=number_format(count($rows))?></span></h1><p><?= $schoolClass?e(school_class_label($schoolClass)):'کلاس فعالی در سال جاری ثبت نشده است.' ?></p></div></header>
<?php if(!$rows): ?><div class="student-empty student-panel"><p>هنوز درسی برای کلاس شما ثبت نشده است.</p></div><?php else: ?>
<div class="student-subject-list">
<?php foreach($rows as $r): ?>
<article class="student-subject-card">
 <div class="student-subject-top"><div class="student-subject-symbol" aria-hidden="true">✦</div><div class="student-subject-main"><h2><?=e($r['title'])?></h2><p>دبیر: <?=e(trim($r['teacher_first'].' '.$r['teacher_last']).(!empty($r['co_first'])?' و '.trim($r['co_first'].' '.$r['co_last']):''))?></p></div></div>
 <div class="student-subject-details"><span><strong><?=e((string)$r['weekly_hours'])?></strong> ساعت هفتگی</span><span><strong><?=number_format((int)$r['scheduled_bells'])?></strong> زنگ برنامه‌ریزی‌شده</span><?php if($r['code']): ?><span>کد درس: <bdi><?=e($r['code'])?></bdi></span><?php endif; ?></div>
 <a class="student-text-link" href="<?=e(url('student/grades.php?assignment_id='.(int)$r['assignment_id']))?>">مشاهده نمرات همین درس ‹</a>
</article>
<?php endforeach; ?>
</div>
<?php endif; ?>
<p class="student-safe-note">برای مشاهده روز و ساعت هر درس، <a href="<?=e(url('student/schedule.php'))?>">برنامه هفتگی</a> را باز کنید. اصلاح درس و دبیر توسط مدیر هنرستان انجام می‌شود.</p>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
