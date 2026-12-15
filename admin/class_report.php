<?php
/**
 * راهنمای فایل: admin/class_report.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /report_lib.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, attendance_records, attendance_sessions, grades, majors, personnel_positions, personnel_profiles, school_classes, students, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_admin();
require __DIR__.'/report_lib.php';
$pageTitle = 'گزارش کامل کلاس';
$classId = (int)($_GET['id'] ?? 0);
if ($classId < 1) { http_response_code(400); exit('کلاس معتبر انتخاب نشده است.'); }

$classStmt = $pdo->prepare('SELECT c.id,c.name,c.code,c.active,g.name grade_name,m.title major_title,ay.name year_name FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN academic_years ay ON ay.id=c.academic_year_id WHERE c.id=?');
$classStmt->execute([$classId]);
$classInfo = $classStmt->fetch();
if (!$classInfo) { http_response_code(404); exit('کلاس موردنظر پیدا نشد.'); }

$filters = attendance_report_filters();
$filters['class_id'] = $classId;
$filters['status'] = '';
$filters['q'] = '';
[$totals,$studentRows,$detailRows,$rosters] = attendance_report_snapshot($pdo,static function()use($pdo,$filters,$classId) {
    [$baseSql, $baseParams] = attendance_report_query($filters,true);
    $countColumns = attendance_report_count_columns();
    $summaryStmt = $pdo->prepare('SELECT '.$countColumns.$baseSql);
    $summaryStmt->execute($baseParams);
    $totals = $summaryStmt->fetch() ?: [];

    $studentAggSql = 'SELECT ar.student_id,'.$countColumns.$baseSql.' GROUP BY ar.student_id';
    $rosterSql = "SELECT st.id,st.student_code,st.first_name,st.last_name,
            COALESCE(agg.total_count,0) total_count,COALESCE(agg.present_count,0) present_count,
            COALESCE(agg.absent_count,0) absent_count,COALESCE(agg.late_count,0) late_count,
            COALESCE(agg.excused_count,0) excused_count
        FROM students st LEFT JOIN ($studentAggSql) agg ON agg.student_id=st.id
        WHERE (st.class_id=? AND st.active=1) OR agg.student_id IS NOT NULL ORDER BY st.last_name,st.first_name,st.id";
    $rosterStmt = $pdo->prepare($rosterSql);
    $rosterStmt->execute([...$baseParams,$classId]);
    $studentRows = $rosterStmt->fetchAll();

    $detailSql = "SELECT ses.id session_id,ses.session_date,ses.session_no,COALESCE(hs.shift,ses.lesson_shift,ts.shift) session_shift,
            COALESCE(hs.subject_label,sub.title) subject_title,u.first_name teacher_first,u.last_name teacher_last,
            st.student_code,st.first_name,st.last_name,ar.status".$baseSql.
        ' ORDER BY ses.session_date DESC,ses.session_no,sub.title,ses.id,st.last_name,st.first_name,st.id LIMIT 1000';
    $detailStmt = $pdo->prepare($detailSql);
    $detailStmt->execute($baseParams);
    $detailRows = $detailStmt->fetchAll();
    return [$totals,$studentRows,$detailRows,attendance_report_recorded_rosters($pdo,$baseSql,$baseParams)];
});
$teachers = $pdo->query("SELECT u.id,u.first_name,u.last_name FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id JOIN personnel_positions p ON p.id=pp.position_id WHERE u.role='teacher' AND p.title IN ('دبیر','هنرآموز','هنر آموز','هنر‌آموز') ORDER BY u.last_name,u.first_name")->fetchAll();
$exportParams = ['view'=>'class_history'] + attendance_report_filters_url($filters);
$exportUrl = url('admin/export_report.php?'.http_build_query($exportParams));
$returnUrl = url('admin/reports.php?'.http_build_query(attendance_report_filters_url($filters)));
$hasExcused = (int)($totals['excused_count'] ?? 0) > 0;
require __DIR__.'/../includes/header.php';
?>
<div class="actions"><a class="btn secondary" href="<?= e($returnUrl) ?>">بازگشت به گزارش کلاس‌ها</a><a class="btn" href="<?= e($exportUrl) ?>">خروجی کامل کلاس (CSV / Excel)</a></div>
<section class="card">
    <div class="teacher-profile-head"><div><span class="role-chip">گزارش کامل کلاس</span><h2><?= e(school_class_label($classInfo)) ?></h2><p class="help-text">سال تحصیلی: <?= e($classInfo['year_name']) ?> · کد کلاس: <?= e($classInfo['code']) ?></p></div></div>
    <form method="get"><input type="hidden" name="id" value="<?= $classId ?>"><div class="filters">
        <div class="filter-item"><label>از تاریخ شمسی</label><input class="jalali-date" type="text" inputmode="numeric" autocomplete="off" name="date_from" placeholder="۱۴۰۵/۰۷/۰۱" value="<?= e($filters['date_from'] !== '' ? jalali_date_display($filters['date_from']) : '') ?>"></div>
        <div class="filter-item"><label>تا تاریخ شمسی</label><input class="jalali-date" type="text" inputmode="numeric" autocomplete="off" name="date_to" placeholder="۱۴۰۵/۰۷/۳۰" value="<?= e($filters['date_to'] !== '' ? jalali_date_display($filters['date_to']) : '') ?>"></div>
        <div class="filter-item"><label>دبیر</label><select name="teacher_id"><option value="0">همه دبیران</option><?php foreach ($teachers as $t): ?><option value="<?= $t['id'] ?>" <?= $filters['teacher_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e(full_name($t)) ?></option><?php endforeach; ?></select></div>
        <?php if ($filters['subject_id']): ?><input type="hidden" name="subject_id" value="<?=$filters['subject_id']?>"><?php endif; ?>
        <?php if ($filters['period_no']): ?><input type="hidden" name="period_no" value="<?=$filters['period_no']?>"><?php endif; ?>
    </div><div class="actions"><button class="btn" type="submit">اعمال فیلتر</button><a class="btn secondary" href="<?= e(url('admin/class_report.php?id='.$classId)) ?>">پاک کردن فیلتر</a></div></form>
</section>
<section class="card"><h2>خلاصه حضور و غیاب کلاس</h2><div class="report-summary">
    <div class="summary-pill">کل وضعیت‌های ثبت‌شده <strong><?= number_format((int)($totals['total_count'] ?? 0)) ?></strong></div>
    <div class="summary-pill">حاضر <strong><?= number_format((int)($totals['present_count'] ?? 0)) ?></strong></div>
    <div class="summary-pill">غایب <strong><?= number_format((int)($totals['absent_count'] ?? 0)) ?></strong></div>
    <div class="summary-pill">تأخیر <strong><?= number_format((int)($totals['late_count'] ?? 0)) ?></strong></div>
    <?php if ($hasExcused): ?><div class="summary-pill">غیبت موجه <strong><?=number_format((int)$totals['excused_count'])?></strong></div><?php endif; ?>
</div></section>
<section class="card"><h2>خلاصه هر دانش‌آموز</h2><p class="help-text">شمارش‌ها بر اساس بازه تاریخ و دبیر انتخاب‌شده محاسبه شده‌اند. دانش‌آموزان فعال فعلی و دانش‌آموزانی که قبلاً عضو کلاس بوده و در بازه انتخاب‌شده سابقه حضور دارند نمایش داده می‌شوند.</p>
    <div class="table-wrap"><table><thead><tr><th>ردیف</th><th>کد دانش‌آموزی</th><th>نام و نام خانوادگی</th><th>حاضر</th><th>غایب</th><th>تأخیر</th><?php if ($hasExcused): ?><th>غیبت موجه</th><?php endif; ?><th>کل ثبت‌ها</th></tr></thead><tbody>
    <?php foreach ($studentRows as $i=>$r): ?><tr><td><?= persian_digits((string)($i+1)) ?></td><td><?= e($r['student_code']) ?></td><td><?= e(trim($r['first_name'].' '.$r['last_name'])) ?></td><td><span class="badge success"><?= number_format((int)$r['present_count']) ?></span></td><td><span class="badge danger"><?= number_format((int)$r['absent_count']) ?></span></td><td><span class="badge warning"><?= number_format((int)$r['late_count']) ?></span></td><?php if ($hasExcused): ?><td><?=number_format((int)$r['excused_count'])?></td><?php endif; ?><td><?= number_format((int)$r['total_count']) ?></td></tr><?php endforeach; ?>
    <?php if (!$studentRows): ?><tr><td colspan="<?= $hasExcused ? 8 : 7 ?>" class="empty">برای این کلاس دانش‌آموز فعالی ثبت نشده است.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<section class="card"><h2>ریز حضور و غیاب جلسات</h2><p class="help-text">حداکثر ۱۰۰۰ رکورد جدیدتر در صفحه نمایش داده می‌شود؛ فایل خروجی، تمام رکوردهای منطبق با فیلتر را شامل می‌شود.</p>
    <div class="table-wrap"><table><thead><tr><th>تاریخ</th><th>نوبت</th><th>درس</th><th>دبیر</th><th>کد دانش‌آموزی</th><th>دانش‌آموز</th><th>وضعیت</th><th>وضعیت فهرست جلسه</th></tr></thead><tbody>
    <?php foreach ($detailRows as $r): $badgeClass = match($r['status']) {'present'=>'success','absent'=>'danger','late'=>'warning',default=>''}; ?><tr><td><?= e(jalali_date_display($r['session_date'])) ?></td><td><?= e(($r['session_shift'] ? (($r['session_shift']==='morning'?'صبح':'عصر').' / ') : 'سوابق قدیمی / ').session_period_label((int)$r['session_no'])) ?></td><td><?= e($r['subject_title']) ?></td><td><?= e(trim($r['teacher_first'].' '.$r['teacher_last'])) ?></td><td><?= e($r['student_code']) ?></td><td><?= e(trim($r['first_name'].' '.$r['last_name'])) ?></td><td><span class="badge <?= e($badgeClass) ?>"><?= e(attendance_status_label($r['status'])) ?></span></td><td><?=e($rosters[$r['session_id']])?></td></tr><?php endforeach; ?>
    <?php if (!$detailRows): ?><tr><td colspan="8" class="empty">برای این فیلترها هنوز حضور و غیابی ثبت نشده است.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php require __DIR__.'/../includes/footer.php'; ?>
