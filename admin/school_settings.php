<?php
/**
 * راهنمای فایل: admin/school_settings.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: school_name, school_settings.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
$pageTitle='معرفی مدرسه';
if (is_post()) {
    verify_csrf();
    try {
        $name=post_string('school_name',160);
        $address=post_string('school_address',400);
        $phone=normalize_digits(post_string('school_phone',40));
        if ($name==='' || preg_match_all('/./us',$name)>160) throw new RuntimeException('نام مدرسه الزامی و حداکثر ۱۶۰ نویسه است.');
        if (preg_match_all('/./us',$address)>400 || preg_match_all('/./us',$phone)>40) throw new RuntimeException('اطلاعات تماس طولانی است.');
        if($phone!=='' && !preg_match('/^[+0-9 ()-]{5,40}$/D',$phone)) throw new RuntimeException('شماره تماس معتبر نیست.');
        $stmt=$pdo->prepare('INSERT INTO school_settings(id,school_name,school_address,school_phone,updated_by) VALUES(1,?,?,?,?) ON DUPLICATE KEY UPDATE school_name=VALUES(school_name),school_address=VALUES(school_address),school_phone=VALUES(school_phone),updated_by=VALUES(updated_by)');
        $stmt->execute([$name,$address,$phone,(int)$actor['id']]);
        set_flash('success','اطلاعات مدرسه ذخیره شد.');redirect('admin/school_settings.php');
    } catch (Throwable $e){set_flash('error',$e instanceof RuntimeException?$e->getMessage():'ذخیره اطلاعات مدرسه انجام نشد.');redirect('admin/school_settings.php');}
}
$profile=school_profile($pdo);
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>هویت و اطلاعات تماس مدرسه</h2><p class="help-text">نام مدرسه در عنوان سامانه، نوار بالا، صفحه ورود و پاورقی نمایش داده می‌شود.</p>
<form method="post"><?=csrf_field()?><div class="form-grid">
<div class="field full"><label for="school_name">نام کامل مدرسه</label><input id="school_name" name="school_name" maxlength="160" required value="<?=e($profile['name'])?>" placeholder="هنرستان فرصت شیرازی"></div>
<div class="field full"><label for="school_address">آدرس مدرسه</label><textarea id="school_address" name="school_address" maxlength="400" rows="3"><?=e($profile['address'])?></textarea></div>
<div class="field full"><label for="school_phone">شماره تماس مدرسه</label><input id="school_phone" name="school_phone" maxlength="40" value="<?=e($profile['phone'])?>" inputmode="tel"></div></div><div class="actions"><button type="submit" class="btn">ذخیره اطلاعات مدرسه</button></div></form></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
