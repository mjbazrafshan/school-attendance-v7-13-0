<?php
/** Only the primary administrator may open the student finance information gate. */
declare(strict_types=1);
require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
require_once __DIR__.'/../includes/finance_visibility.php';
require_once __DIR__.'/../includes/finance_approval_policy.php';
$pageTitle='تنظیمات مالی';
if(is_post()){
 verify_csrf();
 $action=post_string('action',20);
 if ($action==='approval_policy') {
    try {
        if (post_string('confirm_policy',3)!=='yes') throw new RuntimeException('تأیید صریح تغییر سیاست الزامی است.');
        FinanceApprovalPolicy::change($pdo,(int)$actor['id'],post_string('mode',20),post_string('revision',32),
            is_string($_POST['password']??null)?$_POST['password']:'',post_string('reason',500));
        set_flash('success','سیاست تأیید مالی به‌روزرسانی شد.');
    } catch (Throwable $e) {
        set_flash('error',$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():db_error_message($e));
    }
    redirect('admin/finance_settings.php');
 }
 if($action!=='enable'&&$action!=='disable'){http_response_code(400);exit('عملیات نامعتبر.');}
 $desired=$action==='enable'?1:0;
 $pdo->beginTransaction();
 try {
  $row=$pdo->query('SELECT enabled FROM finance_settings WHERE id=1 FOR UPDATE')->fetchColumn();
  if($row===false)throw new RuntimeException('ابتدا مهاجرت دیتابیس مالی را اجرا کنید.');
  $pdo->prepare('UPDATE finance_settings SET enabled=? WHERE id=1')->execute([$desired]);
  $pdo->prepare('INSERT INTO finance_audit_events(actor_id,action_key,entity_type,entity_id,reason) VALUES(?,?,?,?,?)')->execute([(int)$actor['id'],$desired?'student_portal_enabled':'student_portal_disabled','finance_settings',1,post_string('reason',500)?:'تغییر وضعیت نمایش توسط مدیر']);
  $pdo->commit();set_flash('success','تنظیمات نمایش مالی به‌روزرسانی شد.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();set_flash('error','تغییر تنظیمات انجام نشد.');}
 redirect('admin/finance_settings.php');
}
$enabled=finance_student_enabled($pdo);
try {
    $policy=FinanceApprovalPolicy::state($pdo);
    $eligibleAdmins=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1")->fetchColumn();
} catch (Throwable $e) {
    $policy=null;
}
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>دسترسی دانش‌آموزان به اطلاعات مالی</h2>
<p>وضعیت فعلی: <strong><?=$enabled?'فعال':'غیرفعال'?></strong></p>
<p class="help-text">این کلید فقط امکان مشاهده اطلاعات را فعال می‌کند؛ دانش‌آموز امکان ثبت دریافت، ابطال، تخفیف و استرداد ندارد. فعال‌سازی فقط پس از کنترل صحت دیتا، بکاپ، آزمون محیط آزمایشی و هماهنگی مسئول مالی انجام شود.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="<?=$enabled?'disable':'enable'?>"><div class="field"><label>دلیل تغییر وضعیت</label><input name="reason" maxlength="500" required></div>
<div class="actions"><button class="btn <?=$enabled?'secondary':''?>" type="submit" onclick="return confirm('آیا وضعیت نمایش مالی دانش‌آموزان تغییر کند؟')"><?=$enabled?'غیرفعال‌کردن نمایش مالی':'فعال‌کردن نمایش مالی'?></button></div></form></section>
<section class="card">
<h2>سیاست تأیید مالی</h2>
<?php if ($policy===null): ?>
<p class="alert alert-error">سیاست مالی نیازمند بررسی مسئول سامانه است. تغییر سیاست و تأییدهای مالی متوقف‌اند.</p>
<?php else: ?>
<p>حالت فعلی <strong><?=$policy['mode']===FinanceApprovalPolicy::DUAL?'دومدیر':'تک‌مدیر'?></strong> · شمار مدیران فعال <?=e($eligibleAdmins)?></p>
<ul><li>دومدیر، حالت پیش‌فرض. درخواست را مدیر دیگری تأیید می‌کند.</li><li>تک‌مدیر. مدیر می‌تواند با رمز فعلی و ثبت دلیل، درخواست خود را دوباره بررسی و تأیید کند. این حالت استقلال تأیید را کاهش می‌دهد.</li></ul>
<?php if ($policy['mode']===FinanceApprovalPolicy::DUAL && $eligibleAdmins<2): ?>
<p class="alert alert-warning">تأیید درخواست‌ها به مدیر فعال دوم یا تغییر صریح و مجاز سیاست نیاز دارد.</p>
<?php endif; ?>
<form method="post" class="form-grid">
<?=csrf_field()?>
<input type="hidden" name="action" value="approval_policy">
<input type="hidden" name="revision" value="<?=e($policy['revision'])?>">
<label>سیاست جدید <select name="mode" required><option value="">انتخاب کنید</option><option value="dual_admin">دومدیر</option><option value="single_admin">تک‌مدیر</option></select></label>
<label>رمز عبور فعلی <input type="password" name="password" autocomplete="current-password" required></label>
<label>دلیل تغییر <textarea name="reason" maxlength="500" required></textarea></label>
<label><input type="checkbox" name="confirm_policy" value="yes" required> تغییر سیاست و اثر آن بر درخواست‌های در انتظار را تأیید می‌کنم.</label>
<div><button class="btn" type="submit">ثبت تغییر سیاست</button></div>
</form>
<?php endif; ?>
</section>
<?php require __DIR__.'/../includes/footer.php';?>
