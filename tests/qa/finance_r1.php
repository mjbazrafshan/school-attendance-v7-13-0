<?php
/** FIN-001-R1 checks run inside the same disposable database-backed suite. */
declare(strict_types=1);
require_once __DIR__.'/../../includes/finance_charge_review.php';

const FIN_R1_PASSWORD='OldSynthetic42!';

function fin_r1_session(PDO $pdo,int $actor): void
{
    $_SESSION=['user_id'=>$actor,'_auth_since'=>time(),'_last_seen'=>time(),
        '_security_generation'=>$pdo->query('SELECT auth_generation FROM system_security_state WHERE id=1')->fetchColumn()];
}

function fin_r1_change(PDO $pdo,int $actor,string $next,string $revision): void
{
    fin_r1_session($pdo,$actor);
    FinanceApprovalPolicy::change($pdo,$actor,$next,$revision,FIN_R1_PASSWORD,FIN_REASON);
}

function fin_r1_confirm(PDO $pdo,int $actor,string $kind,int $id): string
{
    fin_r1_session($pdo,$actor);
    FinanceApprovalPolicy::confirmSelf($pdo,$actor,$kind,$id,FIN_R1_PASSWORD);
    return FinanceApprovalPolicy::pendingToken($actor,$kind,$id);
}

function fin_r1_self(PDO $pdo,int $actor,string $kind,int $id): void
{
    $proof=fin_r1_confirm($pdo,$actor,$kind,$id);
    if ($kind==='discount') FinanceAdjustmentService::review($pdo,$id,$actor,true,FIN_REASON,$proof);
    else FinanceRefundService::review($pdo,$id,$actor,true,FIN_REASON,$proof);
}

function fin_r1_policy(PDO $pdo,PDO $observer,string $database,int $admin,int $reviewer,int $charge): void
{
    $request=static fn()=>FinanceAdjustmentService::request($pdo,$charge,1,'discount',FIN_REASON,$admin);
    $approve=static fn(int $id,int $actor,?string $proof=null)=>FinanceAdjustmentService::review($pdo,$id,$actor,true,FIN_REASON,$proof);
    $state=static fn()=>FinanceApprovalPolicy::state($pdo);
    $stored=static fn(int $id,string $key)=>fin_scalar($pdo,"SELECT COUNT(*) FROM finance_audit_events WHERE entity_type='finance_adjustment_requests' AND entity_id=? AND action_key=? AND reason=?",[$id,$key,FIN_REASON]);
    $teacher=sec_user($pdo,'fin_policy_teacher');
    $before=$state();
    $a=$request(); $b=$request();
    fin_expect_error(fn()=>$approve($a,$admin),RuntimeException::class,'dual administrator mode rejects own discount at service boundary');
    fin_expect_error(fn()=>$approve($a,$teacher),RuntimeException::class,'service rejects teacher approval');
    fin_expect_error(fn()=>FinanceAdjustmentService::review($pdo,$a,$reviewer,true,'  '),RuntimeException::class,'blank approval reason rejected');
    $approve($a,$reviewer);
    stab_check($stored($a,'finance.discount.approve.dual_admin.distinct')===1,'distinct dual approval records mode and explicit reason exactly once');
    fin_expect_error(fn()=>fin_r1_change($pdo,$teacher,FinanceApprovalPolicy::SINGLE,$before['revision']),RuntimeException::class,'teacher cannot change finance policy in service');
    fin_r1_session($pdo,$admin);
    fin_expect_error(fn()=>FinanceApprovalPolicy::change($pdo,$admin,FinanceApprovalPolicy::SINGLE,$before['revision'],'invalid',FIN_REASON),RuntimeException::class,'policy change requires current password');
    $pdo->exec('SET @fin_fail=1');
    try {
        fin_expect_error(fn()=>fin_r1_change($pdo,$admin,FinanceApprovalPolicy::SINGLE,$before['revision']),PDOException::class,'policy audit failure rolls back');
    } finally { $pdo->exec('SET @fin_fail=NULL'); }
    stab_check($state()===$before,'failed policy audit does not change policy');
    fin_r1_change($pdo,$admin,FinanceApprovalPolicy::SINGLE,$before['revision']);
    $single=$state();
    stab_check(FinanceApprovalPolicy::state($observer)===$single && $single['mode']===FinanceApprovalPolicy::SINGLE
        && fin_scalar($pdo,"SELECT COUNT(*) FROM finance_adjustment_requests WHERE id=? AND state='pending'",[$b])===1,
        'policy persists across connections and leaves pending decisions untouched');
    fin_expect_error(fn()=>$approve($b,$admin),RuntimeException::class,'single mode rejects missing reconfirmation');
    fin_expect_error(fn()=>FinanceApprovalPolicy::confirmSelf($pdo,$admin,'discount',$b,'invalid'),RuntimeException::class,'single mode rejects invalid current password');
    $c=$request();
    $token=fin_r1_confirm($pdo,$admin,'discount',$b);
    fin_expect_error(fn()=>$approve($c,$admin,$token),RuntimeException::class,'reconfirmation is bound to the exact request');
    fin_expect_error(fn()=>$approve($b,$admin,$token),RuntimeException::class,'reconfirmation replay after attempted wrong request is rejected');
    $token=fin_r1_confirm($pdo,$admin,'discount',$b);
    $_SESSION['finance_approval_confirmation']['expires']=time()-1;
    fin_expect_error(fn()=>$approve($b,$admin,$token),RuntimeException::class,'expired proof cannot approve');
    $token=fin_r1_confirm($pdo,$admin,'discount',$b);
    $_SESSION['finance_approval_confirmation']['session']='different-session';
    fin_expect_error(fn()=>$approve($b,$admin,$token),RuntimeException::class,'proof is bound to the original session');
    $token=fin_r1_confirm($pdo,$admin,'discount',$b);
    $pdo->prepare('UPDATE users SET active=0 WHERE id=?')->execute([$admin]);
    try { fin_expect_error(fn()=>$approve($b,$admin,$token),RuntimeException::class,'administrator deactivation invalidates approval'); }
    finally { $pdo->prepare('UPDATE users SET active=1 WHERE id=?')->execute([$admin]); }
    $token=fin_r1_confirm($pdo,$admin,'discount',$b);
    $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash('DifferentSynthetic42!',PASSWORD_DEFAULT),$admin]);
    try { fin_expect_error(fn()=>$approve($b,$admin,$token),RuntimeException::class,'changed password invalidates previous proof'); }
    finally { $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash(FIN_R1_PASSWORD,PASSWORD_DEFAULT),$admin]); }
    $token=fin_r1_confirm($pdo,$admin,'discount',$b);
    $pdo->exec('SET @fin_fail=1');
    try { fin_expect_error(fn()=>$approve($b,$admin,$token),PDOException::class,'approval audit failure rolls back the ledger write'); }
    finally { $pdo->exec('SET @fin_fail=NULL'); }
    fin_expect_error(fn()=>$approve($b,$admin,$token),RuntimeException::class,'proof stays spent after a database rollback');
    stab_check(fin_scalar($pdo,"SELECT COUNT(*) FROM finance_adjustment_requests WHERE id=? AND state='pending'",[$b])===1,'failed and unauthorized decisions leave original request pending');
    $token=fin_r1_confirm($pdo,$admin,'discount',$b);
    $approve($b,$admin,$token);
    fin_expect_error(fn()=>$approve($b,$admin,$token),RuntimeException::class,'completed self-approval cannot be replayed');
    stab_check($stored($b,'finance.discount.approve.single_admin.self')===1,'self-approval audit records explicit reason and method');
    $token=fin_r1_confirm($pdo,$admin,'discount',$c);
    $originalSession=$_SESSION;
    fin_r1_change($observer,$reviewer,FinanceApprovalPolicy::DUAL,$single['revision']);
    $_SESSION=$originalSession;
    fin_expect_error(fn()=>$approve($c,$admin,$token),RuntimeException::class,'approval under changed policy is rejected even with a valid original proof');
    fin_r1_change($observer,$reviewer,FinanceApprovalPolicy::SINGLE,$state()['revision']);
    $_SESSION=$originalSession;
    stab_check(FinanceApprovalPolicy::pendingToken($admin,'discount',$c)===$token,'original independent administrator session still has its unexpired proof');
    fin_expect_error(fn()=>$approve($c,$admin,$token),RuntimeException::class,'restoring single mode cannot revive a proof from a previous policy revision');
    fin_r1_change($observer,$reviewer,FinanceApprovalPolicy::DUAL,$state()['revision']);
    [$p,$q]=fin_race($pdo,$database,['policy',[$admin,FinanceApprovalPolicy::SINGLE,$state()['revision']]],['adjust',[$c,$reviewer,true,FIN_REASON]],'finance_settings');
    stab_check($p['ok'] && $q['ok'] && $stored($c,'finance.discount.approve.single_admin.distinct')===1,
        'concurrent pending approval waits for policy commit and audits the new mode');
    $d=$request();
    $revision=$state()['revision'];
    [$p,$q]=fin_race($pdo,$database,['self',[$admin,'discount',$d]],['policy',[$reviewer,FinanceApprovalPolicy::DUAL,$revision]],'finance_settings');
    stab_check($p['ok'] && $q['ok'] && $stored($d,'finance.discount.approve.single_admin.self')===1 && $state()['mode']===FinanceApprovalPolicy::DUAL,
        'concurrent policy change waits for in-flight approval to commit under the original policy');
    fin_expect_error(fn()=>fin_r1_change($pdo,$admin,FinanceApprovalPolicy::SINGLE,$revision),RuntimeException::class,'stale policy form rejected');
}

function fin_r1_class(PDO $pdo,int $id,int $grade=1,int $major=1,int $year=1): void
{
    $pdo->prepare('INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES(?,?,?,?,?,?)')
        ->execute([$id,$year,$grade,$major,'Synthetic class '.$id,'FINR1-'.$id]);
}

function fin_r1_tariff(PDO $pdo,int $class,int $admin,int $amount,int $count=1): int
{
    $rule=fin_rule($pdo,$class,$admin,$amount,$count);
    FinanceRulesService::publish($pdo,$rule,$admin,1);
    $pdo->prepare("UPDATE finance_rules SET published_at='2020-01-01 09:00:00' WHERE id=?")->execute([$rule]);
    return $rule;
}

/** A synthetic dated fixture for the same two immutable inputs written by the membership service. */
function fin_r1_join(PDO $pdo,int $id,int $class,int $admin,string $start='2020-01-02',?int $from=null): void
{
    $pdo->prepare('UPDATE student_class_history SET valid_until=? WHERE student_id=? AND valid_until IS NULL')->execute([$start,$id]);
    $pdo->prepare("INSERT INTO student_class_history(student_id,class_id,valid_from,source,changed_by) VALUES(?,?,?,'manual',?)")->execute([$id,$class,$start,$admin]);
    $pdo->prepare("INSERT INTO student_class_change_log(student_id,old_class_id,new_class_id,effective_date,source,changed_by) VALUES(?,?,?,?,'manual',?)")
        ->execute([$id,$from,$class,$start,$admin]);
    $pdo->prepare('UPDATE students SET class_id=? WHERE id=?')->execute([$class,$id]);
}

function fin_r1_charges(PDO $pdo,string $database,int $admin): void
{
    foreach ([5,6,10,11,12] as $class) fin_r1_class($pdo,$class);
    fin_r1_class($pdo,7,3,2);
    fin_r1_class($pdo,8,2,2);
    fin_r1_class($pdo,9,3,2);
    $fixture=static fn(int $student,int $rule,int $year=1)=>FinanceChargeReview::inspect($pdo,$student,$year)['candidates'][$rule]??null;
    $seed=fin_student($pdo,'r1-seed',5);
    $rule=fin_r1_tariff($pdo,5,$admin,101,2);
    $unrelated=fin_student($pdo,'r1-unrelated',6);
    $missing=fin_student($pdo,'r1-eligible',null);
    fin_r1_join($pdo,$missing,5,$admin);
    $pending=fin_student($pdo,'r1-ambiguous',5);
    $sameDay=fin_student($pdo,'r1-same-day',null);
    fin_r1_join($pdo,$sameDay,5,$admin,'2020-01-01');
    $ledger=FinanceLedger::studentYear($pdo,$missing,1);
    $proposal=$fixture($missing,$rule);
    stab_check($proposal['status']==='eligible' && array_column($proposal['schedule'],'amount')===[51,50]
        && $proposal['expired'] && $proposal['evidence']['event_id']>0 && $ledger===FinanceLedger::studentYear($pdo,$missing,1),
        'verified late enrollment yields read-only exact schedule with expired-date warning');
    stab_check($fixture($seed,$rule)['status']==='charged' && $fixture($unrelated,$rule)===null
        && $fixture($pending,$rule)['status']==='ambiguous' && $fixture($sameDay,$rule)['status']==='ambiguous',
        'already applied, inapplicable and unverified or same-day histories are classified distinctly');
    $credit=fin_pay($pdo,$missing,8,$admin,'r1-credit-existing');
    fin_expect_error(fn()=>FinanceChargeReview::issue($pdo,$missing,1,$rule,$admin,$proposal['fingerprint'],FIN_REASON),RuntimeException::class,'receipt after preview makes proposed ledger stale');
    $proposal=$fixture($missing,$rule);
    [$a,$b]=fin_race($pdo,$database,['issue',[$missing,1,$rule,$admin,$proposal['fingerprint'],FIN_REASON]],['issue',[$missing,1,$rule,$admin,$proposal['fingerprint'],FIN_REASON]]);
    stab_check($a['ok']&&!$b['ok'] && fin_totals($pdo,$missing,93,101) && fin_charge($pdo,$rule,$missing)===$a['result']
        && FinancePaymentService::receipt($pdo,$credit['payment_id'])['amount_toman']===8,
        'concurrent issuance records exactly one charge, retains receipt and does not allocate existing credit');
    stab_check(fin_scalar($pdo,"SELECT COUNT(*) FROM finance_audit_events WHERE entity_type='finance_student_charges' AND action_key='finance.charge.reviewed_issue' AND entity_id=? AND actor_id=? AND reason=?",[$a['result'],$admin,FIN_REASON])===1
        && fin_scalar($pdo,'SELECT SUM(amount_toman) FROM finance_installments WHERE charge_id=?',[$a['result']])===101,
        'reviewed issue commits exact installments and audit together');
    fin_expect_error(fn()=>FinanceChargeReview::issue($pdo,$missing,1,$rule,$admin,$proposal['fingerprint'],FIN_REASON),RuntimeException::class,'duplicate or stale issue rejected');
    $next=fin_student($pdo,'r1-rollback',null);
    fin_r1_join($pdo,$next,5,$admin);
    $proposal=$fixture($next,$rule);
    $pdo->exec("CREATE TRIGGER fin_r1_installment_fault BEFORE INSERT ON finance_installments FOR EACH ROW
        BEGIN IF NEW.installment_no=2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic second installment'; END IF; END");
    try { fin_expect_error(fn()=>FinanceChargeReview::issue($pdo,$next,1,$rule,$admin,$proposal['fingerprint'],FIN_REASON),PDOException::class,'second-installment failure rolls back entire charge'); }
    finally { $pdo->exec('DROP TRIGGER fin_r1_installment_fault'); }
    stab_check(fin_totals($pdo,$next,0,0) && $fixture($next,$rule)['status']==='eligible','failed insertion leaves no charge or partial schedule');
    $pdo->exec('SET @fin_fail=1');
    try { fin_expect_error(fn()=>FinanceChargeReview::issue($pdo,$next,1,$rule,$admin,$proposal['fingerprint'],FIN_REASON),PDOException::class,'issuance audit failure rolls back charge and installments'); }
    finally { $pdo->exec('SET @fin_fail=NULL'); }
    $pdo->prepare('UPDATE students SET active=0 WHERE id IN (?,?)')->execute([$next,$missing]);
    stab_check($fixture($next,$rule)['status']==='inactive' && $fixture($missing,$rule)['status']==='charged','deactivation preserves books and blocks new issue');
    $pdo->prepare('UPDATE students SET active=1 WHERE id IN (?,?)')->execute([$next,$missing]);
    stab_check($fixture($next,$rule)['status']==='eligible' && $fixture($missing,$rule)['status']==='charged','reactivation re-evaluates potential without duplicating posted charges');
    fin_r1_join($pdo,$next,6,$admin,'2020-01-03',5);
    fin_expect_error(fn()=>FinanceChargeReview::issue($pdo,$next,1,$rule,$admin,$proposal['fingerprint'],FIN_REASON),RuntimeException::class,'membership change invalidates earlier issue proposal');

    $equiv=fin_student($pdo,'r1-equivalent',7);
    $eqRule=fin_rule($pdo,7,$admin,50);
    $pdo->prepare('UPDATE finance_rule_scopes SET class_id=NULL,grade_id=3,major_id=2,scope_key=? WHERE rule_id=?')->execute([FinanceRulesService::scopeKey(3,2,null),$eqRule]);
    FinanceRulesService::publish($pdo,$eqRule,$admin,1);
    $pdo->prepare("UPDATE finance_rules SET published_at='2020-01-01 09:00:00' WHERE id=?")->execute([$eqRule]);
    $oldCharge=fin_charge($pdo,$eqRule,$equiv);
    fin_r1_join($pdo,$equiv,9,$admin,'2020-01-02',7);
    stab_check($fixture($equiv,$eqRule)['status']==='charged' && fin_charge($pdo,$eqRule,$equiv)===$oldCharge,'equivalent scope transfer retains the original rule charge');
    $otherSeed=fin_student($pdo,'r1-different-seed',8);
    $different=fin_r1_tariff($pdo,8,$admin,127);
    fin_r1_join($pdo,$equiv,8,$admin,'2020-01-03',9);
    stab_check($fixture($equiv,$different)['status']==='conflict' && fin_charge($pdo,$eqRule,$equiv)===$oldCharge
        && fin_scalar($pdo,'SELECT COUNT(*) FROM finance_student_charges WHERE student_id=? AND rule_id=?',[$equiv,$different])===0,
        'different grade and major tariff conflict leaves historical charge and allocations in place');
    $overlapRule=fin_r1_tariff($pdo,5,$admin,70);
    $overlap=fin_student($pdo,'r1-overlapping',null);
    fin_r1_join($pdo,$overlap,5,$admin);
    stab_check($fixture($overlap,$rule)['status']==='conflict' && $fixture($overlap,$overlapRule)['status']==='conflict','overlapping published tariff scopes require review');
    fin_expect_error(fn()=>FinanceChargeReview::issue($pdo,$overlap,1,$rule,$admin,str_repeat('0',64),FIN_REASON),RuntimeException::class,'overlap cannot be overridden through issue service');
    stab_check($fixture($overlap,$rule,2)===null && fin_totals($pdo,$overlap,0,0,0,0,2),'candidates and balances respect academic-year boundaries');

    // A historical proposal requires membership dates and independent activity in the same class.
    fin_r1_class($pdo,13,2,2,2);
    $priorSeed=fin_student($pdo,'r1-prior-seed',13);
    $pdo->exec('UPDATE academic_years SET is_current=(id=2)');
    try {
        $historyRule=fin_rule($pdo,13,$admin,41);
        $pdo->prepare('UPDATE finance_rules SET academic_year_id=2 WHERE id=?')->execute([$historyRule]);
        FinanceRulesService::publish($pdo,$historyRule,$admin,1);
        $pdo->prepare("UPDATE finance_rules SET published_at='2020-01-01 09:00:00' WHERE id=?")->execute([$historyRule]);
    } finally { $pdo->exec('UPDATE academic_years SET is_current=(id=1)'); }
    $prior=fin_student($pdo,'r1-prior',null);
    $pdo->prepare("UPDATE students SET created_at='2020-01-02 12:00:00' WHERE id=?")->execute([$prior]);
    fin_r1_join($pdo,$prior,13,$admin);
    fin_r1_join($pdo,$prior,6,$admin,'2020-01-03',13);
    fin_r2_attendance($pdo,$prior,13,'2020-01-02',$admin,'present');
    $history=$fixture($prior,$historyRule,2);
    stab_check($history['status']==='eligible' && fin_totals($pdo,$prior,0,0,0,0,2),'closed verified enrollment surfaces as a read-only historical candidate');
    $historicId=FinanceChargeReview::issue($pdo,$prior,2,$historyRule,$admin,$history['fingerprint'],FIN_REASON);
    stab_check(fin_totals($pdo,$prior,41,41,0,0,2) && fin_totals($pdo,$prior,0,0)
        && fin_scalar($pdo,'SELECT class_id_snapshot FROM finance_student_charges WHERE id=?',[$historicId])===13,'reviewed historical issue keeps original year and class snapshot');

    $httpSeed=fin_student($pdo,'r1-http-seed',11);
    $httpRule=fin_r1_tariff($pdo,11,$admin,29);
    $http=fin_student($pdo,'r1-http-candidate',null);
    fin_r1_join($pdo,$http,11,$admin);
    stab_check($fixture($http,$httpRule)['status']==='eligible','HTTP fixture has one verified charge to review');
}

function fin_r1_http(PDO $pdo,array $clients,SecHttp $anonymous,int $student): void
{
    $admin=$clients['admin'];
    $settings='/admin/finance_settings.php';
    $review='/admin/finance_charge_review.php?year_id=1';
    $adjust='/admin/finance_adjustments.php?year_id=1&student_id='.$student;
    $actor=fin_scalar($pdo,"SELECT id FROM users WHERE username='fin_admin'");
    $charge=fin_scalar($pdo,'SELECT MIN(id) FROM finance_student_charges WHERE student_id=?',[$student]);
    $request=FinanceAdjustmentService::request($pdo,$charge,1,'waiver',FIN_REASON,$actor);
    stab_check($anonymous->request($review)[0]===302,'anonymous cannot open new charge review');
    foreach (['delegate','teacher','pupil'] as $name) {
        stab_check($clients[$name]->request($review)[0]===403 && $clients[$name]->request($settings,['action'=>'approval_policy'])[0]===403,
            $name.' cannot access charge review or post policy change');
    }
    $form=['action'=>'approval_policy','mode'=>'single_admin','revision'=>FinanceApprovalPolicy::state($pdo)['revision'],
        'password'=>FIN_R1_PASSWORD,'reason'=>FIN_REASON,'confirm_policy'=>'yes'];
    stab_check($admin->request($settings,$form)[0]===419,'policy change requires CSRF');
    $form['_csrf']=$admin->csrf($settings);
    $attempt=$form; unset($attempt['confirm_policy']);
    $admin->request($settings,$attempt);
    stab_check(FinanceApprovalPolicy::state($pdo)['mode']===FinanceApprovalPolicy::DUAL,'policy change requires explicit server-side confirmation');
    $decision=['_csrf'=>$admin->csrf($adjust),'action'=>'approve','request_id'=>$request,'review_note'=>FIN_REASON];
    $admin->request($adjust,$decision);
    stab_check(fin_scalar($pdo,"SELECT COUNT(*) FROM finance_adjustment_requests WHERE id=? AND state='pending'",[$request])===1,
        'crafted dual-admin HTTP POST cannot approve own waiver');
    $admin->request($settings,$form);
    stab_check(FinanceApprovalPolicy::state($pdo)['mode']===FinanceApprovalPolicy::SINGLE,'authorized HTTP policy change persists');
    $admin->request($adjust,$decision);
    stab_check(fin_scalar($pdo,"SELECT COUNT(*) FROM finance_adjustment_requests WHERE id=? AND state='pending'",[$request])===1,
        'crafted single-admin POST without proof cannot approve');
    $admin->request($adjust,['_csrf'=>$decision['_csrf'],'action'=>'reconfirm','request_id'=>$request,'password'=>FIN_R1_PASSWORD]);
    [, $body]=$admin->request($adjust);
    preg_match('/name="confirmation" value="([a-f0-9]{64})"/',$body,$matches);
    stab_check(isset($matches[1]) && str_contains($body,'تأیید مجدد') && !str_contains($body,FIN_R1_PASSWORD),'HTTP password confirmation yields a bounded proof without echoing the password');
    $decision['confirmation']=$matches[1];
    $admin->request($adjust,$decision);
    $admin->request($adjust,$decision);
    stab_check(fin_scalar($pdo,"SELECT COUNT(*) FROM finance_audit_events WHERE entity_type='finance_adjustment_requests' AND entity_id=? AND action_key='finance.discount.approve.single_admin.self'",[$request])===1,
        'HTTP self-approval commits exactly once across repeated POST');
    $form['mode']='dual_admin'; $form['revision']=FinanceApprovalPolicy::state($pdo)['revision'];
    $admin->request($settings,$form);
    stab_check(FinanceApprovalPolicy::state($pdo)['mode']===FinanceApprovalPolicy::DUAL,'HTTP can restore the explicitly chosen dual policy');
    $candidate=fin_scalar($pdo,"SELECT id FROM students WHERE student_code='r1-http-candidate'");
    $path=$review.'&student_id='.$candidate;
    [$status,$body]=$admin->request($path);
    preg_match('/name="proposal" value="([a-f0-9.]+)"/',$body,$proposal);
    preg_match('/name="rule_id" value="([0-9]+)"/',$body,$rule);
    stab_check($status===200 && isset($proposal[1],$rule[1]) && str_contains($body,'dir="rtl"') && str_contains($body,'سررسید منتشرشده گذشته')
        && fin_totals($pdo,$candidate,0,0),'RTL preview includes original due-date warning and writes no financial row');
    $issue=['confirm_issue'=>'yes','proposal'=>$proposal[1],'rule_id'=>$rule[1],'reason'=>FIN_REASON];
    stab_check($admin->request($path,$issue)[0]===419 && fin_totals($pdo,$candidate,0,0),'charge issue requires CSRF');
    $issue['_csrf']=$admin->csrf($path);
    $missing=$issue;unset($missing['confirm_issue']);$admin->request($path,$missing);
    $tampered=$issue;$tampered['proposal']=str_repeat('0',129);$admin->request($path,$tampered);
    stab_check(fin_totals($pdo,$candidate,0,0),'missing explicit charge approval and tampered preview both fail closed');
    $admin->request($path,$issue);$admin->request($path,$issue);
    stab_check(fin_totals($pdo,$candidate,29,29) && $admin->request($review)[0]===200,'explicit actual HTTP issue commits once and list remains accessible');
}
