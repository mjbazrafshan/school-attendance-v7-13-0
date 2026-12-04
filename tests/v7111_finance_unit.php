<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/finance_rules_service.php';
$n=0;function verify(bool $ok,string $message):void{global $n;if(!$ok)throw new RuntimeException($message);$n++;}
verify(FinanceRulesService::scopeKey(null,null,null)==='grade:0|major:0|class:0','all scope');
verify(FinanceRulesService::scopeKey(1,2,3)==='grade:1|major:2|class:3','specific scope');
verify(FinanceRulesService::validateDueDates(2,['2026-12-01','2027-01-01'])===['2026-12-01','2027-01-01'],'dates ok');
foreach([['2026-02-30'],['2026-12-01','2026-12-01'],['2026-13-01']] as $dates){
 try{FinanceRulesService::validateDueDates(count($dates),$dates);throw new RuntimeException('accepted bad date');}
 catch(InvalidArgumentException $e){$n++;}
}
try{FinanceRulesService::requireDraft(['state'=>'published']);throw new RuntimeException('accepted published rule');}catch(RuntimeException $e){if($e->getMessage()==='accepted published rule')throw $e;$n++;}
FinanceRulesService::requireDraft(['state'=>'draft']);$n++;
verify(array_sum(FinanceLedger::equalInstallments(1001,4))===1001,'splits preserve money');
echo "Passed $n finance-v7.11.1 pure unit checks\n";
