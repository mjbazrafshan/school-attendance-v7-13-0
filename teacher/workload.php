<?php
/**
 * راهنمای فایل: teacher/workload.php
 * مسئولیت: کنترل و نمایش عملیات در پنل دبیر.
 * مسیر اجرا: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود.
 * وابستگی‌های مستقیم: /../admin/workload_helpers.php, /../includes/app.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/../includes/app.php';
require __DIR__ . '/../admin/workload_helpers.php';
$user = require_teacher();
$workloadTotals = teacher_workload_totals($pdo, (int)$user['id']);
$pageTitle = 'ساعات تدریس هفتگی من';
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
    <h2>ساعات تدریس هفتگی من</h2>
    <div class="row stats-grid">
        <div class="col-4"><div class="stat-card"><div class="stat-label">ساعت موظف</div><div class="stat-number"><?= format_weekly_hours($workloadTotals['employed_hours']) ?><small> / ۲۴ ساعت</small></div></div></div>
        <div class="col-4"><div class="stat-card"><div class="stat-label">ساعت غیرموظف</div><div class="stat-number"><?= format_weekly_hours($workloadTotals['non_employed_hours']) ?><small> / ۲۴ ساعت</small></div></div></div>
        <div class="col-4"><div class="stat-card"><div class="stat-label">مجموع ساعات هفتگی</div><div class="stat-number"><?= format_weekly_hours($workloadTotals['total_hours']) ?><small> ساعت</small></div></div></div>
    </div>
</section>

<p><a class="btn secondary" href="<?= e(url('teacher/index.php')) ?>">بازگشت به برنامه هفتگی من</a></p>
<?php require __DIR__ . '/../includes/footer.php'; ?>
