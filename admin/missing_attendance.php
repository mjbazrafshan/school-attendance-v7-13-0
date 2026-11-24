<?php
/**
 * راهنمای فایل: admin/missing_attendance.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/schedule_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, attendance_records, attendance_sessions, grades, majors, school_buildings, school_classes, school_spaces, students, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_admin();
require __DIR__.'/../includes/schedule_helpers.php';
$pageTitle='پیگیری جلسات ثبت‌نشده و ناقص';
$today=date('Y-m-d');
$requested=trim((string)($_GET['date']??''));
$date=$requested===''?$today:ui_date_to_gregorian($requested);
if ($date===null || $date>$today) { http_response_code(422);exit('تاریخ باید معتبر و امروز یا گذشته باشد.'); }
$weekday=((int)(new DateTimeImmutable($date))->format('w')+1)%7;
$rows=[];
if ($weekday<=5) {
    $q=$pdo->prepare("SELECT ts.id schedule_id,ts.weekday,ts.shift,ts.period_no,ta.id assignment_id,
        c.id class_id,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,
        sub.title subject_title,u.first_name teacher_first,u.last_name teacher_last,
        sp.name space_name,b.name building_name,
        (SELECT COUNT(*) FROM students st WHERE st.class_id=c.id AND st.active=1) student_count,
        (SELECT COUNT(*) FROM attendance_sessions ses WHERE ses.schedule_id=ts.id AND ses.session_date=?) session_count,
        (SELECT COUNT(*) FROM attendance_records ar JOIN attendance_sessions ses ON ses.id=ar.session_id
          WHERE ses.schedule_id=ts.id AND ses.session_date=?) recorded_count,
        (SELECT COUNT(*) FROM attendance_sessions ses WHERE ses.schedule_id IS NULL AND ses.assignment_id=ta.id
          AND ses.session_date=? AND ses.session_no=ts.period_no) legacy_count
        FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id
        JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_year_id
        JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
        JOIN subjects sub ON sub.id=ta.subject_id JOIN users u ON u.id=ta.teacher_user_id
        LEFT JOIN school_spaces sp ON sp.id=ts.space_id LEFT JOIN school_buildings b ON b.id=sp.building_id
        WHERE ts.weekday=? AND ts.active=1 AND ta.active=1 AND c.active=1 AND ay.is_current=1
          AND sub.active=1 AND u.active=1
        ORDER BY ts.shift,ts.period_no,c.name,sub.title");
    $q->execute([$date,$date,$date,$weekday]);$rows=$q->fetchAll();
}
$show=(string)($_GET['show']??'pending');
if (!in_array($show,['pending','all','complete'],true)) $show='pending';
$counts=['missing'=>0,'partial'=>0,'legacy'=>0,'complete'=>0];
foreach ($rows as &$r) {
    $r['state']=(int)$r['legacy_count']>0?'legacy':((int)$r['session_count']===0?'missing':
        ((int)$r['recorded_count']<(int)$r['student_count']?'partial':'complete'));
    $counts[$r['state']]++;
}
unset($r);
$visible=array_values(array_filter($rows,static fn($r)=>$show==='all' || ($show==='complete' ? $r['state']==='complete' : $r['state']!=='complete')));
$labels=['missing'=>'ثبت‌نشده','partial'=>'ثبت ناقص','legacy'=>'سابقه قدیمی نیازمند بررسی','complete'=>'ثبت کامل'];
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>پایش روزانه برنامه هفتگی</h2>
<p class="help-text">برای تاریخ انتخاب‌شده، زنگ‌های برنامه جاری سال تحصیلی با جلسات ثبت‌شده مقایسه می‌شوند. برنامه هفتگی نسخه تاریخی ندارد؛ بنابراین گزارش روزهای قبل از تغییر برنامه، نیازمند بررسی دستی است. تعداد دانش‌آموزان برای تشخیص ناقص‌بودن بر اساس فهرست فعال فعلی محاسبه می‌شود.</p>
<form method="get" class="filters" style="grid-template-columns:1fr 1fr auto">
<label>تاریخ شمسی / میلادی<input class="jalali-date" readonly name="date" value="<?=e(jalali_date_display($date))?>" required></label>
<label>نمایش<select name="show"><option value="pending" <?=$show==='pending'?'selected':''?>>نیازمند پیگیری</option><option value="all" <?=$show==='all'?'selected':''?>>همه</option><option value="complete" <?=$show==='complete'?'selected':''?>>فقط کامل</option></select></label>
<button class="btn" type="submit">نمایش گزارش</button></form>
<div class="report-summary" style="margin-top:16px">
<?php foreach ($counts as $state=>$count): ?><div class="summary-pill"><?=e($labels[$state])?> <strong><?=number_format($count)?></strong></div><?php endforeach; ?>
</div>
</section>
<section class="card"><h2>وضعیت زنگ‌ها: <?=e(jalali_date_display($date))?></h2>
<?php if ($weekday===6): ?><p>جمعه در برنامه هفتگی رسمی تعریف نشده است.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>کلاس / درس</th><th>دبیر</th><th>زمان و مکان</th><th>ثبت‌ها</th><th>وضعیت</th></tr></thead><tbody>
<?php foreach ($visible as $r): ?><tr>
<td><strong><?=e(school_class_label($r))?></strong><small class="table-subtext"><?=e($r['subject_title'])?></small></td>
<td><?=e($r['teacher_first'].' '.$r['teacher_last'])?></td>
<td><?=e(school_slot_label((int)$r['weekday'],$r['shift'],(int)$r['period_no']))?><small class="table-subtext"><?=e(($r['building_name']?($r['building_name'].' / '):'').($r['space_name']??'مکان نامشخص'))?></small></td>
<td><?=number_format((int)$r['recorded_count'])?> / <?=number_format((int)$r['student_count'])?></td>
<td><span class="badge <?= $r['state']==='complete'?'success':($r['state']==='missing'?'danger':'warning') ?>"><?=e($labels[$r['state']])?></span></td>
</tr><?php endforeach; ?>
<?php if (!$visible): ?><tr><td colspan="5" class="empty">موردی با این فیلتر وجود ندارد.</td></tr><?php endif; ?>
</tbody></table></div><?php endif; ?>
<div class="actions"><a class="btn secondary" href="<?=e(url('admin/legacy_sessions.php'))?>">بررسی سوابق قدیمی</a><a class="btn secondary" href="<?=e(url('admin/weekly_program.php'))?>">برنامه هفتگی</a></div>
</section>
<?php require __DIR__.'/../includes/footer.php'; ?>
