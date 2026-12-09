<?php
/** Read-only FIN-001 diagnostics. Returns counts only and is loaded by the disposable integration suite. */
declare(strict_types=1);

function fin_reconcile(PDO $pdo): array
{
    return FinanceLedger::readSnapshot($pdo,static function()use($pdo): array {
        $queries=[
            'duplicate_charges'=>"SELECT rule_id FROM finance_student_charges GROUP BY rule_id,student_id HAVING COUNT(*)>1",
            'charge_year'=>"SELECT c.id FROM finance_student_charges c JOIN finance_rules r ON r.id=c.rule_id WHERE c.academic_year_id<>r.academic_year_id",
            'installments'=>"SELECT c.id FROM finance_student_charges c JOIN finance_rules r ON r.id=c.rule_id
                LEFT JOIN finance_installments i ON i.charge_id=c.id GROUP BY c.id,c.amount_toman,r.installment_count
                HAVING COUNT(i.id)<>r.installment_count OR MIN(i.installment_no)<>1 OR MAX(i.installment_no)<>r.installment_count
                    OR SUM(i.amount_toman)<>c.amount_toman OR MIN(i.amount_toman)<0",
            'installment_order'=>"SELECT i.id FROM finance_installments i JOIN finance_installments j
                ON j.charge_id=i.charge_id AND j.installment_no=i.installment_no+1 WHERE j.due_date<=i.due_date",
            'adjustment_or_charge_allocation_limits'=>"SELECT c.id FROM finance_student_charges c
                LEFT JOIN (SELECT charge_id,SUM(amount_toman) total FROM finance_adjustments GROUP BY charge_id) a ON a.charge_id=c.id
                LEFT JOIN (SELECT x.charge_id,SUM(x.amount_toman) total FROM finance_payment_allocations x
                    LEFT JOIN finance_payment_reversals r ON r.payment_id=x.payment_id WHERE r.id IS NULL GROUP BY x.charge_id) p ON p.charge_id=c.id
                WHERE c.state='active' AND (COALESCE(a.total,0)<0 OR COALESCE(a.total,0)+COALESCE(p.total,0)>c.amount_toman)",
            'receipt_allocation_or_refund_limits'=>"SELECT p.id FROM finance_payments p
                LEFT JOIN (SELECT payment_id,SUM(amount_toman) total,MIN(amount_toman) minimum FROM finance_payment_allocations GROUP BY payment_id) a ON a.payment_id=p.id
                LEFT JOIN (SELECT payment_id,SUM(amount_toman) total,MIN(amount_toman) minimum FROM finance_refunds GROUP BY payment_id) f ON f.payment_id=p.id
                WHERE p.amount_toman<=0 OR a.minimum<=0 OR f.minimum<=0 OR COALESCE(a.total,0)+COALESCE(f.total,0)>p.amount_toman",
            'reversed_receipt_refund'=>"SELECT f.id FROM finance_refunds f JOIN finance_payment_reversals r ON r.payment_id=f.payment_id",
            'allocation_scope'=>"SELECT x.id FROM finance_payment_allocations x JOIN finance_payments p ON p.id=x.payment_id
                JOIN finance_student_charges c ON c.id=x.charge_id WHERE c.student_id<>p.student_id OR c.academic_year_id<>p.academic_year_id",
            'duplicate_receipts'=>"SELECT receipt_no FROM finance_payments GROUP BY academic_year_id,receipt_no HAVING COUNT(*)>1",
            'receipt_counter'=>"SELECT p.academic_year_id FROM finance_payments p LEFT JOIN finance_receipt_counters c ON c.academic_year_id=p.academic_year_id
                GROUP BY p.academic_year_id,c.last_receipt_no HAVING c.last_receipt_no IS NULL OR c.last_receipt_no<MAX(p.receipt_no)",
            'adjustment_request'=>"SELECT x.id FROM finance_adjustment_requests x LEFT JOIN finance_adjustments a ON a.id=x.adjustment_id
                WHERE (x.state='approved' AND (a.id IS NULL OR a.amount_toman<>x.amount_toman OR a.charge_id<>x.charge_id OR a.created_by<>x.requested_by OR NOT(a.approved_by<=>x.reviewed_by)))
                    OR (x.state<>'approved' AND a.id IS NOT NULL) OR ((x.state='pending')<>(x.reviewed_by IS NULL)) OR ((x.state='pending')<>(x.reviewed_at IS NULL))",
            'refund_request'=>"SELECT x.id FROM finance_refund_requests x LEFT JOIN finance_refunds f ON f.id=x.refund_id
                WHERE (x.state='approved' AND (f.id IS NULL OR f.amount_toman<>x.amount_toman OR f.payment_id<>x.payment_id OR f.refunded_on<>x.refunded_on
                    OR f.recorded_by<>x.requested_by OR NOT(f.approved_by<=>x.reviewed_by)))
                    OR (x.state<>'approved' AND f.id IS NOT NULL) OR ((x.state='pending')<>(x.reviewed_by IS NULL)) OR ((x.state='pending')<>(x.reviewed_at IS NULL))",
            'missing_or_duplicate_audit'=>"SELECT e.entity_id FROM (
                    SELECT id entity_id,'finance_payments' entity_type,'finance.payment.receive' action_key,recorded_by actor FROM finance_payments
                    UNION ALL SELECT payment_id,'finance_payments','finance.payment.reverse',reversed_by FROM finance_payment_reversals
                    UNION ALL SELECT id,'finance_adjustment_requests',IF(state='approved','finance.discount.approve','finance.discount.reject'),reviewed_by FROM finance_adjustment_requests WHERE state<>'pending'
                    UNION ALL SELECT id,'finance_refund_requests',IF(state='approved','finance.refund.approve','finance.refund.reject'),reviewed_by FROM finance_refund_requests WHERE state<>'pending'
                ) e LEFT JOIN finance_audit_events a ON (a.action_key=e.action_key OR (e.action_key LIKE '%.approve' AND a.action_key LIKE CONCAT(e.action_key,'.%'))) AND a.entity_type=e.entity_type AND a.entity_id=e.entity_id
                GROUP BY e.entity_id,e.entity_type,e.action_key,e.actor HAVING COUNT(a.id)<>1 OR NOT(MIN(a.actor_id)<=>e.actor)",
            'policy_transitions'=>"SELECT a.id FROM finance_audit_events a WHERE a.entity_type='finance_approval_policy'
                AND (BINARY a.entity_type<>'finance_approval_policy' OR a.entity_id<>1 OR a.reason IS NULL OR a.reason='' OR BINARY a.action_key NOT IN ('finance.policy.dual_admin.single_admin','finance.policy.single_admin.dual_admin')
                    OR SUBSTRING_INDEX(SUBSTRING_INDEX(a.action_key,'.',-2),'.',1)<>COALESCE((SELECT SUBSTRING_INDEX(b.action_key,'.',-1)
                    FROM finance_audit_events b WHERE b.entity_type='finance_approval_policy' AND b.entity_id=1 AND b.id<a.id ORDER BY b.id DESC LIMIT 1),'dual_admin'))",
            'approval_policy'=>"SELECT a.id FROM finance_audit_events a JOIN (
                    SELECT id,'finance_adjustment_requests' entity_type,'finance.discount.approve.' prefix,requested_by,reviewed_by,review_note,state FROM finance_adjustment_requests
                    UNION ALL SELECT id,'finance_refund_requests','finance.refund.approve.',requested_by,reviewed_by,review_note,state FROM finance_refund_requests
                ) x ON x.entity_type=a.entity_type AND x.id=a.entity_id AND a.action_key LIKE CONCAT(x.prefix,'%')
                WHERE x.state<>'approved' OR a.actor_id<>x.reviewed_by OR a.reason IS NULL OR a.reason='' OR NOT(a.reason<=>x.review_note)
                    OR a.action_key<>CONCAT(x.prefix,COALESCE((SELECT SUBSTRING_INDEX(p.action_key,'.',-1)
                        FROM finance_audit_events p WHERE p.entity_type='finance_approval_policy' AND p.entity_id=1 AND p.id<a.id ORDER BY p.id DESC LIMIT 1),'dual_admin'),
                        IF(x.requested_by=x.reviewed_by,'.self','.distinct'))
                    OR a.action_key LIKE '%.dual_admin.self'",
            'reviewed_charge_tariff_scope'=>"SELECT c.id FROM finance_student_charges c
                JOIN finance_audit_events a ON a.entity_type='finance_student_charges' AND a.entity_id=c.id AND a.action_key='finance.charge.reviewed_issue'
                LEFT JOIN school_classes class ON class.id=c.class_id_snapshot
                WHERE class.id IS NULL OR class.academic_year_id<>c.academic_year_id OR NOT EXISTS (
                    SELECT 1 FROM finance_rule_scopes scope WHERE scope.rule_id=c.rule_id
                    AND (scope.grade_id IS NULL OR scope.grade_id=class.grade_id)
                    AND (scope.major_id IS NULL OR scope.major_id=class.major_id)
                    AND (scope.class_id IS NULL OR scope.class_id=class.id))",
            'reviewed_charge_audit'=>"SELECT a.entity_id FROM finance_audit_events a LEFT JOIN finance_student_charges c ON c.id=a.entity_id
                WHERE a.action_key='finance.charge.reviewed_issue' AND a.entity_type='finance_student_charges'
                GROUP BY a.entity_id,c.created_by HAVING COUNT(*)<>1 OR c.created_by IS NULL
                    OR MIN(a.actor_id)<>c.created_by OR MIN(COALESCE(CHAR_LENGTH(a.reason),0))=0",
        ];
        $counts=[];
        foreach ($queries as $name=>$sql) $counts[$name]=(int)$pdo->query('SELECT COUNT(*) FROM ('.$sql.') discrepancy')->fetchColumn();
        $counts['policy_transition_reasons']=0;
        foreach ($pdo->query("SELECT reason FROM finance_audit_events WHERE entity_type='finance_approval_policy'") as $event) {
            // Independent diagnostic: remove separator/control/mark code points and test what remains.
            $reason=$event['reason'];
            $visible=is_string($reason)?preg_replace('/[\p{Z}\p{C}\p{M}ᅟᅠ⠀ㅤﾠ]/u','',$reason):null;
            if ($visible===null || $visible==='' || mb_strlen(trim($reason),'UTF-8')>500) $counts['policy_transition_reasons']++;
        }
        $counts['ledger_and_installment_reconciliation']=0;
        $balances=$pdo->query("SELECT student_id,academic_year_id,SUM(value) expected,SUM(unallocated) net_unallocated FROM (
                SELECT student_id,academic_year_id,IF(state='active',amount_toman,0) value,0 unallocated FROM finance_student_charges
                UNION ALL SELECT c.student_id,c.academic_year_id,-CAST(a.amount_toman AS DECIMAL(30,0)),0 FROM finance_adjustments a JOIN finance_student_charges c ON c.id=a.charge_id AND c.state='active'
                UNION ALL SELECT p.student_id,p.academic_year_id,IF(r.id IS NULL,-CAST(p.amount_toman AS DECIMAL(30,0)),0),
                    IF(r.id IS NULL,p.amount_toman-COALESCE(x.total,0),0) FROM finance_payments p
                    LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id
                    LEFT JOIN (SELECT x.payment_id,SUM(x.amount_toman) total FROM finance_payment_allocations x JOIN finance_student_charges c ON c.id=x.charge_id AND c.state='active' GROUP BY x.payment_id) x ON x.payment_id=p.id
                UNION ALL SELECT p.student_id,p.academic_year_id,f.amount_toman,-CAST(f.amount_toman AS DECIMAL(30,0)) FROM finance_refunds f
                    JOIN finance_payments p ON p.id=f.payment_id LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id WHERE r.id IS NULL
            ) entries GROUP BY student_id,academic_year_id")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($balances as $row) {
            $student=(int)$row['student_id'];$year=(int)$row['academic_year_id'];
            try {
                $ledger=FinanceLedger::studentYear($pdo,$student,$year);
                $schedule=FinanceInstallmentService::forStudentYear($pdo,$student,$year,'2026-03-01');
                $outstanding=0;
                foreach ($schedule as $charge) foreach ($charge['installments'] as $inst) {
                    $outstanding=FinanceLedger::checkedAdd($outstanding,$inst['outstanding']);
                }
                $expected=FinanceLedger::money((string)$row['expected']);
                $netCredit=FinanceLedger::money((string)$row['net_unallocated']);
                if ($ledger['balance']!==$expected || FinanceLedger::checkedSubtract($outstanding,$netCredit)!==$expected) {
                    $counts['ledger_and_installment_reconciliation']++;
                }
            } catch (DomainException|InvalidArgumentException|OverflowException $e) {
                $counts['ledger_and_installment_reconciliation']++;
            }
        }
        return $counts;
    });
}
