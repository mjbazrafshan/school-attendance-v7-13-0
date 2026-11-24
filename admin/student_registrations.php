<?php
/**
 * راهنمای فایل: admin/student_registrations.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/student_registration_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, grades, majors, school_classes, student_accounts, student_contact_profiles, student_registration_requests, students.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_admin();
$pageTitle='گزارش ثبت‌نام دانش‌آموزان';
$summary=$pdo->query("SELECT
  (SELECT COUNT(*) FROM students s JOIN school_classes c ON c.id=s.class_id JOIN academic_years ay ON ay.id=c.academic_year_id AND ay.is_current=1 WHERE s.active=1 AND c.active=1) AS students_current,
  (SELECT COUNT(*) FROM student_accounts) AS accounts_all,
  (SELECT COUNT(*) FROM student_accounts WHERE provisioning_source='self_registration') AS accounts_self,
  (SELECT COUNT(*) FROM student_registration_requests WHERE status='identified' AND expires_at>NOW()) AS identified,
  (SELECT COUNT(*) FROM student_registration_requests WHERE status='otp_sent' AND expires_at>NOW()) AS otp_sent,
  (SELECT COUNT(*) FROM student_registration_requests WHERE status='verified' AND expires_at>NOW()) AS verified,
  (SELECT COUNT(*) FROM student_registration_requests WHERE status='completed') AS completed,
  (SELECT COUNT(*) FROM student_contact_profiles WHERE guardian_mobile_verified_at IS NOT NULL) AS verified_guardians,
  (SELECT COUNT(*) FROM student_accounts sa LEFT JOIN student_contact_profiles cp ON cp.student_id=sa.student_id WHERE cp.guardian_mobile_verified_at IS NULL) AS missing_guardians")->fetch();
$rows=$pdo->query("SELECT r.id,r.status,r.mobile,r.mobile_owner,r.created_at,r.updated_at,r.expires_at,r.verified_at,r.completed_at,cp.mobile AS contact_mobile,cp.guardian_name,cp.guardian_phone,cp.guardian_mobile_verified_at,cp.emergency_phone,
 s.student_code,s.first_name,s.last_name,c.name AS class_name,g.name AS grade_name,m.title AS major_title
 FROM student_registration_requests r JOIN students s ON s.id=r.student_id
 LEFT JOIN student_contact_profiles cp ON cp.student_id=s.id
 LEFT JOIN school_classes c ON c.id=s.class_id LEFT JOIN grades g ON g.id=c.grade_id LEFT JOIN majors m ON m.id=c.major_id
 ORDER BY r.updated_at DESC,r.id DESC LIMIT 150")->fetchAll();
require_once __DIR__.'/../includes/student_registration_helpers.php';
$allNational=$pdo->query("SELECT s.id,s.national_code,c.grade_id,c.major_id,ay.is_current, s.active FROM students s LEFT JOIN school_classes c ON c.id=s.class_id LEFT JOIN academic_years ay ON ay.id=c.academic_year_id")->fetchAll();
$nationalTotals=[];$invalidCodes=0;$missingCodes=0;
foreach($allNational as $item) {
    $code=trim((string)($item['national_code']??''));
    if($code==='') { $missingCodes++;continue; }
    $normalized=registration_national_code($code);
    if($normalized===null) { $invalidCodes++;continue; }
    $nationalTotals[$normalized]=($nationalTotals[$normalized]??0)+1;
}
$duplicateCodes=count(array_filter($nationalTotals,static fn($n)=>$n>1));
$contactDupRows=$pdo->query("SELECT s.id,s.first_name,s.last_name,c.name AS class_name,g.name AS grade_name,m.title AS major_title,
 cp.mobile,cp.guardian_phone FROM student_contact_profiles cp
 JOIN students s ON s.id=cp.student_id
 LEFT JOIN school_classes c ON c.id=s.class_id LEFT JOIN grades g ON g.id=c.grade_id LEFT JOIN majors m ON m.id=c.major_id
 WHERE cp.guardian_phone IS NOT NULL AND cp.guardian_phone<>''")->fetchAll();
$duplicatePhones=array_values(array_filter($contactDupRows,static function(array $row): bool {
    $student=registration_mobile((string)$row['mobile']);
    $guardian=registration_mobile((string)$row['guardian_phone']);
    return $student!==null && $guardian!==null && hash_equals($student,$guardian);
}));
$legacyPrimaryGuardianCount=(int)$pdo->query("SELECT COUNT(*) FROM student_contact_profiles WHERE mobile_owner='guardian'")->fetchColumn();
$statusNames=['identified'=>'شناسایی اولیه','otp_sent'=>'پیامک درخواست‌شده','verified'=>'موبایل تأییدشده','completed'=>'حساب ساخته‌شده'];
require __DIR__.'/../includes/header.php';
?>
<?php if (admin_can_access($pdo, current_user(), 'admin/registration_participation.php')): ?>
<section class="card"><h2>گزارش مشارکت کلاس‌ها</h2><p class="help-text">درصد فعال‌سازی پنل را برای هر پایه، رشته و گروه، از بیشترین تا کمترین مشاهده کنید.</p><a class="btn" href="<?=e(url('admin/registration_participation.php'))?>">مشاهده رتبه‌بندی مشارکت کلاس‌ها</a></section>
<?php endif; ?>
<section class="card"><h2>وضعیت ثبت‌نام دانش‌آموزان</h2><p class="help-text">در نسخه ۷.۲ حساب‌ها پس از تطبیق کد ملی، پایه، رشته، تأیید شماره و تعیین رمز به‌صورت خودکار ساخته می‌شوند. پیامک، مالکیت قانونی پرونده را اثبات نمی‌کند؛ موارد مشکوک را با مسئول مدرسه بررسی کنید.</p>
<div class="report-summary">
<div class="summary-pill">کد ملی خالی <strong><?=number_format($missingCodes)?></strong></div>
<div class="summary-pill">کد ملی نامعتبر <strong><?=number_format($invalidCodes)?></strong></div>
<div class="summary-pill">کد ملی تکراری <strong><?=number_format($duplicateCodes)?></strong></div>
<div class="summary-pill">شماره مشترک دانش‌آموز و ولی <strong><?=persian_digits((string)count($duplicatePhones))?></strong></div>
<div class="summary-pill">شماره اولیه ثبت‌شده به نام ولی <strong><?=persian_digits((string)$legacyPrimaryGuardianCount)?></strong></div>
<?php foreach(['students_current'=>'دانش‌آموزان سال جاری','accounts_all'=>'کل حساب‌ها','accounts_self'=>'خودثبت‌نام','identified'=>'آغازشده','otp_sent'=>'در انتظار کد','verified'=>'در انتظار تکمیل','completed'=>'تکمیل‌شده','verified_guardians'=>'موبایل ولی تأییدشده','missing_guardians'=>'حساب‌های نیازمند تأیید ولی'] as $key=>$label): ?>
<div class="summary-pill"><?=e($label)?> <strong><?=number_format((int)($summary[$key]??0))?></strong></div>
<?php endforeach;?></div><p class="help-text">دانش‌آموزان دارای کد ملی خالی، نامعتبر یا تکراری نمی‌توانند ثبت‌نام خودکار انجام دهند. این موارد را از بخش مدیریت دانش‌آموزان اصلاح کنید.</p></section>
<?php if ($legacyPrimaryGuardianCount): ?><section class="card"><div class="alert alert-warning">در <?=persian_digits((string)$legacyPrimaryGuardianCount)?> پرونده قدیمی، شماره مرحله اول به نام ولی ثبت شده است. برای فعال‌سازی ورود پیامکی لازم است شماره خود دانش‌آموز به‌صورت مستقل تأیید شود. اطلاعات این پرونده‌ها به‌طور خودکار تغییر نمی‌کند.</div></section><?php endif; ?>
<?php if ($duplicatePhones): ?>
<section class="card"><h2>پرونده‌های نیازمند اصلاح موبایل</h2>
<p class="help-text">شماره موبایل دانش‌آموز و ولی در این پرونده‌ها یکی است. اطلاعات پاک نمی‌شوند؛ دانش‌آموز باید شماره متفاوت ولی را تأیید کند. ورود پیامکی تا تکمیل اصلاح مجاز نیست.</p>
<div class="table-wrap"><table><thead><tr><th>دانش‌آموز</th><th>کلاس</th><th>شماره مشترک</th></tr></thead><tbody>
<?php foreach (array_slice($duplicatePhones,0,100) as $dup): ?>
<tr><td><?=e(full_name($dup))?></td><td><?=e(school_class_label($dup))?></td><td><?=e(registration_mask_mobile((string)$dup['mobile']))?></td></tr>
<?php endforeach; ?></tbody></table></div>
</section><?php endif; ?>
<section class="card"><h2>آخرین درخواست‌ها</h2><div class="table-wrap"><table><thead><tr><th>دانش‌آموز</th><th>کلاس</th><th>وضعیت</th><th>شماره تأییدشده یا در حال تأیید</th><th>اطلاعات تماس تکمیلی (فقط مدیر)</th><th>زمان</th></tr></thead><tbody>
<?php foreach($rows as $r): ?>
<tr><td><?=e(full_name($r))?><div class="help-text"><?=e($r['student_code'])?></div></td>
<td><?=e(school_class_label($r))?></td>
<td><span class="badge <?= $r['status']==='completed'?'success':'warning' ?>"><?=e($r['status']!=='completed' && strtotime((string)$r['expires_at'])<=time()?'منقضی‌شده':($statusNames[$r['status']]??$r['status']))?></span></td>
<td><?= $r['mobile'] ? e(substr($r['mobile'],0,4).'•••'.substr($r['mobile'],-3)) : '—' ?><?= $r['verified_at']?' / تأیید شده':'' ?></td>
<td><strong dir="ltr"><?=e($r['contact_mobile']??'—')?></strong><div class="help-text">ولی: <?=e($r['guardian_name']??'—')?> <?=!empty($r['guardian_mobile_verified_at'])?'✓ تأییدشده':'— تأییدنشده'?> | موبایل ولی: <?=e($r['guardian_phone']??'—')?> | اضطراری: <?=e($r['emergency_phone']??'—')?></div></td>
<td dir="ltr"><?=e($r['updated_at'])?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="6">هنوز درخواستی ثبت نشده است.</td></tr><?php endif; ?></tbody></table></div><p class="help-text">حداکثر ۱۵۰ درخواست اخیر نمایش داده می‌شود. این صفحه صرفاً برای مدیر سامانه در دسترس است. اطلاعات تماس را فقط برای امور آموزشی استفاده کنید.</p></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
