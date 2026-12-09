<?php
/** Manual financial receipts; main administrator only in v7.11.2. */
declare(strict_types=1);
require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
require_once __DIR__.'/../includes/finance_payment_service.php';
$pageTitle='دریافت‌های مالی';
$studentId=(int)($_REQUEST['student_id']??0);
$yearId=(int)($_REQUEST['year_id']??0);
if(is_post()){
 verify_csrf();
 try {
  $action=post_string('action',30);
  if($action==='receive'){
   $amount=trim(normalize_digits(post_string('amount_toman',24)));
   $r=FinancePaymentService::receive($pdo,$studentId,$yearId,$amount,post_string('method',30),post_string('received_on',20),(int)$actor['id'],post_string('reference_no',120),post_string('request_key',64));
   set_flash('success','دریافت ثبت شد. شماره رسید: '.$r['receipt_no'].' — اعتبار تخصیص‌نیافته: '.FinanceLedger::format($r['unallocated']).' تومان');
   redirect('admin/finance_receipt.php?id='.$r['payment_id']);
  }
  if($action==='reverse'){
   FinancePaymentService::reverse($pdo,(int)($_POST['payment_id']??0),(int)$actor['id'],post_string('reason',500));
   set_flash('success','رسید با سند برگشت باطل شد.');
  }else throw new RuntimeException('عملیات نامعتبر است.');
 }catch(Throwable $e){set_flash('error',!($e instanceof PDOException) && ($e instanceof RuntimeException || $e instanceof InvalidArgumentException)?$e->getMessage():db_error_message($e));}
 redirect('admin/finance_payments.php?student_id='.$studentId.'&year_id='.$yearId);
}
$years=$pdo->query('SELECT id,name FROM academic_years ORDER BY id DESC')->fetchAll();
if(!$yearId && $years)$yearId=(int)$years[0]['id'];
$student=null;$payments=[];$balance=null;
if($studentId>0 && $yearId>0){
 $q=$pdo->prepare('SELECT id,student_code,first_name,last_name FROM students WHERE id=?');$q->execute([$studentId]);$student=$q->fetch()?:null;
 if($student){
  try {
      [$balance,$payments]=FinanceLedger::readSnapshot($pdo,static function () use ($pdo,$studentId,$yearId) {
          $balance=FinanceLedger::studentYear($pdo,$studentId,$yearId);
          $q=$pdo->prepare('SELECT p.id,p.receipt_no,p.amount_toman,p.method,p.reference_no,p.received_on,r.id AS reversal_id FROM finance_payments p LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id WHERE p.student_id=? AND p.academic_year_id=? ORDER BY p.id DESC LIMIT 100');
          $q->execute([$studentId,$yearId]);$payments=$q->fetchAll();
          return [$balance,$payments];
      });
  } catch (Throwable $e) { http_response_code(500); exit('پرونده مالی در دسترس نیست.'); }
 }
}
$search=trim((string)($_GET['q']??''));$students=[];
if($search!==''&&mb_strlen($search)<=100){$q=$pdo->prepare('SELECT id,student_code,first_name,last_name FROM students WHERE student_code LIKE ? OR first_name LIKE ? OR last_name LIKE ? ORDER BY id DESC LIMIT 30');$term='%'.$search.'%';$q->execute([$term,$term,$term]);$students=$q->fetchAll();}
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>انتخاب دانش‌آموز</h2><form method="get"><div class="form-grid"><div class="field"><label>کد دانش‌آموزی یا نام</label><input name="q" maxlength="100" value="<?=e($search)?>"></div><div class="field"><label>سال تحصیلی</label><select name="year_id"><?php foreach($years as $y):?><option value="<?=(int)$y['id']?>" <?=(int)$y['id']===$yearId?'selected':''?>><?=e($y['name'])?></option><?php endforeach;?></select></div></div><button class="btn">جست‌وجو</button></form>
<?php if($students):?><ul><?php foreach($students as $s):?><li><a href="<?=e(url('admin/finance_payments.php?student_id='.$s['id'].'&year_id='.$yearId))?>"><?=e($s['first_name'].' '.$s['last_name'].' — '.$s['student_code'])?></a></li><?php endforeach;?></ul><?php endif;?></section>
<?php if($student&&$balance):?>
<section class="card"><h2><?=e($student['first_name'].' '.$student['last_name'])?> — <?=e($student['student_code'])?></h2><p>مانده: <?=FinanceLedger::format($balance['balance'])?> تومان؛ بدهی: <?=FinanceLedger::format($balance['debt'])?>؛ اعتبار: <?=FinanceLedger::format($balance['credit'])?></p><div class="actions"><a class="btn secondary" href="<?=e(url('admin/finance_student.php?student_id='.$studentId.'&year_id='.$yearId))?>">پرونده مالی</a></div></section>
<section class="card"><h2>دریافت وجه (تومان)</h2><p class="help-text">ثبت رسید غیرقابل ویرایش است؛ برای اصلاح، ابطال مستند انجام دهید. هنگام تأیید، شماره پیگیری و مبلغ را دوباره بررسی کنید. مازاد دریافت به‌عنوان اعتبار همین سال باقی می‌ماند.</p>
<form method="post" onsubmit="return confirm('از صحت مبلغ و شماره پیگیری اطمینان دارید؟ ثبت نهایی شود؟')"><?=csrf_field()?><input type="hidden" name="action" value="receive"><input type="hidden" name="request_key" value="<?=e(bin2hex(random_bytes(32)))?>"><input type="hidden" name="student_id" value="<?=$studentId?>"><input type="hidden" name="year_id" value="<?=$yearId?>"><div class="form-grid"><div class="field"><label>مبلغ (تومان)</label><input name="amount_toman" inputmode="numeric" pattern="[0-9۰-۹٠-٩]+" required></div><div class="field"><label>روش پرداخت</label><select name="method"><option value="pos">کارتخوان</option><option value="card_transfer">کارت‌به‌کارت</option><option value="cash">نقدی</option></select></div><div class="field"><label>شماره پیگیری (برای روش‌های بانکی الزامی)</label><input name="reference_no" maxlength="120"></div><div class="field"><label>تاریخ دریافت (میلادی مطابق سرور)</label><input type="date" name="received_on" value="<?=e(date('Y-m-d'))?>" required></div></div><button class="btn">ثبت دریافت و صدور رسید</button></form></section>
<section class="card"><h2>دریافت‌های ثبت‌شده (۱۰۰ مورد اخیر)</h2><div class="table-wrap"><table><thead><tr><th>شماره رسید</th><th>تاریخ</th><th>مبلغ</th><th>روش</th><th>پیگیری</th><th>وضعیت و عملیات</th></tr></thead><tbody><?php foreach($payments as $p):?><tr><td><a href="<?=e(url('admin/finance_receipt.php?id='.$p['id']))?>"><?=(int)$p['receipt_no']?></a></td><td><?=e($p['received_on'])?></td><td><?=FinanceLedger::format($p['amount_toman'])?></td><td><?=e($p['method'])?></td><td><?=e($p['reference_no']??'—')?></td><td><?php if($p['reversal_id']):?>باطل‌شده<?php else:?><form method="post" onsubmit="return confirm('ابطال رسید قطعی است. ادامه می‌دهید؟')"><?=csrf_field()?><input type="hidden" name="action" value="reverse"><input type="hidden" name="student_id" value="<?=$studentId?>"><input type="hidden" name="year_id" value="<?=$yearId?>"><input type="hidden" name="payment_id" value="<?=(int)$p['id']?>"><input name="reason" minlength="8" maxlength="500" placeholder="دلیل ابطال، حداقل ۸ حرف" required><button class="btn secondary small">ابطال رسید</button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php endif;?>
<?php require __DIR__.'/../includes/footer.php';?>
