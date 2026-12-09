<?php
/** Append-only discount approvals with serialized student-level financial writes. */
declare(strict_types=1);
require_once __DIR__.'/finance_payment_service.php';
require_once __DIR__.'/finance_approval_policy.php';
final class FinanceAdjustmentService
{
    private static function reason(string $reason):string
    {
        $reason=trim($reason);
        if(mb_strlen($reason)<8||mb_strlen($reason)>500)throw new InvalidArgumentException('دلیل باید بین ۸ تا ۵۰۰ نویسه باشد.');
        return $reason;
    }
    public static function request(PDO $pdo,int $chargeId,int|string $amount,string $kind,string $reason,int $actorId):int
    {
        $money=FinancePaymentService::positive($amount);$reason=self::reason($reason);
        if($chargeId<1||$actorId<1||!in_array($kind,['discount','waiver'],true))throw new InvalidArgumentException('درخواست نامعتبر است.');
        FinanceApprovalPolicy::requireAdmin($pdo,$actorId);
        $q=$pdo->prepare("SELECT id FROM finance_student_charges WHERE id=? AND state='active'");$q->execute([$chargeId]);
        if(!$q->fetchColumn())throw new RuntimeException('بدهی فعال وجود ندارد.');
        $pdo->prepare('INSERT INTO finance_adjustment_requests(charge_id,amount_toman,kind,reason,requested_by) VALUES(?,?,?,?,?)')->execute([$chargeId,$money,$kind,$reason,$actorId]);
        return (int)$pdo->lastInsertId();
    }
    public static function review(PDO $pdo,int $requestId,int $actorId,bool $approve,string $reviewNote='',?string $confirmation=null):void
    {
        if($requestId<1||$actorId<1||mb_strlen($reviewNote)>500)throw new InvalidArgumentException('اطلاعات تأیید نامعتبر است.');
        if($pdo->inTransaction())throw new LogicException('Service owns transaction.');
        // Resolve the owning student outside the transaction so the first consistent read follows the lock.
        $q=$pdo->prepare('SELECT c.student_id FROM finance_adjustment_requests req JOIN finance_student_charges c ON c.id=req.charge_id WHERE req.id=?');$q->execute([$requestId]);$studentId=(int)$q->fetchColumn();
        if(!$studentId)throw new RuntimeException('درخواست پیدا نشد.');
        if($approve) $reviewNote=FinanceApprovalPolicy::reason($reviewNote);
        $pdo->beginTransaction();
        try{
            if($approve) FinanceApprovalPolicy::lock($pdo,false);
            $q=$pdo->prepare('SELECT id FROM students WHERE id=? FOR UPDATE');$q->execute([$studentId]);if(!$q->fetchColumn())throw new RuntimeException('دانش‌آموز پیدا نشد.');
            $q=$pdo->prepare('SELECT req.*,c.student_id,c.academic_year_id,c.amount_toman AS charge_amount,c.state AS charge_state FROM finance_adjustment_requests req JOIN finance_student_charges c ON c.id=req.charge_id WHERE req.id=? FOR UPDATE');$q->execute([$requestId]);$req=$q->fetch(PDO::FETCH_ASSOC);
            if(!$req||(int)$req['student_id']!==$studentId||$req['state']!=='pending')throw new RuntimeException('این درخواست قبلاً بررسی شده است.');
            $adjustmentId=null;
            $authority=null;
            if(!$approve) FinanceApprovalPolicy::requireAdmin($pdo,$actorId,true);
            if($approve){
                $authority=FinanceApprovalPolicy::approve($pdo,FinanceApprovalPolicy::state($pdo),$actorId,'discount',$requestId,(int)$req['requested_by'],$confirmation);
                if($req['charge_state']!=='active')throw new RuntimeException('بدهی فعال نیست.');
                $q=$pdo->prepare('SELECT COALESCE(SUM(amount_toman),0) FROM finance_adjustments WHERE charge_id=?');$q->execute([$req['charge_id']]);$discount=FinanceLedger::money((string)$q->fetchColumn());
                $q=$pdo->prepare('SELECT COALESCE(SUM(a.amount_toman),0) FROM finance_payment_allocations a JOIN finance_payments p ON p.id=a.payment_id LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id WHERE a.charge_id=? AND r.id IS NULL');$q->execute([$req['charge_id']]);$paid=FinanceLedger::money((string)$q->fetchColumn());
                $gross=FinanceLedger::money((string)$req['charge_amount']);$value=FinanceLedger::money((string)$req['amount_toman']);
                if($value<1||$discount<0||$paid<0||$value>FinanceLedger::checkedSubtract(FinanceLedger::checkedSubtract($gross,$discount),$paid))throw new RuntimeException('تخفیف از بدهی تخصیص‌نیافته بیشتر است.');
                $pdo->prepare('INSERT INTO finance_adjustments(charge_id,amount_toman,reason,created_by,approved_by) VALUES(?,?,?,?,?)')->execute([(int)$req['charge_id'],$value,$req['reason'],(int)$req['requested_by'],$actorId]);
                $adjustmentId=(int)$pdo->lastInsertId();
                FinanceLedger::studentYear($pdo,$studentId,(int)$req['academic_year_id']);
            }
            $pdo->prepare('UPDATE finance_adjustment_requests SET state=?,reviewed_by=?,reviewed_at=NOW(),review_note=?,adjustment_id=? WHERE id=?')->execute([$approve?'approved':'rejected',$actorId,$reviewNote!==''?$reviewNote:null,$adjustmentId,$requestId]);
            $pdo->prepare('INSERT INTO finance_audit_events(actor_id,action_key,entity_type,entity_id,reason) VALUES(?,?,?,?,?)')->execute([$actorId,$approve?'finance.discount.approve.'.$authority:'finance.discount.reject','finance_adjustment_requests',$requestId,$reviewNote!==''?$reviewNote:$req['reason']]);
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
