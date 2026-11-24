<?php
/**
 * راهنمای فایل: admin/readiness.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/schedule_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, attendance_policy_settings, attendance_sessions, grades, majors, personnel_profiles, school_classes, student_accounts, student_class_history, students, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_admin();
require __DIR__.'/../includes/schedule_helpers.php';
$pageTitle='وضعیت آمادگی بهره‌برداری';
$checks=[];
/**
 * تابع add_readiness: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $checks, $label, $passed, $detail (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/readiness.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function add_readiness(array &$checks,string $label,bool $passed,string $detail):void {
    $checks[]=['label'=>$label,'passed'=>$passed,'detail'=>$detail];
}
/**
 * تابع scalar_int: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $sql (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: int؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/readiness.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function scalar_int(PDO $pdo,string $sql):int { return (int)$pdo->query($sql)->fetchColumn(); }
$yearCount=scalar_int($pdo,'SELECT COUNT(*) FROM academic_years WHERE is_current=1');
add_readiness($checks,'سال تحصیلی جاری',$yearCount===1,"تعداد سال‌های جاری: $yearCount (باید دقیقاً ۱ باشد)");
$settingsCount=scalar_int($pdo,'SELECT COUNT(*) FROM attendance_policy_settings WHERE id=1');
add_readiness($checks,'تنظیمات حضور و غیاب',$settingsCount===1,'ردیف تنظیمات سیاست ثبت باید وجود داشته باشد.');
$legacy=scalar_int($pdo,'SELECT COUNT(*) FROM attendance_sessions WHERE schedule_id IS NULL');
add_readiness($checks,'جلسات قدیمی بدون شناسه زنگ',$legacy===0,"تعداد بررسی‌نشده: $legacy؛ سوابق حذف نشده‌اند و نیاز به تطبیق دستی دارند.");
$missingProfile=scalar_int($pdo,"SELECT COUNT(*) FROM users u LEFT JOIN personnel_profiles pp ON pp.user_id=u.id WHERE u.role='teacher' AND u.active=1 AND pp.user_id IS NULL");
add_readiness($checks,'پروفایل پرسنل فعال',$missingProfile===0,"حساب‌های فاقد پروفایل: $missingProfile");
$roomMissing=scalar_int($pdo,'SELECT COUNT(*) FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id WHERE ts.active=1 AND ta.active=1 AND ts.space_id IS NULL');
add_readiness($checks,'مکان زنگ‌های فعال',$roomMissing===0,"زنگ‌های فاقد مکان: $roomMissing");
$duplicateClassSubject=scalar_int($pdo,"SELECT COUNT(*) FROM (SELECT ta.class_id,ta.subject_id FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_year_id WHERE ta.active=1 AND ay.is_current=1 GROUP BY ta.class_id,ta.subject_id HAVING COUNT(*)>1) x");
add_readiness($checks,'تخصیص موازی یک درس به یک کلاس',$duplicateClassSubject===0,"کلاس/درس‌های دارای چند دبیر فعال: $duplicateClassSubject");
$duplicateSlot=scalar_int($pdo,"SELECT COUNT(*) FROM (SELECT ta.class_id,ts.weekday,ts.shift,ts.period_no FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_year_id WHERE ta.active=1 AND ts.active=1 AND ay.is_current=1 GROUP BY ta.class_id,ts.weekday,ts.shift,ts.period_no HAVING COUNT(*)>1) x");
add_readiness($checks,'تداخل هم‌زمان کلاس',$duplicateSlot===0,"اسلات‌های تکراری: $duplicateSlot");
$duplicateTeacher=scalar_int($pdo,"SELECT COUNT(*) FROM (SELECT members.staff_id,ts.weekday,ts.shift,ts.period_no FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id JOIN (SELECT id,teacher_user_id staff_id FROM teaching_assignments UNION ALL SELECT id,co_teacher_user_id staff_id FROM teaching_assignments WHERE co_teacher_user_id IS NOT NULL) members ON members.id=ta.id JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_year_id WHERE ta.active=1 AND ts.active=1 AND ay.is_current=1 GROUP BY members.staff_id,ts.weekday,ts.shift,ts.period_no HAVING COUNT(*)>1) x");
add_readiness($checks,'تداخل هم‌زمان دبیر',$duplicateTeacher===0,"اسلات‌های تکراری دبیر: $duplicateTeacher");
$duplicateRoom=scalar_int($pdo,"SELECT COUNT(*) FROM (SELECT ts.space_id,ts.weekday,ts.shift,ts.period_no FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_year_id WHERE ta.active=1 AND ts.active=1 AND ts.space_id IS NOT NULL AND ay.is_current=1 GROUP BY ts.space_id,ts.weekday,ts.shift,ts.period_no HAVING COUNT(*)>1) x");
add_readiness($checks,'تداخل هم‌زمان مکان',$duplicateRoom===0,"اسلات‌های تکراری مکان: $duplicateRoom");
$badMembership=scalar_int($pdo,'SELECT COUNT(*) FROM students st WHERE st.class_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM student_class_history h WHERE h.student_id=st.id AND h.class_id=st.class_id AND h.valid_until IS NULL)');
add_readiness($checks,'هماهنگی عضویت فعلی دانش‌آموز',$badMembership===0,"دانش‌آموزان دارای تاریخچه ناسازگار یا ناقص: $badMembership");
$multipleOpen=scalar_int($pdo,'SELECT COUNT(*) FROM (SELECT student_id FROM student_class_history WHERE valid_until IS NULL GROUP BY student_id HAVING COUNT(*)>1) x');
add_readiness($checks,'عضویت باز یکتای دانش‌آموز',$multipleOpen===0,"تعداد دانش‌آموز با چند عضویت باز: $multipleOpen");
$incomplete=[];
$q=$pdo->query("SELECT ta.id,sub.title,sub.weekly_hours,c.name class_name,g.name grade_name,m.title major_title,COUNT(ts.id) scheduled
    FROM teaching_assignments ta JOIN subjects sub ON sub.id=ta.subject_id
    JOIN school_classes c ON c.id=ta.class_id JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN academic_years ay ON ay.id=c.academic_year_id
    LEFT JOIN teaching_schedule ts ON ts.assignment_id=ta.id AND ts.active=1
    WHERE ta.active=1 AND ay.is_current=1 GROUP BY ta.id,sub.title,sub.weekly_hours,c.name,g.name,m.title");
foreach($q->fetchAll() as $r){
    $target=school_expected_bells((float)$r['weekly_hours']);
    if ($target!==null && (int)$r['scheduled']!==$target) $incomplete[]=school_class_label($r).' / '.$r['title'].' ('.(int)$r['scheduled'].' از '.$target.' زنگ)';
}
add_readiness($checks,'تطبیق تعداد زنگ با ساعت درسی',count($incomplete)===0,
    count($incomplete).' تخصیص کم‌زنگ یا بیش‌زنگ. '.implode('؛ ',array_slice($incomplete,0,4)));
add_readiness($checks,'اتصال امن HTTPS',(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'),
    'در صورت استفاده از Reverse Proxy، اتصال امن بین مرورگر و سرور و تنظیم HTTPS هاست باید جداگانه تأیید شود.');
add_readiness($checks,'نسخه PHP و درایور MySQL',PHP_VERSION_ID>=80100 && in_array('mysql',PDO::getAvailableDrivers(),true),
    'PHP '.PHP_VERSION.' · PDO drivers: '.implode(', ',PDO::getAvailableDrivers()));
$oldYearStudents=scalar_int($pdo,'SELECT COUNT(*) FROM students st JOIN school_classes c ON c.id=st.class_id JOIN academic_years ay ON ay.id=c.academic_year_id WHERE st.active=1 AND ay.is_current<>1');
add_readiness($checks,'دانش‌آموزان فعال در سال جاری',$oldYearStudents===0,"دانش‌آموزان فعال در کلاس سال‌های گذشته: $oldYearStudents؛ ارتقای سال تحصیلی نیازمند ثبت انتقال است.");
// V7 student account integrity and optional provisioning coverage.
$orphanStudentAccounts=scalar_int($pdo,"SELECT COUNT(*) FROM student_accounts sa
    LEFT JOIN users u ON u.id=sa.user_id LEFT JOIN students s ON s.id=sa.student_id
    WHERE u.id IS NULL OR s.id IS NULL OR u.role<>'student'");
add_readiness($checks,'ارتباط امن حساب‌های دانش‌آموزی',$orphanStudentAccounts===0,
    "حساب‌های دارای نقش/پیوند نامعتبر: $orphanStudentAccounts");
$unlinkedStudentUsers=scalar_int($pdo,"SELECT COUNT(*) FROM users u LEFT JOIN student_accounts sa ON sa.user_id=u.id
    WHERE u.role='student' AND sa.user_id IS NULL");
add_readiness($checks,'دانش‌آموز بدون پرونده متصل',$unlinkedStudentUsers===0,
    "حساب‌های بدون پرونده: $unlinkedStudentUsers؛ ورود این حساب‌ها مسدود است.");
$usernameMismatch=scalar_int($pdo,"SELECT COUNT(*) FROM student_accounts sa JOIN users u ON u.id=sa.user_id JOIN students s ON s.id=sa.student_id WHERE s.national_code IS NOT NULL AND u.username<>s.national_code");
add_readiness($checks,'هماهنگی نام کاربری دانش‌آموز با کد ملی',$usernameMismatch===0,"حساب‌های نیازمند تطبیق دستی: $usernameMismatch");
$invalidCoTeaching=scalar_int($pdo,"SELECT COUNT(*) FROM teaching_assignments ta JOIN subjects s ON s.id=ta.subject_id WHERE ta.co_teacher_user_id IS NOT NULL AND (s.is_workshop<>1 OR ta.co_teacher_user_id=ta.teacher_user_id)");
add_readiness($checks,'صحت تخصیص دو دبیر به درس کارگاهی',$invalidCoTeaching===0,"تخصیص‌های نامعتبر: $invalidCoTeaching");
$studentAccountCount=scalar_int($pdo,'SELECT COUNT(*) FROM student_accounts');
$activeStudentCount=scalar_int($pdo,'SELECT COUNT(*) FROM students WHERE active=1');
add_readiness($checks,'آمادگی حساب‌های دانش‌آموزی',$activeStudentCount===0 || $studentAccountCount>0,
    "دانش‌آموز فعال: $activeStudentCount · حساب ساخته‌شده: $studentAccountCount. اگر هنوز پنل را افتتاح نکرده‌اید، این هشدار طبیعی است.");
$bootstrapExists=is_file(__DIR__.'/../create_admin.php');
add_readiness($checks,'حذف فایل ساخت مدیر اولیه',!$bootstrapExists,$bootstrapExists?'فایل create_admin.php هنوز روی سرور وجود دارد؛ پس از ایجاد مدیر حتماً حذف شود.':'فایل راه‌اندازی از مسیر عمومی حذف شده است.');
$dbRestricted=($config['db_user']??'')!=='root' && (string)($config['db_pass']??'')!=='';
add_readiness($checks,'حساب اختصاصی دیتابیس',$dbRestricted,'برای بهره‌برداری از حساب دیتابیس با گذرواژه قوی و بدون دسترسی ساخت/حذف جدول استفاده شود.');

$readyCount=count(array_filter($checks,static fn($c)=>$c['passed']));
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>بازبینی قبل از افتتاح سامانه</h2>
<p class="help-text">این بررسی فقط خواندنی است و چیزی را تغییر نمی‌دهد. قبولی همه موارد به‌تنهایی جایگزین آزمایش مرورگر، بکاپ بازیابی‌شده و آزمون بار نیست. سوابق قدیمی ممکن است صحیح باشند ولی هنوز به زنگ جدید متصل نشده باشند.</p>
<div class="report-summary"><div class="summary-pill">کنترل‌های موفق <strong><?=number_format($readyCount)?> / <?=number_format(count($checks))?></strong></div><div class="summary-pill">نیازمند بررسی <strong><?=number_format(count($checks)-$readyCount)?></strong></div></div>
</section>
<section class="card"><div class="table-wrap"><table><thead><tr><th>کنترل</th><th>وضعیت</th><th>جزئیات</th></tr></thead><tbody>
<?php foreach($checks as $check): ?><tr>
<td><?=e($check['label'])?></td><td><span class="badge <?=$check['passed']?'success':'warning'?>"><?=$check['passed']?'مناسب':'نیاز به پیگیری'?></span></td><td><?=e($check['detail'])?></td>
</tr><?php endforeach; ?></tbody></table></div></section>
<section class="card"><h2>آزمون‌های الزامی قبل از بهره‌برداری</h2><ol style="padding-right:22px"><li>بکاپ را در دیتابیس آزمایشی بازیابی کنید.</li><li>ورود با حساب دانش‌آموز و مسدود بودن همه صفحات مدیر و دبیر، تغییر اجباری رمز و باطل شدن نشست پس از بازنشانی رمز را آزمایش کنید.</li><li>ورود مدیر و دبیر، محدودیت روز ثبت، و امکان مشاهده بدون ویرایش را تست کنید.</li><li>هم‌زمان با دو مرورگر یک جلسه را ثبت کنید و پیام جلوگیری از بازنویسی را بررسی کنید.</li><li>حضور دانش‌آموز، حضور پرسنل و تغییر آنها را در تاریخچه ممیزی کنترل کنید.</li><li>گزارش کلاس، خروجی CSV، انتقال دانش‌آموز و بازگشت بکاپ را تست کنید.</li></ol>
<div class="actions"><a class="btn secondary" href="<?=e(url('admin/missing_attendance.php'))?>">گزارش جلسات ناقص</a><a class="btn secondary" href="<?=e(url('admin/audit_log.php'))?>">تاریخچه تغییرات</a></div></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
