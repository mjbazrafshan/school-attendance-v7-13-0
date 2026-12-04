<?php
/** Forced password change for personnel after administrator reset. */
require __DIR__.'/../includes/app.php';
$user=require_teacher(true);
$error='';
if(is_post()) {
 verify_csrf();
 try {
  $old=(string)($_POST['old_password']??'');
  $new=(string)($_POST['new_password']??'');
  $confirm=(string)($_POST['confirm_password']??'');
  if(strlen($new)<12 || strlen($new)>128 || !hash_equals($new,$confirm) || !preg_match('/[A-Za-z]/',$new) || !preg_match('/[0-9]/',$new)) throw new RuntimeException('رمز جدید باید ۱۲ تا ۱۲۸ نویسه، شامل حرف انگلیسی و عدد باشد و تکرار آن مطابقت داشته باشد.');
  $pdo->beginTransaction();
  $q=$pdo->prepare("SELECT password_hash FROM users WHERE id=? AND role='teacher' AND active=1 FOR UPDATE");$q->execute([(int)$user['id']]);$hash=$q->fetchColumn();
  if(!is_string($hash) || !password_verify($old,$hash)) throw new RuntimeException('رمز فعلی صحیح نیست.');
  if(password_verify($new,$hash)) throw new RuntimeException('رمز جدید باید با رمز فعلی متفاوت باشد.');
  $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),(int)$user['id']]);
  $pdo->prepare('INSERT INTO personnel_password_state(user_id,auth_version,must_change_password) VALUES(?,2,0) ON DUPLICATE KEY UPDATE auth_version=auth_version+1,must_change_password=0')->execute([(int)$user['id']]);
  $q=$pdo->prepare('SELECT auth_version FROM personnel_password_state WHERE user_id=?');$q->execute([(int)$user['id']]);$newVersion=(int)$q->fetchColumn();
  $pdo->prepare("INSERT INTO personnel_password_events(user_id,actor_user_id,action) VALUES(?,?,'self_change')")->execute([(int)$user['id'],(int)$user['id']]);
  $pdo->commit();
  session_regenerate_id(true);$_SESSION['_staff_auth_version']=$newVersion;
  $_SESSION['_csrf']=bin2hex(random_bytes(32));
  set_flash('success','رمز عبور تغییر کرد.');redirect('teacher/index.php');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof RuntimeException?$e->getMessage():'ذخیره رمز با مشکل روبه‌رو شد.';}
}
$pageTitle='تغییر رمز عبور پرسنل';
require __DIR__.'/../includes/header.php';
?>
<section class="card" style="max-width:650px;margin:auto"><h2>تغییر رمز عبور</h2>
<?php if((int)($user['staff_must_change_password']??0)===1):?><p class="alert alert-warning">رمز شما توسط مدیر بازنشانی شده است. برای ادامه استفاده از سامانه، رمز جدید انتخاب کنید.</p><?php endif;?>
<?php if($error!==''):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?>
<form method="post" autocomplete="off"><?=csrf_field()?><div class="form-grid">
<div class="field full"><label>رمز فعلی یا موقت</label><input name="old_password" type="password" autocomplete="current-password" required></div>
<div class="field full"><label>رمز جدید (۱۲ نویسه یا بیشتر، حرف انگلیسی و عدد)</label><input name="new_password" type="password" autocomplete="new-password" minlength="12" maxlength="128" required></div>
<div class="field full"><label>تکرار رمز جدید</label><input name="confirm_password" type="password" autocomplete="new-password" minlength="12" maxlength="128" required></div></div><button class="btn" type="submit">ثبت رمز جدید</button></form></section>
<?php require __DIR__.'/../includes/footer.php';
