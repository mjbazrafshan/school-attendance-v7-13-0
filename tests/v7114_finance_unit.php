<?php
declare(strict_types=1);
require __DIR__.'/../includes/finance_visibility.php';
require __DIR__.'/../includes/finance_ledger.php';
require __DIR__.'/../includes/finance_installment_service.php';
$tests=0;
function check7114(bool $ok,string $label):void {global $tests;if(!$ok)throw new RuntimeException($label);$tests++;}
check7114(FinanceLedger::balance(100000,0,[])===100000,'Charge only');
check7114(FinanceLedger::balance(100000,10000,[['amount'=>25000]])===65000,'Discount and partial payment');
check7114(FinanceLedger::balance(100000,0,[['amount'=>110000]])===-10000,'Credit is negative balance');
check7114(FinanceLedger::balance(100000,0,[['amount'=>110000]],10000)===0,'Refund of spare credit');
check7114(FinanceLedger::balance(100000,0,[['amount'=>110000,'reversed'=>true]])===100000,'Reversal');
check7114(FinanceLedger::equalInstallments(1001,4)===[251,250,250,250],'Exact installment split');
$d=FinanceInstallmentService::distribution([['id'=>1,'amount_toman'=>500,'due_date'=>'2026-10-01'],['id'=>2,'amount_toman'=>500,'due_date'=>'2026-12-01']],100,300,'2026-11-25');
check7114($d[0]['overdue']===200&&$d[1]['overdue']===0,'Overdue FIFO excludes future installments');
check7114($d[1]['net_due']===400,'Discount most recent installment first');
check7114(function_exists('finance_student_enabled'),'Release gate defined');
try{FinanceLedger::checkedAdd(PHP_INT_MAX,1);throw new RuntimeException('Overflow accepted');}catch(OverflowException $e){$tests++;}
echo "PASS: $tests v7.11.4 tests\n";
