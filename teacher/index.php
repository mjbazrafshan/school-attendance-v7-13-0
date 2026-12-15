<?php
/**
 * راهنمای فایل: teacher/index.php
 * مسئولیت: هدایت نقش‌ها به داشبورد مناسب پس از ورود.
 * مسیر اجرا: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/schedule_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, grades, majors, school_buildings, school_classes, school_spaces, subjects, teaching_assignments, teaching_schedule.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/../includes/app.php';
require __DIR__ . '/../includes/attendance_history.php';
require_once __DIR__ . '/../admin/workload_helpers.php';
$user = require_teacher();
$todayWeekday = current_school_weekday_index();
$onlyScheduledDay = attendance_restrict_to_scheduled_day($pdo);
$pageTitle = 'برنامه هفتگی من';

$stmt = $pdo->prepare("SELECT ta.id assignment_id,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,ay.name year_name,s.title subject_title,s.weekly_hours
    FROM teaching_assignments ta
    JOIN school_classes c ON c.id=ta.class_id
    JOIN grades g ON g.id=c.grade_id
    JOIN majors m ON m.id=c.major_id
    JOIN academic_years ay ON ay.id=c.academic_year_id
    JOIN subjects s ON s.id=ta.subject_id
    WHERE (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) AND ta.active=1 AND c.active=1 AND s.active=1 AND ay.is_current=1
    ORDER BY ay.is_current DESC,c.name,s.title");
$stmt->execute([$user['id'],$user['id']]);
$assignments = $stmt->fetchAll();

$scheduleStmt = $pdo->prepare("SELECT ts.id schedule_id,ts.weekday,ts.shift,ts.period_no,ta.id assignment_id,c.name class_name,g.name grade_name,m.title major_title,ay.name year_name,s.title subject_title,sp.name space_name,b.name building_name
    FROM teaching_schedule ts
    JOIN teaching_assignments ta ON ta.id=ts.assignment_id
    JOIN school_classes c ON c.id=ta.class_id
    JOIN grades g ON g.id=c.grade_id
    JOIN majors m ON m.id=c.major_id
    JOIN academic_years ay ON ay.id=c.academic_year_id
    JOIN subjects s ON s.id=ta.subject_id
    LEFT JOIN school_spaces sp ON sp.id=ts.space_id
    LEFT JOIN school_buildings b ON b.id=sp.building_id
    WHERE (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) AND ta.active=1 AND ts.active=1 AND c.active=1 AND s.active=1 AND ay.is_current=1
    ORDER BY ts.weekday,FIELD(ts.shift,'morning','afternoon'),ts.period_no");
$scheduleStmt->execute([$user['id'],$user['id']]);
$scheduleRows = $scheduleStmt->fetchAll();
$timetable = [];
foreach ($scheduleRows as $slot) {
    $timetable[(int)$slot['weekday']][(string)$slot['shift']][(int)$slot['period_no']] = $slot;
}
$days = school_week_days();
$shifts = school_shifts();
$now = new DateTimeImmutable('today');
$today = $now->format('Y-m-d');
$selectedDate = isset($_GET['date']) ? attendance_history_date($_GET['date']) : $today;
if ($selectedDate === null) {
    http_response_code(422);
    exit('تاریخ انتخابی معتبر نیست.');
}
$selected = new DateTimeImmutable($selectedDate);
$week = $selected->modify('-'.attendance_history_day($selectedDate).' days');
$thisWeek = $now->modify('-'.attendance_history_day($today).' days');
$year = attendance_history_year($pdo);
$historicalWeek = $weeklyRosters = $expectedBySession = [];
if ($year && $year['starts_on'] && $week <= $now) {
    $q = $pdo->prepare('SELECT z.id confirmed_id,z.assignment_id,z.weekday,z.shift,z.period_no,z.subject_label,
        r.class_id,r.class_label,r.valid_from,r.valid_until
        FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
        WHERE r.academic_year_id=? AND r.valid_from<? AND r.valid_until>? AND (z.teacher_id=? OR z.co_teacher_id=?)
        ORDER BY z.weekday,z.shift,z.period_no,r.class_label');
    $q->execute([$year['id'],$week->modify('+7 days')->format('Y-m-d'),$week->format('Y-m-d'),$user['id'],$user['id']]);
    foreach ($q as $slot) {
        $day = $week->modify('+'.(int)$slot['weekday'].' days')->format('Y-m-d');
        if ($day >= $today || $day < $slot['valid_from'] || $day >= $slot['valid_until']) continue;
        $context = attendance_history_known_slot($pdo,(int)$slot['confirmed_id'],(int)$user['id'],$day);
        if (!$context) continue;
        $classId = (int)$slot['class_id'];
        $weeklyRosters[$classId] ??= attendance_roster_review($pdo,$classId,
            $week->format('Y-m-d'),$week->modify('+7 days')->format('Y-m-d'));
        $roster = attendance_roster_ids($weeklyRosters[$classId],$day);
        $session = null;
        $canOpen = !$context['cancelled'] && !empty($roster);
        if ($context['cancelled']) {
            $state = 'لغوشده';
        } elseif ($roster===null) {
            $state = 'نیازمند بررسی فهرست';
        } else {
            try {
                $session = attendance_bell_session($pdo,$context,$day);
                $state = !$roster ? 'بدون هنرجو در این تاریخ' : 'ثبت‌نشده';
                if ($session) $expectedBySession[$session['id']] = $roster;
            } catch (AttendanceHistoryError) {
                $state = 'نیازمند بررسی';
            }
        }
        $historicalWeek[$day][] = $slot + ['state'=>$state,'can_open'=>$canOpen,'session_id'=>$session['id'] ?? null];
    }
    $states = attendance_session_roster_states($pdo,$expectedBySession);
    foreach ($historicalWeek as $day=>$slots) {
        foreach ($slots as $i=>$slot) {
            $state = $states[$slot['session_id']] ?? null;
            if ($state==='registered') {
                $historicalWeek[$day][$i]['state'] = 'ثبت‌شده';
            } elseif ($state==='roster_mismatch') {
                $historicalWeek[$day][$i]['state'] = 'مغایرت فهرست هنرجویان';
                $historicalWeek[$day][$i]['can_open'] = false;
            }
        }
    }
}

require __DIR__ . '/../includes/header.php';
?>
<?php
$delegatedEntry=null;
foreach(admin_permission_catalog() as $permissionKey=>$permission){
    if(admin_can_permission($pdo,$user,$permissionKey)){
        $delegatedEntry=['url'=>'admin/'.$permission[1][0],'label'=>$permission[0]];
        break;
    }
}
?>
<?php if($delegatedEntry): ?><div class="actions delegated-quick-entry"><a class="btn secondary" href="<?=e(url($delegatedEntry['url']))?>">ورود به امور اجرایی مدرسه</a><span class="help-text">دسترسی‌های واگذارشده شما از طریق منوی این بخش در دسترس است.</span></div><?php endif; ?>
<section class="card">
<h2>هفتهٔ <?=e(jalali_date_display($week->format('Y-m-d')))?> تا <?=e(jalali_date_display($week->modify('+6 days')->format('Y-m-d')))?></h2>
<nav class="actions" aria-label="پیمایش هفته">
<a class="btn secondary" href="<?=e(url('teacher/index.php?date='.$week->modify('-7 days')->format('Y-m-d')))?>">هفتهٔ قبل</a>
<a class="btn secondary" href="<?=e(url('teacher/index.php?date='.$week->modify('+7 days')->format('Y-m-d')))?>">هفتهٔ بعد</a>
<a class="btn secondary" href="<?=e(url('teacher/index.php'))?>">هفتهٔ جاری</a>
<?php if (!empty($year['starts_on'])): ?><a class="btn secondary" href="<?=e(url('teacher/index.php?date='.$year['starts_on']))?>">هفتهٔ آغاز سال</a><?php endif; ?>
</nav>
<form method="get" class="filters"><label>انتخاب تاریخ شمسی <input class="jalali-date" name="date" value="<?=e(jalali_date_display($selectedDate))?>" required></label><button class="btn" type="submit">نمایش هفته</button></form>
<?php if ($historicalWeek): ?>
<div class="table-wrap"><table><thead><tr><th>روز و تاریخ</th><th>کلاس و درس</th><th>شیفت و زنگ</th><th>وضعیت</th></tr></thead><tbody>
<?php foreach ($historicalWeek as $day=>$slots): foreach ($slots as $slot): ?>
<tr><td><?=e(school_day_label((int)$slot['weekday']).' · '.jalali_date_display($day))?></td><td><?=e($slot['class_label'].' · '.$slot['subject_label'])?></td>
<td><?=e(school_shift_label($slot['shift']).' · '.session_period_label((int)$slot['period_no']))?></td>
<td><?php if ($slot['can_open']): ?><a href="<?=e(url('teacher/attendance.php?confirmed_slot='.$slot['confirmed_id'].'&date='.$day))?>"><?=e($slot['state'])?></a><?php else: ?><?=e($slot['state'])?><?php endif; ?></td></tr>
<?php endforeach; endforeach; ?>
</tbody></table></div>
<?php elseif ($week < $thisWeek): ?>
<p>مدیر هنوز برنامهٔ گذشتهٔ این هفته را برای شما تأیید نکرده است. اگر کلاس برگزار شده، از مدیر بخواهید برنامه و فهرست همان تاریخ را بررسی کند.</p>
<?php endif; ?>
<?php if ($week > $thisWeek): ?><p>ثبت حضور برای آینده مجاز نیست.</p><?php endif; ?>
</section>
<?php if ($week == $thisWeek): ?>
<section class="card weekly-timetable-card">
    <div class="section-heading-row"><div><h2>برنامه هفتگی من</h2><p class="help-text">این برنامه به‌صورت هفتگی و در طول سال تحصیلی کلاس‌ها تکرار می‌شود.</p></div><span class="badge"><?= persian_digits((string)count($scheduleRows)) ?> زنگ ثبت‌شده</span></div>
    <?php if ($todayWeekday > 5 && $onlyScheduledDay): ?>
        <div class="alert alert-info">امروز جمعه است. محدودیت ثبت در روز برنامه فعال است؛ فهرست کلاس‌ها قابل مشاهده است، اما ثبت و ویرایش امکان‌پذیر نیست.</div>
    <?php endif; ?>
    <?php if (!$scheduleRows): ?>
        <div class="alert alert-info">هنوز برای درس‌های شما روز و ساعت ثبت نشده است. از مدیر هنرستان بخواهید برنامه هفتگی درس‌ها را در بخش «تخصیص تدریس» تکمیل کند.</div>
    <?php else: ?>
        <div class="weekly-timetable-grid">
            <?php foreach ($days as $dayNo => $dayName): ?>
                <?php if (empty($timetable[$dayNo])) continue; ?>
                <article class="weekly-day-card">
                    <header class="weekly-day-title"><strong><?= e($dayName.' · '.jalali_date_display($week->modify('+'.$dayNo.' days')->format('Y-m-d'))) ?><?= $dayNo === $todayWeekday ? ' · امروز' : '' ?></strong><span><?= persian_digits((string)(count($timetable[$dayNo]['morning'] ?? []) + count($timetable[$dayNo]['afternoon'] ?? []))) ?> زنگ</span></header>
                    <?php foreach ($shifts as $shiftKey => $shiftInfo): ?>
                        <div class="weekly-shift-block">
                            <div class="weekly-shift-heading"><?= e('شیفت '.$shiftInfo['label']) ?></div>
                            <?php foreach ($shiftInfo['periods'] as $periodNo => $periodInfo): ?>
                                <?php $slot = $timetable[$dayNo][$shiftKey][$periodNo] ?? null; ?>
                                <div class="weekly-period-row <?= $slot ? 'has-class' : 'is-free' ?>">
                                    <div class="weekly-period-time"><strong><?= e($periodInfo['label']) ?></strong><span><?= e($periodInfo['start'].'–'.$periodInfo['end']) ?></span></div>
                                    <?php if ($slot): ?>
                                        <div class="weekly-period-course"><strong><?= e($slot['subject_title']) ?></strong><span><?= e(school_class_label($slot)) ?></span><?php if (!empty($slot['space_name'])): ?><span><?= e('مکان: '.(!empty($slot['building_name'])?$slot['building_name'].' / ':'').$slot['space_name']) ?></span><?php endif; ?><?php $canEdit = attendance_slot_editable($onlyScheduledDay, (int)$dayNo, $todayWeekday); ?><a class="attendance-today-link" href="<?= e(url('teacher/attendance.php?assignment_id='.$slot['assignment_id'].'&schedule_id='.$slot['schedule_id'])) ?>"><?= $canEdit ? 'ثبت / ویرایش حضور و غیاب امروز' : 'مشاهده فهرست دانش‌آموزان (فقط خواندنی)' ?></a></div>
                                    <?php else: ?>
                                        <div class="weekly-period-free">بدون کلاس</div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <h2>درس‌های اختصاص‌یافته</h2>
    <p class="help-text">برای مشاهده فهرست هر کلاس، زنگ آن را از برنامه هفتگی انتخاب کنید. مجوز ثبت و ویرایش طبق تنظیم مدیر بررسی می‌شود و این بخش برای حضور امروز است. برای ثبت گذشته از زنگ‌های تأییدشدهٔ بالا استفاده کنید.</p>
    <div class="table-wrap teacher-assignment-table">
        <table>
            <thead><tr><th>کلاس / درس</th><th>عملیات</th></tr></thead>
            <tbody>
            <?php foreach ($assignments as $a): ?>
                <tr>
                    <td>
                        <div class="assignment-main"><?= e(school_class_label($a)) ?></div>
                        <div class="assignment-subject"><?= e($a['subject_title']) ?></div>
                        <div class="assignment-class"><?= format_weekly_hours($a['weekly_hours']) ?> ساعت هفتگی</div>
                    </td>
                    <td><span class="assignment-schedule-hint">از برنامه هفتگی بالا</span></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$assignments): ?>
                <tr><td colspan="2" class="empty">هنوز کلاسی به حساب شما تخصیص داده نشده است. با مدیر هنرستان تماس بگیرید.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; require __DIR__ . '/../includes/footer.php'; ?>
