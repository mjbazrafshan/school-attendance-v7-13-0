<?php
declare(strict_types=1);
require __DIR__.'/../includes/finance_ledger.php';
function check7110(bool $ok, string $label): void { if (!$ok) throw new RuntimeException('FAILED: '.$label); echo "OK: $label\n"; }
check7110(FinanceLedger::balance(500000,0,[])===500000,'initial debt');
check7110(FinanceLedger::balance(500000,0,[['amount'=>150000]])===350000,'partial payment');
check7110(FinanceLedger::balance(500000,0,[['amount'=>500000]])===0,'paid in full');
check7110(FinanceLedger::balance(500000,0,[['amount'=>600000]])===-100000,'credit');
check7110(FinanceLedger::balance(500000,100000,[['amount'=>200000]])===200000,'discount');
check7110(FinanceLedger::balance(500000,0,[['amount'=>200000,'reversed'=>true]])===500000,'reversal');
check7110(FinanceLedger::balance(500000,0,[['amount'=>200000],['amount'=>100000,'reversed'=>true]])===300000,'partial reversal is excluded');
check7110(FinanceLedger::balance(500000,0,[['amount'=>600000]],100000)===0,'refund');
check7110(FinanceLedger::equalInstallments(1000001,4)===[250001,250000,250000,250000],'exact installments');
check7110(FinanceLedger::equalInstallments(0,4)===[0,0,0,0],'zero installments');
check7110(FinanceLedger::allocateFifo(130,[['id'=>1,'amount'=>100],['id'=>2,'amount'=>80]])===['allocations'=>[1=>100,2=>30],'unallocated'=>0],'FIFO allocation');
check7110(FinanceLedger::allocateFifo(250,[['id'=>1,'amount'=>100],['id'=>2,'amount'=>80]])===['allocations'=>[1=>100,2=>80],'unallocated'=>70],'unallocated credit');
try { FinanceLedger::money('10.5'); throw new RuntimeException('Expected exception'); } catch (InvalidArgumentException $e) { echo "OK: rejects decimal money\n"; }
try { FinanceLedger::checkedAdd(PHP_INT_MAX, 1); throw new RuntimeException('Expected exception'); } catch (OverflowException $e) { echo "OK: rejects overflow\n"; }
