<?php
/**
 * راهنمای فایل: login.php
 * مسئولیت: فرم ورود و کپچا، اعتبارسنجی رمز و هدایت به نقش مربوط.
 * مسیر اجرا: صفحهٔ عمومی یا نقطهٔ ورود.
 * وابستگی‌های مستقیم: /includes/app.php, /includes/auth_security.php, /includes/login_captcha.php, /includes/panel_activation.php.
 * جدول‌های اشاره‌شده در SQL این فایل: student_accounts, student_login_settings, students, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/auth_security.php';
require_once __DIR__ . '/includes/login_history.php';
require __DIR__ . '/includes/login_captcha.php';
require_once __DIR__.'/includes/panel_activation.php';
if (current_user()) redirect('index.php');
$error = '';
$flash = $_SESSION['_flash'] ?? null; unset($_SESSION['_flash']);
// Show the initial setup advice only when the application has no admin at all.
$adminMissing=((int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn()===0);
$profile=school_profile($pdo);
$schoolBrandTitle=school_brand_title($pdo);
if (!isset($_SESSION['_login_captcha']) || !is_array($_SESSION['_login_captcha']) || (int)($_SESSION['_login_captcha']['expires']??0)<time()) {
    login_captcha_issue($_SESSION);
}
if (is_post()) {
    verify_csrf();
    $username = normalize_digits(post_string('username', 80));
    $password = is_string($_POST['password']??null) ? $_POST['password'] : ''; 
    $keys=login_rate_keys($username,(string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    $captchaOK=login_captcha_check($_SESSION,post_string('captcha',8));
    if (!login_rate_check($pdo,$keys)) {
        $error='تلاش‌های ورود بیش از حد مجاز بوده است. ۱۵ دقیقه بعد دوباره تلاش کنید.';
    } elseif (!$captchaOK) {
        login_rate_failure($pdo,$keys);
        $error='پاسخ کد امنیتی صحیح نیست. دوباره تلاش کنید.';
    } else {
        $stmt = $pdo->prepare('SELECT u.id,u.username,u.password_hash,u.role,u.active,
            sa.student_id,sa.auth_version,st.active AS student_active,COALESCE(pps.auth_version,1) AS staff_auth_version FROM users u
            LEFT JOIN personnel_password_state pps ON pps.user_id=u.id
            LEFT JOIN student_accounts sa ON sa.user_id=u.id
            LEFT JOIN students st ON st.id=sa.student_id
            WHERE u.username=? LIMIT 1');
        $stmt->execute([$username]);
        $record = $stmt->fetch();
        if ($record && (int)$record['active'] === 1
            && in_array($record['role'], ['admin','teacher','student'], true)
            && ($record['role']!=='student' || ((int)($record['student_id']??0)>0 && (int)($record['student_active']??0)===1))
            && password_verify($password, $record['password_hash'])) {
            login_rate_clear($pdo,$keys);
            unset($_SESSION['_login_captcha']);
            session_regenerate_id(true);
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
            $_SESSION['user_id'] = (int)$record['id'];
                    $_SESSION['_security_generation']=security_current_generation($pdo);
            if($record['role']==='student') $_SESSION['_student_auth_version']=(int)$record['auth_version'];
            if($record['role']==='teacher') $_SESSION['_staff_auth_version']=(int)$record['staff_auth_version'];
            $_SESSION['_auth_since'] = $_SESSION['_last_seen'] = time();
            login_history_record($pdo,(int)$record['id'],(string)$record['role'],'password');
            redirect('index.php');
        }
        login_rate_failure($pdo,$keys);
        $error = 'نام کاربری یا رمز عبور صحیح نیست.';
    }
}
// Rotate the CAPTCHA after every failed attempt; old codes cannot be reused.
[$captchaA,$captchaB]=login_captcha_issue($_SESSION);
$studentSignupEnabled=panel_activation_enabled($pdo,$config,'student');
$staffSignupEnabled=panel_activation_enabled($pdo,$config,'staff');
$otpStudentEnabled=false;
try {
    $settings=$pdo->query('SELECT otp_login_enabled FROM student_login_settings WHERE id=1')->fetchColumn();
    $otpStudentEnabled=(int)$settings===1 && strlen((string)($config['registration_otp_pepper']??''))>=32
        && strlen((string)($config['limosms_api_key']??''))>=16;
} catch(Throwable $ignore) { /* Before migration, stay disabled. */ }
?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>ورود | <?=e($schoolBrandTitle)?></title>
<link rel="stylesheet" href="<?=e(url('assets/css/app.css?v='.rawurlencode(APP_VERSION)))?>"></head>
<body class="login-page login-modern"><main class="login-card" aria-labelledby="login-title">
<header class="login-intro"><div class="login-school-icon" aria-hidden="true"><?=school_brand_icon()?></div>
<div class="login-school-title"><?=e($profile['name'])?></div>
<h1 id="login-title">ورود به سامانه</h1><p>حضور و غیاب، برنامه هفتگی و نمرات</p></header>
<?php if ($flash && is_array($flash)): $flashType=in_array(($flash['type']??''),['success','error','warning','info'],true)?$flash['type']:'info'; ?><div class="alert alert-<?=e($flashType)?>"><?=e($flash['message']??'')?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif; ?>
<form method="post" class="login-form" autocomplete="on"><?=csrf_field()?>
<div class="field"><label for="username">نام کاربری</label><input id="username" name="username" maxlength="80" value="<?=e($username??'')?>" autocomplete="username" required autofocus placeholder="نام کاربری یا کد ملی"></div>
<div class="field"><label for="password">رمز عبور</label><input id="password" type="password" name="password" autocomplete="current-password" required placeholder="رمز عبور"></div>
<div class="field"><label for="captcha">کد امنیتی</label><div class="login-captcha-row"><div class="login-math" aria-label="حاصل جمع <?=e(persian_digits((string)$captchaA))?> و <?=e(persian_digits((string)$captchaB))?> را وارد کنید"><span><?=e(persian_digits((string)$captchaA))?></span><span aria-hidden="true">+</span><span><?=e(persian_digits((string)$captchaB))?></span><span aria-hidden="true">=</span><span aria-hidden="true">؟</span></div><input id="captcha" name="captcha" inputmode="numeric" pattern="[0-9۰-۹٠-٩]{1,2}" maxlength="2" autocomplete="off" required placeholder="پاسخ" aria-label="پاسخ کد امنیتی"></div></div>
<button class="btn login-submit" type="submit">ورود به پنل</button>
</form>
<div class="login-quick-actions">
<?php if ($otpStudentEnabled): ?><a class="login-text-link" href="<?=e(url('otp_login.php'))?>">ورود دانش‌آموز با کد پیامکی ۴ رقمی</a><?php endif; ?>
<?php if ($studentSignupEnabled): ?><a class="btn secondary login-register login-activate-student" href="<?=e(url('register.php'))?>">فعال سازی پنل دانش آموز</a><?php endif; ?>
<?php if ($staffSignupEnabled): ?><a class="btn login-register login-activate-staff" href="<?=e(url('staff_register.php'))?>">فعال سازی پنل همکار</a><?php endif; ?>
</div>
<?php if ($adminMissing): ?><p class="login-setup-note">هنوز حساب مدیر اولیه ساخته نشده است. برای راه‌اندازی، راهنمای README و مراحل ساخت مدیر را بررسی کنید.</p><?php endif; ?>
<?php if($profile['phone']!=='' || $profile['address']!==''): ?><p class="login-contact"><?php if($profile['phone']!==''): ?><?=e(persian_digits($profile['phone']))?><?php endif; ?><?php if($profile['phone']!==''&&$profile['address']!==''): ?> · <?php endif; ?><?=e($profile['address'])?></p><?php endif; ?>
</main><script src="<?=e(url('assets/js/persian-numerals.js?v='.rawurlencode(APP_VERSION)))?>" defer></script></body></html>
