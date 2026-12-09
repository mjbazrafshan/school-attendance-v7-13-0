<?php
/** Finance v7.11.0. Pure integer arithmetic (toman) and read-only ledger. */
declare(strict_types=1);

final class FinanceLedger
{
    /** @param list<array{amount:int|string, reversed?:bool}> $payments */
    public static function balance(int $charges, int $adjustments, array $payments, int $refunds = 0): int
    {
        $netPayments = 0;
        foreach ($payments as $payment) {
            $amount = self::money($payment['amount']);
            if ($amount <= 0) throw new InvalidArgumentException('Payment must be positive.');
            if (empty($payment['reversed'])) $netPayments = self::checkedAdd($netPayments, $amount);
        }
        return self::netBalance($charges, $adjustments, $netPayments, $refunds);
    }

    private static function netBalance(int $charges, int $adjustments, int $payments, int $refunds): int
    {
        if ($charges < 0 || $refunds < 0) throw new InvalidArgumentException('Invalid negative charge/refund.');
        $netReceipts = self::checkedSubtract($refunds, $payments);
        // Cancel opposite signs first so a representable balance cannot overflow an intermediate sum.
        if ($adjustments < 0 && $netReceipts < 0) {
            return self::checkedSubtract(self::checkedAdd($charges, $netReceipts), $adjustments);
        }
        return self::checkedAdd(self::checkedSubtract($charges, $adjustments), $netReceipts);
    }

    public static function money(int|string $amount): int
    {
        if (is_string($amount) && !preg_match('/^-?(0|[1-9][0-9]*)$/D', $amount)) throw new InvalidArgumentException('Invalid money format.');
        if (is_string($amount) && filter_var($amount, FILTER_VALIDATE_INT) === false) throw new OverflowException('Money overflow.');
        return (int)$amount;
    }

    public static function checkedAdd(int $left, int $right): int
    {
        if (($right > 0 && $left > PHP_INT_MAX - $right) || ($right < 0 && $left < PHP_INT_MIN - $right)) throw new OverflowException('Money overflow.');
        return $left + $right;
    }

    public static function checkedSubtract(int $left, int $right): int
    {
        if (($right > 0 && $left < PHP_INT_MIN + $right) || ($right < 0 && $left > PHP_INT_MAX + $right)) {
            throw new OverflowException('Money overflow.');
        }
        return $left - $right;
    }

    public static function format(int|string $amount): string
    {
        return self::groupDigits((string)self::money($amount));
    }

    /** Add one account amount to an unsigned decimal report total. */
    public static function addReportAmount(string $total,int $amount):string
    {
        if($amount<0 || !preg_match('/\A(?:0|[1-9][0-9]*)\z/',$total)) throw new InvalidArgumentException('Invalid report total.');
        $right=(string)$amount;
        $i=strlen($total)-1;
        $j=strlen($right)-1;
        $carry=0;
        $digits='';
        while($i>=0 || $j>=0 || $carry!==0){
            $leftDigit=$i>=0?(int)$total[$i--]:0;
            $rightDigit=$j>=0?(int)$right[$j--]:0;
            $sum=$leftDigit+$rightDigit+$carry;
            $digits.=(string)($sum%10);
            $carry=intdiv($sum,10);
        }
        return strrev($digits);
    }

    public static function formatReportTotal(string $total):string
    {
        if(!preg_match('/\A(?:0|[1-9][0-9]*)\z/',$total)) throw new InvalidArgumentException('Invalid report total.');
        return self::groupDigits($total);
    }

    private static function groupDigits(string $digits):string
    {
        return preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $digits);
    }

    /** Keep a multi-query financial view on one committed database snapshot. */
    public static function readSnapshot(PDO $pdo, callable $read): mixed
    {
        if ($pdo->inTransaction()) return $read();
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $pdo->beginTransaction();
        try {
            $result = $read();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** @return list<int> Remainder goes to earliest installments, never floats. */
    public static function equalInstallments(int $amount, int $count): array
    {
        if ($amount < 0 || $count < 1 || $count > 24) throw new InvalidArgumentException('Invalid installments.');
        $base = intdiv($amount, $count);
        $remainder = $amount % $count;
        $result = [];
        for ($i = 0; $i < $count; $i++) $result[] = $base + ($i < $remainder ? 1 : 0);
        return $result;
    }

    /** @param list<array{id:int, amount:int}> $orderedCharges @return array{allocations:array<int,int>,unallocated:int} */
    public static function allocateFifo(int $amount, array $orderedCharges): array
    {
        if ($amount < 0) throw new InvalidArgumentException('Invalid payment.');
        $remaining = $amount;
        $allocations = [];
        foreach ($orderedCharges as $row) {
            if ($row['id'] < 1 || $row['amount'] < 0 || isset($allocations[$row['id']])) throw new InvalidArgumentException('Invalid or duplicated charge.');
            $applied = min($remaining, $row['amount']);
            $allocations[$row['id']] = $applied;
            $remaining -= $applied;
        }
        return ['allocations'=>$allocations, 'unallocated'=>$remaining];
    }

    /** Balances from database; payment reversal excludes the entire payment once. */
    public static function studentYear(PDO $pdo, int $studentId, int $yearId): array
    {
        if ($studentId < 1 || $yearId < 1) throw new InvalidArgumentException('Invalid identifiers.');
        $q = $pdo->prepare("SELECT
            (SELECT COALESCE(SUM(c.amount_toman),0) FROM finance_student_charges c
             WHERE c.student_id=? AND c.academic_year_id=? AND c.state='active') AS charges,
            (SELECT COALESCE(SUM(a.amount_toman),0) FROM finance_adjustments a JOIN finance_student_charges c ON c.id=a.charge_id
             WHERE c.student_id=? AND c.academic_year_id=? AND c.state='active') AS adjustments,
            COALESCE(MIN(p.amount_toman),1) AS minimum_payment,
            COALESCE(SUM(CASE WHEN r.id IS NULL THEN p.amount_toman ELSE 0 END),0) AS payments,
            (SELECT COALESCE(SUM(f.amount_toman),0) FROM finance_refunds f JOIN finance_payments fp ON fp.id=f.payment_id
             LEFT JOIN finance_payment_reversals fr ON fr.payment_id=fp.id
             WHERE fp.student_id=? AND fp.academic_year_id=? AND fr.id IS NULL) AS refunds
            FROM finance_payments p LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id
            WHERE p.student_id=? AND p.academic_year_id=?");
        $q->execute([$studentId,$yearId,$studentId,$yearId,$studentId,$yearId,$studentId,$yearId]);
        $totals = $q->fetch(PDO::FETCH_ASSOC);
        if (self::money((string)$totals['minimum_payment']) <= 0) throw new InvalidArgumentException('Payment must be positive.');
        $charges = self::money((string)$totals['charges']);
        $adjustments = self::money((string)$totals['adjustments']);
        $payments = self::money((string)$totals['payments']);
        $refunds = self::money((string)$totals['refunds']);
        $balance = self::netBalance($charges, $adjustments, $payments, $refunds);
        return ['charges'=>$charges,'adjustments'=>$adjustments,'refunds'=>$refunds,'balance'=>$balance,
            'debt'=>max(0,$balance),'credit'=>$balance < 0 ? self::checkedSubtract(0,$balance) : 0];
    }
}
