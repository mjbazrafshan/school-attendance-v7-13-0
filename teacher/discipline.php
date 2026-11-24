<?php
/**
 * راهنمای فایل: teacher/discipline.php
 * مسئولیت: کنترل دامنهٔ کلاس، ثبت/ابطال موارد انضباطی و محاسبهٔ امتیاز.
 * مسیر اجرا: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/discipline.php, /../includes/discipline_page.php.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$actor=require_teacher();
require_once __DIR__.'/../includes/discipline.php';
$pageTitle='ثبت موارد انضباطی کلاس‌های مرتبط';
require __DIR__.'/../includes/discipline_page.php';
