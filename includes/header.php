<?php
/**
 * راهنمای فایل: includes/header.php
 * مسئولیت: شروع HTML، برند مدرسه و ساخت منو بر اساس نقش و مجوزهای مؤثر.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: /teacher_bottom_nav.php.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

$pageTitle = $pageTitle ?? 'سامانه حضور و غیاب';
$schoolProfile=school_profile($pdo);
$schoolBrandTitle=school_brand_title($pdo);
$navUser = current_user();
$isStudentView = ($navUser['role'] ?? '') === 'student';
$isTeacherView = ($navUser['role'] ?? '') === 'teacher';
$teacherCurrentPage=basename((string)($_SERVER['SCRIPT_NAME']??''));
require_once __DIR__.'/finance_visibility.php';
$studentFinanceEnabled=$isStudentView && finance_student_enabled($pdo);
$adminMenuGroups = [
 'ساختار آموزشی' => [
   ['admin/academic_years.php','سال تحصیلی'], ['admin/majors.php','رشته‌ها'], ['admin/programs.php','پایه‌ها و رشته‌ها'],
   ['admin/classes.php','کلاس‌ها'], ['admin/subjects.php','درس‌ها'], ['admin/locations.php','ساختمان‌ها و کارگاه‌ها'],
   ['admin/weekly_program.php','برنامه هفتگی'], ['admin/assignments.php','تخصیص تدریس'],
 ],
 'افراد و ثبت‌نام' => [
   ['admin/students.php','دانش‌آموزان'], ['admin/teachers.php','پرسنل'],
   ['admin/student_accounts.php','حساب‌های دانش‌آموزان'], ['admin/student_registrations.php','گزارش ثبت‌نام'],
   ['admin/registration_participation.php','مشارکت فعال‌سازی کلاس‌ها'],
   ['admin/student_login_settings.php','ورود پیامکی'], ['admin/panel_activation.php','فعال‌سازی پنل‌ها'], ['admin/staff_registrations.php','درخواست همکاران'], ['admin/import.php','ورود از Excel'],
 ],
 'حضور و غیاب' => [
   ['admin/reports.php','حضور دانش‌آموزان'], ['admin/personnel_attendance.php','حضور پرسنل'],
   ['admin/missing_attendance.php','جلسات ثبت‌نشده'], ['admin/attendance_settings.php','تنظیمات حضور'],
   ...(($navUser['role']??'')==='admin' ? [['admin/attendance_access.php','مجوز حضور گذشته']] : []),
   ['admin/legacy_sessions.php','سوابق قدیمی'],
 ],
 'ارزشیابی و انضباط' => [
   ['admin/assessments.php','برنامه آزمون‌ها و ارزشیابی‌ها'],
   ['admin/course_grades.php','گزارش نمرات درسی'], ['admin/discipline.php','مدیریت انضباط'],
   ['admin/discipline_categories.php','تعریف موارد انضباطی'], ['admin/discipline_scopes.php','مجوزهای انضباطی'],
 ],
 'امور مالی' => [
   ['admin/finance_rules.php','تعرفه‌ها و انتشار هزینه'],
   ['admin/finance_student.php','پرونده مالی'],
   ['admin/finance_charge_review.php','بررسی بدهی‌های احتمالی'],
   ['admin/finance_payments.php','دریافت‌ها'],
   ['admin/finance_receipt.php','رسیدهای مالی'],
   ['admin/finance_adjustments.php','تخفیف و معافیت'],
   ['admin/finance_refunds.php','استرداد'],
   ['admin/finance_reports.php','گزارش‌های مالی'],
   ['admin/finance_settings.php','تنظیمات مالی'],
 ],
 'ابزارهای سامانه' => [
   ['admin/bulk_reset.php','پاک‌سازی گروهی آزمایشی'],
   ['admin/login_history.php','تاریخچه ورود کاربران'],
   ['admin/audit_log.php','تاریخچه تغییرات'], ['admin/readiness.php','وضعیت آمادگی'],
   ['admin/data_cleanup.php','پاک‌سازی اطلاعات'],
   ['admin/data_export.php','خروجی انتخابی اطلاعات'], ['admin/data_backup.php','پشتیبان و بازیابی'],
 ],
];
$adminNavPage = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
$inAdminArea = str_contains((string)($_SERVER['SCRIPT_NAME']??''),'/admin/');
$showAdminNavigation= $navUser && ($navUser['role']==='admin' || ($inAdminArea && $navUser['role']==='teacher'));
if ($showAdminNavigation && ($navUser['role']??'')!=='admin') {
    foreach($adminMenuGroups as $group=>$items) {
        $adminMenuGroups[$group]=array_values(array_filter($items,static fn($item)=>admin_can_access($pdo,$navUser,$item[0])));
        if(!$adminMenuGroups[$group])unset($adminMenuGroups[$group]);
    }
}
$adminMenuGroups['ابزارهای سامانه'][]=['admin/school_settings.php','معرفی مدرسه'];
$adminMenuGroups['ابزارهای سامانه'][]=['admin/access_control.php','مجوزهای دسترسی'];
if (($navUser['role']??'')!=='admin') {
    $adminMenuGroups['ابزارهای سامانه']=array_values(array_filter($adminMenuGroups['ابزارهای سامانه'],static fn($item)=>!in_array(basename($item[0]),['school_settings.php','access_control.php'],true)));
    if(!$adminMenuGroups['ابزارهای سامانه'])unset($adminMenuGroups['ابزارهای سامانه']);
}

$studentCurrentPage = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
if ($studentCurrentPage === 'index.php' && !str_contains((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/student/')) $studentCurrentPage = 'index.php';
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($pageTitle) ?> | <?=e($schoolBrandTitle)?></title>
    
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css?v='.rawurlencode(APP_VERSION))) ?>">
</head>
<body class="<?= $isStudentView ? 'student-shell' : ($isTeacherView && !$inAdminArea?'teacher-shell':'') ?>">
<a class="skip-link" href="#main-content">رفتن به محتوای صفحه</a>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="<?= e(url('index.php')) ?>"><span class="brand-mark"><?=school_brand_icon()?></span><span><?=e($schoolBrandTitle)?></span></a>
        <?php if ($navUser): ?>
            <div class="user-menu"><span><?= e(full_name($navUser) ?: $navUser['username']) ?></span><span class="role-chip"><?= e($navUser['role'] === 'admin' ? 'مدیر سامانه' : ($navUser['role']==='student' ? 'دانش‌آموز' : (($navUser['custom_position_title'] ?? '') ?: (($navUser['position_title'] ?? '') ?: 'پرسنل')))) ?></span><form method="post" action="<?= e(url('logout.php')) ?>" class="inline-form"><?= csrf_field() ?><button class="logout-link" type="submit">خروج</button></form></div>
        <?php endif; ?>
    </div>
</header>
<?php if ($navUser): ?>
<nav class="main-nav <?= $isStudentView ? 'student-main-nav' : ($showAdminNavigation ? 'admin-main-nav' : '') ?>" aria-label="فهرست اصلی">
    <div class="nav-inner">
        <a href="<?= e(url('index.php')) ?>"<?= $isStudentView && $studentCurrentPage === 'index.php' ? ' aria-current="page"' : '' ?>>داشبورد</a>
        <?php if ($showAdminNavigation): ?>
            <?php foreach($adminMenuGroups as $menuTitle=>$menuLinks): ?>
            <?php $activeGroup=false; foreach($menuLinks as $menuItem){if(basename($menuItem[0])===$adminNavPage){$activeGroup=true;break;}} ?>
            <details name="admin-main-menu" class="admin-nav-group" <?= $activeGroup?'data-current="true"':'' ?>>
                <summary><?= e($menuTitle) ?> <span aria-hidden="true">⌄</span></summary>
                <div class="admin-nav-links">
                    <?php foreach($menuLinks as [$menuHref,$menuLabel]): ?>
                    <a href="<?=e(url($menuHref))?>" <?= basename($menuHref)===$adminNavPage?'aria-current="page"':'' ?>><?=e($menuLabel)?></a>
                    <?php endforeach; ?>
                </div>
            </details>
            <?php endforeach; ?>
        <?php elseif ($navUser['role'] === 'student'): ?>
            <?php if ($studentFinanceEnabled): ?><a href="<?=e(url('student/finance.php'))?>" <?= $studentCurrentPage==='finance.php'?'aria-current="page"':'' ?>>وضعیت مالی من</a><?php endif; ?>
            <a href="<?= e(url('student/subjects.php')) ?>"<?= $studentCurrentPage === 'subjects.php' ? ' aria-current="page"' : '' ?>>درس‌های من</a>
            <a href="<?= e(url('student/schedule.php')) ?>"<?= $studentCurrentPage === 'schedule.php' ? ' aria-current="page"' : '' ?>>برنامه هفتگی</a>
            <a href="<?= e(url('student/attendance.php')) ?>"<?= $studentCurrentPage === 'attendance.php' ? ' aria-current="page"' : '' ?>>حضور و غیاب من</a>
            <a href="<?= e(url('student/password.php')) ?>"<?= $studentCurrentPage === 'password.php' ? ' aria-current="page"' : '' ?>>حساب من</a>
            <a href="<?= e(url('student/assessments.php')) ?>"<?= $studentCurrentPage === 'assessments.php' ? ' aria-current="page"' : '' ?>>آزمون‌ها و ارزشیابی‌ها</a>
            <a href="<?= e(url('student/grades.php')) ?>"<?= $studentCurrentPage === 'grades.php' ? ' aria-current="page"' : '' ?>>نمرات من</a>
            <a href="<?= e(url('student/discipline.php')) ?>"<?= $studentCurrentPage === 'discipline.php' ? ' aria-current="page"' : '' ?>>انضباط من</a>
            <a href="<?= e(url('student/guardian_contact.php')) ?>"<?= $studentCurrentPage === 'guardian_contact.php' ? ' aria-current="page"' : '' ?>>اطلاعات ولی</a>
        <?php elseif ($navUser['role'] === 'teacher'): ?>
            <?php if (admin_can_access($pdo,$navUser,'admin/students.php')): ?><a href="<?=e(url('admin/students.php'))?>">امور اجرایی</a><?php else: ?>
            <?php foreach(admin_permission_catalog() as $adminKey=>$catalogItem): if(admin_can_permission($pdo,$navUser,$adminKey)): ?><a href="<?=e(url('admin/'.$catalogItem[1][0]))?>">امور اجرایی</a><?php break; endif; endforeach; ?>
            <?php endif; ?>
            <a href="<?= e(url('teacher/index.php')) ?>" <?= in_array($teacherCurrentPage,['index.php','attendance.php'],true) ? 'aria-current="page"' : '' ?>>برنامه هفتگی من</a>
            <a href="<?=e(url('teacher/password.php'))?>" <?= $teacherCurrentPage === 'password.php' ? 'aria-current="page"' : '' ?>>تغییر رمز</a>
            <a href="<?= e(url('teacher/workload.php')) ?>" <?= $teacherCurrentPage === 'workload.php' ? 'aria-current="page"' : '' ?>>ساعات تدریس هفتگی من</a>
            <a href="<?= e(url('teacher/personnel.php')) ?>" <?= $teacherCurrentPage === 'personnel.php' ? 'aria-current="page"' : '' ?>>حضور پرسنل و زیرمجموعه‌ها</a>
            <a href="<?= e(url('teacher/grades.php')) ?>" <?= $teacherCurrentPage === 'grades.php' ? 'aria-current="page"' : '' ?>>ثبت نمرات درسی</a>
            <a href="<?= e(url('teacher/discipline.php')) ?>" <?= $teacherCurrentPage === 'discipline.php' ? 'aria-current="page"' : '' ?>>ثبت موارد انضباطی</a>
        <?php endif; ?>
    </div>
</nav>
<?php endif; ?>
<?php // Render the teacher mobile navigation before the page body: weekly timetable pages can be lengthy. ?>
<?php if ($isTeacherView && !$inAdminArea): require __DIR__ . '/teacher_bottom_nav.php'; endif; ?>
<main id="main-content" class="container" tabindex="-1">
    <?php if (!$isStudentView): ?><div class="page-heading"><div><h1><?= e($pageTitle) ?></h1></div></div><?php endif; ?>
    <?php show_flash(); ?>
