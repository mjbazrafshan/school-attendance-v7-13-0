<?php
/** V7.11.3: derive installment state; discount latest-due-first, paid FIFO earliest-due-first. */
declare(strict_types=1);
require_once __DIR__.'/finance_ledger.php';
final class FinanceInstallmentService
{
    /** @param list<array{id:int|string,amount_toman:int|string,due_date:string}> $rows
     * @return list<array{id:int,amount:int,due_date:string,net_due:int,paid:int,outstanding:int,overdue:int}>
     */
    public static function distribution(array $rows,int $adjustment,int $allocated,string $asOf):array
    {
        self::date($asOf);
        if($adjustment<0||$allocated<0)throw new InvalidArgumentException('Negative adjustment or paid amount.');
        $total=0;$data=[];$used=[];$prev='';
        foreach($rows as $row){
            $id=(int)$row['id'];$date=self::date((string)$row['due_date']);
            $amount=FinanceLedger::money($row['amount_toman']);
            if($id<1||isset($used[$id])||$amount<0||($prev!==''&&$date<$prev))throw new InvalidArgumentException('Invalid installment series.');
            $used[$id]=true;$prev=$date;$total=FinanceLedger::checkedAdd($total,$amount);
            $data[]=['id'=>$id,'amount'=>$amount,'due_date'=>$date,'net_due'=>$amount,'paid'=>0,'outstanding'=>0,'overdue'=>0];
        }
        if($adjustment>$total||$allocated>$total-$adjustment)throw new DomainException('Discount or payment exceeds charge total.');
        for($i=count($data)-1;$i>=0 && $adjustment>0;$i--){$cut=min($adjustment,$data[$i]['net_due']);$data[$i]['net_due']-=$cut;$adjustment-=$cut;}
        foreach($data as &$r){$applied=min($allocated,$r['net_due']);$r['paid']=$applied;$allocated-=$applied;$r['outstanding']=$r['net_due']-$applied;$r['overdue']=$r['due_date']<$asOf?$r['outstanding']:0;}unset($r);
        return $data;
    }
    public static function date(string $date):string
    {
        $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if(!$parsed||$parsed->format('Y-m-d')!==$date)throw new InvalidArgumentException('Invalid ISO date.');
        return $date;
    }
    /** Uses exactly the same effective allocations/reversals as FinancePaymentService. */
    public static function forStudentYear(PDO $pdo,int $studentId,int $yearId,string $asOf):array
    {
        self::date($asOf);
        $q=$pdo->prepare("SELECT c.id,c.title_snapshot,c.amount_toman,
          COALESCE((SELECT SUM(a.amount_toman) FROM finance_adjustments a WHERE a.charge_id=c.id),0) AS adjusted,
          COALESCE((SELECT SUM(x.amount_toman) FROM finance_payment_allocations x JOIN finance_payments p ON p.id=x.payment_id LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id WHERE x.charge_id=c.id AND r.id IS NULL),0) AS allocated
          FROM finance_student_charges c WHERE c.student_id=? AND c.academic_year_id=? AND c.state='active' ORDER BY c.id");
        $q->execute([$studentId,$yearId]);$result=[];
        $inst=$pdo->prepare('SELECT id,amount_toman,due_date FROM finance_installments WHERE charge_id=? ORDER BY due_date,id');
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $charge){
            $inst->execute([(int)$charge['id']]);$rows=$inst->fetchAll(PDO::FETCH_ASSOC);
            $distribution=self::distribution($rows,FinanceLedger::money((string)$charge['adjusted']),FinanceLedger::money((string)$charge['allocated']),$asOf);
            $result[]=['charge_id'=>(int)$charge['id'],'title'=>$charge['title_snapshot'],'amount'=>FinanceLedger::money((string)$charge['amount_toman']),'installments'=>$distribution];
        }
        return $result;
    }
}
