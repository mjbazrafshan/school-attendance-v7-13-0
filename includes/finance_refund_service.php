<?php
/** Request/approval workflow for returning unallocated real funds to student. */
declare(strict_types=1);
require_once __DIR__.'/finance_payment_service.php';
require_once __DIR__.'/finance_approval_policy.php';
final class FinanceRefundService
{
    public static function request(PDO $pdo,int $paymentId,int|string $amount,string $reason,string $date,int $actorId):int
    {
        $money=FinancePaymentService::positive($amount);FinancePaymentService::date($date);$reason=trim($reason);
        if($paymentId<1||$actorId<1||mb_strlen($reason)<8||mb_strlen($reason)>500)throw new InvalidArgumentException('درخواست استرداد نامعتبر است.');
        FinanceApprovalPolicy::requireAdmin($pdo,$actorId);
        $q=$pdo->prepare('SELECT id FROM finance_payments WHERE id=?');$q->execute([$paymentId]);if(!$q->fetchColumn())throw new RuntimeException('رسید یافت نشد.');
        $pdo->prepare('INSERT INTO finance_refund_requests(payment_id,amount_toman,reason,requested_by,refunded_on) VALUES(?,?,?,?,?)')->execute([$paymentId,$money,$reason,$actorId,$date]);
        return (int)$pdo->lastInsertId();
    }
    public static function review(PDO $pdo,int $requestId,int $actorId,bool $approve,string $reviewNote='',?string $confirmation=null):void
    {
        if($requestId<1||$actorId<1||mb_strlen($reviewNote)>500)throw new InvalidArgumentException('اطلاعات بررسی نامعتبر است.');
        if($pdo->inTransaction())throw new LogicException('Service owns transaction.');
        // Resolve the owning student outside the transaction so the first consistent read follows the lock.
        $q=$pdo->prepare('SELECT p.student_id FROM finance_refund_requests x JOIN finance_payments p ON p.id=x.payment_id WHERE x.id=?');$q->execute([$requestId]);$studentId=(int)$q->fetchColumn();
        if(!$studentId)throw new RuntimeException('درخواست یافت نشد.');
        if($approve) $reviewNote=FinanceApprovalPolicy::reason($reviewNote);
        $pdo->beginTransaction();
        try{
            if($approve) FinanceApprovalPolicy::lock($pdo,false);
            $q=$pdo->prepare('SELECT id FROM students WHERE id=? FOR UPDATE');$q->execute([$studentId]);if(!$q->fetchColumn())throw new RuntimeException('دانش‌آموز پیدا نشد.');
            $q=$pdo->prepare('SELECT x.*,p.student_id,p.academic_year_id,p.amount_toman AS original_amount,r.id AS reversed FROM finance_refund_requests x JOIN finance_payments p ON p.id=x.payment_id LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id WHERE x.id=? FOR UPDATE');$q->execute([$requestId]);$req=$q->fetch(PDO::FETCH_ASSOC);
            if(!$req||(int)$req['student_id']!==$studentId||$req['state']!=='pending')throw new RuntimeException('درخواست قبلاً بررسی شده است.');
            $refundId=null;
            $authority=null;
            if(!$approve) FinanceApprovalPolicy::requireAdmin($pdo,$actorId,true);
            if($approve){
                $authority=FinanceApprovalPolicy::approve($pdo,FinanceApprovalPolicy::state($pdo),$actorId,'refund',$requestId,(int)$req['requested_by'],$confirmation);
                if($req['reversed'])throw new RuntimeException('رسید باطل شده است.');
                $q=$pdo->prepare('SELECT COALESCE(SUM(amount_toman),0) FROM finance_payment_allocations WHERE payment_id=?');$q->execute([$req['payment_id']]);$allocated=FinanceLedger::money((string)$q->fetchColumn());
                $refunded=FinancePaymentService::approvedRefundTotal($pdo,(int)$req['payment_id']);
                $amount=FinanceLedger::money((string)$req['amount_toman']);$original=FinanceLedger::money((string)$req['original_amount']);
                $available=FinancePaymentService::receiptAmounts($original,$allocated,$refunded,false)['remaining'];
                // Do not refund other receipts' unallocated balance or allocated money.
                if($amount<1||$available<$amount)throw new RuntimeException('مبلغ استرداد بیش از اعتبار آزاد این رسید است.');
                $ledger=FinanceLedger::studentYear($pdo,(int)$req['student_id'],(int)$req['academic_year_id']);
                if($ledger['credit']<$amount)throw new RuntimeException('اعتبار قابل استرداد سال کافی نیست.');
                $pdo->prepare('INSERT INTO finance_refunds(payment_id,amount_toman,reason,approved_by,recorded_by,refunded_on) VALUES(?,?,?,?,?,?)')->execute([$req['payment_id'],$amount,$req['reason'],$actorId,$req['requested_by'],$req['refunded_on']]);
                $refundId=(int)$pdo->lastInsertId();
                FinanceLedger::studentYear($pdo,$studentId,(int)$req['academic_year_id']);
            }
            $pdo->prepare('UPDATE finance_refund_requests SET state=?,reviewed_by=?,reviewed_at=NOW(),review_note=?,refund_id=? WHERE id=?')->execute([$approve?'approved':'rejected',$actorId,$reviewNote!==''?$reviewNote:null,$refundId,$requestId]);
            $pdo->prepare('INSERT INTO finance_audit_events(actor_id,action_key,entity_type,entity_id,reason) VALUES(?,?,?,?,?)')->execute([$actorId,$approve?'finance.refund.approve.'.$authority:'finance.refund.reject','finance_refund_requests',$requestId,$reviewNote!==''?$reviewNote:$req['reason']]);
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
