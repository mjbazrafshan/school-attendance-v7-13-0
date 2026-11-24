<?php
/**
 * راهنمای فایل: includes/sms_limosms.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
/** Returns success of provider acceptance, NOT confirmation of SMS delivery or phone ownership. */
/**
 * تابع limosms_send_pattern: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $config, $mobile, $otp (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/sms_limosms.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function limosms_send_pattern(array $config, string $mobile, string $otp): bool
{
    if (!function_exists('curl_init')) return false;
    $apiKey = trim((string)($config['limosms_api_key'] ?? ''));
    $id = (int)($config['limosms_otp_id'] ?? 0);
    if ($apiKey === '' || $id < 1 || !preg_match('/^09\d{9}$/D', $mobile)) return false;
    $body = json_encode(['OtpId'=>$id, 'ReplaceToken'=>[$otp], 'MobileNumber'=>$mobile], JSON_UNESCAPED_UNICODE);
    if (!is_string($body)) return false;
    $curl = curl_init('https://api.limosms.com/api/sendpatternmessage');
    if ($curl === false) return false;
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'ApiKey: ' . $apiKey],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_MAXREDIRS => 0,
    ]);
    $response = curl_exec($curl);
    $httpStatus = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if ($response === false || $httpStatus < 200 || $httpStatus >= 300 || strlen((string)$response) > 16384) return false;
    $decoded = json_decode((string)$response, true);
    return is_array($decoded) && ($decoded['success'] ?? null) === true;
}
