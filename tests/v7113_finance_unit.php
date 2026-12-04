<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/finance_installment_service.php';
require_once __DIR__.'/../includes/finance_adjustment_service.php';
require_once __DIR__.'/../includes/finance_refund_service.php';
$n=0;function ck7113(bool $v,string $m):void{global $n;if(!$v)throw new RuntimeException($m);$n++;}
$rows=[['id'=>1,'amount_toman'=>'101','due_date'=>'2026-01-01'],['id'=>2,'amount_toman'=>'101','due_date'=>'2026-02-01'],['id'=>3,'amount_toman'=>'100','due_date'=>'2026-03-01']];
$r=FinanceInstallmentService::distribution($rows,52,150,'2026-02-15');
ck7113($r[2]['net_due']===48,'discount from newest installment');
ck7113($r[0]['paid']===101&&$r[1]['paid']===49,'FIFO partial pay');
ck7113($r[0]['outstanding']===0&&$r[1]['outstanding']===52&&$r[2]['outstanding']===48,'outstanding correct');
ck7113($r[1]['overdue']===52&&$r[2]['overdue']===0,'overdue only past due');
ck7113(array_sum(array_column($r,'net_due'))===250,'net total');
ck7113(array_sum(array_column($r,'outstanding'))===100,'outstanding total');
$r=FinanceInstallmentService::distribution($rows,302,0,'2027-01-01');ck7113(array_sum(array_column($r,'net_due'))===0,'full waiver');
$r=FinanceInstallmentService::distribution([],0,0,'2026-01-01');ck7113($r===[],'empty installment list');
foreach([fn()=>FinanceInstallmentService::distribution($rows,303,0,'2026-01-01'),fn()=>FinanceInstallmentService::distribution($rows,0,303,'2026-01-01'),fn()=>FinanceInstallmentService::distribution($rows,-1,0,'2026-01-01'),fn()=>FinanceInstallmentService::distribution($rows,0,0,'2026-02-30'),fn()=>FinanceInstallmentService::distribution([['id'=>1,'amount_toman'=>-1,'due_date'=>'2026-01-01']],0,0,'2026-01-01')] as $f){try{$f();throw new RuntimeException('Should fail');}catch(DomainException|InvalidArgumentException $e){$n++;}}
ck7113(FinanceLedger::balance(300,50,[['amount'=>200]],30)===80,'balance includes refund');
ck7113(FinanceLedger::balance(300,50,[['amount'=>200,'reversed'=>true]],0)===250,'payment reversal');
echo "Passed $n finance-v7.11.3 pure unit checks\n";
