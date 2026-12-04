<?php
/** Forced password change for personnel after administrator reset. */
require __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/personnel_password_service.php';
$user=require_teacher(true);
$error='';
if(is_post()) {
 verify_csrf();
 try {
  $old=(string)($_POST['old_password']??'');
  $new=(string)($_POST['new_password']??'');
  $confirm=(string)($_POST['confirm_password']??'');
  if(!hash_equals($new,$confirm)) throw new RuntimeException('تکرار رمز مطابقت ندارد.');
  $newVersion=personnel_password_self_change($pdo,(int)$user['id'],$old,$new);
  session_regenerate_id(true);$_SESSION['_staff_auth_version']=$newVersion;
  $_SESSION['_csrf']=bin2hex(random_bytes(32));
  set_flash('success','رمز عبور تغییر کرد.');redirect('teacher/index.php');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=personnel_password_error_message($e);}
}
$pageTitle='تغییر رمز عبور پرسنل';
require __DIR__.'/../includes/header.php';
?>
<section class="card" style="max-width:650px;margin:auto"><h2>تغییر رمز عبور</h2>
<?php if((int)($user['staff_must_change_password']??0)===1):?><p class="alert alert-warning">رمز شما توسط مدیر بازنشانی شده است. برای ادامه استفاده از سامانه، رمز جدید انتخاب کنید.</p><?php endif;?>
<?php if($error!==''):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?>
<form method="post" autocomplete="off"><?=csrf_field()?><div class="form-grid">
<div class="field full"><label>رمز فعلی یا موقت</label><input name="old_password" type="password" autocomplete="current-password" required></div>
<div class="field full"><label>رمز جدید (۱۲ تا ۷۲ بایت، حرف انگلیسی و عدد)</label><input name="new_password" type="password" autocomplete="new-password" maxlength="72" required></div>
<div class="field full"><label>تکرار رمز جدید</label><input name="confirm_password" type="password" autocomplete="new-password" maxlength="72" required></div></div><button class="btn" type="submit">ثبت رمز جدید</button></form></section>
<?php require __DIR__.'/../includes/footer.php';
