<?php
/** Read-only student finance dossier; restricted to main school administrator until ACL phase. */
declare(strict_types=1);
require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
require_once __DIR__.'/../includes/finance_ledger.php';
$pageTitle='پرونده مالی دانش‌آموز';
require_once __DIR__.'/../includes/finance_installment_service.php';
$studentId=(int)($_GET['student_id']??0);$yearId=(int)($_GET['year_id']??0);
$years=$pdo->query('SELECT id,name FROM academic_years ORDER BY id DESC')->fetchAll();
$search=trim((string)($_GET['q']??''));$students=[];
if($search!=='' && mb_strlen($search)<=100){
 $q=$pdo->prepare('SELECT id,student_code,first_name,last_name FROM students WHERE student_code LIKE ? OR first_name LIKE ? OR last_name LIKE ? ORDER BY id DESC LIMIT 30');
 $term='%'.$search.'%';$q->execute([$term,$term,$term]);$students=$q->fetchAll();
}
$student=null;$summary=null;$charges=[];$payments=[];$schedules=[];
if($studentId>0 && $yearId>0){
 $q=$pdo->prepare('SELECT id,student_code,first_name,last_name FROM students WHERE id=?');$q->execute([$studentId]);$student=$q->fetch()?:null;
 if($student){
  try {
      [$summary,$charges,$payments,$schedules]=FinanceLedger::readSnapshot($pdo,static function () use ($pdo,$studentId,$yearId) {
          $summary=FinanceLedger::studentYear($pdo,$studentId,$yearId);
          $schedules=FinanceInstallmentService::forStudentYear($pdo,$studentId,$yearId,date('Y-m-d'));
          $q=$pdo->prepare('SELECT c.id,c.title_snapshot,c.amount_toman,c.state,c.created_at,c.class_id_snapshot,c.rule_id,COALESCE(SUM(a.amount_toman),0) AS adjustments FROM finance_student_charges c LEFT JOIN finance_adjustments a ON a.charge_id=c.id WHERE c.student_id=? AND c.academic_year_id=? GROUP BY c.id,c.title_snapshot,c.amount_toman,c.state,c.created_at,c.class_id_snapshot,c.rule_id ORDER BY c.id DESC');
          $q->execute([$studentId,$yearId]);$charges=$q->fetchAll();
          $q=$pdo->prepare('SELECT p.id,p.receipt_no,p.amount_toman,p.method,p.received_on,(r.id IS NOT NULL) AS reversed FROM finance_payments p LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id WHERE p.student_id=? AND p.academic_year_id=? ORDER BY p.id DESC');
          $q->execute([$studentId,$yearId]);$payments=$q->fetchAll();
          return [$summary,$charges,$payments,$schedules];
      });
  } catch (Throwable $e) { http_response_code(500); exit('پرونده مالی در دسترس نیست.'); }
 }
}
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>جست‌وجوی دانش‌آموز</h2><form method="get"><div class="form-grid"><div class="field"><label>کد دانش‌آموزی یا نام</label><input name="q" value="<?=e($search)?>" maxlength="100" required></div><div class="field"><label>سال تحصیلی</label><select name="year_id"><?php foreach($years as $y):?><option value="<?=(int)$y['id']?>" <?=(int)$y['id']===$yearId?'selected':''?>><?=e($y['name'])?></option><?php endforeach;?></select></div></div><button class="btn">جست‌وجو</button></form>
<?php if($students):?><ul><?php foreach($students as $s):?><li><a href="<?=e(url('admin/finance_student.php?student_id='.$s['id'].'&year_id='.($yearId?:($years[0]['id']??0))))?>"><?=e($s['first_name'].' '.$s['last_name'].' ('.$s['student_code'].')')?></a></li><?php endforeach;?></ul><?php endif;?></section>
<?php if($student && $summary):?>
<section class="card"><h2><?=e($student['first_name'].' '.$student['last_name'])?> — <?=e($student['student_code'])?></h2><div class="report-summary">
<div class="summary-pill">مجموع بدهی <strong><?=FinanceLedger::format($summary['charges'])?></strong></div>
<div class="summary-pill">تعدیلات <strong><?=FinanceLedger::format($summary['adjustments'])?></strong></div>
<div class="summary-pill">استرداد <strong><?=FinanceLedger::format($summary['refunds'])?></strong></div>
<div class="summary-pill">مانده <strong><?=FinanceLedger::format($summary['balance'])?></strong></div>
<div class="summary-pill">بدهکار <strong><?=FinanceLedger::format($summary['debt'])?></strong></div>
<div class="summary-pill">اعتبار <strong><?=FinanceLedger::format($summary['credit'])?></strong></div></div><p class="help-text">تمام مبلغ‌ها به تومان و فقط قابل مشاهده هستند. محاسبه مانده و وضعیت اقساط از اسناد ثبت‌شده انجام می‌شود.</p></section>
<section class="card"><h2>بدهی‌های منتشرشده</h2><div class="table-wrap"><table><thead><tr><th>شناسه</th><th>عنوان</th><th>مبلغ</th><th>تعدیل</th><th>وضعیت اداری</th><th>کلاس ثبت‌شده</th></tr></thead><tbody><?php foreach($charges as $c):?><tr><td><?=(int)$c['id']?></td><td><?=e($c['title_snapshot'])?></td><td><?=FinanceLedger::format($c['amount_toman'])?></td><td><?=FinanceLedger::format($c['adjustments'])?></td><td><?=e($c['state'])?></td><td><?=(int)$c['class_id_snapshot']?></td></tr><?php endforeach;?></tbody></table></div></section>
<section class="card"><h2>اقساط و معوقات</h2><div class="actions"><a class="btn secondary" href="<?=e(url('admin/finance_adjustments.php?student_id='.$studentId.'&year_id='.$yearId))?>">درخواست تخفیف</a><a class="btn secondary" href="<?=e(url('admin/finance_refunds.php?student_id='.$studentId.'&year_id='.$yearId))?>">درخواست استرداد</a><a class="btn secondary" href="<?=e(url('admin/finance_payments.php?student_id='.$studentId.'&year_id='.$yearId))?>">دریافت‌ها</a></div><div class="table-wrap"><table><thead><tr><th>بدهی</th><th>تاریخ سررسید</th><th>خالص قسط</th><th>پرداخت‌شده</th><th>مانده</th><th>معوق</th></tr></thead><tbody><?php foreach($schedules as $sc):foreach($sc['installments'] as $i):?><tr><td><?=e($sc['title'])?></td><td><?=e($i['due_date'])?></td><td><?=FinanceLedger::format($i['net_due'])?></td><td><?=FinanceLedger::format($i['paid'])?></td><td><?=FinanceLedger::format($i['outstanding'])?></td><td><?=FinanceLedger::format($i['overdue'])?></td></tr><?php endforeach;endforeach;?></tbody></table></div></section>
<section class="card"><h2>رسیدها</h2><div class="table-wrap"><table><thead><tr><th>شماره رسید</th><th>تاریخ</th><th>مبلغ</th><th>روش</th><th>برگشت</th></tr></thead><tbody><?php foreach($payments as $p):?><tr><td><?=(int)$p['receipt_no']?></td><td><?=e($p['received_on'])?></td><td><?=FinanceLedger::format($p['amount_toman'])?></td><td><?=e($p['method'])?></td><td><?=$p['reversed']?'بله':'خیر'?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php elseif($studentId>0):?><section class="card">پرونده یافت نشد یا سال انتخاب نشده است.</section><?php endif;?>
<?php require __DIR__.'/../includes/footer.php';?>
