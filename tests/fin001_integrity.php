<?php
/** FIN-001 financial lifecycle, real InnoDB lock handoffs and read-only reconciliation. */
declare(strict_types=1);

define('SEC001_HELPERS_ONLY', true);
require __DIR__.'/sec001_personnel.php';
require_once __DIR__.'/../includes/student_history.php';
require_once __DIR__.'/../includes/finance_rules_service.php';
require_once __DIR__.'/../includes/finance_adjustment_service.php';
require_once __DIR__.'/../includes/finance_refund_service.php';
require_once __DIR__.'/../includes/finance_installment_service.php';
require __DIR__.'/qa/finance_reconciliation.php';
require __DIR__.'/qa/finance_r1.php';
require __DIR__.'/qa/finance_r2.php';

const FIN_DATE = '2026-03-01';
const FIN_REASON = 'Synthetic verification';

function fin_scalar(PDO $pdo, string $sql, array $params = []): int
{
    $q = $pdo->prepare($sql);
    $q->execute($params);
    return FinanceLedger::money((string)$q->fetchColumn());
}

function fin_insert(PDO $pdo, string $sql, array $params): int
{
    $pdo->prepare($sql)->execute($params);
    return (int)$pdo->lastInsertId();
}

function fin_student(PDO $pdo, string $code, ?int $classId): int
{
    return fin_insert($pdo,'INSERT INTO students(student_code,first_name,last_name,class_id) VALUES(?,?,?,?)',
        [$code,'آزمایشی','ساختگی',$classId]);
}

function fin_rule(PDO $pdo, int $classId, int $admin, int $amount, int $count = 1, string $firstDue = '2026-02-01'): int
{
    $code = 'fin_'.bin2hex(random_bytes(5));
    $rule = fin_insert($pdo,'INSERT INTO finance_rules(academic_year_id,code,title,amount_toman,installment_count,created_by) VALUES(1,?,?,?,?,?)',
        [$code,$code,$amount,$count,$admin]);
    $pdo->prepare('INSERT INTO finance_rule_scopes(rule_id,class_id,scope_key) VALUES(?,?,?)')->execute([$rule,$classId,FinanceRulesService::scopeKey(null,null,$classId)]);
    $due = $pdo->prepare('INSERT INTO finance_rule_due_dates(rule_id,installment_no,due_date) VALUES(?,?,?)');
    for ($i=0; $i<$count; $i++) {
        $date = (new DateTimeImmutable($firstDue))->modify('+'.$i.' month')->format('Y-m-d');
        $due->execute([$rule,$i+1,$date]);
    }
    return $rule;
}

function fin_charge(PDO $pdo, int $rule, int $student): int
{
    return fin_scalar($pdo,'SELECT id FROM finance_student_charges WHERE rule_id=? AND student_id=?',[$rule,$student]);
}

function fin_pay(PDO $pdo, int $student, int|string $amount, int $admin, string $key, int $year = 1, string $method = 'cash', ?string $reference = null): array
{
    return FinancePaymentService::receive($pdo,$student,$year,$amount,$method,FIN_DATE,$admin,$reference,hash('sha256',$key));
}

function fin_expect_error(callable $fn, string $class, string $label): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        stab_check(get_class($e)===$class,$label);
        return;
    }
    stab_check(false,$label);
}

function fin_totals(PDO $pdo, int $student, int $balance, int $charges, int $adjustments = 0, int $refunds = 0, int $year = 1): bool
{
    return FinanceLedger::studentYear($pdo,$student,$year) === [
        'charges'=>$charges,'adjustments'=>$adjustments,'refunds'=>$refunds,'balance'=>$balance,
        'debt'=>max(0,$balance),'credit'=>max(0,-$balance),
    ];
}

function fin_dispatch(PDO $pdo, array $op): mixed
{
    [$action, $args] = $op;
    return match ($action) {
        'pay' => fin_pay($pdo,...$args),
        'adjust' => FinanceAdjustmentService::review($pdo,...$args),
        'refund' => FinanceRefundService::review($pdo,...$args),
        'reverse' => FinancePaymentService::reverse($pdo,...$args),
        'publish' => FinanceRulesService::publish($pdo,...$args),
        'enroll' => fin_enroll($pdo,...$args),
        'issue' => FinanceChargeReview::issue($pdo,...$args),
        'policy' => fin_r1_change($pdo,...$args),
        'self' => fin_r1_self($pdo,...$args),
    };
}

function fin_enroll(PDO $pdo, int $student, int $class, int $actor): void
{
    $pdo->beginTransaction();
    try {
        set_student_class($pdo,$student,$class,$actor);
        $pdo->query('SELECT GET_LOCK(@fin_gate, 20)')->fetchColumn();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function fin_pdo(array $settings): PDO
{
    $pdo = new PDO('mysql:host='.$settings['host'].';port='.$settings['port'].';charset=utf8mb4',
        $settings['user'],$settings['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=15');
    return $pdo;
}

function fin_child(string $database, array $operation, ?string $gate = null): array
{
    $process = proc_open([PHP_BINARY,__FILE__,'--worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start financial worker');
    fwrite($pipes[0],json_encode([$database,$operation,$gate],JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    stream_set_timeout($pipes[1],22);
    return [$process,$pipes[1]];
}

function fin_reply(array $child): array
{
    return json_decode((string)fgets($child[1]),true,512,JSON_THROW_ON_ERROR);
}

function fin_close(array $child): void
{
    if (proc_get_status($child[0])['running']) proc_terminate($child[0]);
    fclose($child[1]);
    proc_close($child[0]);
}

function fin_wait(callable $ready, string $label): void
{
    $deadline=hrtime(true)+5_000_000_000;
    do {
        if ($ready()) return;
        usleep(200000);
    } while (hrtime(true)<$deadline);
    throw new RuntimeException('Missing InnoDB synchronization for '.$label);
}

function fin_wait_row(PDO $observer, int $thread, string $database, string $table): void
{
    $tables=$table==='enrollment' ? ['students','school_classes'] : [$table,$table];
    $sql = 'SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w
        JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id
        JOIN information_schema.INNODB_LOCKS l ON l.lock_id=w.requested_lock_id
        WHERE t.trx_mysql_thread_id=? AND l.lock_table IN (?,?)';
    try {
        fin_wait(fn()=>fin_scalar($observer,$sql,[$thread,"`$database`.`{$tables[0]}`","`$database`.`{$tables[1]}`"])>0,$table);
    } catch (RuntimeException $e) {
        foreach ($observer->query('SELECT t.trx_mysql_thread_id,l.lock_table FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id JOIN information_schema.INNODB_LOCKS l ON l.lock_id=w.requested_lock_id') as $row) {
            fwrite(STDERR, 'Lock waiter '.(int)$row['trx_mysql_thread_id'].' on '.preg_replace('/^.*\./','',$row['lock_table'])."\n");
        }
        $q=$observer->prepare('SELECT STATE FROM information_schema.PROCESSLIST WHERE ID=?');$q->execute([$thread]);
        fwrite(STDERR,'Expected waiter '.$thread.' state '.($q->fetchColumn()?:'absent')."\n");
        throw $e;
    }
}

function fin_race(PDO $pdo, string $database, array $first, array $second, string $table = 'students'): array
{
    $gate = $database.'_barrier';
    if (fin_scalar($pdo,'SELECT GET_LOCK(?,0)',[$gate])!==1) throw new RuntimeException('Financial barrier unavailable');
    $children = [];
    try {
        $children[] = fin_child($database,$first,$gate);
        $firstId = fin_reply($children[0])['thread'];
        fin_wait(fn()=>fin_scalar($pdo,"SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID=? AND STATE='User lock'",[$firstId])===1,'first writer gate');
        $children[] = fin_child($database,$second);
        $secondId = fin_reply($children[1])['thread'];
        fin_wait_row($pdo,$secondId,$database,$table);
        fin_scalar($pdo,'SELECT RELEASE_LOCK(?)',[$gate]);
        return [fin_reply($children[0]),fin_reply($children[1])];
    } finally {
        $pdo->prepare('DO RELEASE_LOCK(?)')->execute([$gate]);
        foreach ($children as $child) fin_close($child);
    }
}

function fin_lifecycle(PDO $pdo, int $admin, int $reviewer, int $student, int $other): array
{
    $rule=fin_rule($pdo,1,$admin,101,2);
    $later=fin_rule($pdo,1,$admin,40,1,'2026-05-01');
    stab_check(FinanceRulesService::preview($pdo,$rule)['count']===1 && FinanceRulesService::publish($pdo,$rule,$admin,1)===1
        && FinanceRulesService::publish($pdo,$later,$admin,1)===1,'scoped publication produces one charge per rule');
    fin_expect_error(fn()=>FinanceRulesService::publish($pdo,$rule,$admin,1),RuntimeException::class,'duplicate publication rejected');
    $charge=fin_charge($pdo,$rule,$student);
    $initial=FinanceInstallmentService::forStudentYear($pdo,$student,1,'2026-02-01')[0]['installments'];
    stab_check(array_column($initial,'amount')===[51,50] && array_column($initial,'overdue')===[0,0],'exact remainder and due-today boundary');
    fin_expect_error(fn()=>FinanceRulesService::validateDueDates(2,['2026-02-01','2026-02-01']),InvalidArgumentException::class,'duplicate due date rejected');
    fin_expect_error(fn()=>FinanceLedger::equalInstallments(100,25),InvalidArgumentException::class,'installment count ceiling');
    foreach (['pos','card_transfer'] as $method) {
        fin_expect_error(fn()=>fin_pay($pdo,$student,35,$admin,'noref-'.$method,1,$method),InvalidArgumentException::class,'reference required for '.$method);
    }
    $p=fin_pay($pdo,$student,35,$admin,'life-1');
    $saved=FinancePaymentService::receipt($pdo,$p['payment_id']);
    stab_check($p['allocated']===35 && $p['unallocated']===0 && fin_totals($pdo,$student,106,141),'cash partial payment updates ledger');
    $replay=fin_pay($pdo,$student,35,$admin,'life-1');
    stab_check($replay['replay']===true && $replay['payment_id']===$p['payment_id'] && $replay['receipt_no']===$p['receipt_no'],'identical key returns original receipt');
    fin_expect_error(fn()=>fin_pay($pdo,$other,35,$admin,'life-1'),RuntimeException::class,'key cannot be reused for another student');
    fin_expect_error(fn()=>fin_pay($pdo,$student,36,$admin,'life-1'),RuntimeException::class,'key cannot be reused for another amount');
    $reject=FinanceAdjustmentService::request($pdo,$charge,20,'discount',FIN_REASON,$admin);
    $waiver=FinanceAdjustmentService::request($pdo,$charge,25,'waiver',FIN_REASON,$admin);
    stab_check(fin_totals($pdo,$student,106,141),'pending requests leave balance intact');
    FinanceAdjustmentService::review($pdo,$reject,$admin,false);
    stab_check(fin_totals($pdo,$student,106,141),'rejected discount leaves balance intact');
    FinanceAdjustmentService::review($pdo,$waiver,$reviewer,true,FIN_REASON);
    fin_expect_error(fn()=>FinanceAdjustmentService::review($pdo,$waiver,$reviewer,true,FIN_REASON),RuntimeException::class,'waiver review applies once');
    $tooMuch=FinanceAdjustmentService::request($pdo,$charge,42,'discount',FIN_REASON,$admin);
    fin_expect_error(fn()=>FinanceAdjustmentService::review($pdo,$tooMuch,$reviewer,true,FIN_REASON),RuntimeException::class,'discount cannot consume allocated funds');
    $rows=FinanceInstallmentService::forStudentYear($pdo,$student,1,'2026-03-01')[0]['installments'];
    stab_check(array_column($rows,'net_due')===[51,25] && array_column($rows,'paid')===[35,0] && array_column($rows,'overdue')===[16,0],
        'discount cuts latest installment and payment applies to earliest installment');
    $excess=fin_pay($pdo,$student,96,$admin,'life-2',1,'pos','synthetic-pos');
    stab_check($excess['allocated']===81 && $excess['unallocated']===15
        && fin_scalar($pdo,'SELECT amount_toman FROM finance_payment_allocations WHERE payment_id=? AND charge_id=?',[$excess['payment_id'],$charge])===41
        && fin_totals($pdo,$student,-15,141,25),'FIFO spans charges and leaves credit');
    $refund=FinanceRefundService::request($pdo,$excess['payment_id'],10,FIN_REASON,FIN_DATE,$admin);
    $denied=FinanceRefundService::request($pdo,$excess['payment_id'],16,FIN_REASON,FIN_DATE,$admin);
    fin_expect_error(fn()=>FinanceRefundService::review($pdo,$denied,$reviewer,true,FIN_REASON),RuntimeException::class,'original receipt caps refunds');
    FinanceRefundService::review($pdo,$denied,$admin,false);
    stab_check(fin_totals($pdo,$student,-15,141,25),'pending and rejected refunds have no ledger effect');
    fin_r1_change($pdo,$admin,FinanceApprovalPolicy::SINGLE,'0');
    fin_r1_self($pdo,$admin,'refund',$refund);
    fin_r1_change($pdo,$admin,FinanceApprovalPolicy::DUAL,FinanceApprovalPolicy::state($pdo)['revision']);
    stab_check(fin_totals($pdo,$student,-5,141,25,10),'same-administrator refund changes credit once');
    fin_expect_error(fn()=>FinancePaymentService::reverse($pdo,$excess['payment_id'],$admin,FIN_REASON),RuntimeException::class,'receipt with refund cannot be reversed');
    FinancePaymentService::reverse($pdo,$p['payment_id'],$admin,FIN_REASON);
    fin_expect_error(fn()=>FinancePaymentService::reverse($pdo,$p['payment_id'],$admin,FIN_REASON),RuntimeException::class,'duplicate reversal rejected');
    $reversed=FinancePaymentService::receipt($pdo,$p['payment_id']);
    unset($saved['reversed_at'],$saved['reversal_reason'],$reversed['reversed_at'],$reversed['reversal_reason']);
    $closed=FinanceRefundService::request($pdo,$p['payment_id'],1,FIN_REASON,FIN_DATE,$admin);
    fin_expect_error(fn()=>FinanceRefundService::review($pdo,$closed,$reviewer,true,FIN_REASON),RuntimeException::class,'reversed receipts cannot be refunded');
    $rows=FinanceInstallmentService::forStudentYear($pdo,$student,1,'2026-03-02')[0]['installments'];
    stab_check($saved===$reversed && array_column($rows,'overdue')===[10,25] && fin_totals($pdo,$student,30,141,25,10),
        'reversal preserves original receipt and restores outstanding installments; remaining credit explains the difference');
    fin_pay($pdo,$student,12,$admin,'life-old',2,'card_transfer','synthetic-transfer');
    stab_check(fin_totals($pdo,$student,30,141,25,10) && fin_totals($pdo,$student,-12,0,0,0,2)
        && fin_totals($pdo,$other,0,0),'student and academic-year isolation');
    return [$charge,$excess['payment_id']];
}

function fin_concurrency(PDO $pdo, string $database, int $admin, int $reviewer, int $student, int $other, int $large): void
{
    $rule=fin_rule($pdo,2,$admin,100);
    FinanceRulesService::publish($pdo,$rule,$admin,1);
    $charge=fin_charge($pdo,$rule,$student);
    $req=FinanceAdjustmentService::request($pdo,$charge,40,'discount',FIN_REASON,$admin);
    $pay=['pay',[$student,70,$admin,'race-first']];
    [$a,$b]=fin_race($pdo,$database,$pay,['adjust',[$req,$reviewer,true,FIN_REASON]]);
    stab_check($a['ok'] && !$b['ok'] && $b['error']==='RuntimeException' && fin_totals($pdo,$student,30,100)
        && fin_scalar($pdo,"SELECT COUNT(*) FROM finance_adjustment_requests WHERE id=? AND state='pending'",[$req])===1,
        'payment/discount lock handoff rejects stale over-adjustment');
    $d1=FinanceAdjustmentService::request($pdo,$charge,20,'discount',FIN_REASON,$admin);
    $d2=FinanceAdjustmentService::request($pdo,$charge,20,'waiver',FIN_REASON,$admin);
    [$a,$b]=fin_race($pdo,$database,['adjust',[$d1,$reviewer,true,FIN_REASON]],['adjust',[$d2,$reviewer,true,FIN_REASON]]);
    stab_check($a['ok'] && !$b['ok'] && $b['error']==='RuntimeException' && fin_totals($pdo,$student,10,100,20),'parallel distinct discounts cannot both exceed remaining charge');
    [$a,$b]=fin_race($pdo,$database,['pay',[$student,6,$admin,'race-2']],['pay',[$student,8,$admin,'race-3']]);
    stab_check($a['ok'] && $b['ok'] && $a['result']['allocated']===6 && $b['result']['allocated']===4
        && $b['result']['receipt_no']===$a['result']['receipt_no']+1 && fin_totals($pdo,$student,-4,100,20),'two simultaneous payments allocate exactly the remaining debt');
    [$a,$b]=fin_race($pdo,$database,['pay',[$student,20,$admin,'same-key']],['pay',[$student,20,$admin,'same-key']]);
    $receipt=$a['result']['payment_id']??0;
    stab_check($a['ok'] && $b['ok'] && $b['result']['replay']===true && $b['result']['payment_id']===$receipt
        && fin_totals($pdo,$student,-24,100,20),'simultaneous duplicate request yields one receipt and audit');
    $r1=FinanceRefundService::request($pdo,$receipt,12,FIN_REASON,FIN_DATE,$admin);
    $r2=FinanceRefundService::request($pdo,$receipt,12,FIN_REASON,FIN_DATE,$admin);
    [$a,$b]=fin_race($pdo,$database,['refund',[$r1,$reviewer,true,FIN_REASON]],['refund',[$r2,$reviewer,true,FIN_REASON]]);
    stab_check($a['ok'] && !$b['ok'] && $b['error']==='RuntimeException' && fin_totals($pdo,$student,-12,100,20,12),
        'two concurrent refunds respect committed original-receipt credit');
    $original=fin_pay($pdo,$student,10,$admin,'reverse-race')['payment_id'];
    $refund=FinanceRefundService::request($pdo,$original,8,FIN_REASON,FIN_DATE,$admin);
    [$a,$b]=fin_race($pdo,$database,['refund',[$refund,$reviewer,true,FIN_REASON]],['reverse',[$original,$admin,FIN_REASON]]);
    stab_check($a['ok'] && !$b['ok'] && $b['error']==='RuntimeException' && fin_totals($pdo,$student,-14,100,20,20),
        'reversal waiting on a committing refund is rejected');
    $another=fin_pay($pdo,$student,10,$admin,'reverse-first')['payment_id'];
    $refund=FinanceRefundService::request($pdo,$another,8,FIN_REASON,FIN_DATE,$admin);
    [$a,$b]=fin_race($pdo,$database,['reverse',[$another,$admin,FIN_REASON]],['refund',[$refund,$reviewer,true,FIN_REASON]]);
    stab_check($a['ok'] && !$b['ok'] && $b['error']==='RuntimeException' && fin_totals($pdo,$student,-14,100,20,20),
        'refund waiting on a committing reversal is rejected');
    [$a,$b]=fin_race($pdo,$database,['pay',[$student,3,$admin,'counter-first']],['pay',[$other,2,$admin,'counter-next']],'finance_receipt_counters');
    stab_check($a['ok'] && $b['ok'] && $b['result']['receipt_no']===$a['result']['receipt_no']+1,
        'different students serialize only on the annual receipt counter');
    $before=FinanceLedger::studentYear($pdo,$other,1);
    [$a,$b]=fin_race($pdo,$database,['pay',[$student,2,$admin,'cross-student-key']],['pay',[$other,2,$admin,'cross-student-key']],'finance_receipt_counters');
    stab_check($a['ok'] && !$b['ok'] && $b['database_code']===1062
        && FinanceLedger::studentYear($pdo,$other,1)===$before
        && fin_scalar($pdo,'SELECT last_receipt_no FROM finance_receipt_counters WHERE academic_year_id=1')===$a['result']['receipt_no'],
        'cross-student request-key race rejects the conflicting receipt and rolls back its counter');
    $public=fin_rule($pdo,2,$admin,22);
    [$a,$b]=fin_race($pdo,$database,['publish',[$public,$admin,1]],['pay',[$student,9,$admin,'publish-first']],'academic_years');
    stab_check($a['ok'] && $b['ok'] && $b['result']['allocated']===9 && fin_totals($pdo,$student,-6,122,20,20),
        'payment after publication allocates against the committed charge');
    $public=fin_rule($pdo,2,$admin,15);
    [$a,$b]=fin_race($pdo,$database,['pay',[$student,5,$admin,'pay-before-pub']],['publish',[$public,$admin,1]],'academic_years');
    stab_check($a['ok'] && $b['ok'] && $a['result']['allocated']===5 && fin_totals($pdo,$student,4,137,20,20),
        'payment before publication keeps original allocation and completes without deadlock');
    $public=fin_rule($pdo,2,$admin,7);
    [$a,$b]=fin_race($pdo,$database,['enroll',[$other,2,$admin]],['publish',[$public,$admin,1]],'enrollment');
    stab_check($a['ok'] && $b['ok'] && $b['result']===2 && fin_charge($pdo,$public,$other)>0,'publication includes enrollment committed ahead of its eligibility read');
    $public=fin_rule($pdo,2,$admin,2);
    [$a,$b]=fin_race($pdo,$database,['publish',[$public,$admin,1]],['enroll',[$large,2,$admin]],'enrollment');
    stab_check($a['ok'] && $b['ok'] && $b['result']===null && fin_scalar($pdo,'SELECT COUNT(*) FROM finance_student_charges WHERE rule_id=? AND student_id=?',[$public,$large])===0,
        'late enrollment does not retroactively receive the published charge');
    $before=FinanceLedger::studentYear($pdo,$other,1);
    fin_enroll($pdo,$other,2,$admin);
    fin_enroll($pdo,$other,3,$admin);
    $pdo->prepare('UPDATE students SET active=0 WHERE id=?')->execute([$other]);
    $pdo->prepare('UPDATE students SET active=1 WHERE id=?')->execute([$other]);
    stab_check(FinanceLedger::studentYear($pdo,$other,1)===$before && fin_scalar($pdo,'SELECT class_id_snapshot FROM finance_student_charges WHERE rule_id=? AND student_id=?',[$public,$other])===2,
        'repeated enrollment, class transfer and reactivation preserve booked charges');
    $pdo->exec('UPDATE academic_years SET is_current=(id=2)');
    try {
        fin_enroll($pdo,$other,4,$admin);
        stab_check(fin_totals($pdo,$other,0,0,0,0,2) && FinanceLedger::studentYear($pdo,$other,1)===$before,
            'academic-year transfer leaves prior-year charges and credit in their original year');
    } finally {
        $pdo->exec('UPDATE academic_years SET is_current=(id=1)');
    }
}

function fin_rollback(PDO $pdo, PDO $observer, string $db, int $admin, int $student): void
{
    $before=FinanceLedger::studentYear($pdo,$student,1);
    $last=fin_scalar($pdo,'SELECT last_receipt_no FROM finance_receipt_counters WHERE academic_year_id=1');
    $audits=fin_scalar($pdo,'SELECT COUNT(*) FROM finance_audit_events');
    $allocations=fin_scalar($pdo,'SELECT COUNT(*) FROM finance_payment_allocations');
    $pdo->exec('SET @fin_fail=1');
    try {
        fin_expect_error(fn()=>fin_pay($pdo,$student,4,$admin,'rollback'),PDOException::class,'forced audit write failure rejects receipt');
    } finally {
        $pdo->exec('SET @fin_fail=NULL');
    }
    stab_check(!$pdo->inTransaction() && $before===FinanceLedger::studentYear($pdo,$student,1)
        && fin_scalar($pdo,'SELECT last_receipt_no FROM finance_receipt_counters WHERE academic_year_id=1')===$last
        && fin_scalar($pdo,'SELECT COUNT(*) FROM finance_payment_allocations')===$allocations
        && fin_scalar($pdo,'SELECT COUNT(*) FROM finance_audit_events')===$audits,'late failure rolls back payment, allocation, counter and audit');
    $pdo->beginTransaction();
    $victim=false;
    $child=null;
    try {
        fin_scalar($pdo,'SELECT last_receipt_no FROM finance_receipt_counters WHERE academic_year_id=1 FOR UPDATE');
        $child=fin_child($db,['pay',[$student,4,$admin,'deadlock']]);
        fin_wait_row($observer,fin_reply($child)['thread'],$db,'finance_receipt_counters');
        try {
            fin_scalar($pdo,'SELECT id FROM students WHERE id=? FOR UPDATE',[$student]);
            $pdo->commit();
        } catch (PDOException $e) {
            if ((int)$e->errorInfo[1]!==1213) throw $e;
            $victim=true;
            if ($pdo->inTransaction()) $pdo->rollBack();
        }
        $result=fin_reply($child);
        stab_check(($victim && $result['ok']) || (!$victim && !$result['ok'] && $result['database_code']===1213),
            'InnoDB reports one deadlock victim and releases its locks');
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($child!==null) fin_close($child);
    }
    $retry=fin_pay($pdo,$student,4,$admin,'deadlock');
    stab_check($retry['receipt_no']===$last+1 && fin_scalar($pdo,'SELECT COUNT(*) FROM finance_audit_events')===$audits+1
        && FinanceLedger::studentYear($pdo,$student,1)['balance']===$before['balance']-4,
        'idempotent retry leaves exactly one committed payment and no receipt gap');
}

function fin_money(PDO $pdo, PDO $observer, int $admin, int $large): void
{
    stab_check(FinanceLedger::balance(0,PHP_INT_MIN,[['amount'=>1]])===PHP_INT_MAX,'representable result never negates PHP_INT_MIN');
    fin_expect_error(fn()=>FinanceLedger::balance(0,PHP_INT_MIN,[]),OverflowException::class,'unrepresentable total fails without float');
    fin_expect_error(fn()=>FinanceLedger::money('9223372036854775808'),OverflowException::class,'out-of-range BIGINT string rejected');
    fin_expect_error(fn()=>fin_pay($pdo,$large,'1.25',$admin,'fraction'),InvalidArgumentException::class,'fractional toman rejected');
    fin_expect_error(fn()=>fin_pay($pdo,$large,-1,$admin,'negative'),InvalidArgumentException::class,'negative receipt rejected');
    stab_check(FinanceLedger::format(PHP_INT_MIN)==='-9,223,372,036,854,775,808','PHP_INT_MIN formats with exact digits');
    $amount=9007199254740993;
    fin_pay($pdo,$large,(string)$amount,$admin,'exact-http');
    stab_check(fin_totals($pdo,$large,-$amount,0) && FinanceLedger::format($amount)==='9,007,199,254,740,993','value above 2^53 survives PDO, ledger and presentation');
    fin_pay($pdo,$large,PHP_INT_MAX,$admin,'max-credit',2);
    $last=fin_scalar($pdo,'SELECT last_receipt_no FROM finance_receipt_counters WHERE academic_year_id=2');
    fin_expect_error(fn()=>fin_pay($pdo,$large,1,$admin,'overflow-credit',2),OverflowException::class,'aggregate payment overflow rejected before commit');
    stab_check(fin_totals($pdo,$large,-PHP_INT_MAX,0,0,0,2)
        && fin_scalar($pdo,'SELECT last_receipt_no FROM finance_receipt_counters WHERE academic_year_id=2')===$last,'overflow does not consume the receipt counter');
    $snapshot=FinanceLedger::readSnapshot($pdo,static function()use($pdo,$observer,$large,$admin){
        $first=FinanceLedger::studentYear($pdo,$large,1);
        fin_pay($observer,$large,1,$admin,'snapshot-race');
        return [$first,FinanceLedger::studentYear($pdo,$large,1)];
    });
    stab_check($snapshot[0]===$snapshot[1] && fin_totals($pdo,$large,-($amount+1),0),'multi-query view preserves one committed snapshot during a concurrent receipt');
}

function fin_http(PDO $pdo, array $settings, string $database, int $student, int $large, int $payment): void
{
    $temp=sys_get_temp_dir().'/fin001_'.bin2hex(random_bytes(6));
    if (!mkdir($temp,0700)) throw new RuntimeException('Cannot create financial test webroot');
    $server=null;
    try {
        $delegate=sec_user($pdo,'fin_delegate');
        sec_user($pdo,'fin_teacher');
        $pupil=sec_user($pdo,'fin_pupil','student');
        $pdo->prepare('INSERT INTO student_accounts(student_id,user_id,must_change_password) VALUES(?,?,0)')->execute([$student,$pupil]);
        $pdo->prepare('INSERT INTO admin_user_permissions VALUES (?,?,1)')->execute([$delegate,'reports']);
        $root=dirname(__DIR__);
        sec_copy_webroot($root,$temp.'/app');
        $paths=['admin/finance_adjustments.php','admin/finance_payments.php','admin/finance_receipt.php','admin/finance_refunds.php',
            'admin/finance_reports.php','admin/finance_rules.php','admin/finance_settings.php','admin/finance_student.php','student/finance.php',
            'includes/finance_ledger.php','includes/finance_installment_service.php','includes/finance_payment_service.php','includes/finance_rules_service.php',
            'includes/finance_adjustment_service.php','includes/finance_refund_service.php','includes/finance_visibility.php',
            'includes/finance_approval_policy.php','includes/finance_review_controls.php','includes/finance_charge_review.php','admin/finance_charge_review.php'];
        foreach ($paths as $relative) {
            $target=$temp.'/app/'.$relative;
            if (!is_dir(dirname($target))) mkdir(dirname($target),0700,true);
            if (!copy(stab_authorized_source($root,$relative),$target)) throw new RuntimeException('Cannot copy financial web fixture');
        }
        stab_webroot_config($settings,$temp,$database,bin2hex(random_bytes(32)));
        $router=$temp.'/router.php';
        file_put_contents($router,'<?php $_SERVER["HTTPS"]="on"; return false;');
        $socket=stream_socket_server('tcp://127.0.0.1:0');
        $address=stream_socket_get_name($socket,false);
        fclose($socket);
        $server=proc_open([PHP_BINARY,'-d','session.save_path='.$temp.'/sessions','-d','display_errors=1','-S',$address,'-t',$temp.'/app',$router],
            [0=>['file','/dev/null','r'],1=>['file',$temp.'/server.log','a'],2=>['file',$temp.'/server.log','a']],$pipes);
        if (!is_resource($server)) throw new RuntimeException('Cannot start financial HTTP server');
        fin_wait(static function()use($address){
            $probe=@stream_socket_client('tcp://'.$address,$code,$message,0.1);
            if ($probe===false) return false;
            fclose($probe);
            return true;
        },'HTTP listener');
        $clients=[];
        foreach (['admin','delegate','teacher','pupil'] as $name) {
            $clients[$name]=new SecHttp($address);
            stab_check($clients[$name]->login('fin_'.$name,'OldSynthetic42!'),'real HTTP authentication for synthetic '.$name);
        }
        $admin=$clients['admin'];
        $profile='/admin/finance_student.php?student_id='.$student.'&year_id=1';
        $receipt='/admin/finance_receipt.php?id='.$payment;
        $report='/admin/finance_reports.php?year_id=1&as_of=2026-03-01';
        $pay='/admin/finance_payments.php?student_id='.$student.'&year_id=1';
        $routes=[$profile,$receipt,$report,$pay,'/admin/finance_adjustments.php','/admin/finance_refunds.php','/admin/finance_rules.php','/admin/finance_settings.php'];
        $anonymous=new SecHttp($address);
        foreach ($routes as $route) {
            stab_check($anonymous->request($route)[0]===302,'anonymous finance access redirects');
            foreach (['delegate','teacher','pupil'] as $name) {
                stab_check($clients[$name]->request($route)[0]===403,$name.' cannot access administrator finance route');
            }
        }
        stab_check($clients['pupil']->request('/student/finance.php')[0]===404,'student visibility defaults off');
        $form=['action'=>'receive','student_id'=>$student,'year_id'=>1,'amount_toman'=>'1','method'=>'cash',
            'received_on'=>FIN_DATE,'request_key'=>hash('sha256','http-replay')];
        $count=fin_scalar($pdo,'SELECT COUNT(*) FROM finance_payments');
        stab_check($admin->request($pay,$form)[0]===419 && fin_scalar($pdo,'SELECT COUNT(*) FROM finance_payments')===$count,
            'missing CSRF cannot post a receipt');
        $form['_csrf']=$admin->csrf($pay);
        $first=$admin->request($pay,$form);
        $repeat=$admin->request($pay,$form);
        preg_match('/^Location: (.+)$/mi',$first[2],$location);
        stab_check($first[0]===302 && $repeat[0]===302 && isset($location[1]) && str_contains($repeat[2],trim($location[1]))
            && fin_scalar($pdo,'SELECT COUNT(*) FROM finance_payments')===$count+1,'repeated HTTP POST redirects to same receipt and commits once');
        $pdo->exec("CREATE TRIGGER fin_http_failure BEFORE INSERT ON finance_payments FOR EACH ROW
            BEGIN IF NEW.reference_no='synthetic-internal' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC_DB_DETAIL'; END IF; END");
        try {
            $form['request_key']=hash('sha256','http-fail');
            $form['reference_no']='synthetic-internal';
            $admin->request($pay,$form);
            [$status,$body]=$admin->request($pay);
            stab_check($status===200 && str_contains($body,'عملیات انجام نشد') && !str_contains($body,'SYNTHETIC_DB_DETAIL')
                && fin_scalar($pdo,'SELECT COUNT(*) FROM finance_payments')===$count+1,'HTTP database error is generic and leaves no new receipt');
        } finally {
            $pdo->exec('DROP TRIGGER fin_http_failure');
        }
        $largeProfile='/admin/finance_student.php?student_id='.$large.'&year_id=1';
        [$status,$body]=$admin->request($largeProfile);
        stab_check($status===200 && str_contains($body,'9,007,199,254,740,993'),'HTML profile shows exact stored payment digits');
        [$status,$body,$headers]=$admin->request($report.'&format=csv');
        stab_check($status===200 && str_contains($headers,'school-finance-report.csv') && str_starts_with($body,"\xEF\xBB\xBF")
            && str_contains($body,'9007199254740994') && str_contains($body,'آزمایشی') && !str_contains($body,'9223372036854775807'),
            'Persian UTF-8 CSV matches the current-year ledger exactly');
        stab_check($admin->request($report)[0]===200 && $admin->request('/admin/finance_reports.php?as_of=2026-02-30')[0]===400
            && $admin->request($receipt)[0]===200,'HTML report, date validation and printable receipt work');
        $pdo->exec('UPDATE finance_settings SET enabled=1 WHERE id=1');
        try {
            $pupil=$clients['pupil'];
            [$status,$body]=$pupil->request('/student/finance.php?student_id='.$large.'&year_id=1');
            stab_check($status===200 && str_contains($body,'پرونده مالی من') && !str_contains($body,'9,007,199,254,740,993'),
                'student profile ignores a different student identifier');
            stab_check($pupil->request('/student/finance.php?year_id=999')[0]===404,'student cannot request an unrelated year');
        } finally {
            $pdo->exec('UPDATE finance_settings SET enabled=0 WHERE id=1');
        }
        fin_r1_http($pdo,$clients,$anonymous,$student);
        fin_r2_http($pdo,$clients['admin']);
    } finally {
        if (is_resource($server)) {proc_terminate($server);proc_close($server);}
        stab_remove_tree($temp);
    }
}

$path=getenv('STAB001_TEST_CONFIG');
if (!$path || !is_file($path)) exit(2);
$settings=require $path;
if (($settings['disposable']??false)!==true || ($settings['host']??'')!=='127.0.0.1' || !isset($settings['database_scope'])) exit(2);
$prefix=stab_database_prefix($settings,'fin001');
$pdo=fin_pdo($settings);
ini_set('session.use_cookies','0');
session_cache_limiter('');
session_save_path(sys_get_temp_dir());
session_start();
if (($argv[1]??'')==='--worker') {
    [$database,$operation,$gate]=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    if (!preg_match('/\A'.$prefix.'[a-f0-9]{16}\z/',$database)) exit(2);
    $pdo->exec('USE `'.$database.'`');
    $pdo->prepare('SET @fin_gate=?')->execute([$gate]);
    echo json_encode(['thread'=>(int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn()])."\n";
    flush();
    try {
        $reply=['ok'=>true,'result'=>fin_dispatch($pdo,$operation)];
    } catch (Throwable $e) {
        $reply=['ok'=>false,'error'=>get_class($e),'database_code'=>$e instanceof PDOException?(int)($e->errorInfo[1]??0):null];
    }
    session_destroy();
    echo json_encode($reply,JSON_THROW_ON_ERROR)."\n";
    exit;
}
$database=$prefix.bin2hex(random_bytes(8));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$database.'`');
    $observer=fin_pdo($settings);
    $observer->exec('USE `'.$database.'`');
    stab_sql($pdo,file_get_contents(__DIR__.'/../database/schema.sql'));
    echo 'PHP '.PHP_VERSION.' / '.$pdo->query('SELECT VERSION()')->fetchColumn()."\n";
    $pdo->exec("INSERT INTO academic_years(id,name,is_current) VALUES(1,'Synthetic current',1),(2,'Synthetic prior',0);
        INSERT INTO majors(id,title) VALUES(1,'Synthetic major'),(2,'Synthetic second major');
        INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES
            (1,1,1,1,'Synthetic lifecycle','F1'),(2,1,1,1,'Synthetic concurrency','F2'),(3,1,2,2,'Synthetic transfer','F3'),(4,2,2,2,'Synthetic other year','F4')");
    $admin=sec_user($pdo,'fin_admin','admin');
    $reviewer=sec_user($pdo,'fin_reviewer','admin');
    stab_check(FinanceApprovalPolicy::state($pdo)===['mode'=>FinanceApprovalPolicy::DUAL,'revision'=>'0'],'default audited approval policy is dual_admin');
    $student=fin_student($pdo,'fin-lifecycle',1);
    $racing=fin_student($pdo,'fin-racing',2);
    $other=fin_student($pdo,'fin-other',null);
    $large=fin_student($pdo,'fin-large',3);
    $pdo->exec("CREATE TRIGGER fin_audit_barrier BEFORE INSERT ON finance_audit_events FOR EACH ROW
        BEGIN
            IF @fin_fail=1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit rollback'; END IF;
            IF @fin_gate IS NOT NULL AND GET_LOCK(@fin_gate,20)<>1 THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic barrier timeout';
            END IF;
        END");
    [$charge,$receipt]=fin_lifecycle($pdo,$admin,$reviewer,$student,$other);
    fin_concurrency($pdo,$database,$admin,$reviewer,$racing,$other,$large);
    fin_rollback($pdo,$observer,$database,$admin,$racing);
    fin_money($pdo,$observer,$admin,$large);
    fin_r1_policy($pdo,$observer,$database,$admin,$reviewer,$charge);
    fin_r1_charges($pdo,$database,$admin);
    fin_http($pdo,$settings,$database,$student,$large,$receipt);
    $checks=fin_reconcile($pdo);
    foreach ($checks as $name=>$count) stab_check($count===0,'reconciliation '.$name);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE finance_installments SET amount_toman=amount_toman+1 WHERE charge_id=?')->execute([$charge]);
        $pdo->prepare('INSERT INTO finance_payment_allocations(payment_id,charge_id,amount_toman) VALUES(?,?,1)')->execute([$receipt,fin_scalar($pdo,'SELECT MIN(id) FROM finance_student_charges WHERE student_id=?',[$racing])]);
        $pdo->exec("UPDATE finance_audit_events SET action_key='finance.discount.approve.dual_admin.self' WHERE action_key='finance.discount.approve.single_admin.self' ORDER BY id LIMIT 1");
        $bad=fin_reconcile($pdo);
        stab_check($bad['installments']===1 && $bad['allocation_scope']===1,'reconciliation detects synthetic amount and cross-student corruption');
        stab_check($bad['approval_policy']===1,'reconciliation detects a synthetic violation of the recorded approval policy');
    } finally {
        $pdo->rollBack();
    }
    stab_check(fin_reconcile($pdo)===$checks,'reconciliation is read-only and controlled corruption rolls back');
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
    session_destroy();
}
