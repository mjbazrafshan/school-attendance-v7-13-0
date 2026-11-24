<?php
/**
 * راهنمای فایل: config/config.php
 * مسئولیت: تعریف اطلاعات اتصال MySQL، مسیر نصب و کلیدهای مخفی OTP/SMS.
 * مسیر اجرا: تنها از فایل includes/app.php یا سرویس‌های سروری بارگذاری شود؛ دسترسی وب به config با .htaccess ممنوع است.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

/**
 * تنظیمات سامانه حضور و غیاب هنرستان
 * قبل از نصب، اطلاعات دیتابیس را مطابق هاست خود تغییر دهید.
 */
return [
    'db_host' => 'localhost',
    'db_name' => 'school_attendance',
    'db_user' => 'root',
    'db_pass' => '',
    // اگر سامانه در پوشه‌ای مثل https://example.com/attendance نصب می‌شود، مقدار را /attendance بگذارید.
    'base_url' => '',
    // Required ONLY when creating the first admin on a fresh installation.
    // Set to a unique random secret of at least 24 characters, then remove create_admin.php.
    'setup_key' => '',
    // Legacy (V7.2) switch. V7.8 uses admin/panel_activation.php for the live switches.
    'registration_enabled' => false,
    'registration_otp_pepper' => getenv('STUDENT_OTP_PEPPER') ?: '',
    'limosms_api_key' => getenv('LIMOSMS_API_KEY') ?: '',
    'limosms_otp_id' => 2840,
];
