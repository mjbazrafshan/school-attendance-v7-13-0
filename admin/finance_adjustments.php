<?php
/** Finance discounts: request then explicitly approve/reject; root admin only until ACL work. */
declare(strict_types=1);
require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
require_once __DIR__.'/../includes/finance_adjustment_service.php';
$pageTitle='تخفیف و معافیت مالی';
$studentId=(int)($_REQUEST['student_id']??0);$yearId=(int)($_REQUEST['year_id']??0);
if(is_post()){
 verify_csrf();
 try{
  $action=post_string('action',30);
  if($action==='request'){
   $id=FinanceAdjustmentService::request($pdo,(int)($_POST['charge_id']??0),normalize_digits(post_string('amount_toman',24)),post_string('kind',30),post_string('reason',500),(int)$actor['id']);
   set_flash('success','درخواست تخفیف شماره '.$id.' ثبت و منتظر بررسی شد.');
  }elseif($action==='reconfirm'){
   FinanceApprovalPolicy::confirmSelf($pdo,(int)$actor['id'],'discount',(int)($_POST['request_id']??0),is_string($_POST['password']??null)?$_POST['password']:'');
   set_flash('success','رمز تأیید شد. دلیل و تصمیم قطعی همین درخواست را ثبت کنید.');
  }elseif($action==='approve'||$action==='reject'){
   FinanceAdjustmentService::review($pdo,(int)($_POST['request_id']??0),(int)$actor['id'],$action==='approve',post_string('review_note',500),post_string('confirmation',64)?:null);
   set_flash('success','درخواست بررسی شد.');
  }else throw new RuntimeException('عملیات نامعتبر.');
 }catch(Throwable $e){set_flash('error',!($e instanceof PDOException) && ($e instanceof RuntimeException || $e instanceof InvalidArgumentException)?$e->getMessage():db_error_message($e));}
 redirect('admin/finance_adjustments.php?student_id='.$studentId.'&year_id='.$yearId);
}
$charges=[];if($studentId>0&&$yearId>0){$q=$pdo->prepare("SELECT id,title_snapshot,amount_toman FROM finance_student_charges WHERE student_id=? AND academic_year_id=? AND state='active' ORDER BY id");$q->execute([$studentId,$yearId]);$charges=$q->fetchAll();}
$pending=$pdo->query("SELECT r.*,c.student_id,c.title_snapshot,s.first_name,s.last_name FROM finance_adjustment_requests r JOIN finance_student_charges c ON c.id=r.charge_id JOIN students s ON s.id=c.student_id WHERE r.state='pending' ORDER BY r.id LIMIT 100")->fetchAll();
$approvalKind='discount';
try {
    $approvalPolicy=FinanceApprovalPolicy::state($pdo);
} catch (Throwable $e) { $approvalPolicy=null; }
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>ثبت درخواست تخفیف</h2><p class="help-text">ابتدا پرونده مالی دانش‌آموز را باز کنید؛ تخفیف تنها پس از بررسی مجدد مانده و تأیید نهایی اعمال می‌شود.</p>
<?php if($charges):?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="request"><input type="hidden" name="student_id" value="<?=$studentId?>"><input type="hidden" name="year_id" value="<?=$yearId?>"><div class="form-grid"><div class="field"><label>بدهی</label><select name="charge_id"><?php foreach($charges as $c):?><option value="<?=(int)$c['id']?>"><?=e($c['title_snapshot'])?> — <?=FinanceLedger::format($c['amount_toman'])?> تومان</option><?php endforeach;?></select></div><div class="field"><label>نوع</label><select name="kind"><option value="discount">تخفیف</option><option value="waiver">معافیت</option></select></div><div class="field"><label>مبلغ تومان</label><input name="amount_toman" inputmode="numeric" required></div><div class="field full"><label>دلیل (حداقل ۸ نویسه)</label><textarea name="reason" minlength="8" maxlength="500" required></textarea></div></div><button class="btn">ثبت درخواست</button></form><?php else:?><p>برای ثبت درخواست، از پرونده مالی دانش‌آموز وارد شوید.</p><?php endif;?></section>
<section class="card"><h2>درخواست‌های در انتظار بررسی</h2><div class="table-wrap"><table><thead><tr><th>شماره</th><th>دانش‌آموز / بدهی</th><th>نوع / مبلغ</th><th>دلیل</th><th>تصمیم</th></tr></thead><tbody><?php foreach($pending as $r):?><tr><td><?=(int)$r['id']?></td><td><?=e($r['first_name'].' '.$r['last_name'].' — '.$r['title_snapshot'])?></td><td><?=e($r['kind'])?> / <?=FinanceLedger::format($r['amount_toman'])?></td><td><?=e($r['reason'])?></td><td><?php require __DIR__.'/../includes/finance_review_controls.php';?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php';?>
