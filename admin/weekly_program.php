<?php
/**
 * راهنمای فایل: admin/weekly_program.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/schedule_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, grades, majors, school_buildings, school_classes, school_spaces, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_admin();
require __DIR__.'/../includes/schedule_helpers.php';
$pageTitle = 'برنامه هفتگی پایه، رشته و گروه';

$currentYearId=(int)$pdo->query('SELECT id FROM academic_years WHERE is_current=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
$grades = $pdo->query('SELECT id,name FROM grades ORDER BY sort_order,id')->fetchAll();
$majors = $pdo->query('SELECT id,title FROM majors WHERE active=1 ORDER BY title')->fetchAll();
$classes = $pdo->query("SELECT c.id,c.name,c.code,c.academic_year_id,c.grade_id,c.major_id,
    g.name grade_name,m.title major_title,ay.name year_name,ay.is_current
    FROM school_classes c
    JOIN grades g ON g.id=c.grade_id
    JOIN majors m ON m.id=c.major_id
    JOIN academic_years ay ON ay.id=c.academic_year_id
    WHERE c.active=1 AND ay.is_current=1
    ORDER BY ay.is_current DESC,ay.id DESC,g.sort_order,m.title,c.name")->fetchAll();

$hasFilters = isset($_GET['grade_id']) || isset($_GET['major_id']) || isset($_GET['class_id']);
$yearFilter = $currentYearId;
$gradeFilter = (int)($_GET['grade_id'] ?? 0);
$majorFilter = (int)($_GET['major_id'] ?? 0);
$requestedClassId = (int)($_GET['class_id'] ?? 0);

$matchesFilters = static function(array $c) use (&$yearFilter, &$gradeFilter, &$majorFilter): bool {
    return (!$yearFilter || (int)$c['academic_year_id'] === $yearFilter)
        && (!$gradeFilter || (int)$c['grade_id'] === $gradeFilter)
        && (!$majorFilter || (int)$c['major_id'] === $majorFilter);
};
$filteredClasses = array_values(array_filter($classes, $matchesFilters));
$chosen = null;
if ($requestedClassId > 0) {
    foreach ($classes as $candidate) {
        if ((int)$candidate['id'] === $requestedClassId && $matchesFilters($candidate)) {
            $chosen = $candidate;
            break;
        }
    }
}
if (!$chosen && $filteredClasses) $chosen = $filteredClasses[0];
if (!$hasFilters && $classes) {
    $chosen = $classes[0];
    $yearFilter = (int)$chosen['academic_year_id'];
    $gradeFilter = (int)$chosen['grade_id'];
    $majorFilter = (int)$chosen['major_id'];
    $filteredClasses = array_values(array_filter($classes, $matchesFilters));
}
if ($chosen && $requestedClassId > 0) {
    // When a concrete group is selected, reflect its filter values in the form.
    $yearFilter = (int)$chosen['academic_year_id'];
    $gradeFilter = (int)$chosen['grade_id'];
    $majorFilter = (int)$chosen['major_id'];
    $filteredClasses = array_values(array_filter($classes, $matchesFilters));
}
$classId = (int)($chosen['id'] ?? 0);

$rows = [];
if ($chosen) {
    $q = $pdo->prepare("SELECT ts.weekday,ts.shift,ts.period_no,s.title subject_title,u.first_name,u.last_name,
        co.first_name co_first,co.last_name co_last,sp.name space_name,sp.space_type,b.name building_name
        FROM teaching_schedule ts
        JOIN teaching_assignments ta ON ta.id=ts.assignment_id
        JOIN subjects s ON s.id=ta.subject_id
        JOIN users u ON u.id=ta.teacher_user_id
        LEFT JOIN users co ON co.id=ta.co_teacher_user_id
        LEFT JOIN school_spaces sp ON sp.id=ts.space_id
        LEFT JOIN school_buildings b ON b.id=sp.building_id
        WHERE ta.class_id=? AND ta.active=1 AND ts.active=1
        ORDER BY ts.weekday,ts.shift,ts.period_no");
    $q->execute([$classId]);
    foreach ($q->fetchAll() as $r) $rows[(int)$r['weekday']][$r['shift']][(int)$r['period_no']] = $r;
}

$days = school_week_days();
$shifts = school_shifts();
require __DIR__.'/../includes/header.php';
?>
<section class="card">
    <h2>انتخاب پایه، رشته و گروه آموزشی</h2>
    <p class="help-text">برنامه هر گروه به‌صورت مستقل نمایش داده می‌شود؛ برای نمونه: دهم شبکه و نرم‌افزار A. نام این گروه در بخش «کلاس‌ها» تعریف می‌شود؛ اتاق فیزیکی از بخش «ساختمان‌ها و کارگاه‌ها» انتخاب می‌شود.</p>
    <?php if (!$classes): ?>
        <div class="alert alert-warning">هنوز گروه آموزشی فعالی ثبت نشده است. ابتدا از بخش «کلاس‌ها» گروه‌ها را تعریف کنید.</div>
    <?php else: ?>
    <form method="get" class="form-grid" id="weekly-program-filters">

        <div class="field"><label for="grade-filter">پایه</label><select name="grade_id" id="grade-filter" onchange="this.form.class_id.value=''; this.form.major_id.value=''; this.form.submit()"><option value="0">همه پایه‌ها</option><?php foreach ($grades as $g): ?><option value="<?= (int)$g['id'] ?>" <?= $gradeFilter === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="major-filter">رشته</label><select name="major_id" id="major-filter" onchange="this.form.class_id.value=''; this.form.submit()"><option value="0">همه رشته‌ها</option><?php foreach ($majors as $m): ?><option value="<?= (int)$m['id'] ?>" <?= $majorFilter === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['title']) ?></option><?php endforeach; ?></select></div>
        <div class="field full"><label for="class-filter">گروه / کلاس آموزشی</label><select name="class_id" id="class-filter" required><?php foreach ($filteredClasses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $classId ? 'selected' : '' ?>><?= e(school_class_label($c)) ?></option><?php endforeach; ?></select><?php if (!$filteredClasses): ?><small class="help-text">برای این فیلترها گروهی پیدا نشد؛ پایه یا رشته دیگری انتخاب کنید.</small><?php endif; ?></div>
        <div class="actions"><button class="btn" type="submit" <?= !$filteredClasses ? 'disabled' : '' ?>>نمایش برنامه هفتگی</button><a class="btn secondary" href="<?= e(url('admin/classes.php')) ?>">مدیریت گروه‌ها</a></div>
    </form>
    <?php endif; ?>
</section>
<?php if ($chosen): ?>
<section class="card">
    <div class="section-heading"><div><h2><?= e(school_class_label($chosen)) ?></h2><p class="help-text">سال تحصیلی <?= e($chosen['year_name']) ?> · کد گروه: <?= e($chosen['code']) ?> · برنامه هفتگی تکرارشونده</p></div><a class="btn secondary" href="<?= e(url('admin/assignments.php')) ?>">ویرایش تخصیص و زمان‌بندی</a></div>
    <?php foreach ($days as $dayNo => $dayName): ?>
        <h3><?= e($dayName) ?></h3>
        <div class="grid">
            <?php foreach ($shifts as $shiftKey => $shiftInfo): ?>
            <div class="col-6"><h4>شیفت <?= e($shiftInfo['label']) ?></h4><div class="table-wrap"><table><thead><tr><th>زنگ</th><th>درس</th><th>دبیر</th><th>ساختمان و مکان</th></tr></thead><tbody>
                <?php foreach ($shiftInfo['periods'] as $periodNo => $period): $r = $rows[$dayNo][$shiftKey][$periodNo] ?? null; ?>
                <tr><td><?= e($period['label']) ?><small class="table-subtext"><?= e($period['start'].' تا '.$period['end']) ?></small></td><td><?= $r ? e($r['subject_title']) : '—' ?></td><td><?= $r ? e(trim($r['first_name'].' '.$r['last_name']).(!empty($r['co_first'])?' و '.trim($r['co_first'].' '.$r['co_last']):'')) : '—' ?></td><td><?= $r ? e(($r['building_name'] ? $r['building_name'].' / ' : '').($r['space_name'] ?? 'مکان ثبت نشده')) : '—' ?><?php if ($r && ($r['space_type'] ?? '') === 'workshop'): ?><small class="table-subtext">کارگاه</small><?php endif; ?></td></tr>
                <?php endforeach; ?>
            </tbody></table></div></div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>
<?php require __DIR__.'/../includes/footer.php'; ?>
