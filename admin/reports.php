<?php
require __DIR__.'/../includes/app.php';
require_admin();
require __DIR__.'/report_lib.php';
$pageTitle = 'گزارش روزانهٔ حضور و غیاب';

$filters = attendance_report_filters(true);
$filters['status'] = '';
$filters['q'] = '';
[$sessions, $visibleSessions, $nameGroups, $page, $pageCount, [$uniqueByClass,$uniqueTotal]] = attendance_report_snapshot($pdo,static function()use($pdo,$filters) {
    $rows = attendance_report_sessions($pdo,$filters,date('Y-m-d'));
    $pageSize = 40;
    $pageCount = max(1,(int)ceil(count($rows)/$pageSize));
    $page = max(1,min($pageCount,(int)($_GET['page'] ?? 1)));
    $visible = array_slice($rows,($page-1)*$pageSize,$pageSize);
    $ids = array_values(array_filter(array_column($visible,'session_id')));
    return [$rows,$visible,attendance_report_names($pdo,$filters,$ids),$page,$pageCount,attendance_report_unique_students($pdo,$filters)];
});
$totals = attendance_report_totals($sessions);
$classTotals = [];
foreach ($sessions as $session) {
    $id = (int)$session['class_id'];
    $classTotals[$id] ??= $session + ['counts' => attendance_report_totals([])];
    foreach ($classTotals[$id]['counts'] as $key => $value) $classTotals[$id]['counts'][$key] += (int)$session[$key];
}
$statuses = attendance_report_statuses();
if ($totals['excused_count'] === 0) unset($statuses['excused']);
$stateLabels = attendance_report_state_labels();
$classes = $pdo->query('SELECT c.id,c.name class_name,c.code class_code,g.name grade_name,m.title major_title
    FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
    JOIN academic_years ay ON ay.id=c.academic_year_id WHERE ay.is_current=1 ORDER BY g.sort_order,m.title,c.name,c.id')->fetchAll();
$teachers = $pdo->query("SELECT u.id,u.first_name,u.last_name FROM users u WHERE u.role='teacher'
    AND EXISTS (SELECT 1 FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id
        JOIN academic_years ay ON ay.id=c.academic_year_id
        WHERE ay.is_current=1 AND (ta.teacher_user_id=u.id OR ta.co_teacher_user_id=u.id))
    OR (u.role='teacher' AND EXISTS (SELECT 1 FROM attendance_timetable_slots z
        JOIN attendance_timetable_ranges r ON r.id=z.range_id JOIN academic_years ay ON ay.id=r.academic_year_id
        WHERE ay.is_current=1 AND (z.teacher_id=u.id OR z.co_teacher_id=u.id)))
    ORDER BY u.last_name,u.first_name,u.id")->fetchAll();
$subjects = $pdo->query('SELECT sub.id,sub.title FROM subjects sub WHERE EXISTS (SELECT 1 FROM teaching_assignments ta
    JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_year_id
    WHERE ta.subject_id=sub.id AND ay.is_current=1) ORDER BY sub.title,sub.id')->fetchAll();
$historicalClasses = $pdo->query("SELECT c.id,c.name class_name,c.code class_code,g.name grade_name,
    m.title major_title,ay.name year_name FROM school_classes c
    JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
    JOIN academic_years ay ON ay.id=c.academic_year_id WHERE ay.is_current=0
    ORDER BY ay.id DESC,g.sort_order,m.title,c.name,c.id")->fetchAll();
$query = attendance_report_filters_url($filters);
$exportUrl = url('admin/export_report.php?'.http_build_query(['view'=>'daily']+$query));
$hasHistoricalDates = $filters['date_from'] === '' || $filters['date_from'] < date('Y-m-d');
require __DIR__.'/../includes/header.php';
?>
<?php if (admin_can_access($pdo, current_user(), 'admin/registration_participation.php')): ?>
<section class="card"><h2>گزارش‌های تکمیلی</h2><div class="actions"><a class="btn secondary" href="<?=e(url('admin/registration_participation.php'))?>">مشارکت ثبت‌نام پنل دانش‌آموزان بر اساس کلاس</a></div></section>
<?php endif; ?>
<section class="card">
    <h2>فیلتر جلسات</h2>
    <form method="get">
        <div class="form-grid">
            <div class="field"><label for="attendance-from">از تاریخ شمسی</label><input id="attendance-from" class="jalali-date" type="text" inputmode="numeric" autocomplete="off" name="date_from" value="<?=e(jalali_date_display($filters['date_from']))?>"></div>
            <div class="field"><label for="attendance-to">تا تاریخ شمسی</label><input id="attendance-to" class="jalali-date" type="text" inputmode="numeric" autocomplete="off" name="date_to" value="<?=e(jalali_date_display($filters['date_to']))?>"></div>
            <div class="field"><label for="attendance-class">کلاس</label><select id="attendance-class" name="class_id"><option value="0">همه کلاس‌ها</option><?php foreach ($classes as $row): ?><option value="<?=(int)$row['id']?>" <?= $filters['class_id']===(int)$row['id']?'selected':'' ?>><?=e($row['confirmed_class_label'] ?? school_class_label($row))?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="attendance-teacher">دبیر یا هم‌دبیر</label><select id="attendance-teacher" name="teacher_id"><option value="0">همه دبیران</option><?php foreach ($teachers as $row): ?><option value="<?=(int)$row['id']?>" <?= $filters['teacher_id']===(int)$row['id']?'selected':'' ?>><?=e(full_name($row))?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="attendance-subject">درس</label><select id="attendance-subject" name="subject_id"><option value="0">همه درس‌ها</option><?php foreach ($subjects as $row): ?><option value="<?=(int)$row['id']?>" <?= $filters['subject_id']===(int)$row['id']?'selected':'' ?>><?=e($row['title'])?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="attendance-period">شمارهٔ زنگ</label><input id="attendance-period" type="number" min="1" max="255" name="period_no" value="<?= $filters['period_no'] ?: '' ?>"></div>
        </div>
        <div class="actions"><button class="btn" type="submit">نمایش گزارش</button><a class="btn secondary" href="<?=e(url('admin/reports.php'))?>">گزارش امروز</a><a class="btn secondary" href="<?=e($exportUrl)?>">CSV ریز حضور</a></div>
    </form>
</section>
<section class="card">
    <h2>جلسه‌های درس</h2>
    <?php if ($hasHistoricalDates): ?><p class="help-text">برای روزهای بدون تأیید، برنامهٔ روزهای گذشته نسخهٔ تاریخ‌دار ندارد. زنگ‌های تأییدشده و سوابق ثبت‌شده نمایش داده می‌شوند.</p><?php endif; ?>
    <?php if (in_array('roster_mismatch',array_column($sessions,'state'),true)): ?>
    <p class="alert alert-warning">مغایرت فهرست هنرجویان · ثبت‌های این جلسه‌ها با اعضای تأییدشدهٔ همان تاریخ یکسان نیستند. ثبت‌های قبلی حفظ شده‌اند. پیش از هر اصلاح، دفتر کلاس را بررسی کنید.</p>
    <?php endif; ?>
    <?php if (in_array('roster_review',array_column($sessions,'state'),true)): ?>
    <p class="alert alert-warning">نیازمند بررسی فهرست · در گزارش و CSV فقط رکوردهای ذخیره‌شده نمایش داده می‌شوند. تا بررسی مدارک، کامل بودن فهرست این جلسه‌ها تأیید نشده است.</p>
    <?php endif; ?>
    <p class="help-text">شمارها تعداد وضعیت‌های ثبت‌شده‌اند. برای دیدن نام دانش‌آموزان، عدد هر وضعیت را باز کنید. زنگ بدون ثبت به‌عنوان غیبت شمرده نمی‌شود.</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th>تاریخ و کلاس</th><th>شیفت و زنگ</th><th>درس و دبیر</th><th>وضعیت جلسه</th>
            <?php foreach ($statuses as $label): ?><th><?=e($label)?></th><?php endforeach; ?><th>کل ثبت‌ها</th></tr></thead>
            <tbody>
            <?php foreach ($visibleSessions as $row): ?>
                <tr data-attendance-session="<?=e((string)$row['session_id'])?>" data-attendance-state="<?=e($row['state'])?>">
                    <td><strong><?=e(jalali_date_display($row['session_date']))?></strong><small class="table-subtext"><?=e($row['confirmed_class_label'] ?? school_class_label($row))?></small></td>
                    <td><?=e($row['session_shift']===null?'شیفت نامعلوم':($row['session_shift']==='morning'?'صبح':'عصر'))?><small class="table-subtext"><?=e(session_period_label((int)$row['session_no']))?></small></td>
                    <td><strong><?=e($row['subject_title'])?></strong><small class="table-subtext"><?=e($row['teacher_name'])?></small>
                    <?php if ($row['co_teacher_name']): ?><small class="table-subtext">هم‌دبیر <?=e($row['co_teacher_name'])?></small><?php endif; ?></td>
                    <td><?=e($stateLabels[$row['state']])?></td>
                    <?php foreach ($statuses as $status=>$label):
                        $count = (int)$row[$status.'_count'];
                        $names = $nameGroups[$row['session_id']][$status] ?? [];
                    ?>
                        <td data-attendance-count="<?=e($status)?>">
                            <?php if ($names): ?><details><summary aria-label="<?=e($label.'، '.number_format($count).' ثبت')?>"><?=number_format($count)?></summary>
                                <ul><?php foreach ($names as $student): ?><li><?=e(full_name($student))?> <bdi><?=e($student['student_code'])?></bdi></li><?php endforeach; ?></ul></details>
                            <?php else: ?><?=number_format($count)?><?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                    <td data-attendance-count="total"><?=number_format((int)$row['total_count'])?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$visibleSessions): ?><tr><td colspan="<?=5+count($statuses)?>" class="empty">جلسه‌ای با این فیلترها پیدا نشد.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pageCount>1): ?><nav class="actions" aria-label="صفحه‌بندی جلسات">
        <?php if ($page>1): ?><a class="btn secondary" href="<?=e(url('admin/reports.php?'.http_build_query($query+['page'=>$page-1])))?>">قبلی</a><?php endif; ?>
        <span>صفحه <?=number_format($page)?> از <?=number_format($pageCount)?></span>
        <?php if ($page<$pageCount): ?><a class="btn secondary" href="<?=e(url('admin/reports.php?'.http_build_query($query+['page'=>$page+1])))?>">بعدی</a><?php endif; ?>
    </nav><?php endif; ?>
</section>
<section class="card">
    <h2>جمع وضعیت‌های ثبت‌شده به تفکیک کلاس</h2>
    <p class="help-text">هر هنرجو در تعداد بدون تکرار یک‌بار شمرده می‌شود، حتی اگر در چند زنگ یا کلاس در این گزارش ثبت داشته باشد.</p>
    <div class="table-wrap"><table><thead><tr><th>کلاس</th><?php foreach ($statuses as $label): ?><th><?=e($label)?></th><?php endforeach; ?><th>کل ثبت‌ها</th><th>هنرجو بدون تکرار</th></tr></thead><tbody>
    <?php foreach ($classTotals as $id=>$row):
        $classUrl = url('admin/class_report.php?'.http_build_query(['id'=>$id]+$query));
    ?>
        <tr data-attendance-class="<?=$id?>"><td><a href="<?=e($classUrl)?>"><?=e($row['confirmed_class_label'] ?? school_class_label($row))?></a></td>
        <?php foreach ($statuses as $status=>$label): ?><td><?=number_format($row['counts'][$status.'_count'])?></td><?php endforeach; ?>
        <td><?=number_format($row['counts']['total_count'])?></td><td data-attendance-unique><?=number_format($uniqueByClass[$id] ?? 0)?></td></tr>
    <?php endforeach; ?>
    <tr data-attendance-total><th>جمع گزارش</th><?php foreach ($statuses as $status=>$label): ?><td><?=number_format($totals[$status.'_count'])?></td><?php endforeach; ?><td><?=number_format($totals['total_count'])?></td><td data-attendance-unique><?=number_format($uniqueTotal)?></td></tr>
    </tbody></table></div>
</section>
<?php if ($historicalClasses): ?>
<section class="card"><details>
    <summary>سوابق کلاس‌های سال‌های قبل</summary>
    <form method="get" action="<?=e(url('admin/class_report.php'))?>">
        <div class="form-grid"><div class="field"><label for="attendance-history-class">کلاس و سال گذشته</label>
        <select id="attendance-history-class" name="id" required><option value="">انتخاب کلاس</option>
            <?php foreach ($historicalClasses as $row): ?><option value="<?=(int)$row['id']?>"><?=e(school_class_label($row).' · '.$row['year_name'])?></option><?php endforeach; ?>
        </select></div></div>
        <div class="actions"><button class="btn secondary" type="submit">نمایش سابقهٔ کلاس</button></div>
    </form>
</details></section>
<?php endif; ?>
<?php require __DIR__.'/../includes/footer.php'; ?>
