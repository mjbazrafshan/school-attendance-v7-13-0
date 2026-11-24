<?php
/**
 * راهنمای فایل: student/index.php
 * مسئولیت: خلاصهٔ شخصی دانش‌آموز شامل کلاس، حضور، نمره و هشدار انضباط.
 * مسیر اجرا: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/discipline.php, /../includes/footer.php, /../includes/header.php, /../includes/schedule_helpers.php, /../includes/student_portal_helpers.php, /../includes/student_registration_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, attendance_records, attendance_sessions, discipline_incidents, grades, majors, school_buildings, school_classes, school_spaces, student_contact_profiles, student_discipline_views, students, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$user=require_student();
require __DIR__.'/../includes/student_portal_helpers.php';
require __DIR__.'/../includes/schedule_helpers.php';
require_once __DIR__.'/../includes/discipline.php';
$studentId=(int)$user['student_id'];
require_once __DIR__.'/../includes/student_registration_helpers.php';
$qContact=$pdo->prepare('SELECT mobile,mobile_owner,guardian_phone,guardian_mobile_verified_at FROM student_contact_profiles WHERE student_id=?');
$qContact->execute([$studentId]);$contact=$qContact->fetch();
$legacyGuardianAsStudentPhone=$contact && ($contact['mobile_owner']??'')!=='student';
$sameGuardianNumber=$contact && $contact['guardian_phone'] &&
    !registration_distinct_mobile_pair((string)$contact['mobile'],(string)$contact['guardian_phone']);
$pageTitle='خانه من';
$q=$pdo->prepare('SELECT s.student_code,s.first_name,s.last_name,s.class_id,s.active,c.name class_name,c.active class_active,g.name grade_name,m.title major_title,ay.name year_name,ay.is_current
 FROM students s LEFT JOIN school_classes c ON c.id=s.class_id
 LEFT JOIN grades g ON g.id=c.grade_id LEFT JOIN majors m ON m.id=c.major_id
 LEFT JOIN academic_years ay ON ay.id=c.academic_year_id WHERE s.id=?');
$q->execute([$studentId]);$student=$q->fetch();
$validClass=$student && (int)($student['is_current']??0)===1 && (int)($student['active']??0)===1 && (int)($student['class_active']??0)===1;
$stats=['subjects'=>0,'present'=>0,'absent'=>0,'late'=>0,'total'=>0];
if($validClass){
 $q=$pdo->prepare('SELECT COUNT(*) FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_year_id JOIN subjects sub ON sub.id=ta.subject_id WHERE ta.class_id=? AND ta.active=1 AND c.active=1 AND sub.active=1 AND ay.is_current=1');
 $q->execute([(int)$student['class_id']]);$stats['subjects']=(int)$q->fetchColumn();
}
$q=$pdo->prepare("SELECT COUNT(*) total,COALESCE(SUM(ar.status='present'),0) present,COALESCE(SUM(ar.status='absent'),0) absent,COALESCE(SUM(ar.status='late'),0) late
 FROM attendance_records ar JOIN attendance_sessions ses ON ses.id=ar.session_id
 JOIN teaching_assignments ta ON ta.id=ses.assignment_id JOIN school_classes c ON c.id=ta.class_id
 JOIN academic_years ay ON ay.id=c.academic_year_id WHERE ar.student_id=? AND ay.is_current=1");
$q->execute([$studentId]);$attendanceStats=$q->fetch()?:[];
foreach(['present','absent','late','total'] as $key) $stats[$key]=(int)($attendanceStats[$key]??0);
$todayWeekday=current_school_weekday_index();$todayClasses=[];
if($validClass && $todayWeekday<=5){
 $q=$pdo->prepare("SELECT sub.title,ts.shift,ts.period_no,sp.name space_name,b.name building_name,u.first_name teacher_first,u.last_name teacher_last,co.first_name co_teacher_first,co.last_name co_teacher_last
 FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id
 JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_year_id
 JOIN subjects sub ON sub.id=ta.subject_id JOIN users u ON u.id=ta.teacher_user_id LEFT JOIN users co ON co.id=ta.co_teacher_user_id
 LEFT JOIN school_spaces sp ON sp.id=ts.space_id LEFT JOIN school_buildings b ON b.id=sp.building_id
 WHERE ta.class_id=? AND ts.weekday=? AND ts.active=1 AND ta.active=1
 AND c.active=1 AND sub.active=1 AND ay.is_current=1
 ORDER BY FIELD(ts.shift,'morning','afternoon'),ts.period_no");
 $q->execute([(int)$student['class_id'],$todayWeekday]);$todayClasses=$q->fetchAll();
}
$q=$pdo->prepare("SELECT ses.session_date,sub.title subject_title,ar.status
 FROM attendance_records ar JOIN attendance_sessions ses ON ses.id=ar.session_id
 JOIN teaching_assignments ta ON ta.id=ses.assignment_id JOIN school_classes c ON c.id=ta.class_id
 JOIN academic_years ay ON ay.id=c.academic_year_id JOIN subjects sub ON sub.id=ta.subject_id
 WHERE ar.student_id=? AND ay.is_current=1 ORDER BY ses.session_date DESC,ses.id DESC LIMIT 4");
$q->execute([$studentId]);$recent=$q->fetchAll();
$disciplineYear=(int)$pdo->query('SELECT id FROM academic_years WHERE is_current=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
$disciplineSummary=['score'=>20.0,'count'=>0];
if($disciplineYear>0) $disciplineSummary=discipline_student_score($pdo,$studentId,$disciplineYear);
$unseenDisciplineCount=0;
if($disciplineYear>0){
    $st=$pdo->prepare('SELECT COUNT(*) FROM discipline_incidents di
        LEFT JOIN student_discipline_views dv ON dv.student_id=di.student_id
        WHERE di.student_id=? AND di.academic_year_id=? AND di.voided_at IS NULL
        AND di.id>COALESCE(dv.last_seen_incident_id,0)');
    $st->execute([$studentId,$disciplineYear]);
    $unseenDisciplineCount=(int)$st->fetchColumn();
}
require __DIR__.'/../includes/header.php';
?>
<?php if ($legacyGuardianAsStudentPhone): ?>
<section class="student-panel" role="alert" style="margin-bottom:12px;border-color:#f59e0b;background:#fffbeb">
<strong>شماره اولیه پرونده با عنوان موبایل ولی ثبت شده است.</strong>
<span>برای تأیید جداگانه شماره دانش‌آموز و فعال‌شدن ورود پیامکی، با مدرسه هماهنگ کنید.</span>
</section>
<?php endif; ?>
<?php if ($sameGuardianNumber): ?>
<section class="student-panel" role="alert" style="margin-bottom:12px;border-color:#f59e0b;background:#fffbeb">
<strong>شماره دانش‌آموز و ولی یکسان است.</strong>
<a class="btn small" href="<?=e(url('student/guardian_contact.php'))?>">تأیید موبایل متفاوت ولی</a>
</section>
<?php endif; ?>
<?php if($unseenDisciplineCount>0):?>
<section class="student-panel student-discipline-alert" role="status" aria-live="polite" style="margin-bottom:12px;border-color:#f59e0b;background:#fffbeb">
<strong>🔔 <?=persian_digits((string)$unseenDisciplineCount)?> مورد انضباطی جدید برای شما ثبت شده است.</strong>
<a class="btn small" href="<?=e(url('student/discipline.php'))?>">مشاهده و بررسی موارد</a>
</section>
<?php endif;?>
<section class="student-panel" style="margin-bottom:12px;display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap"><div><span class="help-text">نمره انضباط سال جاری</span><div class="discipline-score"><?=e(discipline_score_label((float)$disciplineSummary['score']))?><span style="font-size:13px;color:#64748b"> / ۲۰</span></div></div><a class="btn secondary small" href="<?=e(url('student/discipline.php'))?>">مشاهده موارد و جزئیات</a></section>
<div class="student-view student-home">
<section class="student-panel"><a class="student-text-link" href="<?=e(url('student/grades.php'))?>"><strong>نمرات درسی من</strong> — امتحان‌ها، نمره‌های کلاسی و میانگین آموزشی ‹</a></section>
<section class="student-hero" aria-labelledby="student-hello">
 <p class="student-hero-eyebrow">امروز <?=e(jalali_date_display(date('Y-m-d')))?></p>
 <h1 id="student-hello">سلام، <?=e($student['first_name']??$user['first_name']??'دوست عزیز')?> <span aria-hidden="true">👋</span></h1>
 <?php if($validClass): ?>
 <p class="student-hero-info"><?=e(school_class_label($student))?></p>
 <div class="student-hero-meta"><span>سال <?=e($student['year_name'])?></span><span>کد دانش‌آموزی: <bdi><?=e($student['student_code']??'—')?></bdi></span></div>
 <?php else: ?>
 <p class="student-hero-info">کلاس فعال در سال جاری برای شما ثبت نشده است.</p>
 <div class="student-hero-meta"><span>سوابق قبلی از بخش حضور من قابل مشاهده است.</span></div>
 <?php endif; ?>
</section>
<section aria-label="خلاصه وضعیت من" class="student-metrics">
 <a class="student-metric" href="<?=e(url('student/subjects.php'))?>"><span>درس‌ها</span><strong><?=number_format($stats['subjects'])?></strong><small>سال جاری</small></a>
 <a class="student-metric metric-present" href="<?=e(url('student/attendance.php?status=present'))?>"><span>حاضر</span><strong><?=number_format($stats['present'])?></strong><small>جلسه ثبت‌شده</small></a>
 <a class="student-metric metric-absent" href="<?=e(url('student/attendance.php?status=absent'))?>"><span>غایب</span><strong><?=number_format($stats['absent'])?></strong><small>جلسه ثبت‌شده</small></a>
 <a class="student-metric metric-late" href="<?=e(url('student/attendance.php?status=late'))?>"><span>تأخیر</span><strong><?=number_format($stats['late'])?></strong><small>جلسه ثبت‌شده</small></a>
</section>
<section class="student-panel" aria-labelledby="today-title">
 <div class="student-section-head"><div><span class="student-section-kicker">برنامه روز</span><h2 id="today-title"><?=e($todayWeekday===6?'جمعه':school_day_label($todayWeekday))?> · کلاس‌های امروز</h2></div><a class="student-text-link" href="<?=e(url('student/schedule.php'))?>">کل هفته <span aria-hidden="true">‹</span></a></div>
 <?php if(!$todayClasses): ?><div class="student-empty"><span aria-hidden="true">☀</span><p>برای امروز کلاس ثبت‌شده‌ای ندارید.</p></div><?php else: ?>
 <div class="student-lesson-list">
 <?php foreach($todayClasses as $slot): $clock=school_period_details((string)$slot['shift'],(int)$slot['period_no']); ?>
 <article class="student-lesson">
  <div class="student-lesson-time"><strong><?=e(session_period_label((int)$slot['period_no']))?></strong><span><?=e(student_schedule_shift_label($slot['shift']))?></span><?php if($clock): ?><small dir="ltr"><?=e($clock['start'].'–'.$clock['end'])?></small><?php endif; ?></div>
  <div class="student-lesson-body"><h3><?=e($slot['title'])?></h3><p><?=e(trim($slot['teacher_first'].' '.$slot['teacher_last']).(!empty($slot['co_teacher_first'])?' و '.trim($slot['co_teacher_first'].' '.$slot['co_teacher_last']):''))?></p><?php if($slot['space_name']): ?><p>مکان: <?=e(($slot['building_name']?$slot['building_name'].' / ':'').$slot['space_name'])?></p><?php endif; ?></div>
 </article>
 <?php endforeach; ?>
 </div><?php endif; ?>
</section>
<section class="student-panel" aria-labelledby="recent-title">
 <div class="student-section-head"><div><span class="student-section-kicker">آخرین ثبت‌ها</span><h2 id="recent-title">حضور و غیاب اخیر</h2></div><a class="student-text-link" href="<?=e(url('student/attendance.php'))?>">همه سوابق <span aria-hidden="true">‹</span></a></div>
 <?php if(!$recent): ?><div class="student-empty"><p>هنوز سابقه‌ای برای سال جاری ثبت نشده است.</p></div><?php else: ?>
 <div class="student-recent-list">
 <?php foreach($recent as $r): ?><div class="student-recent-item"><div><strong><?=e($r['subject_title'])?></strong><small><?=e(jalali_date_display($r['session_date']))?></small></div><span class="student-status <?=e(student_attendance_status_class($r['status']))?>"><?=e(student_attendance_status_label($r['status']))?></span></div><?php endforeach; ?>
 </div><?php endif; ?>
</section>
<p class="student-safe-note">این پنل فقط نمایشی است. نبود سابقه ثبت‌شده به معنی غیبت نیست.</p>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
