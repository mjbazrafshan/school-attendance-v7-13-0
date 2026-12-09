<?php
/** Regressions for the five REVIEW-FIN-001 findings, using the existing disposable fixture. */
declare(strict_types=1);

function fin_r2_attendance(PDO $pdo,int $student,int $class,string $date,int $actor,string $status):int
{
    $subject=fin_insert($pdo,'INSERT INTO subjects(title) VALUES(?)',['Synthetic evidence '.bin2hex(random_bytes(5))]);
    $assignment=fin_insert($pdo,'INSERT INTO teaching_assignments(class_id,subject_id,teacher_user_id) VALUES(?,?,?)',[$class,$subject,$actor]);
    $session=fin_insert($pdo,'INSERT INTO attendance_sessions(assignment_id,session_date,created_by) VALUES(?,?,?)',[$assignment,$date,$actor]);
    return fin_insert($pdo,'INSERT INTO attendance_records(session_id,student_id,status,marked_by,marked_at) VALUES(?,?,?,?,?)',
        [$session,$student,$status,$actor,$date.' 12:00:00']);
}

function fin_r2_tariff(PDO $pdo,int $year,int $class,int $admin,int $amount,int $count=1):int
{
    $id=fin_rule($pdo,$class,$admin,$amount,$count);
    $pdo->prepare('UPDATE finance_rules SET academic_year_id=? WHERE id=?')->execute([$year,$id]);
    FinanceRulesService::publish($pdo,$id,$admin,1);
    $pdo->prepare("UPDATE finance_rules SET published_at='2020-01-01 09:00:00' WHERE id=?")->execute([$id]);
    return $id;
}

function fin_r2_proposal(SecHttp $admin,string $path):array
{
    [$status,$body]=$admin->request($path);
    if($status!==200 || !preg_match('/name="proposal" value="([a-f0-9.]+)"/',$body,$proposal)
        || !preg_match('/name="rule_id" value="([0-9]+)"/',$body,$rule)) throw new RuntimeException('Expected an eligible HTTP proposal');
    return ['_csrf'=>$admin->csrf($path),'proposal'=>$proposal[1],'rule_id'=>$rule[1],'confirm_issue'=>'yes','reason'=>FIN_REASON];
}

function fin_r2_chargeCounts(PDO $pdo):array
{
    return [fin_scalar($pdo,'SELECT COUNT(*) FROM finance_student_charges'),fin_scalar($pdo,'SELECT COUNT(*) FROM finance_installments'),
        fin_scalar($pdo,"SELECT COUNT(*) FROM finance_audit_events WHERE action_key='finance.charge.reviewed_issue'")];
}

function fin_r2_history(PDO $pdo,SecHttp $http,int $admin):void
{
    $pdo->exec("INSERT INTO academic_years(id,name,is_current) VALUES(3,'Synthetic year rollover',0)");
    fin_r1_class($pdo,15,2,2,3);
    fin_student($pdo,'r2-history-seed',15);
    $pdo->exec('UPDATE academic_years SET is_current=(id=3)');
    try {
        $rule=fin_r2_tariff($pdo,3,15,$admin,101,2);
        $inactive=fin_student($pdo,'r2-inactive-enrollment',null);
        $pdo->prepare('UPDATE students SET active=0 WHERE id=?')->execute([$inactive]);
        fin_enroll($pdo,$inactive,15,$admin); // actual membership writer permits assignment while inactive
        $open=fin_student($pdo,'r2-open-history',null);
        fin_enroll($pdo,$open,15,$admin);
        $openPath='/admin/finance_charge_review.php?year_id=3&student_id='.$open;
        $form=fin_r2_proposal($http,$openPath);
        stab_check(FinanceChargeReview::inspect($pdo,$inactive,3)['candidates'][$rule]['status']==='inactive','R2 documents inactive membership before year rollover');
    } finally { $pdo->exec('UPDATE academic_years SET is_current=(id=1)'); }
    $pdo->prepare('UPDATE students SET active=1 WHERE id=?')->execute([$inactive]);
    $before=fin_r2_chargeCounts($pdo);
    $path='/admin/finance_charge_review.php?year_id=3&student_id='.$inactive;
    [$status,$body]=$http->request($path);
    $review=FinanceChargeReview::inspect($pdo,$inactive,3)['candidates'][$rule];
    stab_check($status===200 && $review['status']==='manual' && str_contains($body,'نیازمند بررسی دستی') && !str_contains($body,'name="proposal"'),
        'R2 inactive-at-assignment then reactivated after rollover remains manual-only in real HTTP');
    $forged=$form;$forged['_csrf']=$http->csrf($path);
    $http->request($path,$forged); // a real signed form for a different student cannot substitute evidence
    $http->request($openPath,$form); // signed before the rollover for this exact student
    stab_check(fin_r2_chargeCounts($pdo)===$before && fin_totals($pdo,$inactive,0,0,0,0,3) && fin_totals($pdo,$open,0,0,0,0,3),
        'R2 rejects historical HTTP issue and genuine pre-rollover preview without new charge installments or audit');
    fin_expect_error(fn()=>FinanceChargeReview::issue($pdo,$inactive,3,$rule,$admin,str_repeat('0',64),FIN_REASON),RuntimeException::class,
        'R2 direct service cannot override missing historical activity');
    fin_r2_attendance($pdo,$inactive,15,'2020-01-02',$admin,'present'); // before this student's membership
    fin_r2_attendance($pdo,$open,15,date('Y-m-d'),$admin,'absent');
    stab_check(FinanceChargeReview::inspect($pdo,$inactive,3)['candidates'][$rule]['status']==='manual'
        && FinanceChargeReview::inspect($pdo,$open,3)['candidates'][$rule]['status']==='manual','R2 out-of-period or absent attendance is insufficient');
    $record=fin_r2_attendance($pdo,$open,15,date('Y-m-d'),$admin,'late');
    $eligible=FinanceChargeReview::inspect($pdo,$open,3)['candidates'][$rule];
    $fresh=fin_r2_proposal($http,$openPath);
    stab_check($eligible['status']==='eligible' && (int)$eligible['evidence']['activity']['id']===$record,
        'R2 contemporaneous positive attendance in target class and year supports a historical proposal');
    $pdo->prepare("UPDATE attendance_records SET status='absent' WHERE id=?")->execute([$record]);
    $http->request($openPath,$fresh);
    stab_check(fin_r2_chargeCounts($pdo)===$before,'R2 loss of historical evidence invalidates an already signed preview');
    $pdo->prepare("UPDATE attendance_records SET status='present' WHERE id=?")->execute([$record]);
    $fresh=fin_r2_proposal($http,$openPath);
    $http->request($openPath,$fresh);
    stab_check(fin_totals($pdo,$open,101,101,0,0,3) && fin_totals($pdo,$open,0,0),
        'R2 corroborated history can be issued explicitly in the original year');
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE finance_student_charges SET class_id_snapshot=1 WHERE rule_id=? AND student_id=?')->execute([$rule,$open]);
        stab_check(fin_reconcile($pdo)['reviewed_charge_tariff_scope']===1,'R2 reconciliation detects proven class and year inconsistency in a reviewed charge');
    } finally { $pdo->rollBack(); }
}

function fin_r2_policy(PDO $pdo,SecHttp $http,int $admin,int $reviewer,int $charge,int $payment):void
{
    fin_r1_change($pdo,$admin,FinanceApprovalPolicy::SINGLE,FinanceApprovalPolicy::state($pdo)['revision']);
    $baseline=FinanceApprovalPolicy::state($pdo);
    $discount=FinanceAdjustmentService::request($pdo,$charge,1,'waiver',FIN_REASON,$admin);
    $refund=FinanceRefundService::request($pdo,$payment,1,FIN_REASON,FIN_DATE,$admin);
    $proof=fin_r1_confirm($pdo,$admin,'discount',$discount);
    $session=$_SESSION;
    $previous=$pdo->query("SELECT id,action_key FROM finance_audit_events WHERE entity_type='finance_approval_policy' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $pdo->prepare("UPDATE finance_audit_events SET action_key='finance.policy.unsupported' WHERE id=?")->execute([$previous['id']]);
    try {
        fin_expect_error(fn()=>FinanceAdjustmentService::review($pdo,$discount,$admin,true,FIN_REASON,$proof),RuntimeException::class,
            'R2 earlier corruption blocks valid proof even when latest policy revision is unchanged');
        stab_check(FinanceApprovalPolicy::pendingToken($admin,'discount',$discount)===$proof
            && fin_scalar($pdo,"SELECT COUNT(*) FROM finance_adjustment_requests WHERE id=? AND state='pending'",[$discount])===1,
            'R2 same-revision proof cannot authorize a charge adjustment under corrupt policy');
    } finally {
        $pdo->prepare('UPDATE finance_audit_events SET action_key=? WHERE id=?')->execute([$previous['action_key'],$previous['id']]);
    }
    $rows="INSERT INTO finance_audit_events(actor_id,action_key,entity_type,entity_id,reason) VALUES (?,?,'finance_approval_policy',?,?)";
    $cases=[
        [['finance.policy.single_admin.dual_admin',1,null]],
        [['finance.policy.single_admin.dual_admin',1,"\u{00a0}\u{200c}"]],
        [['finance.policy.dual_admin.single_admin',1,FIN_REASON]],
        [['finance.policy.single_admin.single_admin',1,FIN_REASON]],
        [['finance.policy.unsupported',1,FIN_REASON]],
        [['finance.policy.single_admin.dual_admin',8,FIN_REASON]],
        [['finance.policy.unsupported',1,FIN_REASON],['finance.policy.dual_admin.single_admin',1,FIN_REASON]],
    ];
    $before=[fin_scalar($pdo,'SELECT COUNT(*) FROM finance_adjustments'),fin_scalar($pdo,'SELECT COUNT(*) FROM finance_refunds')];
    foreach($cases as $key=>$events){
        $ids=[];
        try {
            foreach($events as [$event,$entity,$reason]) $ids[]=fin_insert($pdo,$rows,[$admin,$event,$entity,$reason]);
            fin_expect_error(fn()=>FinanceApprovalPolicy::state($pdo),RuntimeException::class,'R2 invalid policy history rejected '.$key);
            $rec=fin_reconcile($pdo);
            stab_check($rec['policy_transitions']+$rec['policy_transition_reasons']>0,'R2 independent reconciliation detects invalid policy history '.$key);
            if($key!==array_key_last($cases)) continue;
            $_SESSION=$session;
            fin_expect_error(fn()=>FinanceAdjustmentService::review($pdo,$discount,$admin,true,FIN_REASON,$proof),RuntimeException::class,
                'R2 malformed policy forbids confirmation-backed self approval before proof consumption');
            stab_check(FinanceApprovalPolicy::pendingToken($admin,'discount',$discount)===$proof,'R2 policy rejection leaves otherwise valid proof unconsumed');
            fin_expect_error(fn()=>FinanceRefundService::review($pdo,$refund,$reviewer,true,FIN_REASON),RuntimeException::class,
                'R2 malformed policy also blocks distinct-administrator refund');
            $latest=(string)end($ids);
            fin_expect_error(fn()=>fin_r1_change($pdo,$reviewer,FinanceApprovalPolicy::DUAL,$latest),RuntimeException::class,
                'R2 ordinary policy changes cannot hide corrupted history');
            [$status,$body]=$http->request('/admin/finance_settings.php');
            stab_check($status===200 && str_contains($body,'سیاست مالی نیازمند بررسی مسئول سامانه است'),
                'R2 HTTP settings stays readable with controlled policy error');
        } finally {
            foreach($ids as $id) $pdo->prepare('DELETE FROM finance_audit_events WHERE id=?')->execute([$id]);
        }
    }
    stab_check($before===[fin_scalar($pdo,'SELECT COUNT(*) FROM finance_adjustments'),fin_scalar($pdo,'SELECT COUNT(*) FROM finance_refunds')]
        && FinanceApprovalPolicy::state($pdo)===$baseline,'R2 rejected approvals and policy changes leave financial rows and valid history untouched');
    $_SESSION=$session;
    FinanceAdjustmentService::review($pdo,$discount,$admin,true,FIN_REASON,$proof);
    fin_r1_change($pdo,$admin,FinanceApprovalPolicy::DUAL,$baseline['revision']);
    stab_check(FinanceApprovalPolicy::state($pdo)['mode']===FinanceApprovalPolicy::DUAL && fin_reconcile($pdo)['policy_transitions']===0,
        'R2 valid proof and subsequent valid transition work after disposable fixture cleanup');
}

function fin_r2_readReceipt(SecHttp $http,int $id,array $expected):void
{
    [$code,$body]=$http->request('/admin/finance_receipt.php?id='.$id);
    $required=['allocated','original-unallocated','approved-refunds','remaining-unallocated'];
    $valid=$code===200 && str_contains($body,'window.print()');
    foreach($required as $i=>$field){
        $valid=$valid && str_contains($body,'data-receipt-value="'.$field.'">'.$expected[$i].' تومان');
    }
    stab_check($valid,'R2 receipt screen and print source show exact individual amounts '.implode('/',$expected));
}

function fin_r2_receipts(PDO $pdo,SecHttp $http,int $admin,int $reviewer):int
{
    $pdo->exec("INSERT INTO academic_years(id,name,is_current) VALUES(7,'Synthetic receipt integrity',0)");
    fin_r1_class($pdo,17,2,2,7);
    $student=fin_student($pdo,'r2-receipt-account',17);
    $pdo->exec('UPDATE academic_years SET is_current=(id=7)');
    try { fin_r2_tariff($pdo,7,17,$admin,101); }
    finally { $pdo->exec('UPDATE academic_years SET is_current=(id=1)'); }
    $original=fin_pay($pdo,$student,120,$admin,'r2-receipt',7)['payment_id'];
    $ask=static fn(int $amount)=>FinanceRefundService::request($pdo,$original,$amount,FIN_REASON,FIN_DATE,$admin);
    $approve=static fn(int $id)=>FinanceRefundService::review($pdo,$id,$reviewer,true,FIN_REASON);
    stab_check(FinancePaymentService::receiptDetails($pdo,$original)['amounts']['remaining']===19,'R2 receipt without refunds retains original unallocated amount');
    $approve($ask(10));
    [$status,$body]=$http->request('/admin/finance_receipt.php?id='.$original);
    $displayed=preg_match('/(?:ماندهٔ تخصیص‌نیافتهٔ این رسید<\/dt><dd[^>]*>|اعتبار تخصیص‌نیافته همین رسید: )([0-9,]+) تومان/u',$body,$match)===1
        ?$match[1]:null;
    stab_check($status===200 && $displayed==='9',
        'R2 reported 120 minus 101 minus 10 receipt displays exactly nine remaining toman');
    fin_r2_readReceipt($http,$original,['101','19','10','9']);
    stab_check(str_contains($body,'مبلغ اصلی دریافت: 120 تومان'),'R2 receipt identifies the original payment amount separately');
    stab_check(FinancePaymentService::receiptDetails($pdo,$original)['amounts']===
        ['original'=>120,'allocated'=>101,'original_unallocated'=>19,'refunded'=>10,'remaining'=>9],
        'R2 receipt view shares the authoritative refund-limit calculation');
    $ask(1);
    FinanceRefundService::review($pdo,$ask(2),$reviewer,false);
    $approve($ask(4));
    fin_r2_readReceipt($http,$original,['101','19','14','5']);
    $approve($ask(5));
    fin_r2_readReceipt($http,$original,['101','19','19','0']);
    $reversed=fin_pay($pdo,$student,21,$admin,'r2-reversed',7)['payment_id'];
    FinancePaymentService::reverse($pdo,$reversed,$admin,FIN_REASON);
    fin_r2_readReceipt($http,$reversed,['0','21','0','0']);
    $large=fin_pay($pdo,$student,'9007199254740993',$admin,'r2-exact-receipt',7)['payment_id'];
    fin_r2_readReceipt($http,$large,['0','9,007,199,254,740,993','0','9,007,199,254,740,993']);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE finance_refunds SET amount_toman=amount_toman+1 WHERE id=(SELECT MIN(id) FROM finance_refunds WHERE payment_id=?)')->execute([$original]);
        fin_expect_error(fn()=>FinancePaymentService::receiptDetails($pdo,$original),DomainException::class,'R2 rejects inconsistent excess refunds instead of clamping credit');
        stab_check(fin_reconcile($pdo)['receipt_allocation_or_refund_limits']===1,'R2 independent reconciliation detects inconsistent receipt refunds');
    } finally { $pdo->rollBack(); }
    return $large;
}

function fin_r2_reports(PDO $pdo,SecHttp $http,int $admin):void
{
    $pdo->exec("INSERT INTO academic_years(id,name,is_current) VALUES(4,'Synthetic exact credit',0),(5,'Synthetic exact debt',0),(6,'Synthetic empty report',0)");
    $a=fin_student($pdo,'r2-max-credit',null);$b=fin_student($pdo,'r2-unit-credit',null);
    fin_pay($pdo,$a,PHP_INT_MAX,$admin,'r2-max',4);fin_pay($pdo,$b,1,$admin,'r2-unit',4);
    $endpoint='/admin/finance_reports.php?as_of=2026-03-01&year_id=';
    [$status,$body]=$http->request($endpoint.'4');
    stab_check($status===200 && str_contains($body,'9,223,372,036,854,775,808') && str_contains($body,'اعتبار این صفحه'),
        'R2 HTML aggregates PHP_INT_MAX plus one exactly');
    [$status,$csv,$headers]=$http->request($endpoint.'4&format=csv');
    $columns=str_getcsv(explode("\n",substr($csv,3),2)[0],',','"','');
    stab_check($status===200 && str_contains($headers,'school-finance-report.csv') && str_starts_with($csv,"\xef\xbb\xbf")
        && $columns===['Student code','Name','Charges (toman)','Adjustments','Refunds','Debt','Credit','Overdue (as of 2026-03-01)']
        && preg_match('/^r2-max-credit,.*?,0,0,0,0,9223372036854775807,0\r?$/m',$csv)===1
        && preg_match('/^r2-unit-credit,.*?,0,0,0,0,1,0\r?$/m',$csv)===1
        && !str_contains($csv,'r2-receipt-account'),'R2 actual row CSV preserves exact figures headers and year filter despite overflowing page sum');
    $exact=fin_student($pdo,'r2-precise-credit',null);fin_pay($pdo,$exact,'9007199254740993',$admin,'r2-precise',4);
    for($i=1;$i<=49;$i++){
        $student=fin_student($pdo,'r2-page-'.$i,null);
        fin_pay($pdo,$student,2,$admin,'r2-page-'.$i,4);
    }
    [$status,$body]=$http->request($endpoint.'4');
    // First page has the three initial accounts, and 47 two-toman accounts.
    $q=$pdo->query('SELECT CAST(SUM(amount_toman) AS CHAR) FROM (SELECT p.amount_toman FROM finance_payments p WHERE p.academic_year_id=4 ORDER BY student_id LIMIT 50) rows_in_page');
    $expected='9232379236109516895';
    stab_check($status===200 && $q->fetchColumn()===$expected && str_contains($body,'9,232,379,236,109,516,895')
        && str_contains($body,'offset=50'),'R2 multiple large credit sums match independent SQL decimal aggregate on page one');
    [$status,$body]=$http->request($endpoint.'4&offset=50');
    [$csvStatus,$second]=$http->request($endpoint.'4&offset=50&format=csv');
    stab_check($status===200 && $csvStatus===200 && str_contains($body,'اعتبار این صفحه <strong>4</strong>')
        && str_contains($second,'r2-page-48,') && str_contains($second,'r2-page-49,') && !str_contains($second,'r2-max-credit,'),
        'R2 second page and its CSV agree and include only their own rows');
    fin_r1_class($pdo,18,2,2,5);fin_r1_class($pdo,19,2,2,5);
    fin_student($pdo,'r2-debt-max',18);fin_student($pdo,'r2-debt-one',19);
    $pdo->exec('UPDATE academic_years SET is_current=(id=5)');
    try {fin_r2_tariff($pdo,5,18,$admin,PHP_INT_MAX);fin_r2_tariff($pdo,5,19,$admin,1);}
    finally {$pdo->exec('UPDATE academic_years SET is_current=(id=1)');}
    [$status,$body]=$http->request($endpoint.'5');
    stab_check($status===200 && str_contains($body,'بدهی این صفحه <strong>9,223,372,036,854,775,808</strong>')
        && str_contains($body,'معوقات این صفحه <strong>9,223,372,036,854,775,808</strong>'),'R2 debt and overdue totals above PHP_INT_MAX stay exact');
    [$status,$body]=$http->request($endpoint.'6');
    [$csvStatus,$empty]=$http->request($endpoint.'6&format=csv');
    stab_check($status===200 && $csvStatus===200 && str_contains($body,'اعتبار این صفحه <strong>0</strong>')
        && count(preg_split('/\r?\n/',trim($empty)))===1,'R2 empty report and CSV preserve zero and a single header');
}

function fin_r2_reasons(PDO $pdo,SecHttp $http,int $admin,int $reviewer,int $charge):void
{
    foreach (["\u{00a0}",''," \t\n ","\u{2003}\u{202f}","\u{200c}\u{200d}\u{feff}"," \u{200b}\t\u{00a0}","\xff"] as $i=>$reason) {
        fin_expect_error(fn()=>FinanceApprovalPolicy::reason($reason),RuntimeException::class,'R2 non-meaningful or invalid Unicode reason rejected '.$i);
    }
    foreach(['تأیید پرداخت','هم‌زمانی درست','بازبینی FIN-002'] as $i=>$reason) {
        stab_check(FinanceApprovalPolicy::reason($reason)===$reason,'R2 meaningful Persian or mixed reason preserved byte-for-byte '.$i);
    }
    stab_check(strlen(FinanceApprovalPolicy::reason(str_repeat('x',500)))===500,'R2 original maximum length remains valid');
    fin_expect_error(fn()=>FinanceApprovalPolicy::reason(str_repeat('x',501)),RuntimeException::class,'R2 original maximum length still enforced');
    $request=FinanceAdjustmentService::request($pdo,$charge,1,'waiver',FIN_REASON,$reviewer);
    $url='/admin/finance_adjustments.php';
    $form=['_csrf'=>$http->csrf($url),'action'=>'approve','request_id'=>$request,'review_note'=>"\u{00a0}"];
    $before=fin_scalar($pdo,'SELECT COUNT(*) FROM finance_adjustments');
    foreach (["\u{00a0}",['bad'],"\xff"] as $reason) {
        $form['review_note']=$reason;
        $http->request($url,$form);
        stab_check(fin_scalar($pdo,"SELECT COUNT(*) FROM finance_adjustment_requests WHERE id=? AND state='pending'",[$request])===1
            && fin_scalar($pdo,'SELECT COUNT(*) FROM finance_adjustments')===$before,'R2 actual invalid HTTP reason has no financial effect');
    }
    $form['review_note']='تأیید هم‌زمان FIN';
    $http->request($url,$form);
    $q=$pdo->prepare('SELECT review_note FROM finance_adjustment_requests WHERE id=?');$q->execute([$request]);
    stab_check($q->fetchColumn()===$form['review_note'] && fin_scalar($pdo,'SELECT COUNT(*) FROM finance_adjustments')===$before+1,
        'R2 valid mixed HTTP approval reason stays exact and approves once');
    $settings='/admin/finance_settings.php';
    $state=FinanceApprovalPolicy::state($pdo);
    $http->request($settings,['_csrf'=>$http->csrf($settings),'action'=>'approval_policy','mode'=>'single_admin','revision'=>$state['revision'],
        'password'=>FIN_R1_PASSWORD,'reason'=>"\u{200c}",'confirm_policy'=>'yes']);
    stab_check(FinanceApprovalPolicy::state($pdo)===$state,'R2 HTTP policy change rejects invisible reason without adding a transition');
}

function fin_r2_http(PDO $pdo,SecHttp $http):void
{
    $timezone=date_default_timezone_get();date_default_timezone_set('Asia/Tehran');
    try {
        $admin=fin_scalar($pdo,"SELECT id FROM users WHERE username='fin_admin'");
        $reviewer=fin_scalar($pdo,"SELECT id FROM users WHERE username='fin_reviewer'");
        $charge=fin_scalar($pdo,"SELECT c.id FROM finance_student_charges c JOIN students s ON s.id=c.student_id WHERE s.student_code='r1-http-candidate'");
        fin_r2_history($pdo,$http,$admin);
        $payment=fin_r2_receipts($pdo,$http,$admin,$reviewer);
        fin_r2_reports($pdo,$http,$admin);
        fin_r2_reasons($pdo,$http,$admin,$reviewer,$charge);
        fin_r2_policy($pdo,$http,$admin,$reviewer,$charge,$payment);
    } finally {date_default_timezone_set($timezone);}
}
