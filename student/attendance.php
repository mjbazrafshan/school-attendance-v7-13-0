<?php
/**
 * راهنمای فایل: student/attendance.php
 * مسئولیت: سوابق حضور فقط برای student_id متصل به نشست جاری.
 * مسیر اجرا: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/student_portal_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, attendance_records, attendance_sessions, grades, majors, school_classes, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$user=require_student();
require __DIR__.'/../includes/student_portal_helpers.php';
$pageTitle='حضور و غیاب من';$studentId=(int)$user['student_id'];
// Display the fixed current school year; the year selector is intentionally removed.
$currentYear=(int)$pdo->query('SELECT id FROM academic_years WHERE is_current=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
$selectedYear=$currentYear;
$selectedStatus=is_string($_GET['status']??null)?(string)$_GET['status']:'';
if(!in_array($selectedStatus,['','present','absent','late'],true))$selectedStatus='';
$subjectQ=$pdo->prepare('SELECT DISTINCT sub.id,sub.title FROM attendance_records ar
 JOIN attendance_sessions ses ON ses.id=ar.session_id JOIN teaching_assignments ta ON ta.id=ses.assignment_id
 JOIN subjects sub ON sub.id=ta.subject_id JOIN school_classes c ON c.id=ta.class_id JOIN academic_years y ON y.id=c.academic_year_id WHERE ar.student_id=? AND y.is_current=1 ORDER BY sub.title');
$subjectQ->execute([$studentId]);$subjects=$subjectQ->fetchAll();$subjectIds=[];
foreach($subjects as $subject)$subjectIds[(int)$subject['id']]=true;
$rawSubject=$_GET['subject_id']??null;
$parsedSubject=filter_var($rawSubject,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$selectedSubject=$parsedSubject!==false && isset($subjectIds[(int)$parsedSubject])?(int)$parsedSubject:0;
$pageRaw=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$page=$pageRaw===false?1:min(10000,(int)$pageRaw);$perPage=20;
$from=' FROM attendance_records ar
 JOIN attendance_sessions ses ON ses.id=ar.session_id
 JOIN teaching_assignments ta ON ta.id=ses.assignment_id JOIN school_classes c ON c.id=ta.class_id
 JOIN academic_years ay ON ay.id=c.academic_year_id JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN subjects sub ON sub.id=ta.subject_id
 LEFT JOIN teaching_schedule ts ON ts.id=ses.schedule_id LEFT JOIN users u ON u.id=ta.teacher_user_id LEFT JOIN users co ON co.id=ta.co_teacher_user_id';
$where=' WHERE ar.student_id=?';$params=[$studentId];
if($selectedYear>0){$where.=' AND ay.id=?';$params[]=$selectedYear;}
if($selectedStatus!==''){$where.=' AND ar.status=?';$params[]=$selectedStatus;}
if($selectedSubject>0){$where.=' AND sub.id=?';$params[]=$selectedSubject;}
$countQ=$pdo->prepare('SELECT COUNT(*) '.$from.$where);$countQ->execute($params);$total=(int)$countQ->fetchColumn();
$totalPages=max(1,(int)ceil($total/$perPage));$page=min($page,$totalPages);$offset=($page-1)*$perPage;
$q=$pdo->prepare('SELECT ses.session_date,ses.session_no,ts.shift,ts.period_no,sub.title subject_title,
 c.name class_name,g.name grade_name,m.title major_title,ay.name year_name,u.first_name teacher_first,u.last_name teacher_last,co.first_name co_first,co.last_name co_last,
 ar.status,ar.note,ar.marked_at '.$from.$where.' ORDER BY ses.session_date DESC,ses.id DESC LIMIT ? OFFSET ?');
$i=1;foreach($params as $v)$q->bindValue($i++,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);
$q->bindValue($i++,$perPage,PDO::PARAM_INT);$q->bindValue($i,$offset,PDO::PARAM_INT);$q->execute();$rows=$q->fetchAll();
$linkParams=['status'=>$selectedStatus,'subject_id'=>$selectedSubject?:''];
require __DIR__.'/../includes/header.php';
?>
<div class="student-view">
<header class="student-page-intro"><div><span class="student-section-kicker">گزارش شخصی</span><h1>حضور و غیاب من</h1><p>نتیجه ثبت‌شده هر جلسه، به تفکیک درس و تاریخ</p></div><span class="student-count-badge"><?=number_format($total)?> مورد</span></header>
<section class="student-panel student-filters-panel" aria-label="فیلتر سوابق">
<form method="get" class="student-filter-form">
 <div class="student-filter-field"><label for="school-status">وضعیت</label><select id="school-status" name="status"><option value="">همه وضعیت‌ها</option><?php foreach(['present','absent','late'] as $status): ?><option value="<?=e($status)?>" <?=$selectedStatus===$status?'selected':''?>><?=e(student_attendance_status_label($status))?></option><?php endforeach; ?></select></div>
 <div class="student-filter-field student-filter-subject"><label for="school-subject">درس</label><select id="school-subject" name="subject_id"><option value="">همه درس‌ها</option><?php foreach($subjects as $subject): ?><option value="<?=(int)$subject['id']?>" <?=$selectedSubject===(int)$subject['id']?'selected':''?>><?=e($subject['title'])?></option><?php endforeach; ?></select></div>
 <div class="student-filter-actions"><button class="btn" type="submit">نمایش نتایج</button><a class="student-filter-reset" href="<?=e(url('student/attendance.php'))?>">پاک‌کردن فیلتر</a></div>
</form>
</section>
<?php if(!$rows): ?><section class="student-panel student-empty"><p>سابقه‌ای مطابق فیلتر انتخاب‌شده وجود ندارد.</p><small>«ثبت‌نشده» به معنی غیبت نیست.</small></section>
<?php else: ?>
<div class="student-record-list">
<?php foreach($rows as $r): ?>
<article class="student-record <?=e(student_attendance_status_class($r['status']))?>">
 <div class="student-record-main"><div class="student-record-text"><span class="student-record-date"><?=e(jalali_date_display($r['session_date']))?></span><h2><?=e($r['subject_title'])?></h2></div><span class="student-status <?=e(student_attendance_status_class($r['status']))?>"><?=e(student_attendance_status_label($r['status']))?></span></div>
 <details class="student-record-details"><summary>جزئیات جلسه <span class="student-detail-arrow" aria-hidden="true">⌄</span></summary>
 <dl class="student-record-meta"><div><dt>سال تحصیلی</dt><dd><?=e($r['year_name'])?></dd></div><div><dt>کلاس</dt><dd><?=e(school_class_label($r))?></dd></div>
 <div><dt>زمان</dt><dd><?php if($r['shift']!==null && $r['period_no']!==null): ?><?=e(student_schedule_shift_label($r['shift']).' · '.session_period_label((int)$r['period_no']))?><?php else: ?>زنگ قدیمی / نامشخص<?php endif; ?></dd></div>
 <div><dt>دبیر</dt><dd><?=e(trim(($r['teacher_first']??'').' '.($r['teacher_last']??'')).(!empty($r['co_first'])?' و '.trim($r['co_first'].' '.$r['co_last']):'')?:'—')?></dd></div>
 <div class="student-record-note"><dt>توضیحات</dt><dd><?=e($r['note']?:'—')?></dd></div></dl>
 </details>
</article>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php if($totalPages>1): ?><nav class="student-pagination" aria-label="صفحات نتایج">
 <?php if($page>1): ?><a class="btn secondary small" href="<?=e(url('student/attendance.php?'.http_build_query($linkParams+['page'=>$page-1])))?>">صفحه قبل</a><?php endif; ?>
 <span>صفحه <?=number_format($page)?> از <?=number_format($totalPages)?></span>
 <?php if($page<$totalPages): ?><a class="btn secondary small" href="<?=e(url('student/attendance.php?'.http_build_query($linkParams+['page'=>$page+1])))?>">صفحه بعد</a><?php endif; ?>
</nav><?php endif; ?>
<p class="student-safe-note">فقط سوابقی نمایش داده می‌شوند که برای شما ثبت شده‌اند. نبودن رکورد، غیبت محسوب نمی‌شود.</p>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
