<?php
declare(strict_types=1);
require_once __DIR__.'/finance_rules_service.php';
require_once __DIR__.'/finance_approval_policy.php';

final class FinanceChargeReview
{
    /** A bounded, read-only scan of current class, historical membership and existing charges. */
    public static function students(PDO $pdo, int $year, int $after): array
    {
        $q=$pdo->prepare('SELECT s.id,s.first_name,s.last_name,s.student_code FROM students s WHERE s.id>?
            AND (EXISTS (SELECT 1 FROM school_classes c WHERE c.id=s.class_id AND c.academic_year_id=?)
              OR EXISTS (SELECT 1 FROM student_class_history h JOIN school_classes c ON c.id=h.class_id WHERE h.student_id=s.id AND c.academic_year_id=?)
              OR EXISTS (SELECT 1 FROM finance_student_charges x WHERE x.student_id=s.id AND x.academic_year_id=?))
            ORDER BY s.id LIMIT 26');
        $q->execute([$after,$year,$year,$year]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function inspect(PDO $pdo, int $student, int $year): array
    {
        return FinanceLedger::readSnapshot($pdo,static fn()=>self::inspectLockedOrSnapshot($pdo,$student,$year,false));
    }

    private static function inspectLockedOrSnapshot(PDO $pdo, int $student, int $year, bool $lock): array
    {
        $q=$pdo->prepare('SELECT is_current FROM academic_years WHERE id=?');
        $q->execute([$year]);
        $yearIsCurrent=(int)$q->fetchColumn()===1;
        $q=$pdo->prepare('SELECT s.id,s.student_code,s.first_name,s.last_name,s.active,s.class_id,DATE(s.created_at) created_date,
            c.name class_name,c.grade_id,c.major_id,c.academic_year_id,c.active class_active,g.name grade_name,m.title major_title
            FROM students s LEFT JOIN school_classes c ON c.id=s.class_id LEFT JOIN grades g ON g.id=c.grade_id
            LEFT JOIN majors m ON m.id=c.major_id WHERE s.id=?'.($lock?' LOCK IN SHARE MODE':''));
        $q->execute([$student]);
        $person=$q->fetch(PDO::FETCH_ASSOC);
        if (!$person) throw new RuntimeException('دانش‌آموز پیدا نشد.');
        $q=$pdo->prepare('SELECT h.id,h.class_id,h.valid_from,h.valid_until,h.source,c.active class_active,c.name class_name,
            c.grade_id,c.major_id
            FROM student_class_history h JOIN school_classes c ON c.id=h.class_id
            WHERE h.student_id=? AND c.academic_year_id=? ORDER BY h.valid_from,h.id'.($lock?' LOCK IN SHARE MODE':''));
        $q->execute([$student,$year]);
        $history=$q->fetchAll(PDO::FETCH_ASSOC);
        $q=$pdo->prepare('SELECT id,old_class_id,new_class_id,effective_date,source FROM student_class_change_log WHERE student_id=? ORDER BY id');
        $q->execute([$student]);
        $events=[];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $event) $events[$event['effective_date']][]=$event;
        $q=$pdo->prepare('SELECT id,rule_id,class_id_snapshot,amount_toman,title_snapshot,state FROM finance_student_charges
            WHERE student_id=? AND academic_year_id=? ORDER BY id');
        $q->execute([$student,$year]);
        $charges=$q->fetchAll(PDO::FETCH_ASSOC);
        $applied=array_column($charges,null,'rule_id');
        $current=(int)$person['academic_year_id']===$year ? (int)$person['class_id'] : null;
        $classes=array_values(array_unique(array_filter([...array_column($history,'class_id'),$current])));
        $rules=[];
        if ($classes) {
            $slots=implode(',',array_fill(0,count($classes),'?'));
            $q=$pdo->prepare("SELECT DISTINCT r.id,r.academic_year_id,r.title,r.amount_toman,r.installment_count,r.published_at,r.version,c.id class_id
                FROM finance_rules r JOIN finance_rule_scopes sc ON sc.rule_id=r.id
                JOIN school_classes c ON c.academic_year_id=r.academic_year_id AND ".FinanceRulesService::CLASS_SCOPE."
                WHERE r.state='published' AND r.academic_year_id=? AND c.id IN ($slots) ORDER BY r.id,c.id");
            $q->execute([$year,...$classes]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $id=(int)$row['id'];
                $rules[$id]['rule']=$row;
                $rules[$id]['classes'][]=(int)$row['class_id'];
            }
        }
        $ledger=FinanceLedger::studentYear($pdo,$student,$year);
        $q=$pdo->prepare('SELECT COALESCE(SUM(p.amount_toman),0) FROM finance_payments p LEFT JOIN finance_payment_reversals r ON r.payment_id=p.id
            WHERE p.student_id=? AND p.academic_year_id=? AND r.id IS NULL');
        $q->execute([$student,$year]);
        $payments=FinanceLedger::money((string)$q->fetchColumn());
        $candidates=[];
        foreach ($rules as $id=>$item) {
            $rule=$item['rule'];
            $date=substr((string)$rule['published_at'],0,10);
            $intervals=array_values(array_filter($history,static fn($h)=>in_array((int)$h['class_id'],$item['classes'],true)
                && ($h['valid_until']===null || $h['valid_until']>=$date)));
            $currentMatches = $current!==null && in_array($current,$item['classes'],true);
            if (!$intervals && !$currentMatches && !isset($applied[$id])) continue;
            $status='ambiguous'; $evidence=null;
            if (isset($applied[$id])) {
                $status='charged';
            } elseif (!(int)$person['active']) {
                $status='inactive';
            } elseif ($date!=='' && $intervals) {
                [$evidence,$status]=self::membershipEvidence($person,$intervals,$history,$events,$date,$current);
                if ($status==='eligible' && (!$yearIsCurrent || $evidence['valid_until']!==null)) {
                    $activity=self::historicalActivity($pdo,$student,$year,$evidence,$lock);
                    if ($activity===null) {
                        $status='manual';
                    } else {
                        $evidence['activity']=$activity;
                    }
                }
            }
            $candidates[$id]=['rule'=>$rule,'scope_classes'=>$item['classes'],'status'=>$status,'evidence'=>$evidence];
        }
        $relevant=array_keys($candidates);
        $possibleConflict=count(array_unique([...$relevant,...array_keys($applied)]))>1;
        foreach ($candidates as $id=>&$candidate) {
            if ($possibleConflict && !in_array($candidate['status'],['charged','inactive'],true)) $candidate['status']='conflict';
            if ($candidate['status']!=='eligible') continue;
            try {
                $candidate['schedule']=FinanceRulesService::schedule($pdo,$candidate['rule']);
            } catch (RuntimeException|InvalidArgumentException $e) {
                if ($e instanceof PDOException) throw $e;
                $candidate['status']='manual';
                continue;
            }
            $today=date('Y-m-d');
            $candidate['expired']=min(array_column($candidate['schedule'],'date'))<$today;
            $candidate['fingerprint']=hash('sha256',json_encode([$year,$yearIsCurrent,$person,$history,$events,$candidate,$charges,$ledger,$payments],JSON_THROW_ON_ERROR));
        }
        unset($candidate);
        return compact('person','charges','ledger','payments','candidates');
    }

    private static function membershipEvidence(array $person, array $intervals, array $history, array $events, string $published, ?int $current): array
    {
        $evidence=$intervals[0];
        $start=$evidence['valid_from'];
        $end=$evidence['valid_until'];
        $class=(int)$evidence['class_id'];
        $transitions=$events[$start]??[];
        $first=$transitions[0]??[];
        $sameOpen=count(array_filter($history,static fn($h)=>$h['valid_until']===null));
        if ($start<=$published || $start>date('Y-m-d') || !(int)$evidence['class_active']
            || count($transitions)!==1 || (int)($first['new_class_id']??0)!==$class || $first['source']!==$evidence['source']
            || ($end===null && ($class!==$current || $sameOpen!==1))) return [$evidence,'ambiguous'];
        foreach ($history as $interval) {
            if ($interval['id']===$evidence['id']) continue;
            if (($end===null || $interval['valid_from']<$end) && ($interval['valid_until']===null || $interval['valid_until']>$start)) {
                return [$evidence,'ambiguous'];
            }
        }
        if ($end!==null) {
            $departures=$events[$end]??[];
            if ($end<=$start || $end>date('Y-m-d') || count($departures)!==1 || (int)$departures[0]['old_class_id']!==$class
                || $first['old_class_id']!==null || $person['created_date']!==$start) return [$evidence,'manual'];
        }
        return [$evidence+['event_id'=>$first['id']],'eligible'];
    }

    /** A dated positive attendance record is independent of the current active flag. */
    private static function historicalActivity(PDO $pdo, int $student, int $year, array $membership, bool $lock): ?array
    {
        $q=$pdo->prepare("SELECT a.id,a.status,s.session_date FROM attendance_records a
            JOIN attendance_sessions s ON s.id=a.session_id
            JOIN teaching_assignments t ON t.id=s.assignment_id
            JOIN school_classes c ON c.id=t.class_id
            WHERE a.student_id=? AND c.id=? AND c.academic_year_id=? AND a.status IN ('present','late')
              AND DATE(a.marked_at)=s.session_date AND s.session_date>=? AND s.session_date<=? AND (? IS NULL OR s.session_date<?)
            ORDER BY s.session_date,a.id LIMIT 1".($lock?' LOCK IN SHARE MODE':''));
        $end=$membership['valid_until'];
        $q->execute([$student,$membership['class_id'],$year,$membership['valid_from'],date('Y-m-d'),$end,$end]);
        return $q->fetch(PDO::FETCH_ASSOC)?:null;
    }

    public static function issue(PDO $pdo, int $student, int $year, int $rule, int $actor, string $fingerprint, string $reason): int
    {
        $reason=FinanceApprovalPolicy::reason($reason);
        $pdo->beginTransaction();
        try {
            // Same order as publication and payments. No decision read before both roots are locked.
            $q=$pdo->prepare('SELECT id FROM academic_years WHERE id=? LOCK IN SHARE MODE');
            $q->execute([$year]);
            if (!$q->fetchColumn()) throw new RuntimeException('سال تحصیلی پیدا نشد.');
            $q=$pdo->prepare('SELECT id FROM students WHERE id=? FOR UPDATE');
            $q->execute([$student]);
            if (!$q->fetchColumn()) throw new RuntimeException('دانش‌آموز پیدا نشد.');
            FinanceApprovalPolicy::requireAdmin($pdo,$actor,true);
            $review=self::inspectLockedOrSnapshot($pdo,$student,$year,true);
            $candidate=$review['candidates'][$rule]??null;
            if (($candidate['status']??null)!=='eligible' || !hash_equals($candidate['fingerprint'],$fingerprint)) {
                throw new RuntimeException('پیشنهاد تغییر کرده یا قابل صدور نیست. پرونده را دوباره بررسی کنید.');
            }
            $post=FinanceRulesService::chargeWriter($pdo);
            $charge=$post($candidate['rule'],$student,(int)$candidate['evidence']['class_id'],$actor,$candidate['schedule']);
            $q=$pdo->prepare("INSERT INTO finance_audit_events(actor_id,action_key,entity_type,entity_id,reason)
                VALUES(?,'finance.charge.reviewed_issue','finance_student_charges',?,?)");
            $q->execute([$actor,$charge,$reason]);
            $pdo->commit();
            return $charge;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
