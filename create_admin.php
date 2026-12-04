<?php
declare(strict_types=1);

if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    http_response_code(403);
    exit('ساخت مدیر اولیه فقط با HTTPS مجاز است.');
}
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/initial_admin.php';

$key = (string)($config['setup_key'] ?? '');
if (!initial_admin_setup_enabled($key)
    || $pdo->query("SELECT id FROM users WHERE role='admin' LIMIT 1")->fetchColumn() !== false) {
    http_response_code(403);
    exit('راه‌اندازی مدیر اولیه بسته است.');
}
$error = '';
if (is_post()) {
    verify_csrf();
    try {
        $input = $_POST;
        if (is_string($input['username'] ?? null)) {
            $input['username'] = normalize_digits($input['username']);
        }
        initial_admin_create($pdo, $key, $input);
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        set_flash('success', 'مدیر اولیه ساخته شد. کلید setup_key را خالی و فایل create_admin.php را حذف کنید؛ سپس وارد شوید.');
        redirect('login.php');
    } catch (PDOException $exception) {
        http_response_code(409);
        $error = 'ساخت مدیر انجام نشد. ساختار نصب و یکتایی نام کاربری را بررسی کنید.';
    } catch (RuntimeException $exception) {
        http_response_code(422);
        $error = $exception->getMessage();
    }
}
?>
<!doctype html>
<html lang="fa" dir="rtl"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>ساخت مدیر اولیه</title>
<link rel="stylesheet" href="<?=e(url('assets/css/app.css'))?>"></head>
<body class="login-page"><main class="login-card">
<h1>ساخت مدیر اولیه</h1>
<p>کلید تصادفی راه‌اندازی را از تنظیمات نصب بردارید. پس از ساخت مدیر، کلید را خالی و این فایل را حذف کنید.</p>
<?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif; ?>
<form method="post" autocomplete="off"><?=csrf_field()?>
<div class="field"><label for="setup-key">کلید راه‌اندازی</label><input id="setup-key" name="setup_key" type="password" required autocomplete="off"></div>
<div class="field"><label for="first-name">نام</label><input id="first-name" name="first_name" maxlength="100" required autocomplete="given-name"></div>
<div class="field"><label for="last-name">نام خانوادگی</label><input id="last-name" name="last_name" maxlength="100" required autocomplete="family-name"></div>
<div class="field"><label for="username">نام کاربری</label><input id="username" name="username" maxlength="80" required autocomplete="username"></div>
<div class="field"><label for="password">رمز عبور، ۱۰ تا ۷۲ بایت</label><input id="password" name="password" type="password" minlength="10" required autocomplete="new-password"></div>
<div class="field"><label for="confirm">تکرار رمز عبور</label><input id="confirm" name="password_confirm" type="password" minlength="10" required autocomplete="new-password"></div>
<button class="btn" type="submit">ساخت مدیر</button>
</form></main></body></html>
