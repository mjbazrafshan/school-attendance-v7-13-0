<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/finance_payment_service.php';
$n=0;
function check7112(bool $yes,string $label):void{global $n;if(!$yes)throw new RuntimeException($label);$n++;}
check7112(FinancePaymentService::positive('150000')===150000,'positive money');
check7112(FinancePaymentService::method('pos')==='pos','method pos');
check7112(FinancePaymentService::method('card_transfer')==='card_transfer','method transfer');
check7112(FinancePaymentService::method('cash')==='cash','method cash');
check7112(FinancePaymentService::date('2026-11-25')==='2026-11-25','valid date');
$cases=[fn()=>FinancePaymentService::positive('0'),fn()=>FinancePaymentService::positive('-1'),fn()=>FinancePaymentService::positive('12.2'),fn()=>FinancePaymentService::positive('999999999999999999999999999999'),fn()=>FinancePaymentService::method('bank'),fn()=>FinancePaymentService::date('2026-02-30')];
foreach($cases as $fn){try{$fn();throw new RuntimeException('invalid input accepted');}catch(InvalidArgumentException|OverflowException $e){$n++;}}
$p=FinancePaymentService::plan(110,[['id'=>5,'amount'=>90],['id'=>6,'amount'=>70]]);
check7112($p['allocations'][5]===90&&$p['allocations'][6]===20&&$p['unallocated']===0,'FIFO allocations');
$p=FinancePaymentService::plan(200,[['id'=>5,'amount'=>90]]);
check7112($p['allocations'][5]===90&&$p['unallocated']===110,'unallocated credit');
$p=FinancePaymentService::plan(12,[]);check7112($p['unallocated']===12,'no charges becomes credit');
check7112(FinanceLedger::balance(100,0,[['amount'=>100],['amount'=>50,'reversed'=>true]])===0,'reversal excluded');
echo "Passed $n finance-v7.11.2 pure unit checks\n";
