<?php
/**
 * راهنمای فایل: includes/app.php
 * مسئولیت: هستهٔ اتصال پایگاه داده، نشست امن، احراز هویت، اعتبارسنجی فرم و ابزارهای مشترک.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: /../config/config.php, /admin_permissions.php, /class_labels.php, /school_profile.php, /version.php.
 * جدول‌های اشاره‌شده در SQL این فایل: personnel_positions, personnel_profiles, student_accounts, students, the, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);

// The school operates on Iran local time; this keeps the default session date correct even on UTC-hosted servers.
date_default_timezone_set('Asia/Tehran');

$config = require __DIR__ . '/../config/config.php';
// نسخهٔ ۷.۱۰: در بازگردانی کامل دیتابیس، ورود درخواست‌های جدید تا پایان عملیات متوقف می‌شود.
// فایل وضعیت در پوشهٔ موقت سیستم و خارج از DocumentRoot قرار دارد.
$maintenanceFlag=sys_get_temp_dir().'/forsat_maintenance_'.substr(hash('sha256',realpath(__DIR__.'/..') ?: __DIR__.'/..'),0,20);
if (is_file($maintenanceFlag)) {
    $age=time()-(int)@filemtime($maintenanceFlag);
    if ($age >= 0 && $age < 900) {
        http_response_code(503);
        header('Retry-After: 120');
        header('Content-Type: text/html; charset=utf-8');
        exit('<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>نگهداری سامانه</title><body style="font-family:tahoma;text-align:center;padding:50px"><h2>سامانه موقتاً در حال بازیابی اطلاعات است</h2><p>لطفاً پس از پایان عملیات دوباره وارد شوید.</p></body></html>');
    }
    // اگر PHP در میانه کار متوقف شده باشد، پس از ۱۵ دقیقه قفل کهنه را نادیده می‌گیریم.
}
define('APP_BASE_URL', rtrim((string)($config['base_url'] ?? ''), '/'));
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/class_labels.php';
require_once __DIR__ . '/school_profile.php';
require_once __DIR__ . '/admin_permissions.php';

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (!headers_sent()) {
    header('Cache-Control: no-store, private, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    if ($isHttps) header('Strict-Transport-Security: max-age=31536000');
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
        'path' => APP_BASE_URL !== '' ? APP_BASE_URL . '/' : '/',
        'lifetime' => 0,
    ]);
    session_start();
}

try {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_name']);
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Use the same Iran local clock for SQL TIMESTAMP rendering and PHP date checks.
    $pdo->exec("SET time_zone = '+03:30'");
} catch (Throwable $e) {
    if (defined('APP_EXPORT_REQUEST')) throw $e;
    http_response_code(500);
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>خطای اتصال</title>';
    echo '<body style="font-family:tahoma;max-width:760px;margin:50px auto;line-height:2;padding:20px">';
    echo '<h2>اتصال به پایگاه داده برقرار نشد</h2><p>اطلاعات دیتابیس در فایل <code>config/config.php</code> را بررسی کنید و مطمئن شوید فایل <code>database/schema.sql</code> را در دیتابیس import کرده‌اید.</p>';
    echo '</body></html>';
    exit;
}

/**
 * تابع e: کدگذاری خروجی HTML برای جلوگیری از تزریق اسکریپت.
 * ورودی‌ها: $value (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * تابع url: ساخت نشانی داخل سامانه با درنظرگرفتن base_url.
 * ورودی‌ها: $path (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function url(string $path = ''): string
{
    if ($path === '') return APP_BASE_URL !== '' ? APP_BASE_URL . '/' : '/';
    return APP_BASE_URL . '/' . ltrim($path, '/');
}

/**
 * تابع redirect: ارسال پاسخ تغییر مسیر و توقف اجرای اسکریپت.
 * ورودی‌ها: $path (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: never؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function redirect(string $path): never
{
    header('Location: ' . (preg_match('~^https?://~i', $path) ? $path : url($path)));
    exit;
}

/**
 * تابع is_post: بررسی پیش‌شرط و اعلام نتیجه یا پرتاب استثنا هنگام نامعتبر بودن ورودی.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/**
 * تابع csrf_token: تولید و ذخیرهٔ توکن تصادفی برای نشست.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['_csrf'];
}

/**
 * تابع csrf_field: ساخت فیلد مخفی فرم برای ارسال توکن امنیتی.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/**
 * تابع verify_csrf: مقایسهٔ امن توکن درخواست با توکن نشست برای جلوگیری از CSRF.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function verify_csrf(): void
{
    $posted = $_POST['_csrf'] ?? '';
    if (!is_string($posted) || $posted === '' || !hash_equals(csrf_token(), $posted)) {
        http_response_code(419);
        exit('درخواست معتبر نیست. صفحه را تازه‌سازی کنید و دوباره تلاش کنید.');
    }
}

/**
 * تابع set_flash: اعتبارسنجی و ذخیره یا به‌روزرسانی داده‌های مربوط؛ کنترل خطا و تراکنش در بدنه مشخص است.
 * ورودی‌ها: $type, $message (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

/**
 * تابع show_flash: آماده‌سازی متن یا محتوای نمایشی برای رابط کاربری.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function show_flash(): void
{
    if (empty($_SESSION['_flash'])) return;
    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    $type = in_array($flash['type'] ?? '', ['success', 'error', 'warning', 'info'], true) ? $flash['type'] : 'info';
    echo '<div class="alert alert-' . e($type) . '">' . e($flash['message'] ?? '') . '</div>';
}

/**
 * تابع current_user: بازخوانی حساب ورود از شناسهٔ نشست، کنترل فعال‌بودن و انقضای نشست و اطلاعات نقش.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
/**
 * توکن نسل نشست: با اجرای بازیابی کامل تغییر می‌کند. پس از تغییر، حتی نشست‌های
 * قدیمی مدیر/دبیر که همان شناسه عددی کاربر را دارند، دیگر معتبر نیستند.
 */
function security_current_generation(PDO $pdo): string
{
    $value=$pdo->query('SELECT auth_generation FROM system_security_state WHERE id=1')->fetchColumn();
    if(!is_string($value) || strlen($value)!==64) throw new RuntimeException('جدول امنیت نشست موجود نیست. ابتدا ارتقای نسخه ۷.۱۰ را اجرا کنید.');
    return $value;
}

function current_user(): ?array
{
    static $loaded = false;
    static $user = null;
    global $pdo;
    if ($loaded) return $user;
    $loaded = true;
    $id = (int)($_SESSION['user_id'] ?? 0);
    if ($id > 0) {
        // پس از بازیابی یا ارتقای اولین بار، همه نشست‌هایی که نسل قدیمی دارند باطل‌اند.
        $expectedGeneration=security_current_generation($pdo);
        $sessionGeneration=(string)($_SESSION['_security_generation']??'');
        if(strlen($sessionGeneration)!==64 || !hash_equals($expectedGeneration,$sessionGeneration)) {
            $_SESSION=[];
            session_regenerate_id(true);
            return null;
        }
        $now=time();
        $last=(int)($_SESSION['_last_seen'] ?? $now);
        $since=(int)($_SESSION['_auth_since'] ?? $now);
        if ($now-$last>1800 || $now-$since>43200) {
            $_SESSION=[];
            session_regenerate_id(true);
            return null;
        }
        $_SESSION['_last_seen']=$now;
        $_SESSION['_auth_since']=$since;
    }
    if ($id < 1) return null;
    $stmt = $pdo->prepare('SELECT u.id, u.username, u.role, u.first_name, u.last_name, u.active,
        pp.manager_user_id,pp.position_id,pos.title AS position_title, pp.custom_position_title,
        sa.student_id, sa.must_change_password, sa.auth_version, st.active AS student_active,
        COALESCE(pps.auth_version,1) AS staff_auth_version,COALESCE(pps.must_change_password,0) AS staff_must_change_password
        FROM users u
        LEFT JOIN personnel_profiles pp ON pp.user_id=u.id
        LEFT JOIN personnel_positions pos ON pos.id=pp.position_id
        LEFT JOIN personnel_password_state pps ON pps.user_id=u.id
        LEFT JOIN student_accounts sa ON sa.user_id=u.id
        LEFT JOIN students st ON st.id=sa.student_id
        WHERE u.id=? LIMIT 1');
    $stmt->execute([$id]);
    $result = $stmt->fetch();
    if (!$result || (int)$result['active'] !== 1 ||
        !in_array($result['role'], ['admin','teacher','student'], true) ||
        ($result['role']==='teacher' && (int)($_SESSION['_staff_auth_version'] ?? 0)!==(int)$result['staff_auth_version']) ||
        ($result['role']==='student' &&
         ((int)($result['student_id'] ?? 0)<1 || (int)($result['student_active'] ?? 0)!==1 ||
          (int)($_SESSION['_student_auth_version'] ?? 0)!==(int)($result['auth_version'] ?? -1)))) {
        unset($_SESSION['user_id']);
        return null;
    }
    $user = $result;
    return $user;
}

/**
 * تابع require_login: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function require_login(): array
{
    $user = current_user();
    if (!$user) redirect('login.php');
    return $user;
}

/**
 * تابع require_admin: کنترل مشاهدهٔ صفحه و مجوز مستقل هر POST بر اساس مسیر واقعی درخواست.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function require_admin(): array
{
    $user = require_login();
    global $pdo;
    if (($user['role']??'')==='teacher' && (int)($user['staff_must_change_password']??0)===1) redirect('teacher/password.php');
    // Never grant an admin endpoint merely because its navigation link is visible.
    // Authorization derives from the actual requested PHP path on every request.
    $path=(string)($_SERVER['SCRIPT_NAME'] ?? '');
    if (!admin_can_access($pdo,$user,$path)) {
        http_response_code(403);
        exit('شما اجازه دسترسی به این صفحه را ندارید.');
    }
    // «مشاهده صفحه» به‌معنای «حق ثبت و تغییر» نیست. برای POST،
    // مجوز مستقل عملیات نیز بررسی می‌شود؛ شامل درخواست‌های مستقیم بدون UI.
    if (is_post() && !admin_authorize_post($pdo,$user,$path,$_POST)) {
        http_response_code(403);
        exit('مجوز انجام این عملیات برای حساب شما تعریف نشده است.');
    }
    return $user;
}

/**
 * تابع require_teacher: اطمینان از نقش دبیر قبل از استفاده از صفحات تدریس.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function require_teacher(bool $allowPasswordPage = false): array
{
    $user = require_login();
    if ($user['role'] !== 'teacher') {
        http_response_code(403);
        exit('این بخش مخصوص دبیران است.');
    }
    if (!$allowPasswordPage && (int)($user['staff_must_change_password']??0)===1) redirect('teacher/password.php');
    return $user;
}

/** A student's identity is always resolved from the authenticated session, never a GET/POST student_id. */
/**
 * تابع require_student: جلوگیری از مشاهدهٔ پروندهٔ دانش‌آموز دیگر با اتکا به نشست.
 * ورودی‌ها: $allowPasswordPage (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function require_student(bool $allowPasswordPage = false): array
{
    $user = require_login();
    if ($user['role'] !== 'student' || (int)($user['student_id'] ?? 0) < 1) {
        http_response_code(403);
        exit('این بخش مخصوص دانش‌آموزان است.');
    }
    if (!$allowPasswordPage && (int)$user['must_change_password'] === 1) {
        redirect('student/password.php');
    }
    return $user;
}

/**
 * تابع post_string: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $key, $maxLength (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function post_string(string $key, int $maxLength = 255): string
{
    $posted=$_POST[$key] ?? '';
    if (!is_string($posted)) return '';
    $value=trim($posted);
    // Database VARCHAR limits count characters, not UTF-8 bytes.
    if (preg_match('//u',$value)!==1) return '';
    if (preg_match_all('/./us',$value,$matches) && count($matches[0])>$maxLength) {
        $value=implode('',array_slice($matches[0],0,$maxLength));
    }
    return $value;
}

/**
 * تابع valid_date: بررسی معتبر بودن تاریخ میلادی ثبت‌شده در برنامه.
 * ورودی‌ها: $date (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

/** Convert Persian and Arabic-Indic numerals to ASCII digits. */
/**
 * تابع normalize_digits: تبدیل رقم‌های فارسی و عربی به ASCII برای محاسبه و ذخیره.
 * ورودی‌ها: $value (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function normalize_digits(string $value): string
{
    return strtr($value, [
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
    ]);
}

/**
 * تابع persian_digits: تبدیل اعداد نمایشی لاتین به فارسی بدون تغییر دادهٔ فنی.
 * ورودی‌ها: $value (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function persian_digits(string $value): string
{
    return strtr($value, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
}

/** Gregorian date parts to Jalali date parts. */
/**
 * تابع gregorian_to_jalali: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $gy, $gm, $gd (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function gregorian_to_jalali(int $gy, int $gm, int $gd): array
{
    $gDays = [0,31,59,90,120,151,181,212,243,273,304,334];
    if ($gy > 1600) { $jy = 979; $gy -= 1600; }
    else { $jy = 0; $gy -= 621; }
    $gy2 = $gm > 2 ? $gy + 1 : $gy;
    $days = 365 * $gy
        + (int)floor(($gy2 + 3) / 4)
        - (int)floor(($gy2 + 99) / 100)
        + (int)floor(($gy2 + 399) / 400)
        - 80 + $gd + $gDays[$gm - 1];
    $jy += 33 * (int)floor($days / 12053);
    $days %= 12053;
    $jy += 4 * (int)floor($days / 1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += (int)floor(($days - 1) / 365);
        $days = ($days - 1) % 365;
    }
    if ($days < 186) {
        $jm = 1 + (int)floor($days / 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + (int)floor(($days - 186) / 30);
        $jd = 1 + (($days - 186) % 30);
    }
    return [$jy, $jm, $jd];
}

/** Jalali date parts to Gregorian date parts. */
/**
 * تابع jalali_to_gregorian: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $jy, $jm, $jd (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function jalali_to_gregorian(int $jy, int $jm, int $jd): ?array
{
    if ($jy < 1200 || $jy > 1600 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31) return null;
    $gy = $jy > 979 ? 1600 : 621;
    if ($jy > 979) $jy -= 979;
    $days = 365 * $jy + (int)floor($jy / 33) * 8 + (int)floor((($jy % 33) + 3) / 4) + 78 + $jd;
    if ($jm < 7) $days += ($jm - 1) * 31;
    else $days += (($jm - 7) * 30) + 186;
    $gy += 400 * (int)floor($days / 146097);
    $days %= 146097;
    if ($days > 36524) {
        $gy += 100 * (int)floor(--$days / 36524);
        $days %= 36524;
        if ($days >= 365) $days++;
    }
    $gy += 4 * (int)floor($days / 1461);
    $days %= 1461;
    if ($days > 365) {
        $gy += (int)floor(($days - 1) / 365);
        $days = ($days - 1) % 365;
    }
    $gd = $days + 1;
    $monthDays = [31, (($gy % 4 === 0 && ($gy % 100 !== 0 || $gy % 400 === 0)) ? 29 : 28), 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    for ($gm = 0; $gm < 12; $gm++) {
        if ($gd <= $monthDays[$gm]) break;
        $gd -= $monthDays[$gm];
    }
    $parts = [$gy, $gm + 1, $gd];
    return $parts;
}

/** Normalize UI date input (Jalali YYYY/MM/DD or Gregorian YYYY-MM-DD) to DB format. */
/**
 * تابع ui_date_to_gregorian: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $input (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function ui_date_to_gregorian(string $input): ?string
{
    $input = trim(normalize_digits($input));
    if (!preg_match('~^(\d{4})[/-](\d{1,2})[/-](\d{1,2})$~', $input, $m)) return null;
    $year = (int)$m[1]; $month = (int)$m[2]; $day = (int)$m[3];
    if ($year >= 1700) {
        $iso = sprintf('%04d-%02d-%02d', $year, $month, $day);
        return valid_date($iso) ? $iso : null;
    }
    $parts = jalali_to_gregorian($year, $month, $day);
    if (!$parts) return null;
    // Verify Jalali month/day by converting the result back.
    if (gregorian_to_jalali($parts[0], $parts[1], $parts[2]) !== [$year, $month, $day]) return null;
    return sprintf('%04d-%02d-%02d', $parts[0], $parts[1], $parts[2]);
}

/**
 * تابع jalali_date_display: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $isoDate (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function jalali_date_display(string $isoDate): string
{
    if (!valid_date($isoDate)) return $isoDate;
    [$gy, $gm, $gd] = array_map('intval', explode('-', $isoDate));
    [$jy, $jm, $jd] = gregorian_to_jalali($gy, $gm, $gd);
    return persian_digits(sprintf('%04d/%02d/%02d', $jy, $jm, $jd));
}

/**
 * تابع session_period_label: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $sessionNo (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function session_period_label(int $sessionNo): string
{
    return match ($sessionNo) {
        1 => 'ساعت اول',
        2 => 'ساعت دوم',
        3 => 'ساعت سوم',
        4 => 'ساعت چهارم',
        default => 'ساعت ' . persian_digits((string)$sessionNo),
    };
}

/**
 * تابع db_error_message: بازگرداندن پیام مناسب خطای پایگاه داده بدون انتشار مشخصات محرمانه.
 * ورودی‌ها: $e (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function db_error_message(Throwable $e): string
{
    if ($e instanceof PDOException && str_contains(strtolower($e->getMessage()), 'duplicate')) {
        return 'این کد یا مقدار قبلاً ثبت شده است.';
    }
    return 'عملیات انجام نشد. اطلاعات ورودی و اتصال دیتابیس را بررسی کنید.';
}

/**
 * تابع full_name: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $row (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function full_name(array $row): string
{
    return trim((string)($row['first_name'] ?? '') . ' ' . (string)($row['last_name'] ?? ''));
}
