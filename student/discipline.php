<?php
/**
 * راهنمای فایل: student/discipline.php
 * مسئولیت: کنترل دامنهٔ کلاس، ثبت/ابطال موارد انضباطی و محاسبهٔ امتیاز.
 * مسیر اجرا: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/discipline.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, discipline_incidents, grades, last_seen_incident_id, majors, school_classes, student_discipline_views, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$actor=require_student();
require_once __DIR__.'/../includes/discipline.php';
$pageTitle='نمره و سوابق انضباطی من';
$studentId=(int)$actor['student_id'];
$yearId=(int)$pdo->query('SELECT id FROM academic_years WHERE is_current=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
$summary=$yearId?discipline_student_score($pdo,$studentId,$yearId):['score'=>20,'delta'=>0,'count'=>0];
$st=$pdo->prepare('SELECT di.id,di.occurred_on,di.category_title_snapshot,di.point_delta_snapshot,di.details,di.created_at, c.name class_name,g.name grade_name,m.title major_title,u.first_name reporter_first,u.last_name reporter_last FROM discipline_incidents di JOIN school_classes c ON c.id=di.class_id JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN users u ON u.id=di.created_by WHERE di.student_id=? AND di.academic_year_id=? AND di.voided_at IS NULL ORDER BY di.occurred_on DESC,di.id DESC LIMIT 200');
$st->execute([$studentId,$yearId]);$incidents=$st->fetchAll();
if($incidents){
 $maxDisplayedId=max(array_map(static fn(array $r):int=>(int)$r['id'],$incidents));
 $pdo->prepare('INSERT INTO student_discipline_views(student_id,last_seen_incident_id) VALUES(?,?) ON DUPLICATE KEY UPDATE last_seen_incident_id=GREATEST(last_seen_incident_id,VALUES(last_seen_incident_id))')
   ->execute([$studentId,$maxDisplayedId]);
}

require __DIR__.'/../includes/header.php';
?>
<div class="student-dashboard">
<section class="card"><h2>نمره انضباط من</h2>
<div class="discipline-stat-row"><span class="discipline-score"><?=e(discipline_score_label((float)$summary['score']))?></span><span class="discipline-muted">از ۲۰</span><span class="badge"><?=persian_digits((string)$summary['count'])?> مورد ثبت‌شده</span></div>
<p class="help-text">نمره بر پایه ۲۰ و جمع امتیاز موارد معتبر محاسبه می‌شود و بین صفر تا ۲۰ است. نبود مورد ثبت‌شده به معنی نمره پایه ۲۰ است.</p></section>
<section class="card"><h2>جزئیات موارد انضباطی</h2>
<?php if(!$incidents):?><div class="empty">مورد انضباطی معتبری در این سال تحصیلی برای شما ثبت نشده است.</div><?php else:?><div class="discipline-list">
<?php foreach($incidents as $item):?><article class="discipline-item"><div class="discipline-stat-row"><strong><?=e($item['category_title_snapshot'])?></strong><span class="<?=((float)$item['point_delta_snapshot']<0?'discipline-negative':'discipline-positive')?>"><?=((float)$item['point_delta_snapshot']>0?'+':'')?><?=e(discipline_score_label((float)$item['point_delta_snapshot']))?></span></div><p class="help-text"><?=e(jalali_date_display($item['occurred_on']))?> · <?=e(school_class_label($item))?> · ثبت‌کننده: <?=e($item['reporter_first'].' '.$item['reporter_last'])?></p><?php if($item['details']!==null):?><p><?=e($item['details'])?></p><?php endif;?></article><?php endforeach;?>
</div><?php endif; ?></section>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
