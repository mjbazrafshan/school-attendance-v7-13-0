<?php
/** Only the primary administrator may open the student finance information gate. */
declare(strict_types=1);
require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
require_once __DIR__.'/../includes/finance_visibility.php';
$pageTitle='فعال‌سازی نمایش مالی دانش‌آموز';
if(is_post()){
 verify_csrf();
 $action=post_string('action',20);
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
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>دسترسی دانش‌آموزان به اطلاعات مالی</h2>
<p>وضعیت فعلی: <strong><?=$enabled?'فعال':'غیرفعال'?></strong></p>
<p class="help-text">این کلید فقط امکان مشاهده اطلاعات را فعال می‌کند؛ دانش‌آموز امکان ثبت دریافت، ابطال، تخفیف و استرداد ندارد. فعال‌سازی فقط پس از کنترل صحت دیتا، بکاپ، آزمون محیط آزمایشی و هماهنگی مسئول مالی انجام شود.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="<?=$enabled?'disable':'enable'?>"><div class="field"><label>دلیل تغییر وضعیت</label><input name="reason" maxlength="500" required></div>
<div class="actions"><button class="btn <?=$enabled?'secondary':''?>" type="submit" onclick="return confirm('آیا وضعیت نمایش مالی دانش‌آموزان تغییر کند؟')"><?=$enabled?'غیرفعال‌کردن نمایش مالی':'فعال‌کردن نمایش مالی'?></button></div></form></section>
<?php require __DIR__.'/../includes/footer.php';?>
