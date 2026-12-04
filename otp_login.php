<?php
/**
 * راهنمای فایل: otp_login.php
 * مسئولیت: کنترل و نمایش عملیات در پنل سامانه.
 * مسیر اجرا: صفحهٔ عمومی یا نقطهٔ ورود.
 * وابستگی‌های مستقیم: /includes/app.php, /includes/student_login_otp_service.php.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/includes/app.php';
require __DIR__.'/includes/student_login_otp_service.php';
require_once __DIR__.'/includes/login_history.php';
if (current_user()) redirect('index.php');
if (PHP_SAPI!=='cli' && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off')) { http_response_code(403);exit('ورود پیامکی فقط از طریق HTTPS امکان‌پذیر است.'); }
header('Referrer-Policy: no-referrer');
$enabled=student_otp_login_enabled($pdo,$config);
$error=''; $info='';
if ($enabled && is_post()) {
    verify_csrf();
    $action=post_string('action',15);
    try {
        if ($action==='request') {
            $username=normalize_digits(post_string('username',80));
            if ($username!=='' && strlen($username)<=80) student_otp_login_request($pdo,$config,$username);
            $info='در صورت معتبر بودن حساب و امکان ارسال، کد پیامکی ارسال شده است. اگر پیامک نرسید، از ورود با رمز عبور استفاده کنید.';
        } elseif ($action==='verify') {
            $code=normalize_digits(post_string('otp',4));
            $result=student_otp_login_verify($pdo,$config,$code);
            if ($result) {
                session_regenerate_id(true);
                $_SESSION['_csrf']=bin2hex(random_bytes(32));
                $_SESSION['user_id']=$result['user_id'];
                    $_SESSION['_security_generation']=security_current_generation($pdo);
                $_SESSION['_student_auth_version']=$result['auth_version'];
                $_SESSION['_auth_since']=$_SESSION['_last_seen']=time();
                login_history_record($pdo,(int)$result['user_id'],'student','student_otp');
                redirect('student/index.php');
            }
            $error='کد معتبر نیست یا اعتبار آن پایان یافته است. در صورت نیاز از ابتدا درخواست بدهید.';
        }
    } catch (Throwable $ex) {
        error_log('Student OTP login error: '.get_class($ex));
        $error='امکان بررسی درخواست در حال حاضر وجود ندارد. لطفاً دوباره تلاش کنید.';
    }
}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><title>ورود پیامکی | <?=e(school_brand_title($pdo))?></title><link rel="stylesheet" href="<?=e(url('assets/css/app.css?v='.rawurlencode(APP_VERSION)))?>"></head><body class="registration-page"><main class="registration-wrap"><header class="registration-header"><div class="brand-mark" aria-hidden="true"><?=school_brand_icon()?></div><div><h1>ورود دانش‌آموز با پیامک</h1><p>کد چهاررقمی · اعتبار سه دقیقه</p></div></header><section class="registration-card">
<?php if (!$enabled): ?><div class="alert alert-warning">ورود پیامکی توسط مدیر فعال نشده است.</div><?php endif; ?>
<?php if ($info): ?><div class="alert alert-info" role="status"><?=e($info)?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif; ?>
<?php if ($enabled): ?>
<form method="post" class="registration-compact-form"><?=csrf_field()?><input type="hidden" name="action" value="request"><div class="field full"><label for="username">نام کاربری دانش‌آموز</label><input id="username" name="username" autocomplete="username" required maxlength="80" placeholder="stu_123"></div><button type="submit" class="btn registration-primary">ارسال کد ورود</button></form>
<?php if (isset($_SESSION['_student_login_otp'])): ?><form method="post" class="registration-compact-form"><?=csrf_field()?><input type="hidden" name="action" value="verify"><div class="field full"><label for="otp">کد چهاررقمی پیامک</label><input id="otp" name="otp" inputmode="numeric" maxlength="4" pattern="[0-9۰-۹٠-٩]{4}" autocomplete="one-time-code" required></div><button type="submit" class="btn registration-primary">ورود به پنل</button><p class="student-tiny-hint">اگر کد اشتباه باشد، فقط سه تلاش مجاز است.</p></form><?php endif; ?>
<?php endif; ?>
<div class="registration-return"><a href="<?=e(url('login.php'))?>">ورود با رمز عبور</a></div></section></main></body></html>
