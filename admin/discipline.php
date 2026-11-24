<?php
/**
 * راهنمای فایل: admin/discipline.php
 * مسئولیت: کنترل دامنهٔ کلاس، ثبت/ابطال موارد انضباطی و محاسبهٔ امتیاز.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/discipline.php, /../includes/discipline_page.php.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$actor=require_admin();
require_once __DIR__.'/../includes/discipline.php';
$pageTitle='مدیریت انضباط دانش‌آموزان';
require __DIR__.'/../includes/discipline_page.php';
