<?php
/**
 * راهنمای فایل: logout.php
 * مسئولیت: کنترل و نمایش عملیات در پنل سامانه.
 * مسیر اجرا: صفحهٔ عمومی یا نقطهٔ ورود.
 * وابستگی‌های مستقیم: /includes/app.php.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/includes/app.php';
if (!is_post()) { http_response_code(405); header('Allow: POST'); exit('روش درخواست معتبر نیست.'); }
verify_csrf();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'=>time()-42000,'path'=>$params['path'],'domain'=>$params['domain'] ?? '',
        'secure'=>(bool)$params['secure'],'httponly'=>(bool)$params['httponly'],
        'samesite'=>$params['samesite'] ?? 'Lax'
    ]);
}
session_destroy();
redirect('login.php');
