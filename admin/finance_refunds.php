<?php
/** Manual refund request and explicit approval for UNALLOCATED payment credit. */
declare(strict_types=1);
require __DIR__.'/../includes/app.php';$actor=require_real_admin();
require_once __DIR__.'/../includes/finance_refund_service.php';
$pageTitle='استرداد وجه';$studentId=(int)($_REQUEST['student_id']??0);$yearId=(int)($_REQUEST['year_id']??0);
if(is_post()){
 verify_csrf();try{
  $action=post_string('action',30);
  if($action==='request'){$id=FinanceRefundService::request($pdo,(int)($_POST['payment_id']??0),normalize_digits(post_string('amount_toman',24)),post_string('reason',500),post_string('refunded_on',20),(int)$actor['id']);set_flash('success','درخواست استرداد شماره '.$id.' ایجاد شد.');}
  elseif($action==='reconfirm'){
   FinanceApprovalPolicy::confirmSelf($pdo,(int)$actor['id'],'refund',(int)($_POST['request_id']??0),is_string($_POST['password']??null)?$_POST['password']:'');
   set_flash('success','رمز تأیید شد. دلیل و تصمیم قطعی همین درخواست را ثبت کنید.');
  }elseif($action==='approve'||$action==='reject'){FinanceRefundService::review($pdo,(int)($_POST['request_id']??0),(int)$actor['id'],$action==='approve',post_string('review_note',500),post_string('confirmation',64)?:null);set_flash('success','درخواست بررسی شد.');}
  else throw new RuntimeException('عملیات نامعتبر.');
 }catch(Throwable $e){set_flash('error',!($e instanceof PDOException) && ($e instanceof RuntimeException || $e instanceof InvalidArgumentException)?$e->getMessage():db_error_message($e));}
 redirect('admin/finance_refunds.php?student_id='.$studentId.'&year_id='.$yearId);
}
$payments=[];if($studentId>0&&$yearId>0){$q=$pdo->prepare('SELECT p.id,p.receipt_no,p.amount_toman FROM finance_payments p LEFT JOIN finance_payment_reversals v ON v.payment_id=p.id WHERE p.student_id=? AND p.academic_year_id=? AND v.id IS NULL ORDER BY p.id DESC');$q->execute([$studentId,$yearId]);$payments=$q->fetchAll();}
$pending=$pdo->query("SELECT r.*,p.receipt_no,s.first_name,s.last_name FROM finance_refund_requests r JOIN finance_payments p ON p.id=r.payment_id JOIN students s ON s.id=p.student_id WHERE r.state='pending' ORDER BY r.id LIMIT 100")->fetchAll();
$approvalKind='refund';
try {
    $approvalPolicy=FinanceApprovalPolicy::state($pdo);
} catch (Throwable $e) { $approvalPolicy=null; }
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>درخواست استرداد</h2><p class="help-text">فقط اعتبار آزاد هر رسید قابل استرداد است. تأیید نهایی به مانده واقعی پرونده نیز وابسته است. انتقال واقعی پول باید مطابق رسید بانکی کنترل شود.</p>
<?php if($payments):?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="request"><input type="hidden" name="student_id" value="<?=$studentId?>"><input type="hidden" name="year_id" value="<?=$yearId?>"><div class="form-grid"><div class="field"><label>رسید مبنا</label><select name="payment_id"><?php foreach($payments as $p):?><option value="<?=(int)$p['id']?>">شماره <?=(int)$p['receipt_no']?> — <?=FinanceLedger::format($p['amount_toman'])?> تومان</option><?php endforeach;?></select></div><div class="field"><label>مبلغ تومان</label><input name="amount_toman" inputmode="numeric" required></div><div class="field"><label>تاریخ استرداد (میلادی)</label><input type="date" name="refunded_on" value="<?=e(date('Y-m-d'))?>" required></div><div class="field full"><label>دلیل</label><textarea name="reason" minlength="8" maxlength="500" required></textarea></div></div><button class="btn">ثبت درخواست</button></form><?php else:?><p>برای ثبت استرداد، ابتدا یک دریافت ثبت‌شده انتخاب شود.</p><?php endif;?></section>
<section class="card"><h2>استردادهای در انتظار بررسی</h2><div class="table-wrap"><table><thead><tr><th>شناسه</th><th>دانش‌آموز و رسید</th><th>مبلغ</th><th>دلیل</th><th>عملیات</th></tr></thead><tbody><?php foreach($pending as $r):?><tr><td><?=(int)$r['id']?></td><td><?=e($r['first_name'].' '.$r['last_name'])?> / <?=(int)$r['receipt_no']?></td><td><?=FinanceLedger::format($r['amount_toman'])?></td><td><?=e($r['reason'])?></td><td><?php require __DIR__.'/../includes/finance_review_controls.php';?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php';?>
