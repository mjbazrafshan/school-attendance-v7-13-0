<?php
/**
 * راهنمای فایل: staff_register.php
 * مسئولیت: فرم فعال‌سازی همکار، ارسال و تأیید پیامک و انتظار بررسی مدیر.
 * مسیر اجرا: صفحهٔ عمومی یا نقطهٔ ورود.
 * وابستگی‌های مستقیم: /includes/app.php, /includes/staff_registration_service.php.
 * جدول‌های اشاره‌شده در SQL این فایل: personnel_positions.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/includes/app.php';
require __DIR__.'/includes/staff_registration_service.php';
if (current_user()) redirect('index.php');
if (PHP_SAPI!=='cli' && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off')) {http_response_code(403);exit('فعال‌سازی همکار فقط از طریق HTTPS امکان‌پذیر است.');}
header('Referrer-Policy: no-referrer');
$ready=panel_activation_enabled($pdo,$config,'staff');
$error='';$old=[];
if ($ready && is_post()) {
    verify_csrf();$action=post_string('action',24);
    try {
        if($action==='start') {
            $old=$_POST;
            if(!staff_signup_fields($_POST)) $error='تمام فیلدها الزامی هستند. کد ملی، کد پرسنلی و شماره‌ها را بررسی کنید؛ شماره اضطراری باید متفاوت باشد.';
            elseif(staff_registration_begin($pdo,$config,$_POST)) {
                if(staff_registration_send($pdo,$config)) {set_flash('success','کد تأیید برای موبایل شما ارسال شد.');redirect('staff_register.php');}
                $error='درخواست پیامک پذیرفته نشد. کمی بعد از همین صفحه دوباره تلاش کنید.';
            } else $error='امکان ثبت این درخواست وجود ندارد. اگر قبلاً حسابی دارید وارد شوید یا با مدرسه هماهنگ کنید.';
        } elseif($action==='resend') {
            if(staff_registration_send($pdo,$config)) {set_flash('success','کد جدید درخواست شد.');redirect('staff_register.php');}
            $error='هنوز امکان ارسال مجدد فراهم نیست یا سرویس پیامکی در دسترس نیست.';
        } elseif($action==='verify') {
            if(staff_registration_verify($pdo,(string)$config['registration_otp_pepper'],post_string('otp',8))) redirect('staff_register.php');
            $error='کد نامعتبر است، منقضی شده یا تعداد تلاش‌ها تمام شده است.';
        } elseif($action==='finish') {
            $pw=is_string($_POST['password']??null)?$_POST['password']:'';
            $confirm=is_string($_POST['confirm_password']??null)?$_POST['confirm_password']:'';
            if(staff_registration_submit($pdo,$pw,$confirm)) redirect('staff_register.php');
            $error='رمز باید حداقل ۱۰ نویسه باشد و با تکرار آن یکسان باشد. لطفاً دوباره وارد کنید.';
        } elseif($action==='restart') {
            if(staff_registration_cancel_current($pdo)) {
                set_flash('success','درخواست ناتمام قبلی لغو شد. اکنون می‌توانید دوباره ثبت‌نام کنید.');
            } else {
                set_flash('warning','درخواست قبلی قابل لغو نیست یا مهلت آن به پایان رسیده است. در صورت نیاز از نو ثبت‌نام کنید.');
                unset($_SESSION['_staff_registration']);
            }
            redirect('staff_register.php');
        }
    } catch(Throwable $ex) {
        error_log('Staff sign-up: '.get_class($ex));
        $error='درخواست انجام نشد. اطلاعات را بررسی کنید یا با مدرسه تماس بگیرید.';
    }
}
$state=$ready?staff_registration_state($pdo):null;
$positions=$ready?$pdo->query('SELECT id,title FROM personnel_positions WHERE active=1 ORDER BY id')->fetchAll():[];
$profile=school_profile($pdo);
$step=!$state?1:($state['status']==='otp_sent'?2:($state['status']==='verified'?3:4));
$retry=($state && $state['otp_sent_at'])?max(0,90-(time()-strtotime((string)$state['otp_sent_at']))):0;
?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow">
<title>فعال‌سازی پنل همکار | <?=e($profile['name'])?></title>
<link rel="stylesheet" href="<?=e(url('assets/css/app.css?v='.rawurlencode(APP_VERSION)))?>">
<script src="<?=e(url('assets/js/registration.js?v=15.0'))?>" defer></script></head>
<body class="registration-page staff-activation-page"><main class="registration-wrap staff-activation-wrap">
<header class="registration-header"><div class="brand-mark" aria-hidden="true"><?=school_brand_icon()?></div><div><h1>فعال‌سازی پنل همکار</h1><p><?=e($profile['name'])?></p></div></header>
<div class="registration-steps" aria-label="مراحل فعال‌سازی">
<?php foreach([1=>'مشخصات',2=>'تأیید موبایل',3=>'رمز عبور'] as $i=>$label): ?><div class="registration-step <?=$step===$i?'active':($step>$i?'done':'')?>" <?=$step===$i?'aria-current="step"':''?>><span><?=e(persian_digits((string)$i))?></span><small><?=e($label)?></small></div><?php endforeach; ?></div>
<section class="registration-card staff-activation-card">
<?php show_flash();if($error):?><div role="alert" class="alert alert-error"><?=e($error)?></div><?php endif;?>
<?php if(!$ready): ?>
<h2>فعال‌سازی پنل همکار فعلاً غیرفعال است</h2><p class="help-text">این قابلیت باید توسط مدیر مدرسه فعال و سرویس پیامک تنظیم شود.</p>
<?php elseif($step===1): ?>
<h2>مشخصات همکار</h2><p class="help-text">تمام موارد الزامی است. اگر پیامک ثبت‌نام قبلی را وارد نکردید، با همان شماره موبایل پس از ۹۰ ثانیه می‌توانید درخواست تازه بدهید؛ درخواست نیمه‌تمام قبلی جایگزین می‌شود.</p>
<form method="post" autocomplete="on"><?=csrf_field()?><input type="hidden" name="action" value="start">
<div class="staff-activation-grid">
<div class="field"><label for="first_name">نام</label><input id="first_name" name="first_name" maxlength="100" required autocomplete="given-name" value="<?=e($old['first_name']??'')?>"></div>
<div class="field"><label for="last_name">نام خانوادگی</label><input id="last_name" name="last_name" maxlength="100" required autocomplete="family-name" value="<?=e($old['last_name']??'')?>"></div>
<div class="field"><label for="national_code">کد ملی</label><input id="national_code" name="national_code" inputmode="numeric" pattern="[0-9۰-۹٠-٩]{10}" maxlength="10" required value="<?=e($old['national_code']??'')?>"></div>
<div class="field"><label for="personnel_code">کد پرسنلی</label><input id="personnel_code" name="personnel_code" maxlength="60" required value="<?=e($old['personnel_code']??'')?>"></div>
<div class="field full"><label for="position_id">سمت</label><select id="position_id" name="position_id" required><option value="">انتخاب سمت</option><?php foreach($positions as $pos): ?><option value="<?=e($pos['id'])?>" <?=((string)($old['position_id']??'')===(string)$pos['id'])?'selected':''?>><?=e($pos['title'])?></option><?php endforeach;?></select></div>
<div class="field"><label for="mobile">شماره موبایل (برای تأیید)</label><input id="mobile" name="mobile" type="tel" inputmode="tel" maxlength="16" required placeholder="۰۹xxxxxxxxx" value="<?=e($old['mobile']??'')?>"></div>
<div class="field"><label for="emergency_mobile">شماره موبایل اضطراری</label><input id="emergency_mobile" name="emergency_mobile" type="tel" inputmode="tel" maxlength="16" required placeholder="۰۹xxxxxxxxx" value="<?=e($old['emergency_mobile']??'')?>"></div>
</div><p class="staff-activation-note">شماره اضطراری باید با شماره اصلی متفاوت باشد.</p>
<button type="submit" class="btn staff-primary-action">دریافت کد تأیید موبایل</button></form>
<?php elseif($step===2): ?>
<h2>تأیید موبایل</h2><p class="help-text">کد شش‌رقمی ارسال‌شده به <?=e(persian_digits(registration_mask_mobile((string)$state['mobile'])))?> را وارد کنید. اگر کد را دریافت نکردید یا منقضی شد، پس از پایان شمارش معکوس «ارسال مجدد کد» را بزنید.</p>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="verify"><div class="field"><label for="staff_otp">کد پیامکی</label><input id="staff_otp" name="otp" maxlength="6" inputmode="numeric" pattern="[0-9۰-۹٠-٩]{6}" autocomplete="one-time-code" required autofocus></div><button type="submit" class="btn staff-primary-action">تأیید و ادامه</button></form>
<div class="registration-resend-line" data-resend-timer data-remaining="<?=$retry?>"><span data-countdown-label aria-live="polite"></span><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="resend"><button type="submit" class="btn secondary" data-resend-button <?=$retry>0?'disabled':''?>>ارسال مجدد کد</button></form></div>
<?php elseif($step===3): ?>
<h2>انتخاب رمز ورود</h2><p class="help-text">شماره موبایل با موفقیت تأیید شد. پس از ثبت رمز، درخواست برای بررسی مدیر ارسال می‌شود.</p>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="finish">
<div class="field"><label for="staff_password">رمز عبور (حداقل ۱۰ نویسه)</label><input id="staff_password" name="password" type="password" minlength="10" maxlength="256" autocomplete="new-password" required></div>
<div class="field"><label for="staff_password_again">تکرار رمز عبور</label><input id="staff_password_again" name="confirm_password" type="password" minlength="10" maxlength="256" autocomplete="new-password" required></div>
<button type="submit" class="btn staff-primary-action">ثبت درخواست فعال‌سازی</button></form>
<?php else: ?>
<h2><?= $state['status']==='approved'?'حساب همکار فعال شد':($state['status']==='rejected'?'درخواست نیازمند پیگیری است':'در انتظار تأیید مدرسه')?></h2>
<p class="help-text"><?= $state['status']==='approved'?'اکنون می‌توانید با نام کاربری و رمزی که تعیین کرده‌اید وارد پنل شوید.':($state['status']==='rejected'?'برای اصلاح اطلاعات و ثبت درخواست مجدد با مدیر مدرسه هماهنگ کنید.':'موبایل شما تأیید شده و درخواست ثبت شده است. پس از تأیید مدیر، از صفحه ورود وارد شوید.')?></p>
<?php endif; ?>
<div class="staff-activation-footer"><a href="<?=e(url('login.php'))?>">بازگشت به ورود</a><?php if($state && in_array($state['status'],['otp_sent','verified'],true)):?><form method="post" onsubmit="return confirm('درخواست فعلی از ابتدا شروع شود؟')"><?=csrf_field()?><input type="hidden" name="action" value="restart"><button type="submit" class="registration-link">لغو درخواست ناتمام و شروع دوباره</button></form><?php endif;?></div>
</section></main></body></html>
