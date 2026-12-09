<?php
/** Read-only printable receipt; never expose to anonymous or teacher accounts. */
declare(strict_types=1);
require __DIR__.'/../includes/app.php';
require_real_admin();
require_once __DIR__.'/../includes/finance_payment_service.php';
$id=(int)($_GET['id']??0);
try {
    $details=$id>0?FinancePaymentService::receiptDetails($pdo,$id):null;
} catch (Throwable $e) {http_response_code(500);exit('جزئیات مالی رسید در دسترس نیست یا نیازمند بررسی است.');}
if(!$details){http_response_code(404);exit('رسید پیدا نشد.');}
['payment'=>$payment,'allocations'=>$allocations,'amounts'=>$amounts]=$details;
$pageTitle='رسید مالی شماره '.(int)$payment['receipt_no'];
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>رسید مالی شماره <?=(int)$payment['receipt_no']?></h2>
<?php if($payment['reversed_at']!==null):?><div class="alert alert-warning"><strong>باطل‌شده</strong> — این رسید مبنای دریافت معتبر نیست. دلیل: <?=e($payment['reversal_reason'])?></div><?php endif;?>
<p>سال تحصیلی: <?=e($payment['academic_year_name'])?></p><p>دانش‌آموز: <?=e($payment['first_name'].' '.$payment['last_name'])?> — <?=e($payment['student_code'])?></p>
<p>تاریخ: <?=e($payment['received_on'])?> | روش: <?=e(['cash'=>'نقدی','pos'=>'کارتخوان','card_transfer'=>'کارت‌به‌کارت'][$payment['method']]??$payment['method'])?></p>
<p>شماره پیگیری: <?=e($payment['reference_no']??'—')?></p>
<h3>مبلغ اصلی دریافت: <?=FinanceLedger::format($amounts['original'])?> تومان</h3>
<div class="table-wrap"><table><thead><tr><th>عنوان بدهی</th><th>مبلغ تخصیص (تومان)</th></tr></thead><tbody><?php foreach($allocations as $a):?><tr><td><?=e($a['title_snapshot'])?></td><td><?=FinanceLedger::format($a['amount_toman'])?></td></tr><?php endforeach;?></tbody></table></div>
<dl>
<dt>جمع تخصیص</dt><dd data-receipt-value="allocated"><?=FinanceLedger::format($amounts['allocated'])?> تومان</dd>
<dt>مبلغ تخصیص‌نیافته در زمان ثبت</dt><dd data-receipt-value="original-unallocated"><?=FinanceLedger::format($amounts['original_unallocated'])?> تومان</dd>
<dt>استرداد تأییدشدهٔ مؤثر</dt><dd data-receipt-value="approved-refunds"><?=FinanceLedger::format($amounts['refunded'])?> تومان</dd>
<dt>ماندهٔ تخصیص‌نیافتهٔ این رسید</dt><dd data-receipt-value="remaining-unallocated"><?=FinanceLedger::format($amounts['remaining'])?> تومان</dd>
</dl>
<p class="help-text">مانده فقط به همین رسید مربوط است. سقف استرداد به اعتبار فعلی پروندهٔ دانش‌آموز در همان سال نیز بستگی دارد.</p>
<p class="help-text">رسید داخلی مدرسه است؛ اعتبار قانونی/مالیاتی آن تابع رویه و مقررات مربوط است.</p>
<div class="actions"><button class="btn" type="button" onclick="window.print()">چاپ رسید</button><a class="btn secondary" href="<?=e(url('admin/finance_payments.php?student_id='.$payment['student_id'].'&year_id='.$payment['academic_year_id']))?>">بازگشت</a></div></section>
<?php require __DIR__.'/../includes/footer.php';?>
