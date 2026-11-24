<?php
/**
 * راهنمای فایل: student/guardian_contact.php
 * مسئولیت: کنترل و نمایش عملیات در پنل دانش‌آموز.
 * مسیر اجرا: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/student_guardian_service.php.
 * جدول‌های اشاره‌شده در SQL این فایل: student_contact_profiles.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require __DIR__.'/../includes/student_guardian_service.php';
$user=require_student();
$pageTitle='تأیید شماره موبایل ولی';
$error='';
if (is_post()) {
    verify_csrf();
    try {
        $action=post_string('action',15);
        if ($action==='send') {
            $name=post_string('guardian_name',100);
            $phone=registration_mobile(post_string('guardian_phone',24));
            if (!$phone || !registration_valid_name($name)) $error='نام و موبایل معتبر ولی الزامی است.';
            else {
                $c=$pdo->prepare('SELECT mobile FROM student_contact_profiles WHERE student_id=?');
                $c->execute([(int)$user['student_id']]);$studentMobile=$c->fetchColumn();
                if ($studentMobile!==false && !registration_distinct_mobile_pair((string)$studentMobile,$phone)) {
                    $error='موبایل ولی باید با شماره دانش‌آموز متفاوت باشد.';
                }
            }
            if ($error==='') {
                if (student_guardian_request($pdo,$config,$user,$name,$phone)) {
                    set_flash('success','کد تأیید به شماره ولی ارسال شد.');
                    redirect('student/guardian_contact.php');
                }
                $error='ارسال کد ممکن نبود یا هنوز ۹۰ ثانیه از درخواست قبلی نگذشته است.';
            }
        } elseif ($action==='verify') {
            if (student_guardian_verify($pdo,$config,$user,normalize_digits(post_string('otp',6)))) {
                set_flash('success','شماره موبایل ولی تأیید و ذخیره شد.');redirect('student/guardian_contact.php');
            }
            $error='کد تأیید نامعتبر یا منقضی شده است.';
        }
    } catch (Throwable $ex) {error_log('Guardian verification: '.get_class($ex));$error='مشکلی در ثبت اطلاعات رخ داد.';}
}
$q=$pdo->prepare('SELECT mobile,mobile_owner,mobile_verified_at,guardian_name,guardian_phone,guardian_mobile_verified_at FROM student_contact_profiles WHERE student_id=?');
$q->execute([(int)$user['student_id']]);$profile=$q->fetch()?:[];
$pending=isset($_SESSION['_student_guardian_verify']);
$sameContact=!empty($profile['mobile']) && !empty($profile['guardian_phone']) &&
    !registration_distinct_mobile_pair((string)$profile['mobile'],(string)$profile['guardian_phone']);
require __DIR__.'/../includes/header.php';
?>
<section class="card student-password-card" style="max-width:600px;margin-inline:auto">
<h2>شماره تأییدشده یکی از اولیا</h2>
<?php if (!empty($profile['guardian_mobile_verified_at']) && !$sameContact): ?><div class="alert alert-success">شماره ولی تأیید شده است: <?=e(registration_mask_mobile((string)$profile['guardian_phone']))?> · <?=e($profile['guardian_name'])?></div><?php else: ?><p class="help-text">برای تکمیل پرونده و استفاده از ورود پیامکی، ابتدا موبایل یکی از اولیا را تأیید کنید.</p><?php endif; ?>
<?php if ($sameContact): ?><div class="alert alert-warning">شماره موبایل دانش‌آموز و ولی یکسان ثبت شده است. برای تکمیل تأیید، شماره متفاوت ولی را وارد کرده و پیامک جداگانه تأیید کنید.</div><?php endif; ?>
<?php if (!$profile || empty($profile['mobile_verified_at'])): ?><div class="alert alert-warning">شماره تأییدشده دانش‌آموز در پرونده موجود نیست. برای اصلاح با مدرسه تماس بگیرید.</div><?php endif; ?>
<?php if ($profile && ($profile['mobile_owner']??'')!=='student'): ?><div class="alert alert-warning">شماره اولیه در پرونده به‌عنوان موبایل ولی ثبت شده است. برای اصلاح هویت شماره دانش‌آموز با مدرسه هماهنگ کنید؛ تأیید شماره متفاوت ولی به‌تنهایی این مورد را اصلاح نمی‌کند.</div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif; ?>
<?php if ($pending): ?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="verify"><div class="field full"><label for="otp">کد تأیید شش‌رقمی ارسال‌شده</label><input id="otp" name="otp" autocomplete="one-time-code" inputmode="numeric" maxlength="6" pattern="[0-9۰-۹٠-٩]{6}" required></div><button class="btn" style="width:100%;margin-top:10px" type="submit">تأیید موبایل ولی</button></form><p class="help-text">اگر شماره را اشتباه وارد کرده‌اید، بعد از پایان محدودیت ارسال، درخواست جدید بدهید.</p><?php endif; ?>
<form method="post" class="registration-compact-form"><?=csrf_field()?><input type="hidden" name="action" value="send"><div class="form-grid"><div class="field full"><label for="guardian_name">نام و نام خانوادگی ولی</label><input id="guardian_name" name="guardian_name" maxlength="100" required value="<?=e((string)($_POST['guardian_name']??$profile['guardian_name']??''))?>"></div><div class="field full"><label for="guardian_phone">موبایل ولی</label><input id="guardian_phone" name="guardian_phone" type="tel" inputmode="tel" maxlength="16" required value="<?=e((string)($_POST['guardian_phone']??$profile['guardian_phone']??''))?>"></div></div><div class="actions"><button type="submit" class="btn secondary">ارسال کد تأیید <?=!empty($profile['guardian_mobile_verified_at'])?'جدید':''?></button><a class="btn secondary" href="<?=e(url('student/password.php'))?>">بازگشت</a></div></form>
</section>
<?php require __DIR__.'/../includes/footer.php'; ?>
