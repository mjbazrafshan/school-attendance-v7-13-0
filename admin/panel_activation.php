<?php
/**
 * راهنمای فایل: admin/panel_activation.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/panel_activation.php.
 * جدول‌های اشاره‌شده در SQL این فایل: panel_activation_settings.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/panel_activation.php';
$actor=require_real_admin();
$pageTitle='تنظیمات فعال‌سازی پنل‌ها';
if(is_post()) {
    verify_csrf();
    $student=($_POST['student_enabled']??'')==='1'?1:0;
    $staff=($_POST['staff_enabled']??'')==='1'?1:0;
    if(($student||$staff) && !panel_sms_ready($config)) set_flash('error','ابتدا کلید API پیامک و کلید امن OTP را تنظیم کنید.');
    else {
        $pdo->prepare('UPDATE panel_activation_settings SET student_enabled=?,staff_enabled=?,updated_by=? WHERE id=1')->execute([$student,$staff,(int)$actor['id']]);
        set_flash('success','وضعیت فعال‌سازی پنل‌ها ذخیره شد.');
    }
    redirect('admin/panel_activation.php');
}
$flags=panel_activation_flags($pdo);$ready=panel_sms_ready($config);
require __DIR__.'/../includes/header.php';
?>
<section class="card" style="max-width:760px;margin:auto"><h2>فعال‌سازی پنل دانش‌آموز و همکار</h2>
<p class="help-text">نمایش دکمه‌های صفحه ورود و امکان ثبت‌نام عمومی هر گروه مستقل از دیگری کنترل می‌شود. غیرفعال‌کردن ثبت‌نام، حساب‌های ساخته‌شده را غیرفعال نمی‌کند.</p>
<form method="post"><?=csrf_field()?><div class="form-grid">
<div class="field full"><label for="student_enabled">فعال‌سازی پنل دانش‌آموز</label><select name="student_enabled" id="student_enabled"><option value="0" <?=!$flags['student']?'selected':''?>>غیرفعال</option><option value="1" <?=$flags['student']?'selected':''?>>فعال</option></select></div>
<div class="field full"><label for="staff_enabled">فعال‌سازی پنل همکار</label><select name="staff_enabled" id="staff_enabled"><option value="0" <?=!$flags['staff']?'selected':''?>>غیرفعال</option><option value="1" <?=$flags['staff']?'selected':''?>>فعال</option></select></div>
</div>
<?php if(!$ready):?><div class="alert alert-warning">سرویس پیامک یا کلید امن OTP هنوز آماده نیست. برای فعال‌شدن هر دو مسیر لازم است تنظیمات محرمانه در هاست درست باشند.</div><?php endif;?>

<div class="actions"><button class="btn" type="submit">ذخیره تنظیمات</button><a class="btn secondary" href="<?=e(url('admin/staff_registrations.php'))?>">درخواست‌های همکاران</a></div></form></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
