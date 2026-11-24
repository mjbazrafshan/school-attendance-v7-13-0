<?php
/**
 * راهنمای فایل: admin/student_login_settings.php
 * مسئولیت: فعال/غیرفعال‌سازی تنظیمات ورود پیامکی، منحصر به مدیر اصلی.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/student_login_otp_service.php.
 * جدول‌های اشاره‌شده در SQL این فایل: student_login_settings.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require __DIR__.'/../includes/student_login_otp_service.php';
require_real_admin();
$pageTitle='تنظیمات ورود پیامکی دانش‌آموزان';
if (is_post()) {
    verify_csrf();
    $enabled=($_POST['otp_login_enabled']??'0')==='1'?1:0;
    if ($enabled && (strlen((string)($config['registration_otp_pepper']??''))<32 ||
        strlen((string)($config['limosms_api_key']??''))<16 || (int)($config['limosms_otp_id']??0)<1)) {
        set_flash('error','ابتدا کلیدهای سرویس پیامک و کلید امن OTP را در config/config.php تنظیم کنید.');
    } else {
        $pdo->prepare('UPDATE student_login_settings SET otp_login_enabled=? WHERE id=1')->execute([$enabled]);
        set_flash('success', $enabled?'ورود با کد پیامکی برای دانش‌آموزان فعال شد.':'ورود پیامکی دانش‌آموزان غیرفعال شد.');
    }
    redirect('admin/student_login_settings.php');
}
$enabled=(int)$pdo->query('SELECT otp_login_enabled FROM student_login_settings WHERE id=1')->fetchColumn()===1;
require __DIR__.'/../includes/header.php';
?>
<section class="card" style="max-width:720px;margin:auto">
<h2>ورود با رمز یک‌بارمصرف چهاررقمی</h2>
<p class="help-text">این قابلیت <strong>فقط برای دانش‌آموزان</strong> است. ورود مدیر و دبیر همچنان با رمز عبور انجام می‌شود. کد برای موبایل اصلی تأییدشده دانش‌آموز ارسال می‌شود، آن هم فقط اگر موبایل ولی نیز پیش‌تر تأیید شده باشد و رمز اولیه حساب قبلاً تغییر کرده باشد.</p>
<form method="post"><?=csrf_field()?><div class="field full"><label for="otp_login_enabled">وضعیت ورود پیامکی</label><select name="otp_login_enabled" id="otp_login_enabled"><option value="0" <?=$enabled?'':'selected'?>>غیرفعال</option><option value="1" <?=$enabled?'selected':''?>>فعال</option></select></div>
<div class="alert alert-warning">کد چهاررقمی نسبت به رمز شش‌رقمی قدرت کمتری دارد؛ برای جبران، فقط ۳ تلاش برای هر کد، اعتبار ۳ دقیقه و محدودیت ارسال اعمال می‌شود. شماره باید قبلاً تأیید شده باشد.</div>
<div class="actions"><button type="submit" class="btn">ذخیره تنظیمات</button></div></form>
</section>
<?php require __DIR__.'/../includes/footer.php'; ?>
