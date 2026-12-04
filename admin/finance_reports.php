<?php
/** Read-only financial summary: all balances computed through FinanceLedger, overdue via FinanceInstallmentService. */
declare(strict_types=1);
require __DIR__.'/../includes/app.php';require_real_admin();
require_once __DIR__.'/../includes/finance_installment_service.php';
$pageTitle='گزارش مالی دانش‌آموزان';
$yearId=(int)($_GET['year_id']??0);$asOf=(string)($_GET['as_of']??date('Y-m-d'));
try{FinanceInstallmentService::date($asOf);}catch(Throwable $e){http_response_code(400);exit('تاریخ گزارش نامعتبر است.');}
$years=$pdo->query('SELECT id,name FROM academic_years ORDER BY id DESC')->fetchAll();
if($yearId===0&&$years)$yearId=(int)$years[0]['id'];
$offset=max(0,min(100000,(int)($_GET['offset']??0)));$size=50;
$records=[];$totals=['charges'=>0,'adjustments'=>0,'refunds'=>0,'debt'=>0,'credit'=>0,'overdue'=>0];$count=0;
if($yearId>0){
 $q=$pdo->prepare('SELECT COUNT(*) FROM (SELECT student_id FROM finance_student_charges WHERE academic_year_id=? UNION SELECT student_id FROM finance_payments WHERE academic_year_id=?) finance_students');$q->execute([$yearId,$yearId]);$count=(int)$q->fetchColumn();
 $q=$pdo->prepare('SELECT s.id,s.student_code,s.first_name,s.last_name FROM students s JOIN (SELECT student_id FROM finance_student_charges WHERE academic_year_id=? UNION SELECT student_id FROM finance_payments WHERE academic_year_id=?) fs ON fs.student_id=s.id ORDER BY s.id LIMIT 50 OFFSET '.$offset);
 $q->execute([$yearId,$yearId]);
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $student){
  $id=(int)$student['id'];$balance=FinanceLedger::studentYear($pdo,$id,$yearId);
  $schedule=FinanceInstallmentService::forStudentYear($pdo,$id,$yearId,$asOf);$overdue=0;
  foreach($schedule as $charge)foreach($charge['installments'] as $inst)$overdue=FinanceLedger::checkedAdd($overdue,$inst['overdue']);
  $records[]=['student'=>$student,'balance'=>$balance,'overdue'=>$overdue];
  foreach(['charges','adjustments','refunds','debt','credit'] as $key)$totals[$key]=FinanceLedger::checkedAdd($totals[$key],$balance[$key]);
  $totals['overdue']=FinanceLedger::checkedAdd($totals['overdue'],$overdue);
 }
}
// CSV uses the exact same rows/calculation as the HTML page; totals represent THIS PAGE ONLY.
if(($_GET['format']??'')==='csv'){
 header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="school-finance-report.csv"');
 $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Student code','Name','Charges (toman)','Adjustments','Refunds','Debt','Credit','Overdue (as of '.$asOf.')']);
 foreach($records as $r){$s=$r['student'];$b=$r['balance'];fputcsv($out,[$s['student_code'],$s['first_name'].' '.$s['last_name'],$b['charges'],$b['adjustments'],$b['refunds'],$b['debt'],$b['credit'],$r['overdue']]);}fclose($out);exit;
}
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>گزارش مالی سال</h2><form method="get"><div class="form-grid"><div class="field"><label>سال تحصیلی</label><select name="year_id"><?php foreach($years as $y):?><option value="<?=(int)$y['id']?>" <?=(int)$y['id']===$yearId?'selected':''?>><?=e($y['name'])?></option><?php endforeach;?></select></div><div class="field"><label>معوقات تا تاریخ (میلادی)</label><input type="date" name="as_of" value="<?=e($asOf)?>" required></div></div><button class="btn">نمایش</button></form><p class="help-text">گزارش صفحه‌بندی شده است. جمع‌های زیر تنها برای ردیف‌های همین صفحه‌اند، نه کل مدرسه. معوق = اقساط سررسیدگذشته با مانده پرداخت‌نشده.</p>
<div class="report-summary"><div class="summary-pill">بدهی باقیمانده <strong><?=number_format($totals['debt'])?></strong></div><div class="summary-pill">اعتبار <strong><?=number_format($totals['credit'])?></strong></div><div class="summary-pill">معوقات <strong><?=number_format($totals['overdue'])?></strong></div></div>
<div class="actions"><a class="btn secondary" href="<?=e(url('admin/finance_reports.php?year_id='.$yearId.'&as_of='.rawurlencode($asOf).'&offset='.$offset.'&format=csv'))?>">خروجی CSV همین صفحه</a></div></section>
<section class="card"><h2>پرونده‌ها (<?=number_format($count)?> پرونده دارای سابقه مالی)</h2><div class="table-wrap"><table><thead><tr><th>دانش‌آموز</th><th>بدهی</th><th>اعتبار</th><th>معوق</th><th>جزئیات</th></tr></thead><tbody><?php foreach($records as $r):?><tr><td><?=e($r['student']['student_code'].' — '.$r['student']['first_name'].' '.$r['student']['last_name'])?></td><td><?=number_format($r['balance']['debt'])?></td><td><?=number_format($r['balance']['credit'])?></td><td><?=number_format($r['overdue'])?></td><td><a href="<?=e(url('admin/finance_student.php?student_id='.$r['student']['id'].'&year_id='.$yearId))?>">مشاهده</a></td></tr><?php endforeach;?></tbody></table></div>
<div class="actions"><?php if($offset>0):?><a class="btn secondary" href="<?=e(url('admin/finance_reports.php?year_id='.$yearId.'&as_of='.rawurlencode($asOf).'&offset='.max(0,$offset-$size)))?>">قبلی</a><?php endif;?><?php if($offset+$size<$count):?><a class="btn secondary" href="<?=e(url('admin/finance_reports.php?year_id='.$yearId.'&as_of='.rawurlencode($asOf).'&offset='.($offset+$size)))?>">بعدی</a><?php endif;?></div></section>
<?php require __DIR__.'/../includes/footer.php';?>
