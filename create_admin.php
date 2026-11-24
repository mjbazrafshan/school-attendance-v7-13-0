<?php
/**
 * راهنمای فایل: create_admin.php
 * مسئولیت: کنترل و نمایش عملیات در پنل سامانه.
 * مسیر اجرا: صفحهٔ عمومی یا نقطهٔ ورود.
 * وابستگی‌های مستقیم: /includes/app.php.
 * جدول‌های اشاره‌شده در SQL این فایل: users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/includes/app.php';
$count = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
if ($count > 0) redirect('login.php');
$setupKey = (string)($config['setup_key'] ?? '');
if (strlen($setupKey)<24) {
    http_response_code(403);
    exit('پیش از ساخت مدیر اولیه، کلید setup_key با حداقل ۲۴ نویسه را در config/config.php تنظیم کنید. پس از نصب فایل create_admin.php را حذف کنید.');
}
$error = '';
if (is_post()) {
    verify_csrf();
    if (!isset($_POST['setup_key']) || !is_string($_POST['setup_key']) || !hash_equals($setupKey,$_POST['setup_key'])) {
        http_response_code(403);exit('کلید راه‌اندازی معتبر نیست.');
    }
    $first = post_string('first_name', 100);
    $last = post_string('last_name', 100);
    $username = post_string('username', 80);
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['password_confirm'] ?? '');
    if ($first === '' || $last === '' || $username === '' || strlen($password) < 10) {
        $error = 'تمام فیلدها را وارد کنید و رمز عبور حداقل ۱۰ نویسه باشد.';
    } elseif ($password !== $confirm) {
        $error = 'تکرار رمز عبور یکسان نیست.';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO users (username,password_hash,role,first_name,last_name,active) VALUES (?,?, 'admin',?,?,1)");
            $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $first, $last]);
            set_flash('success', 'حساب مدیر ساخته شد. اکنون وارد سامانه شوید و فایل create_admin.php را از سرور حذف کنید.');
            redirect('login.php');
        } catch (Throwable $e) { $error = db_error_message($e); }
    }
}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ساخت حساب مدیر</title><link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>"></head><body class="login-page"><div class="login-card"><div class="login-identity"><div class="brand-mark" aria-hidden="true"><?=school_brand_icon()?></div><h1>ساخت حساب مدیر</h1></div><p>این صفحه فقط تا زمانی فعال است که حساب مدیر در دیتابیس وجود نداشته باشد.</p><?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?><form method="post"><?= csrf_field() ?><div class="form-grid"><div class="field full"><label>کلید راه‌اندازی از فایل تنظیمات</label><input type="password" name="setup_key" required autocomplete="off"></div><div class="field"><label>نام</label><input name="first_name" required></div><div class="field"><label>نام خانوادگی</label><input name="last_name" required></div><div class="field"><label>نام کاربری</label><input name="username" autocomplete="username" required></div><div class="field"><label>رمز عبور (حداقل ۱۰ نویسه)</label><input type="password" name="password" autocomplete="new-password" minlength="10" required></div><div class="field"><label>تکرار رمز عبور</label><input type="password" name="password_confirm" autocomplete="new-password" minlength="10" required></div></div><div class="actions"><button class="btn" type="submit">ساخت حساب مدیر</button></div></form></div></body></html>
