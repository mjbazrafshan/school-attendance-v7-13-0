<?php
/**
 * راهنمای فایل: admin/reports.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /report_lib.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, attendance_records, attendance_sessions, grades, majors, personnel_positions, personnel_profiles, school_classes, teaching_assignments, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_admin();
require __DIR__.'/report_lib.php';
$pageTitle = 'گزارش حضور و غیاب';

$filters = attendance_report_filters();
// The overview is aggregated by class; filtering is limited to date range, class and teacher.
$filters['status'] = '';
$filters['q'] = '';
[$baseSql, $params] = attendance_report_query($filters);
$summary = $pdo->prepare("SELECT COUNT(*) total, SUM(ar.status='present') present_count, SUM(ar.status='absent') absent_count, SUM(ar.status='late') late_count".$baseSql);
$summary->execute($params);
$totals = $summary->fetch() ?: [];

$aggregateWhere = ["ta.class_id IN (SELECT c.id FROM school_classes c JOIN academic_years y ON y.id=c.academic_year_id WHERE y.is_current=1)"];
$aggregateParams = [];
if ($filters['date_from'] !== '') { $aggregateWhere[] = 'ses.session_date >= ?'; $aggregateParams[] = $filters['date_from']; }
if ($filters['date_to'] !== '') { $aggregateWhere[] = 'ses.session_date <= ?'; $aggregateParams[] = $filters['date_to']; }
if ($filters['teacher_id'] > 0) { $aggregateWhere[] = '(ta.teacher_user_id = ? OR ta.co_teacher_user_id = ?)'; $aggregateParams[] = $filters['teacher_id'];$aggregateParams[]=$filters['teacher_id']; }
$aggregateSql = "SELECT ta.class_id, COUNT(ar.id) total_count,
        SUM(ar.status='present') present_count, SUM(ar.status='absent') absent_count, SUM(ar.status='late') late_count
    FROM teaching_assignments ta
    JOIN attendance_sessions ses ON ses.assignment_id=ta.id
    JOIN attendance_records ar ON ar.session_id=ses.id";
if ($aggregateWhere) $aggregateSql .= ' WHERE '.implode(' AND ', $aggregateWhere);
$aggregateSql .= ' GROUP BY ta.class_id';

$classSql = "SELECT c.id class_id,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,ay.name year_name,
        COALESCE(ag.total_count,0) total_count,COALESCE(ag.present_count,0) present_count,
        COALESCE(ag.absent_count,0) absent_count,COALESCE(ag.late_count,0) late_count
    FROM school_classes c
    JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN academic_years ay ON ay.id=c.academic_year_id
    LEFT JOIN ($aggregateSql) ag ON ag.class_id=c.id
    WHERE ay.is_current=1";
$classParams = $aggregateParams;
if ($filters['class_id'] > 0) { $classSql .= ' AND c.id=?'; $classParams[] = $filters['class_id']; }
$classSql .= ' ORDER BY ay.is_current DESC,ay.id DESC,g.sort_order,m.title,c.name';
$classStmt = $pdo->prepare($classSql);
$classStmt->execute($classParams);
$classRows = $classStmt->fetchAll();

$classes = $pdo->query('SELECT c.id,c.name,c.code,g.name grade_name,m.title major_title,ay.name year_name FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN academic_years ay ON ay.id=c.academic_year_id ORDER BY ay.is_current DESC,ay.id DESC,g.sort_order,m.title,c.name')->fetchAll();
$teachers = $pdo->query("SELECT u.id,u.first_name,u.last_name FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id JOIN personnel_positions p ON p.id=pp.position_id WHERE u.role='teacher' AND p.title IN ('دبیر','هنرآموز','هنر آموز','هنر‌آموز') ORDER BY u.last_name,u.first_name")->fetchAll();
$exportParams = array_filter(['date_from'=>$filters['date_from'],'date_to'=>$filters['date_to'],'class_id'=>$filters['class_id'],'teacher_id'=>$filters['teacher_id']], static fn($v) => $v !== '' && $v !== 0);
$exportUrl = url('admin/export_report.php?'.http_build_query($exportParams));
require __DIR__.'/../includes/header.php';
?>
<?php if (admin_can_access($pdo, current_user(), 'admin/registration_participation.php')): ?>
<section class="card"><h2>گزارش‌های تکمیلی</h2><div class="actions"><a class="btn secondary" href="<?=e(url('admin/registration_participation.php'))?>">مشارکت ثبت‌نام پنل دانش‌آموزان بر اساس کلاس</a></div></section>
<?php endif; ?>
<section class="card">
    <h2>فیلتر گزارش کلاس‌ها</h2>
    <form method="get">
        <div class="filters">
            <div class="filter-item"><label>از تاریخ شمسی</label><input class="jalali-date" type="text" inputmode="numeric" autocomplete="off" name="date_from" placeholder="۱۴۰۵/۰۷/۰۱" value="<?= e($filters['date_from'] !== '' ? jalali_date_display($filters['date_from']) : '') ?>"></div>
            <div class="filter-item"><label>تا تاریخ شمسی</label><input class="jalali-date" type="text" inputmode="numeric" autocomplete="off" name="date_to" placeholder="۱۴۰۵/۰۷/۳۰" value="<?= e($filters['date_to'] !== '' ? jalali_date_display($filters['date_to']) : '') ?>"></div>
            <div class="filter-item"><label>کلاس</label><select name="class_id"><option value="0">همه کلاس‌ها</option><?php foreach ($classes as $c): ?><option value="<?= $c['id'] ?>" <?= $filters['class_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e(school_class_label($c)) ?></option><?php endforeach; ?></select></div>
            <div class="filter-item"><label>دبیر</label><select name="teacher_id"><option value="0">همه دبیران</option><?php foreach ($teachers as $t): ?><option value="<?= $t['id'] ?>" <?= $filters['teacher_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e(full_name($t)) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="actions"><button class="btn" type="submit">اعمال فیلتر</button><a class="btn secondary" href="<?= e(url('admin/reports.php')) ?>">پاک کردن فیلترها</a><a class="btn secondary" href="<?= e($exportUrl) ?>">خروجی Excel / CSV</a></div>
    </form>
</section>
<section class="card">
    <h2>خلاصه کل گزارش</h2>
    <div class="report-summary">
        <div class="summary-pill">کل وضعیت‌های ثبت‌شده <strong><?= number_format((int)($totals['total'] ?? 0)) ?></strong></div>
        <div class="summary-pill">حاضر <strong><?= number_format((int)($totals['present_count'] ?? 0)) ?></strong></div>
        <div class="summary-pill">غایب <strong><?= number_format((int)($totals['absent_count'] ?? 0)) ?></strong></div>
        <div class="summary-pill">تأخیر <strong><?= number_format((int)($totals['late_count'] ?? 0)) ?></strong></div>
    </div>
</section>
<section class="card">
    <h2>گزارش بر اساس کلاس</h2>
    <p class="help-text">تعداد حاضر، غایب و تأخیر برای هر کلاس نمایش داده می‌شود. برای دیدن گزارش کامل دانش‌آموزان و جلسات، روی «گزارش کامل کلاس» بزنید.</p>
    <div class="table-wrap"><table><thead><tr><th>کلاس / پایه / رشته</th><th>سال تحصیلی</th><th>حاضر</th><th>غایب</th><th>تأخیر</th><th>کل رکوردها</th><th>جزئیات</th></tr></thead><tbody>
    <?php foreach ($classRows as $r):
        $detailParams = ['id'=>(int)$r['class_id']];
        if ($filters['date_from'] !== '') $detailParams['date_from'] = $filters['date_from'];
        if ($filters['date_to'] !== '') $detailParams['date_to'] = $filters['date_to'];
        if ($filters['teacher_id'] > 0) $detailParams['teacher_id'] = $filters['teacher_id'];
        $detailUrl = url('admin/class_report.php?'.http_build_query($detailParams));
    ?>
        <tr>
            <td><strong><?= e(school_class_label($r)) ?></strong><small class="table-subtext"><?= e($r['class_code']) ?></small></td>
            <td><?= e($r['year_name']) ?></td>
            <td><span class="badge success"><?= number_format((int)$r['present_count']) ?></span></td>
            <td><span class="badge danger"><?= number_format((int)$r['absent_count']) ?></span></td>
            <td><span class="badge warning"><?= number_format((int)$r['late_count']) ?></span></td>
            <td><?= number_format((int)$r['total_count']) ?></td>
            <td><a class="btn small" href="<?= e($detailUrl) ?>">گزارش کامل کلاس</a></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$classRows): ?><tr><td colspan="7" class="empty">کلاسی برای نمایش پیدا نشد.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php require __DIR__.'/../includes/footer.php'; ?>
