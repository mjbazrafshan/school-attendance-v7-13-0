<?php
/** Read-only printable receipt; never expose to anonymous or teacher accounts. */
declare(strict_types=1);
require __DIR__.'/../includes/app.php';
require_real_admin();
require_once __DIR__.'/../includes/finance_payment_service.php';
$id=(int)($_GET['id']??0);
$payment=$id>0?FinancePaymentService::receipt($pdo,$id):null;
if(!$payment){http_response_code(404);exit('رسید پیدا نشد.');}
$q=$pdo->prepare('SELECT a.amount_toman,c.title_snapshot FROM finance_payment_allocations a JOIN finance_student_charges c ON c.id=a.charge_id WHERE a.payment_id=? ORDER BY a.id');$q->execute([$id]);$allocations=$q->fetchAll();
$allocated=0;foreach($allocations as $a)$allocated=FinanceLedger::checkedAdd($allocated,FinanceLedger::money((string)$a['amount_toman']));
$amount=FinanceLedger::money((string)$payment['amount_toman']);
$pageTitle='رسید مالی شماره '.(int)$payment['receipt_no'];
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>رسید مالی شماره <?=(int)$payment['receipt_no']?></h2>
<?php if($payment['reversed_at']!==null):?><div class="alert alert-warning"><strong>باطل‌شده</strong> — این رسید مبنای دریافت معتبر نیست. دلیل: <?=e($payment['reversal_reason'])?></div><?php endif;?>
<p>سال تحصیلی: <?=e($payment['academic_year_name'])?></p><p>دانش‌آموز: <?=e($payment['first_name'].' '.$payment['last_name'])?> — <?=e($payment['student_code'])?></p>
<p>تاریخ: <?=e($payment['received_on'])?> | روش: <?=e(['cash'=>'نقدی','pos'=>'کارتخوان','card_transfer'=>'کارت‌به‌کارت'][$payment['method']]??$payment['method'])?></p>
<p>شماره پیگیری: <?=e($payment['reference_no']??'—')?></p>
<h3>مبلغ دریافت‌شده: <?=number_format($amount)?> تومان</h3>
<div class="table-wrap"><table><thead><tr><th>عنوان بدهی</th><th>مبلغ تخصیص (تومان)</th></tr></thead><tbody><?php foreach($allocations as $a):?><tr><td><?=e($a['title_snapshot'])?></td><td><?=number_format((int)$a['amount_toman'])?></td></tr><?php endforeach;?></tbody></table></div>
<p>جمع تخصیص: <?=number_format($allocated)?> تومان | اعتبار تخصیص‌نیافته همین رسید: <?=number_format($amount-$allocated)?> تومان</p>
<p class="help-text">رسید داخلی مدرسه است؛ اعتبار قانونی/مالیاتی آن تابع رویه و مقررات مربوط است.</p>
<div class="actions"><button class="btn" type="button" onclick="window.print()">چاپ رسید</button><a class="btn secondary" href="<?=e(url('admin/finance_payments.php?student_id='.$payment['student_id'].'&year_id='.$payment['academic_year_id']))?>">بازگشت</a></div></section>
<?php require __DIR__.'/../includes/footer.php';?>
