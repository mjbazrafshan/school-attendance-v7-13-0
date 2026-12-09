<?php
/** V7.11.2. Atomic, append-only manual receipts and full payment reversal. */
declare(strict_types=1);
require_once __DIR__.'/finance_ledger.php';
final class FinancePaymentService
{
    public static function positive(int|string $value): int
    {
        $n=FinanceLedger::money($value);
        if($n<=0) throw new InvalidArgumentException('مبلغ باید عدد صحیح مثبت به تومان باشد.');
        return $n;
    }
    public static function method(string $method): string
    {
        if(!in_array($method,['cash','pos','card_transfer'],true)) throw new InvalidArgumentException('روش پرداخت نامعتبر است.');
        return $method;
    }
    public static function date(string $date): string
    {
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if(!$d || $d->format('Y-m-d')!==$date) throw new InvalidArgumentException('تاریخ دریافت نامعتبر است.');
        return $date;
    }
    /** Rows must already be ordered by oldest due-date then charge ID. */
    public static function plan(int $amount,array $debts):array
    {
        $amount=self::positive($amount);
        return FinanceLedger::allocateFifo($amount,$debts);
    }
    private static function audit(PDO $pdo,int $actorId,string $action,string $type,int $id,?string $reason=null):void
    {
        $pdo->prepare('INSERT INTO finance_audit_events(actor_id,action_key,entity_type,entity_id,reason) VALUES(?,?,?,?,?)')
            ->execute([$actorId,$action,$type,$id,$reason]);
    }
    /** Serialize all financial writes for a student via its students row. */
    private static function lockStudentYear(PDO $pdo,int $studentId,int $yearId):void
    {
        // Match publication's year-before-student order. Payments can share the year lock.
        $q=$pdo->prepare('SELECT id FROM academic_years WHERE id=? LOCK IN SHARE MODE');$q->execute([$yearId]);
        if(!$q->fetchColumn()) throw new RuntimeException('سال تحصیلی پیدا نشد.');
        $q=$pdo->prepare('SELECT id FROM students WHERE id=? FOR UPDATE');$q->execute([$studentId]);
        if(!$q->fetchColumn()) throw new RuntimeException('دانش‌آموز پیدا نشد.');
    }
    /** @return array<int,int> positive charge_id => remaining due */
    private static function outstanding(PDO $pdo,int $studentId,int $yearId):array
    {
        // The charges query includes all payments and reversals, excluding reversed allocations.
        $q=$pdo->prepare("SELECT c.id,c.amount_toman,COALESCE((SELECT SUM(a.amount_toman) FROM finance_adjustments a WHERE a.charge_id=c.id),0) AS adjustment,
            COALESCE((SELECT SUM(x.amount_toman) FROM finance_payment_allocations x
              JOIN finance_payments p ON p.id=x.payment_id
              LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id
              WHERE x.charge_id=c.id AND r.id IS NULL),0) AS paid,
            (SELECT MIN(i.due_date) FROM finance_installments i WHERE i.charge_id=c.id) AS first_due
            FROM finance_student_charges c WHERE c.student_id=? AND c.academic_year_id=? AND c.state='active'
            ORDER BY first_due ASC,c.id ASC");
        $q->execute([$studentId,$yearId]);$result=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
            $gross=FinanceLedger::money((string)$r['amount_toman']);
            $adj=FinanceLedger::money((string)$r['adjustment']);
            $paid=FinanceLedger::money((string)$r['paid']);
            if($paid<0) throw new RuntimeException('مغایرت تخصیص بدهی شناسایی شد؛ ثبت پرداخت متوقف شد.');
            $open=FinanceLedger::checkedSubtract(FinanceLedger::checkedSubtract($gross,$adj),$paid);
            if($open<0) throw new RuntimeException('مغایرت تخصیص بدهی شناسایی شد؛ ثبت پرداخت متوقف شد.');
            if($open>0)$result[(int)$r['id']]=$open;
        }
        return $result;
    }
    /** Create payment and allocate FIFO to currently outstanding charges. Excess remains student-year credit. */
    public static function receive(PDO $pdo,int $studentId,int $yearId,int|string $rawAmount,string $method,string $receivedOn,int $actorId,?string $referenceNo=null,?string $requestKey=null):array
    {
        $amount=self::positive($rawAmount);self::method($method);self::date($receivedOn);
        if($studentId<1||$yearId<1||$actorId<1)throw new InvalidArgumentException('شناسه نامعتبر است.');
        if($requestKey===null || !preg_match('/^[a-f0-9]{64}$/D',$requestKey))throw new InvalidArgumentException('کلید یکتای درخواست نامعتبر است.');
        $referenceNo=trim((string)$referenceNo);
        if(strlen($referenceNo)>120)throw new InvalidArgumentException('شماره پیگیری بیش از حد طولانی است.');
        if($method!=='cash' && $referenceNo==='')throw new InvalidArgumentException('شماره پیگیری برای کارتخوان یا کارت‌به‌کارت الزامی است.');
        if($pdo->inTransaction())throw new LogicException('Payment service owns its transaction.');
        $pdo->beginTransaction();
        try{
            self::lockStudentYear($pdo,$studentId,$yearId);
            $q=$pdo->prepare('SELECT id,receipt_no,student_id,academic_year_id,amount_toman,method,received_on,reference_no FROM finance_payments WHERE request_key=?');$q->execute([$requestKey]);$existing=$q->fetch(PDO::FETCH_ASSOC);
            if($existing){
                if((int)$existing['student_id']!==$studentId||(int)$existing['academic_year_id']!==$yearId || FinanceLedger::money((string)$existing['amount_toman'])!==$amount || $existing['method']!==$method || $existing['received_on']!==$receivedOn || (string)($existing['reference_no']??'')!==$referenceNo)throw new RuntimeException('کلید درخواست قبلاً برای دریافت متفاوت استفاده شده است.');
                $pdo->commit();return ['payment_id'=>(int)$existing['id'],'receipt_no'=>(int)$existing['receipt_no'],'allocated'=>0,'unallocated'=>0,'replay'=>true];
            }
            $debts=self::outstanding($pdo,$studentId,$yearId);
            $rows=[];foreach($debts as $id=>$open)$rows[]=['id'=>$id,'amount'=>$open];
            $plan=self::plan($amount,$rows);
            $pdo->prepare('INSERT INTO finance_receipt_counters(academic_year_id,last_receipt_no) VALUES(?,0) ON DUPLICATE KEY UPDATE last_receipt_no=last_receipt_no')->execute([$yearId]);
            $q=$pdo->prepare('SELECT last_receipt_no FROM finance_receipt_counters WHERE academic_year_id=? FOR UPDATE');$q->execute([$yearId]);
            $last=FinanceLedger::money((string)$q->fetchColumn());
            $receipt=FinanceLedger::checkedAdd($last,1);
            $pdo->prepare('UPDATE finance_receipt_counters SET last_receipt_no=? WHERE academic_year_id=?')->execute([$receipt,$yearId]);
            $pdo->prepare('INSERT INTO finance_payments(student_id,academic_year_id,amount_toman,method,reference_no,receipt_no,received_on,recorded_by,request_key) VALUES(?,?,?,?,?,?,?,?,?)')
                ->execute([$studentId,$yearId,$amount,$method,$referenceNo!==''?$referenceNo:null,$receipt,$receivedOn,$actorId,$requestKey]);
            $paymentId=(int)$pdo->lastInsertId();
            foreach($plan['allocations'] as $chargeId=>$allocated){
                if($allocated>0)$pdo->prepare('INSERT INTO finance_payment_allocations(payment_id,charge_id,amount_toman) VALUES(?,?,?)')->execute([$paymentId,$chargeId,$allocated]);
            }
            FinanceLedger::studentYear($pdo,$studentId,$yearId);
            self::audit($pdo,$actorId,'finance.payment.receive','finance_payments',$paymentId);
            $pdo->commit();
            return ['payment_id'=>$paymentId,'receipt_no'=>$receipt,'allocated'=>$amount-$plan['unallocated'],'unallocated'=>$plan['unallocated']];
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    /** Reverse a whole receipt once; never delete or rewrite payment/allocation rows. */
    public static function reverse(PDO $pdo,int $paymentId,int $actorId,string $reason):void
    {
        $reason=trim($reason);
        if($paymentId<1||$actorId<1||mb_strlen($reason)<8||mb_strlen($reason)>500)throw new InvalidArgumentException('شناسه یا دلیل ابطال نامعتبر است (حداقل ۸ حرف).');
        if($pdo->inTransaction())throw new LogicException('Payment service owns its transaction.');
        // Resolve the owning student outside the transaction so the first consistent read follows the lock.
        $q=$pdo->prepare('SELECT student_id,academic_year_id FROM finance_payments WHERE id=?');$q->execute([$paymentId]);$p=$q->fetch(PDO::FETCH_ASSOC);
        if(!$p)throw new RuntimeException('رسید پیدا نشد.');
        $pdo->beginTransaction();
        try{
            self::lockStudentYear($pdo,(int)$p['student_id'],(int)$p['academic_year_id']);
            $q=$pdo->prepare('SELECT id FROM finance_payments WHERE id=? AND student_id=? AND academic_year_id=? FOR UPDATE');$q->execute([$paymentId,$p['student_id'],$p['academic_year_id']]);if(!$q->fetchColumn())throw new RuntimeException('رسید پیدا نشد.');
            $q=$pdo->prepare('SELECT id FROM finance_payment_reversals WHERE payment_id=?');$q->execute([$paymentId]);
            if($q->fetchColumn())throw new RuntimeException('این رسید قبلاً باطل شده است.');
            $q=$pdo->prepare('SELECT COUNT(*) FROM finance_refunds WHERE payment_id=?');$q->execute([$paymentId]);
            if((int)$q->fetchColumn()>0)throw new RuntimeException('رسید دارای استرداد را نمی‌توان مستقیم باطل کرد.');
            $pdo->prepare('INSERT INTO finance_payment_reversals(payment_id,reason,reversed_by) VALUES(?,?,?)')->execute([$paymentId,$reason,$actorId]);
            FinanceLedger::studentYear($pdo,(int)$p['student_id'],(int)$p['academic_year_id']);
            self::audit($pdo,$actorId,'finance.payment.reverse','finance_payments',$paymentId,$reason);
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public static function receipt(PDO $pdo,int $paymentId):?array
    {
        $q=$pdo->prepare('SELECT p.*,s.student_code,s.first_name,s.last_name,y.name AS academic_year_name,r.reversed_at,r.reason AS reversal_reason FROM finance_payments p JOIN students s ON s.id=p.student_id JOIN academic_years y ON y.id=p.academic_year_id LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id WHERE p.id=?');
        $q->execute([$paymentId]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
    }

    public static function approvedRefundTotal(PDO $pdo,int $paymentId):int
    {
        $q=$pdo->prepare('SELECT COALESCE(SUM(amount_toman),0),COALESCE(MIN(amount_toman),1) FROM finance_refunds WHERE payment_id=?');
        $q->execute([$paymentId]);
        [$total,$minimum]=$q->fetch(PDO::FETCH_NUM);
        if(FinanceLedger::money((string)$minimum)<=0) throw new DomainException('سوابق استرداد این رسید ناسازگار است.');
        return FinanceLedger::money((string)$total);
    }

    public static function receiptAmounts(int $amount,int $allocated,int $refunded,bool $reversed):array
    {
        if($amount<1 || $allocated<0 || $allocated>$amount || $refunded<0 || ($reversed && $refunded!==0)) {
            throw new DomainException('سوابق مالی این رسید ناسازگار است.');
        }
        $originalUnallocated=FinanceLedger::checkedSubtract($amount,$allocated);
        if($refunded>$originalUnallocated) throw new DomainException('مبلغ استرداد از وجه تخصیص‌نیافتهٔ این رسید بیشتر است.');
        return ['original'=>$amount,'allocated'=>$allocated,'original_unallocated'=>$originalUnallocated,
            'refunded'=>$refunded,'remaining'=>$reversed?0:FinanceLedger::checkedSubtract($originalUnallocated,$refunded)];
    }

    public static function receiptDetails(PDO $pdo,int $paymentId):?array
    {
        return FinanceLedger::readSnapshot($pdo,static function()use($pdo,$paymentId):?array {
            $payment=self::receipt($pdo,$paymentId);
            if(!$payment) return null;
            $q=$pdo->prepare('SELECT a.amount_toman,c.title_snapshot,c.student_id,c.academic_year_id FROM finance_payment_allocations a
                JOIN finance_student_charges c ON c.id=a.charge_id WHERE a.payment_id=? ORDER BY a.id');
            $q->execute([$paymentId]);
            $allocations=$q->fetchAll(PDO::FETCH_ASSOC);
            $allocated=0;
            foreach($allocations as $row){
                $value=FinanceLedger::money((string)$row['amount_toman']);
                if($value<1 || (string)$row['student_id']!==(string)$payment['student_id']
                    || (string)$row['academic_year_id']!==(string)$payment['academic_year_id']) {
                    throw new DomainException('سوابق تخصیص این رسید ناسازگار است.');
                }
                $allocated=FinanceLedger::checkedAdd($allocated,$value);
            }
            $amounts=self::receiptAmounts(FinanceLedger::money((string)$payment['amount_toman']),$allocated,
                self::approvedRefundTotal($pdo,$paymentId),$payment['reversed_at']!==null);
            return compact('payment','allocations','amounts');
        });
    }

}
