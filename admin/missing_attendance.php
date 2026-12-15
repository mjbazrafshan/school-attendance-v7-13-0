<?php
require __DIR__.'/../includes/app.php';
require_admin();
require __DIR__.'/report_lib.php';
$pageTitle = 'پیگیری جلسات ثبت‌نشده و ناقص';

$today = date('Y-m-d');
$requested = $_GET['date'] ?? '';
$date = !is_string($requested) ? null : (trim($requested) === '' ? $today : ui_date_to_gregorian($requested));
if ($date === null || $date > $today) {
    http_response_code(422);
    exit('تاریخ باید معتبر و امروز یا گذشته باشد.');
}
$filters = attendance_report_filters();
$filters['date_from'] = $filters['date_to'] = $date;
$rows = attendance_report_snapshot($pdo,static fn()=>attendance_report_sessions($pdo,$filters,$today));
$show = $_GET['show'] ?? 'pending';
if (!in_array($show,['pending','all','complete'],true)) $show = 'pending';
$labels = attendance_report_state_labels();
$counts = array_fill_keys(array_keys($labels),0);
foreach ($rows as $row) $counts[$row['state']]++;
$visible = array_values(array_filter($rows,static fn(array $row) =>
    $show === 'all' || ($show === 'complete' ? $row['state'] === 'registered' : !in_array($row['state'],['registered','cancelled','roster_empty'],true))));
$reportUrl = url('admin/reports.php?'.http_build_query(attendance_report_filters_url($filters)));
require __DIR__.'/../includes/header.php';
?>
<section class="card">
<h2>پایش روزانهٔ جلسات</h2>
<p class="help-text"><?php if ($date < $today): ?>برای کلاس‌های بی‌مدرک، برنامهٔ این روز به‌صورت تاریخی در دسترس نیست. زنگ‌های تأییدشده و سوابق موجود نمایش داده می‌شوند.<?php else: ?>زنگ‌های امروز از برنامهٔ جاری و فهرست فعال امروز بررسی می‌شوند. زنگ بدون ثبت، غیبت دانش‌آموز محسوب نمی‌شود.<?php endif; ?></p>
<form method="get" class="filters">
<label>تاریخ شمسی / میلادی<input class="jalali-date" readonly name="date" value="<?=e(jalali_date_display($date))?>" required></label>
<label>نمایش<select name="show"><option value="pending" <?=$show==='pending'?'selected':''?>>نیازمند پیگیری</option><option value="all" <?=$show==='all'?'selected':''?>>همه</option><option value="complete" <?=$show==='complete'?'selected':''?>>دارای ثبت</option></select></label>
<?php foreach (['class_id','teacher_id','subject_id','period_no'] as $name): ?>
<?php if ($filters[$name]): ?><input type="hidden" name="<?=e($name)?>" value="<?=$filters[$name]?>"><?php endif; ?>
<?php endforeach; ?>
<button class="btn" type="submit">نمایش گزارش</button></form>
<div class="report-summary">
<?php foreach ($counts as $state=>$count): ?><div class="summary-pill"><?=e($labels[$state])?> <strong><?=number_format($count)?></strong></div><?php endforeach; ?>
</div>
</section>
<section class="card"><h2>وضعیت زنگ‌ها · <?=e(jalali_date_display($date))?></h2>
<div class="table-wrap"><table><thead><tr><th>کلاس / درس</th><th>دبیر</th><th>شیفت و زنگ</th><th>ثبت‌ها</th><th>وضعیت</th></tr></thead><tbody>
<?php foreach ($visible as $row): ?>
<tr data-attendance-state="<?=e($row['state'])?>">
<td><strong><?=e($row['confirmed_class_label'] ?? school_class_label($row))?></strong><small class="table-subtext"><?=e($row['subject_title'])?></small></td>
<td><?=e($row['teacher_name'])?></td>
<td><?=e($row['session_shift']===null?'شیفت نامعلوم':($row['session_shift']==='morning'?'صبح':'عصر'))?><small class="table-subtext"><?=e(session_period_label((int)$row['session_no']))?></small>
<?php if (!empty($row['space_name'])): ?><small class="table-subtext"><?=e(($row['building_name'] ? $row['building_name'].' / ' : '').$row['space_name'])?></small><?php endif; ?></td>
<td><?=number_format((int)$row['total_count'])?><?php if (isset($row['expected_count'])): ?> / <?=number_format((int)$row['expected_count'])?><?php endif; ?></td>
<td><?=e($labels[$row['state']])?></td></tr>
<?php endforeach; ?>
<?php if (!$visible): ?><tr><td colspan="5" class="empty">موردی با این فیلترها وجود ندارد.</td></tr><?php endif; ?>
</tbody></table></div>
</section>
<div class="actions"><a class="btn secondary" href="<?=e($reportUrl)?>">گزارش تفصیلی همین روز</a><a class="btn secondary" href="<?=e(url('admin/legacy_sessions.php'))?>">بررسی سوابق قدیمی</a><a class="btn secondary" href="<?=e(url('admin/weekly_program.php'))?>">برنامه هفتگی</a></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
