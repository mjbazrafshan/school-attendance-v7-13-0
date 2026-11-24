<?php
declare(strict_types=1);
/**
 * ابزار تولید سند مسیرهای دسترسی، فقط CLI و بدون اتصال به دیتابیس.
 * مصرف: php tools/generate_route_matrix.php > docs/ROUTE_MATRIX_FA.md
 * از فهرست مجوزها و نگاشت ثابت POST استفاده می‌کند؛ تصمیم نهایی در app.php است.
 */
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../includes/admin_permissions.php';
$root=dirname(__DIR__);
echo "# ماتریس مسیرهای مدیریت — نسخه ۷.۹.۰\n\n";
echo "ستون «مجوز مشاهده» از کاتالوگ واقعی PHP خوانده شده است؛ مسیرهای بدون مجوز واگذاری فقط برای مدیر اصلی هستند. هر POST ناشناخته برای کاربر واگذارشده ۴۰۳ است.\n\n";
echo "| مسیر | مجوز مشاهدهٔ واگذارشده | عملیات قابل واگذاری |\n|---|---|---|\n";
foreach(glob($root.'/admin/*.php') as $path){
    $file=basename($path);
    if(in_array($file,['workload_helpers.php','report_lib.php'],true))continue;
    $relative='admin/'.$file;
    $key=admin_permission_for_path('/'.$relative);
    $ops=[];
    foreach(admin_operation_catalog() as $operation=>$info)if($info[0]===$key)$ops[]='`'.$operation.'`';
    $render=$key?'`'.$key.'`':'**فقط مدیر اصلی**';
    if($file==='teacher_profile.php')$ops=['فرم‌های آن به `assignments.php` ارسال می‌شوند'];
    echo '| `'.$relative.'` | '.$render.' | '.($ops?implode('، ',$ops):'بدون عملیات قابل واگذاری')." |\n";
}
