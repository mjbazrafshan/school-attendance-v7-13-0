<?php
/** V7.11.1: single-source rule eligibility, immutable publication, and read-only charge details. */
declare(strict_types=1);
require_once __DIR__.'/finance_ledger.php';

final class FinanceRulesService
{
    public static function requireDraft(array $rule): void
    {
        if (($rule['state'] ?? '') !== 'draft') throw new RuntimeException('تعرفه منتشرشده قابل ویرایش نیست.');
    }

    public static function scopeKey(?int $gradeId, ?int $majorId, ?int $classId): string
    {
        foreach ([$gradeId, $majorId, $classId] as $value) {
            if ($value !== null && $value < 1) throw new InvalidArgumentException('شناسه دامنه نامعتبر است.');
        }
        return 'grade:'.($gradeId ?? 0).'|major:'.($majorId ?? 0).'|class:'.($classId ?? 0);
    }

    public static function validateDueDates(int $count, array $dates): array
    {
        if ($count < 1 || $count > 24 || count($dates) !== $count) throw new InvalidArgumentException('تعداد سررسیدها باید برابر تعداد اقساط باشد.');
        $output=[]; $previous='';
        foreach ($dates as $date) {
            if (!is_string($date) || !preg_match('/^\d{4}-\d\d-\d\d$/D', $date)) throw new InvalidArgumentException('تاریخ میلادی معتبر نیست.');
            [$y,$m,$d]=array_map('intval',explode('-',$date));
            if (!checkdate($m,$d,$y) || ($previous!=='' && $date<=$previous)) throw new InvalidArgumentException('سررسیدها باید معتبر و صعودی باشند.');
            $output[]=$date; $previous=$date;
        }
        return $output;
    }

    /** Always call inside transaction and with the finance_rules row locked. */
    public static function eligibleStudents(PDO $pdo, int $ruleId, int $yearId, bool $lock = false): array
    {
        // Publication intentionally restricted to current academic year. Class membership is
        // snapshotted at publication; later changes do not silently alter booked charges.
        $sql="SELECT s.id AS student_id,c.id AS class_id
              FROM students s JOIN school_classes c ON c.id=s.class_id
              JOIN academic_years y ON y.id=c.academic_year_id
              WHERE s.active=1 AND c.active=1 AND y.id=? AND y.is_current=1
                AND EXISTS (SELECT 1 FROM finance_rule_scopes sc
                            WHERE sc.rule_id=?
                              AND (sc.grade_id IS NULL OR sc.grade_id=c.grade_id)
                              AND (sc.major_id IS NULL OR sc.major_id=c.major_id)
                              AND (sc.class_id IS NULL OR sc.class_id=c.id))
              ORDER BY s.id".($lock ? " FOR UPDATE" : "");
        $q=$pdo->prepare($sql); $q->execute([$yearId,$ruleId]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function preview(PDO $pdo, int $ruleId): array
    {
        $q=$pdo->prepare('SELECT * FROM finance_rules WHERE id=?');$q->execute([$ruleId]);
        $rule=$q->fetch(PDO::FETCH_ASSOC);
        if (!$rule) throw new RuntimeException('تعرفه یافت نشد.');
        $targets=self::eligibleStudents($pdo,$ruleId,(int)$rule['academic_year_id']);
        return ['rule'=>$rule,'targets'=>$targets,'count'=>count($targets)];
    }

    /** Atomic, idempotent publication; duplicate attempts never produce extra charges. */
    public static function publish(PDO $pdo, int $ruleId, int $actorId, int $expectedVersion): int
    {
        if ($ruleId<1 || $actorId<1 || $expectedVersion<1) throw new InvalidArgumentException('شناسه/نسخه نامعتبر است.');
        if ($pdo->inTransaction()) throw new LogicException('انتشار باید تراکنش مستقل داشته باشد.');
        $pdo->beginTransaction();
        try {
            $q=$pdo->prepare('SELECT * FROM finance_rules WHERE id=? FOR UPDATE');$q->execute([$ruleId]);
            $rule=$q->fetch(PDO::FETCH_ASSOC);
            if (!$rule) throw new RuntimeException('تعرفه یافت نشد.');
            self::requireDraft($rule);
            if ((int)$rule['version']!==$expectedVersion) throw new RuntimeException('تعرفه تغییر کرده است؛ صفحه را مجدداً باز کنید.');
            $year=(int)$rule['academic_year_id'];
            $q=$pdo->prepare('SELECT is_current FROM academic_years WHERE id=? FOR UPDATE');$q->execute([$year]);
            if ((int)$q->fetchColumn()!==1) throw new RuntimeException('انتشار فقط برای سال تحصیلی جاری مجاز است.');
            $q=$pdo->prepare('SELECT installment_no,due_date FROM finance_rule_due_dates WHERE rule_id=? ORDER BY installment_no');
            $q->execute([$ruleId]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            $dates=[];foreach($rows as $i=>$row){if((int)$row['installment_no']!==$i+1)throw new RuntimeException('شماره اقساط ناقص است.');$dates[]=$row['due_date'];}
            self::validateDueDates((int)$rule['installment_count'],$dates);
            $amount=FinanceLedger::money((string)$rule['amount_toman']);
            if($amount<1 || $amount<(int)$rule['installment_count']) throw new RuntimeException('مبلغ تعرفه نامعتبر است.');
            $sc=$pdo->prepare('SELECT COUNT(*) FROM finance_rule_scopes WHERE rule_id=?');$sc->execute([$ruleId]);
            if((int)$sc->fetchColumn()<1) throw new RuntimeException('حداقل یک دامنه باید ثبت شود.');
            $targets=self::eligibleStudents($pdo,$ruleId,$year,true);
            if (!$targets) throw new RuntimeException('هیچ دانش‌آموز واجد شرایطی پیدا نشد؛ انتشار بدون ثبت بدهی مجاز نیست.');
            $create=$pdo->prepare('INSERT INTO finance_student_charges(rule_id,student_id,academic_year_id,class_id_snapshot,title_snapshot,amount_toman,created_by) VALUES(?,?,?,?,?,?,?)');
            $due=$pdo->prepare('INSERT INTO finance_installments(charge_id,installment_no,due_date,amount_toman) VALUES(?,?,?,?)');
            $splits=FinanceLedger::equalInstallments($amount,(int)$rule['installment_count']);
            foreach($targets as $target){
                $create->execute([$ruleId,(int)$target['student_id'],$year,(int)$target['class_id'],$rule['title'],$amount,$actorId]);
                $chargeId=(int)$pdo->lastInsertId();
                foreach($dates as $i=>$date) $due->execute([$chargeId,$i+1,$date,$splits[$i]]);
            }
            $pdo->prepare("UPDATE finance_rules SET state='published',published_at=NOW(),version=version+1 WHERE id=? AND state='draft'")->execute([$ruleId]);
            $pdo->prepare('INSERT INTO finance_audit_events(actor_id,action_key,entity_type,entity_id,reason) VALUES(?,?,?,?,?)')->execute([$actorId,'rule.published','finance_rule',$ruleId,'Created '.count($targets).' charges']);
            $pdo->commit();return count($targets);
        } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
