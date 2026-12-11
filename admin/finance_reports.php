<?php
/** Read-only financial summary: all balances computed through FinanceLedger, overdue via FinanceInstallmentService. */
declare(strict_types=1);
require_once __DIR__.'/../includes/csv_export.php';
$csv=($_GET['format']??'')==='csv';
if ($csv) export_request_begin();
require __DIR__.'/../includes/app.php';require_real_admin();
require_once __DIR__.'/../includes/finance_installment_service.php';
$pageTitle='گزارش مالی دانش‌آموزان';
$yearId=(int)($_GET['year_id']??0);$asOf=$_GET['as_of']??date('Y-m-d');
if (!is_string($asOf)) { http_response_code(400); exit('تاریخ گزارش نامعتبر است.'); }
try{FinanceInstallmentService::date($asOf);}catch(Throwable $e){http_response_code(400);exit('تاریخ گزارش نامعتبر است.');}
try {
    [$years,$yearId,$offset,$size,$records,$count] = FinanceLedger::readSnapshot($pdo,static function () use ($pdo,$yearId,$asOf) {
        $years=$pdo->query('SELECT id,name FROM academic_years ORDER BY id DESC')->fetchAll();
        if($yearId===0&&$years)$yearId=(int)$years[0]['id'];
        $offset=max(0,min(100000,(int)($_GET['offset']??0)));$size=50;
        $records=[];$count=0;
        if($yearId>0){
         $q=$pdo->prepare('SELECT COUNT(*) FROM (SELECT student_id FROM finance_student_charges WHERE academic_year_id=? UNION SELECT student_id FROM finance_payments WHERE academic_year_id=?) finance_students');$q->execute([$yearId,$yearId]);$count=(int)$q->fetchColumn();
         $q=$pdo->prepare('SELECT s.id,s.student_code,s.first_name,s.last_name FROM students s JOIN (SELECT student_id FROM finance_student_charges WHERE academic_year_id=? UNION SELECT student_id FROM finance_payments WHERE academic_year_id=?) fs ON fs.student_id=s.id ORDER BY s.id LIMIT 50 OFFSET '.$offset);
         $q->execute([$yearId,$yearId]);
         foreach($q->fetchAll(PDO::FETCH_ASSOC) as $student){
          $id=(int)$student['id'];$balance=FinanceLedger::studentYear($pdo,$id,$yearId);
          $schedule=FinanceInstallmentService::forStudentYear($pdo,$id,$yearId,$asOf);$overdue=0;
          foreach($schedule as $charge)foreach($charge['installments'] as $inst)$overdue=FinanceLedger::checkedAdd($overdue,$inst['overdue']);
          $records[]=['student'=>$student,'balance'=>$balance,'overdue'=>$overdue];
         }
        }
        return [$years,$yearId,$offset,$size,$records,$count];
    });
    // CSV uses exactly the same ledger and page as the HTML report.
    if ($csv) {
        $rows=(static function () use ($asOf,$records): Generator {
            yield ['Student code','Name','Charges (toman)','Adjustments','Refunds','Debt','Credit','Overdue (as of '.$asOf.')'];
            foreach ($records as $record) {
                $student=$record['student'];
                $balance=$record['balance'];
                yield [
                    csv_export_identifier($student['student_code']),
                    csv_export_text($student['first_name'].' '.$student['last_name']),
                    csv_export_number($balance['charges']), csv_export_number($balance['adjustments']),
                    csv_export_number($balance['refunds']), csv_export_number($balance['debt']),
                    csv_export_number($balance['credit']), csv_export_number($record['overdue']),
                ];
            }
        })();
        csv_export_send('school-finance-report.csv',$rows);
        exit;
    }
    $totals=['debt'=>'0','credit'=>'0','overdue'=>'0'];
    foreach($records as $record){
        $totals['debt']=FinanceLedger::addReportAmount($totals['debt'],$record['balance']['debt']);
        $totals['credit']=FinanceLedger::addReportAmount($totals['credit'],$record['balance']['credit']);
        $totals['overdue']=FinanceLedger::addReportAmount($totals['overdue'],$record['overdue']);
    }
} catch (Throwable $e) {
    if (!$csv) { http_response_code(500); exit('گزارش مالی در دسترس نیست.'); }
    export_failure_response();
    exit;
}
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>گزارش مالی سال</h2><form method="get"><div class="form-grid"><div class="field"><label for="report-year-id">سال تحصیلی</label><select id="report-year-id" name="year_id"><?php foreach($years as $y):?><option value="<?=(int)$y['id']?>" <?=(int)$y['id']===$yearId?'selected':''?>><?=e($y['name'])?></option><?php endforeach;?></select></div><div class="field"><label for="report-as-of">معوقات تا تاریخ (میلادی)</label><input type="date" id="report-as-of" name="as_of" value="<?=e($asOf)?>" required></div></div><button class="btn">نمایش</button></form><p class="help-text">گزارش صفحه‌بندی شده است. جمع‌های زیر مربوط به ردیف‌های همین صفحه‌اند. فیلتر سال و صفحه در خروجی CSV هم اعمال می‌شود. تاریخ انتخابی فقط تعیین می‌کند کدام اقساط پرداخت‌نشده معوق‌اند. مبالغ بر اساس اسناد ثبت‌شده تا زمان اجرای گزارش هستند.</p>
<div class="report-summary"><div class="summary-pill">بدهی این صفحه <strong><?=FinanceLedger::formatReportTotal($totals['debt'])?></strong></div><div class="summary-pill">اعتبار این صفحه <strong><?=FinanceLedger::formatReportTotal($totals['credit'])?></strong></div><div class="summary-pill">معوقات این صفحه <strong><?=FinanceLedger::formatReportTotal($totals['overdue'])?></strong></div></div>
<div class="actions"><a class="btn secondary" href="<?=e(url('admin/finance_reports.php?year_id='.$yearId.'&as_of='.rawurlencode($asOf).'&offset='.$offset.'&format=csv'))?>">خروجی CSV همین صفحه</a></div></section>
<section class="card"><h2>پرونده‌ها (<?=number_format($count)?> پرونده دارای سابقه مالی)</h2><div class="table-wrap"><table><thead><tr><th>دانش‌آموز</th><th>بدهی</th><th>اعتبار</th><th>معوق</th><th>جزئیات</th></tr></thead><tbody><?php foreach($records as $r):?><tr><td><?=e($r['student']['student_code'].' — '.$r['student']['first_name'].' '.$r['student']['last_name'])?></td><td><?=FinanceLedger::format($r['balance']['debt'])?></td><td><?=FinanceLedger::format($r['balance']['credit'])?></td><td><?=FinanceLedger::format($r['overdue'])?></td><td><a href="<?=e(url('admin/finance_student.php?student_id='.$r['student']['id'].'&year_id='.$yearId))?>">مشاهده</a></td></tr><?php endforeach;?></tbody></table></div>
<div class="actions"><?php if($offset>0):?><a class="btn secondary" href="<?=e(url('admin/finance_reports.php?year_id='.$yearId.'&as_of='.rawurlencode($asOf).'&offset='.max(0,$offset-$size)))?>">قبلی</a><?php endif;?><?php if($offset+$size<$count):?><a class="btn secondary" href="<?=e(url('admin/finance_reports.php?year_id='.$yearId.'&as_of='.rawurlencode($asOf).'&offset='.($offset+$size)))?>">بعدی</a><?php endif;?></div></section>
<?php require __DIR__.'/../includes/footer.php';?>
