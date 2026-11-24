<?php
/**
 * راهنمای فایل: index.php
 * مسئولیت: هدایت نقش‌ها به داشبورد مناسب پس از ورود.
 * مسیر اجرا: صفحهٔ عمومی یا نقطهٔ ورود.
 * وابستگی‌های مستقیم: /includes/app.php, /includes/footer.php, /includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: attendance_records, attendance_sessions, discipline_incidents, school_classes, student_accounts, students, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/includes/app.php';
$user = require_login();
if ($user['role'] === 'teacher') redirect('teacher/index.php');
if ($user['role'] === 'student') redirect('student/index.php');
if ($user['role'] !== 'admin') { http_response_code(403); exit('دسترسی غیرمجاز.'); }

$pageTitle = 'داشبورد مدیر';
$stats = [];
$stats['student_accounts'] = (int)$pdo->query("SELECT COUNT(*) FROM student_accounts")->fetchColumn();
$stats['students'] = (int)$pdo->query('SELECT COUNT(*) FROM students WHERE active=1')->fetchColumn();
$stats['teachers'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='teacher' AND active=1")->fetchColumn();
$stats['classes'] = (int)$pdo->query('SELECT COUNT(*) FROM school_classes WHERE active=1')->fetchColumn();
$stats['assignments'] = (int)$pdo->query('SELECT COUNT(*) FROM teaching_assignments WHERE active=1')->fetchColumn();
$stats['unassigned_rooms'] = (int)$pdo->query('SELECT COUNT(*) FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id WHERE ts.active=1 AND ta.active=1 AND ts.space_id IS NULL')->fetchColumn();
$stats['discipline_cases'] = (int)$pdo->query('SELECT COUNT(*) FROM discipline_incidents WHERE voided_at IS NULL')->fetchColumn();
$todayDate = date('Y-m-d');
$todaySessionsStmt = $pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE session_date=?');
$todaySessionsStmt->execute([$todayDate]);
$stats['today_sessions'] = (int)$todaySessionsStmt->fetchColumn();
$todayStmt = $pdo->prepare("SELECT COUNT(*) total, SUM(status='absent') absent, SUM(status='present') present, SUM(status='late') late FROM attendance_records ar JOIN attendance_sessions s ON s.id=ar.session_id WHERE s.session_date=?");
$todayStmt->execute([$todayDate]);
$today = $todayStmt->fetch() ?: [];
require __DIR__ . '/includes/header.php';
?>
<div class="grid">
    <div class="col-3"><div class="stat-card"><div class="stat-label">دانش‌آموز فعال</div><div class="stat-number"><?= number_format($stats['students']) ?></div><div class="stat-caption">ثبت‌شده در سامانه</div></div></div>
    <div class="col-3"><div class="stat-card"><div class="stat-label">دبیر فعال</div><div class="stat-number"><?= number_format($stats['teachers']) ?></div><div class="stat-caption">دارای حساب کاربری</div></div></div>
    <div class="col-3"><div class="stat-card"><div class="stat-label">کلاس فعال</div><div class="stat-number"><?= number_format($stats['classes']) ?></div><div class="stat-caption">در سال‌های ثبت‌شده</div></div></div>
    <div class="col-3"><div class="stat-card"><div class="stat-label">تخصیص تدریس فعال</div><div class="stat-number"><?= number_format($stats['assignments']) ?></div><div class="stat-caption">کلاس، درس و دبیر</div></div></div>
</div>
<?php if ($stats['unassigned_rooms'] > 0): ?><section class="card"><div class="alert alert-warning"><strong>نیاز به تکمیل مکان برنامه‌ها:</strong> <?= number_format($stats['unassigned_rooms']) ?> زنگ فعال هنوز ساختمان/کلاس/کارگاه ندارد. برای جلوگیری از تداخل مکانی، برنامه‌های قدیمی را از بخش تخصیص تدریس حذف و با انتخاب مکان دوباره ثبت کنید. <a href="<?= e(url('admin/assignments.php')) ?>">رفتن به تخصیص تدریس</a></div></section><?php endif; ?>
<div class="grid" style="margin-top:16px">
    <div class="col-8"><section class="card"><h2>خلاصه حضور و غیاب امروز</h2>
        <div class="report-summary">
            <div class="summary-pill">جلسه ثبت‌شده <strong><?= number_format($stats['today_sessions']) ?></strong></div>
            <div class="summary-pill">کل وضعیت‌ها <strong><?= number_format((int)($today['total'] ?? 0)) ?></strong></div>
            <div class="summary-pill">حاضر <strong><?= number_format((int)($today['present'] ?? 0)) ?></strong></div>
            <div class="summary-pill">غایب <strong><?= number_format((int)($today['absent'] ?? 0)) ?></strong></div>
            <div class="summary-pill">تأخیر <strong><?= number_format((int)($today['late'] ?? 0)) ?></strong></div>
            
        </div>
        <p class="help-text">برای مشاهده جزئیات، از بخش گزارش‌ها استفاده کنید.</p>
        <div class="actions"><a class="btn" href="<?= e(url('admin/reports.php')) ?>">مشاهده گزارش حضور و غیاب</a><a class="btn secondary" href="<?= e(url('admin/import.php')) ?>">ورود اطلاعات از Excel</a><a class="btn secondary" href="<?= e(url('admin/student_accounts.php')) ?>">حساب‌های دانش‌آموزان (<?=number_format($stats['student_accounts'])?>)</a></div>
        <hr>
        <h3>دسترسی سریع</h3><div class="actions"><a class="btn secondary" href="<?=e(url('admin/discipline.php'))?>">مدیریت انضباط (<?=number_format($stats['discipline_cases'])?> مورد)</a><a class="btn secondary" href="<?=e(url('admin/data_cleanup.php'))?>">مرکز پاک‌سازی اطلاعات آزمایشی</a></div>
        <div class="actions"><a class="btn" href="<?= e(url('admin/weekly_program.php')) ?>">برنامه هفتگی پایه، رشته و گروه</a><a class="btn secondary" href="<?= e(url('admin/locations.php')) ?>">مدیریت ساختمان‌ها، کلاس‌ها و کارگاه‌ها</a><a class="btn secondary" href="<?= e(url('admin/assignments.php')) ?>">تخصیص تدریس و مکان</a></div>
    </section></div>
    <div class="col-4"><section class="card"><h2>شروع کار</h2><ol style="padding-right:20px;margin:0"><li>سال تحصیلی را تعریف کنید.</li><li>رشته‌ها و کلاس‌ها را بسازید.</li><li>دانش‌آموزان و دبیران را وارد کنید.</li><li>درس‌ها و تخصیص تدریس را ثبت کنید.</li><li>پرسنل را با سمت، مسئول مستقیم و روزهای حضور تعریف کنید؛ سپس برنامه تدریس را تکمیل کنید.</li><li>برای دانش‌آموزان از بخش حساب‌های ورود، دسترسی شخصی بسازید.</li></ol></section></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
