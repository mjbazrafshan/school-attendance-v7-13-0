<?php
declare(strict_types=1);
/** Student-safe, read-only finance view. No user-supplied student identifier. */
require __DIR__.'/../includes/app.php';
$user=require_student();
require_once __DIR__.'/../includes/finance_visibility.php';
if (!finance_student_enabled($pdo)) { http_response_code(404); exit('پنل مالی هنوز فعال نیست.'); }
require_once __DIR__.'/../includes/finance_ledger.php';
require_once __DIR__.'/../includes/finance_installment_service.php';
$studentId=(int)$user['student_id'];
try {
    [$years,$allowed,$yearId,$summary,$installments,$charges,$payments]=FinanceLedger::readSnapshot($pdo,static function () use ($pdo,$studentId) {
        $y=$pdo->prepare('SELECT DISTINCT ay.id,ay.name FROM academic_years ay WHERE EXISTS(SELECT 1 FROM finance_student_charges c WHERE c.student_id=? AND c.academic_year_id=ay.id) OR EXISTS(SELECT 1 FROM finance_payments p WHERE p.student_id=? AND p.academic_year_id=ay.id) ORDER BY ay.id DESC');
        $y->execute([$studentId,$studentId]);$years=$y->fetchAll(PDO::FETCH_ASSOC);
        $allowed=array_map(static fn(array $r):int=>(int)$r['id'],$years);
        $yearId=(isset($_GET['year_id']) && is_string($_GET['year_id']) && ctype_digit($_GET['year_id']))?(int)$_GET['year_id']:($allowed[0]??0);
        $summary=null;$installments=[];$charges=[];$payments=[];
        if($yearId>0 && in_array($yearId,$allowed,true)){
         $summary=FinanceLedger::studentYear($pdo,$studentId,$yearId);
         $installments=FinanceInstallmentService::forStudentYear($pdo,$studentId,$yearId,date('Y-m-d'));
         $q=$pdo->prepare("SELECT title_snapshot,amount_toman FROM finance_student_charges WHERE student_id=? AND academic_year_id=? AND state='active' ORDER BY id DESC");$q->execute([$studentId,$yearId]);$charges=$q->fetchAll(PDO::FETCH_ASSOC);
         $q=$pdo->prepare('SELECT p.receipt_no,p.received_on,p.amount_toman,p.method,(r.id IS NOT NULL) AS reversed FROM finance_payments p LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id WHERE p.student_id=? AND p.academic_year_id=? ORDER BY p.id DESC');$q->execute([$studentId,$yearId]);$payments=$q->fetchAll(PDO::FETCH_ASSOC);
        }
        return [$years,$allowed,$yearId,$summary,$installments,$charges,$payments];
    });
} catch (Throwable $e) { http_response_code(500); exit('پرونده مالی در دسترس نیست.'); }
if($yearId!==0 && !in_array($yearId,$allowed,true)){http_response_code(404);exit('پرونده مورد نظر یافت نشد.');}
$pageTitle='وضعیت مالی من';require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>پرونده مالی من</h2><p class="help-text">همه مبالغ به تومان و صرفاً قابل مشاهده هستند.</p>
<?php if(!$years):?><p>هنوز سند مالی برای شما ثبت نشده است.</p><?php else:?>
<form method="get"><div class="field"><label for="finance-year">سال تحصیلی</label><select id="finance-year" name="year_id" onchange="this.form.submit()">
<?php foreach($years as $year):?><option value="<?=(int)$year['id']?>" <?=(int)$year['id']===$yearId?'selected':''?>><?=e($year['name'])?></option><?php endforeach;?></select></div><noscript><button class="btn">نمایش</button></noscript></form>
<?php if($summary):?><div class="report-summary">
<div class="summary-pill">اصل بدهی <strong><?=FinanceLedger::format($summary['charges'])?></strong></div>
<div class="summary-pill">تخفیف‌ها <strong><?=FinanceLedger::format($summary['adjustments'])?></strong></div>
<div class="summary-pill">بدهکار <strong><?=FinanceLedger::format($summary['debt'])?></strong></div>
<div class="summary-pill">بستانکار <strong><?=FinanceLedger::format($summary['credit'])?></strong></div></div><?php endif;endif;?></section>
<?php if($yearId>0):?>
<section class="card"><h2>هزینه‌ها</h2><div class="table-wrap"><table><thead><tr><th>عنوان</th><th>مبلغ</th></tr></thead><tbody>
<?php foreach($charges as $c):?><tr><td><?=e($c['title_snapshot'])?></td><td><?=FinanceLedger::format($c['amount_toman'])?></td></tr><?php endforeach;?>
<?php if(!$charges):?><tr><td colspan="2">موردی موجود نیست.</td></tr><?php endif;?></tbody></table></div></section>
<section class="card"><h2>اقساط</h2><div class="table-wrap"><table><thead><tr><th>هزینه</th><th>سررسید (میلادی)</th><th>خالص قسط</th><th>پرداخت‌شده</th><th>مانده</th><th>معوق</th></tr></thead><tbody>
<?php foreach($installments as $charge):foreach($charge['installments'] as $i):?><tr><td><?=e($charge['title'])?></td><td><?=e($i['due_date'])?></td><td><?=FinanceLedger::format($i['net_due'])?></td><td><?=FinanceLedger::format($i['paid'])?></td><td><?=FinanceLedger::format($i['outstanding'])?></td><td><?=FinanceLedger::format($i['overdue'])?></td></tr><?php endforeach;endforeach;?>
<?php if(!$installments):?><tr><td colspan="6">قسطی ثبت نشده است.</td></tr><?php endif;?></tbody></table></div></section>
<section class="card"><h2>دریافت‌ها</h2><div class="table-wrap"><table><thead><tr><th>شماره رسید</th><th>تاریخ</th><th>مبلغ</th><th>روش</th><th>وضعیت</th></tr></thead><tbody>
<?php foreach($payments as $p):?><tr><td><?=(int)$p['receipt_no']?></td><td><?=e($p['received_on'])?></td><td><?=FinanceLedger::format($p['amount_toman'])?></td><td><?=e(['cash'=>'نقدی','pos'=>'کارتخوان','card_transfer'=>'کارت‌به‌کارت'][$p['method']]??'نامشخص')?></td><td><?=$p['reversed']?'باطل‌شده':'ثبت‌شده'?></td></tr><?php endforeach;?>
<?php if(!$payments):?><tr><td colspan="5">دریافتی موجود نیست.</td></tr><?php endif;?></tbody></table></div></section>
<?php endif;require __DIR__.'/../includes/footer.php';?>
