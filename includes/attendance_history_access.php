<?php
declare(strict_types=1);

require_once __DIR__.'/jalali_calendar.php';
require_once __DIR__.'/attendance_history.php';

/**
 * Shared historical attendance decisions for administration, display and locked writes.
 * A preview is a server-side object, never reconstructed from a posted grant list.
 */
final class AttendanceHistoryAccess
{
    private function __construct(
        public readonly string $requestId,
        private readonly ?int $actor,
        private readonly array $input,
        public readonly array $preview,
    ) {}

    private static function digest(array $data): string
    {
        $sort = static function (array $a) use (&$sort): array {
            if (!array_is_list($a)) ksort($a,SORT_STRING);
            foreach ($a as $k=>$v) if (is_array($v)) $a[$k]=$sort($v);
            return $a;
        };
        return hash('sha256',json_encode(['r32-v1',$sort($data)],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function uuid(): string
    {
        $b=random_bytes(16);
        $b[6]=chr(ord($b[6]) & 15 | 64);
        $b[8]=chr(ord($b[8]) & 63 | 128);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($b),4));
    }

    private static function validDate(mixed $value, string $format='Y-m-d'): bool
    {
        if (!is_string($value) || str_contains($value,"\0")) return false;
        $date=DateTimeImmutable::createFromFormat('!'.$format,$value,new DateTimeZone('UTC'));
        return $date && $date->format($format)===$value;
    }

    private static function normalize(array $input): array
    {
        $required=['action','classes','subjects','teachers','from','until','reason','evidence_ref'];
        $keys=array_keys($input);
        if (array_diff($required,$keys) || array_diff($keys,$required,['expires_at_utc','regrant'])
            || !in_array($input['action'],['add','extend','revoke','close'],true)
            || !self::validDate($input['from']) || !self::validDate($input['until']) || $input['from'] >= $input['until']) {
            throw new AttendanceHistoryError('درخواست یا بازهٔ تاریخ معتبر نیست.');
        }
        foreach (['reason','evidence_ref'] as $field) {
            if (!is_string($input[$field]) || !preg_match('/^[^\p{Cc}]{1,250}$/uD',$input[$field])
                || !preg_match('/\S/u',$input[$field])) throw new AttendanceHistoryError('علت و مرجع مستند لازم است.');
            $input[$field]=trim($input[$field]);
        }
        foreach (['classes','subjects','teachers'] as $field) {
            $ids=$input[$field];
            if ($ids==='*') continue;
            if (!$ids || !is_array($ids) || !array_is_list($ids)
                || ($input['action']==='close' && $field!=='classes')) {
                throw new AttendanceHistoryError('انتخاب دامنه معتبر نیست.');
            }
            foreach ($ids as $id) if (!is_int($id) || $id<1) throw new AttendanceHistoryError('شناسه معتبر نیست.');
            sort($ids,SORT_NUMERIC);
            $input[$field]=array_values(array_unique($ids));
        }
        if (array_key_exists('regrant',$input) && (!is_bool($input['regrant']) || $input['action']!=='add')) {
            throw new AttendanceHistoryError('اعطای مجدد باید صریح باشد.');
        }
        if ($input['action']==='extend' && !array_key_exists('expires_at_utc',$input)) {
            throw new AttendanceHistoryError('مدت تمدید تعیین نشده است.');
        }
        $input+=['expires_at_utc'=>null,'regrant'=>false];
        if ($input['expires_at_utc']!==null && (!self::validDate($input['expires_at_utc'],'Y-m-d H:i:s.u')
            || !in_array($input['action'],['add','extend'],true))) throw new AttendanceHistoryError('زمان انقضا معتبر نیست.');
        return $input;
    }

    private static function authorize(PDO $db, int $actor): void
    {
        if (PHP_SAPI!=='cli') {
            if ($_SERVER['REQUEST_METHOD']!=='POST' || (int)require_real_admin()['id']!==$actor) {
                throw new AttendanceHistoryError('فقط مدیر اصلی مجاز است.');
            }
            verify_csrf();
        }
        $q=$db->prepare("SELECT id FROM users WHERE id=? AND active=1 AND role='admin'");
        $q->execute([$actor]);
        if (!$q->fetchColumn()) throw new AttendanceHistoryError('فقط مدیر اصلی فعال مجاز است.');
    }

    private static function clock(PDO $db): array
    {
        $utc=$db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
        $today=(new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Tehran'));
        return [$utc,$today->format('Y-m-d')];
    }

    private static function nextDay(string $date): string
    {
        return (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
    }

    /** Serialize with attendance_lock_class. No consistent read before a wait in the write transaction. */
    private static function scope(PDO $db, array $input, ?int $actor, bool $lock): array
    {
        $suffix=$lock?' FOR UPDATE':'';
        $years=$db->query('SELECT id,starts_on FROM academic_years WHERE is_current=1 ORDER BY id'.$suffix)->fetchAll(PDO::FETCH_ASSOC);
        if (count($years)!==1 || !$years[0]['starts_on']) throw new AttendanceHistoryError('آغاز سال جاری تأیید نشده است.');
        $year=$years[0];
        $sql='SELECT id FROM school_classes WHERE academic_year_id=?';
        $params=[$year['id']];
        if ($input['classes']!=='*') {
            $sql.=' AND id IN ('.implode(',',array_fill(0,count($input['classes']),'?')).')';
            array_push($params,...$input['classes']);
        }
        $q=$db->prepare($sql.' ORDER BY id'.$suffix);
        $q->execute($params);
        $classes=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
        if (!$classes || ($input['classes']!=='*' && $classes!==$input['classes'])) {
            throw new AttendanceHistoryError('کلاس خارج از سال جاری است.');
        }
        if ($lock) {
            $ids=implode(',',$classes);
            $q=$db->prepare("SELECT id FROM users WHERE id=? OR id IN (
                SELECT z.teacher_id FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
                    WHERE r.class_id IN ($ids)
                UNION SELECT z.co_teacher_id FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
                    WHERE r.class_id IN ($ids) AND z.co_teacher_id IS NOT NULL
                ) ORDER BY id FOR UPDATE");
            $q->execute([$actor]);
            $q->fetchAll();
            $db->query('SELECT id FROM attendance_policy_settings WHERE id=1 FOR UPDATE')->fetchAll();
        }
        if ($lock && $actor!==null) self::authorize($db,$actor);
        return [$year,$classes];
    }

    /** Resolve immutable lesson evidence. A current teacher assignment cannot substitute for it. */
    private static function slots(PDO $db, array $classes, string $from, string $until, bool $lock): array
    {
        $params=implode(',',array_fill(0,count($classes),'?'));
        $q=$db->prepare('SELECT z.id confirmed_id,z.assignment_id,z.subject_id,z.teacher_id,z.co_teacher_id,
                z.weekday,z.shift,z.period_no,r.id range_id,r.class_id,r.academic_year_id year_id,r.valid_from,r.valid_until,
                r.evidence_ref,r.change_reason,a.class_id assigned_class,a.subject_id assigned_subject
            FROM attendance_timetable_ranges r JOIN attendance_timetable_slots z ON z.range_id=r.id
            JOIN teaching_assignments a ON a.id=z.assignment_id
            WHERE r.class_id IN ('.$params.') AND r.valid_from<? AND r.valid_until>? ORDER BY z.id'.($lock?' FOR UPDATE':''));
        $q->execute([...$classes,$until,$from]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function teachers(array $slot): array
    {
        $ids=[(int)$slot['teacher_id']];
        if ($slot['co_teacher_id']!==null) $ids[]=(int)$slot['co_teacher_id'];
        sort($ids,SORT_NUMERIC);
        return $ids;
    }

    /** One class window, local to this invocation. Never reuse preview data for a write. */
    private static function lessonFacts(PDO $db,array $classes,array $slots,string $from,string $until,bool $lock): array
    {
        $suffix=$lock?' FOR UPDATE':'';
        $accounts=$cancelled=$bells=$records=$prior=[];
        $restrict=attendance_restrict_to_scheduled_day($db);
        if ($slots) {
            $users=[];
            foreach ($slots as $slot) foreach (self::teachers($slot) as $id) $users[$id]=true;
            $ids=implode(',',array_keys($users));
            $accounts=$db->query("SELECT id,role,active,history_access_epoch FROM users
                WHERE id IN ($ids) ORDER BY id".$suffix)->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
            $slotIds=implode(',',array_map('intval',array_column($slots,'confirmed_id')));
            $q=$db->prepare("SELECT slot_id,lesson_date FROM attendance_timetable_cancellations
                WHERE slot_id IN ($slotIds) AND lesson_date>=? AND lesson_date<? ORDER BY slot_id,lesson_date".$suffix);
            $q->execute([$from,$until]);
            foreach ($q->fetchAll(PDO::FETCH_NUM) as [$id,$date]) $cancelled[$date][$id]=true;

            // Include even a mislinked confirmed slot from another class. Historical slots
            // have no schedule_id. Filter the same two origins as attendance_bell_session.
            $params=implode(',',array_fill(0,count($classes),'?'));
            $q=$db->prepare("SELECT s.id,s.session_date,a.class_id,s.assignment_id,s.session_no,s.schedule_id,
                    s.confirmed_slot_id,s.lesson_class_id,s.lesson_shift,COALESCE(s.lesson_shift,ts.shift) known_shift,
                    COALESCE(r.revision,0) revision
                FROM attendance_sessions s JOIN teaching_assignments a ON a.id=s.assignment_id
                LEFT JOIN teaching_schedule ts ON ts.id=s.schedule_id AND ts.assignment_id=s.assignment_id AND ts.period_no=s.session_no
                LEFT JOIN attendance_session_revisions r ON r.session_id=s.id
                WHERE s.session_date>=? AND s.session_date<? AND (a.class_id IN ($params) OR s.confirmed_slot_id IN ($slotIds))
                ORDER BY s.id".$suffix);
            $q->execute([$from,$until,...$classes]);
            $sessions=[];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $bells[$row['session_date']][]=$row;
                $sessions[]=$row['id'];
            }
            foreach (array_chunk($sessions,200) as $chunk) {
                $params=implode(',',array_fill(0,count($chunk),'?'));
                $q=$db->prepare("SELECT session_id,student_id FROM attendance_records
                    WHERE session_id IN ($params) ORDER BY session_id,student_id".$suffix);
                $q->execute($chunk);
                $records+=$q->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_COLUMN);
                $prior+=attendance_prior_submissions($db,array_diff($chunk,array_keys($records)),$lock);
            }
        }
        return compact('accounts','cancelled','bells','records','prior','restrict');
    }

    private static function evidence(array $facts,array $slot,string $date,array $ids): array
    {
        if ((int)$slot['assigned_class']!==(int)$slot['class_id'] || (int)$slot['assigned_subject']!==(int)$slot['subject_id']) {
            return ['code'=>'assignment_conflict'];
        }
        if (isset($facts['cancelled'][$date][$slot['confirmed_id']])) return ['code'=>'cancelled'];
        if (!attendance_slot_editable($facts['restrict'],(int)$slot['weekday'],attendance_history_day($date))) {
            return ['code'=>'day_restricted'];
        }
        if (!$ids) return ['code'=>'roster_unavailable'];
        $rows=array_filter($facts['bells'][$date]??[],static fn($r)=>
            ((int)$r['class_id']===(int)$slot['class_id'] && (int)$r['session_no']===(int)$slot['period_no'])
            || (int)$r['confirmed_slot_id']===(int)$slot['confirmed_id']);
        try {
            $session=attendance_match_bell($rows,$slot);
        } catch (AttendanceHistoryError) {
            return ['code'=>'session_conflict'];
        }
        $recorded=[];
        if ($session) {
            $recorded=$facts['records'][$session['id']]??[];
            if ($recorded ? !attendance_roster_ids_match($ids,$recorded) : isset($facts['prior'][$session['id']])) {
                return ['code'=>'roster_mismatch'];
            }
        }
        sort($ids,SORT_NUMERIC);
        return ['code'=>'eligible','operation'=>$recorded?'correct':'enter','session_id'=>$session?(int)$session['id']:null,
            'session_revision'=>(int)($session['revision']??0),'roster_sha256'=>self::digest($ids)];
    }

    /** Keyed by slot:teacher. Includes denial reasons for the preview and teacher UI. */
    private static function candidates(array $facts,array $slots,array $ranges,string $date): array
    {
        $bells=[];
        foreach ($slots as $slot) {
            if ($slot['valid_from']<=$date && $date<$slot['valid_until'] && (int)$slot['weekday']===attendance_history_day($date)) {
                $bells[$slot['shift'].':'.$slot['period_no']][]=$slot;
            }
        }
        $ids=attendance_roster_ids($ranges,$date);
        $pairs=[];
        foreach ($bells as $group) foreach ($group as $slot) {
            $state=count($group)===1 ? self::evidence($facts,$slot,$date,$ids??[]) : ['code'=>'ambiguous_slot'];
            $id=(int)$slot['confirmed_id'];
            foreach (self::teachers($slot) as $teacher) {
                $user=$facts['accounts'][$teacher]??[];
                $epoch=filter_var($user['history_access_epoch']??null,FILTER_VALIDATE_INT);
                $active=$epoch>0 && $user['role']==='teacher' && (int)$user['active']===1;
                $pairs["$id:$teacher"]=['slot_id'=>$id,'teacher_id'=>$teacher,'subject_id'=>(int)$slot['subject_id'],
                    'access_epoch'=>$epoch,'active'=>$active]+($active?$state:['code'=>'inactive']);
            }
        }
        return $pairs;
    }

    private static function ordered(array $grants): array
    {
        $rows=array_values($grants);
        usort($rows,static fn($a,$b)=>[$a[0],$a[1]]<=>[$b[0],$b[1]]);
        return $rows;
    }

    private static function grantSets(PDO $db,array $ids,bool $lock): array
    {
        $sets=[];
        foreach (array_chunk($ids,200) as $chunk) {
            $params=implode(',',array_fill(0,count($chunk),'?'));
            $q=$db->prepare("SELECT policy_id,slot_id,teacher_id,access_epoch,expires_at_utc FROM attendance_history_access_grants
                WHERE policy_id IN ($params) ORDER BY policy_id,slot_id,teacher_id".($lock?' FOR UPDATE':''));
            $q->execute($chunk);
            foreach ($q->fetchAll(PDO::FETCH_NUM) as [$id,$slot,$teacher,$epoch,$expires]) {
                $sets[$id]["$slot:$teacher"]=[(int)$slot,(int)$teacher,(int)$epoch,$expires];
            }
        }
        return $sets;
    }

    private static function checkedGrants(array $policy,array $rows): array
    {
        if (($policy['mode']==='closed')!==(!$rows) || !hash_equals($policy['grants_sha256'],self::digest(array_values($rows)))) {
            throw new AttendanceHistoryError('مجموعهٔ حقوق تصمیم ناقص یا ناسازگار است.');
        }
        return $rows;
    }

    /** Last covering decision wins. Older rights count only towards explicit reissue. */
    private static function policies(PDO $db,int $year,int $class,string $from,string $until,bool $lock,bool $history): array
    {
        $limit=!$history && self::nextDay($from)===$until?' LIMIT 1':'';
        $q=$db->prepare('SELECT * FROM attendance_history_access_policies WHERE class_id=? AND academic_year_id=?
            AND valid_from<? AND valid_until>? ORDER BY id DESC'.$limit.($lock?' FOR UPDATE':''));
        $q->execute([$class,$year,$until,$from]);
        $winners=$seen=$spans=[];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $begin=max($from,$p['valid_from']);
            $end=min($until,$p['valid_until']);
            for ($day=$begin;$day<$end;$day=self::nextDay($day)) {
                if (!isset($winners[$day])) {
                    $winners[$day]=$p;
                    $spans[$p['id']]=[$begin,$end];
                }
            }
            if ($history) $spans[$p['id']]=[$begin,$end];
        }
        $sets=self::grantSets($db,array_keys($spans),$lock);
        if ($history) foreach ($spans as $id=>[$begin,$end]) {
            $keys=array_fill_keys(array_keys($sets[$id]??[]),true);
            for ($day=$begin;$day<$end;$day=self::nextDay($day)) {
                $seen[$day]=($seen[$day]??[])+$keys;
            }
        }
        return [$winners,$sets,$seen];
    }

    private static function status(array $pair, ?array $grant, string $utc): string
    {
        if ($pair['code']!=='eligible') return $pair['code'];
        if (!$grant) return 'not_granted';
        if ($grant[2]!==$pair['access_epoch']) return 'epoch_changed';
        if ($grant[3]!==null && $grant[3]<=$utc) return 'expired';
        return 'allowed';
    }

    /** Display snapshot only. Writes use decisionForWrite in the session transaction. */
    public static function decision(PDO $db, int $teacher, int $slot, string $day): array
    {
        if ($db->inTransaction()) return self::readDecision($db,$teacher,$slot,$day);
        // Keep account, evidence, winner and grant rows on one committed snapshot for display.
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->beginTransaction();
        try {
            $result=self::readDecision($db,$teacher,$slot,$day);
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** First operation of the writer's READ COMMITTED transaction. Same lock order as apply(). */
    public static function decisionForWrite(PDO $db,int $teacher,int $slot,string $day,int $class,int $year): array
    {
        if (!$db->inTransaction()) throw new LogicException('Attendance transaction required');
        [$current]=self::scope($db,['classes'=>[$class]],null,true);
        if ((int)$current['id']!==$year) throw new AttendanceHistoryError('سال جاری تغییر کرده است.');
        return self::readDecision($db,$teacher,$slot,$day,$class);
    }

    private static function readDecision(PDO $db, int $teacher, int $slot, string $day, ?int $lockedClass=null): array
    {
        $result=self::emptyDecision($teacher,$slot,$day);
        if (!self::validDate($day) || $day>=self::clock($db)[1]) return $result+['code'=>'not_historical'];
        $context=attendance_history_known_slot($db,$slot,$teacher,$day);
        $lock=$lockedClass!==null;
        if (!$context || ($lock && (int)$context['class_id']!==$lockedClass)) return $result+['code'=>'ineligible'];
        $class=(int)$context['class_id'];
        $year=(int)$context['year_id'];
        $until=self::nextDay($day);
        $slots=self::slots($db,[$class],$day,$until,$lock);
        $ranges=attendance_roster_review($db,$class,$day,$until,$lock);
        $facts=self::lessonFacts($db,[$class],$slots,$day,$until,$lock);
        $pairs=self::candidates($facts,$slots,$ranges,$day);
        [$winners,$sets]=self::policies($db,$year,$class,$day,$until,$lock,false);
        $result+=['class_id'=>$class,'academic_year_id'=>$year];
        $decision=self::resolve($db,$result,$pairs,$winners,$sets);
        if ($lock && $decision['allowed']) {
            $decision['roster_ids']=attendance_roster_ids($ranges,$day);
        }
        return $decision;
    }

    private static function emptyDecision(int $teacher,int $slot,string $day): array
    {
        return ['allowed'=>false,'teacher_id'=>$teacher,'history_slot_id'=>$slot,'lesson_date'=>$day,
            'history_policy_id'=>null,'operation'=>null,'session_revision'=>null,'session_id'=>null,'expires_at_utc'=>null];
    }

    private static function resolve(PDO $db,array $result,array $pairs,array $winners,array $sets): array
    {
        $key=$result['history_slot_id'].':'.$result['teacher_id'];
        $pair=$pairs[$key]??null;
        if (!$pair || $pair['code']!=='eligible') return $result+['code'=>$pair['code']??'ineligible'];
        $policy=$winners[$result['lesson_date']]??null;
        if (!$policy) return $result+['code'=>'no_policy'];
        $result['history_policy_id']=(int)$policy['id'];
        try {
            $grants=self::checkedGrants($policy,$sets[$policy['id']]??[]);
        } catch (AttendanceHistoryError) {
            return $result+['code'=>'invalid_policy'];
        }
        if (!$grants) return $result+['code'=>'closed'];
        $grant=$grants[$key]??null;
        $code=self::status($pair,$grant,self::clock($db)[0]);
        $result['expires_at_utc']=$grant[3]??null;
        if ($code!=='allowed') return $result+['code'=>$code];
        return array_replace($result,$pair,['allowed'=>true,'code'=>$code]);
    }

    /** One read snapshot for the week. Completion comes from validated marks, never from a grant. */
    public static function teacherWeek(PDO $db,int $teacher,DateTimeImmutable $week): array
    {
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->beginTransaction();
        try {
            $year=attendance_history_year($db);
            $today=self::clock($db)[1];
            $from=$week->format('Y-m-d');
            $until=min($week->modify('+7 days')->format('Y-m-d'),$today);
            $q=$db->prepare("SELECT z.id confirmed_id,z.weekday,z.shift,z.period_no,z.subject_label,
                    r.class_id,r.class_label,r.valid_from,r.valid_until
                FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
                JOIN users u ON u.id=? AND u.active=1 AND u.role='teacher'
                WHERE r.academic_year_id=? AND r.valid_from<? AND r.valid_until>? AND (z.teacher_id=u.id OR z.co_teacher_id=u.id)
                ORDER BY z.weekday,z.shift,z.period_no,r.class_label");
            $q->execute([$teacher,$year['id']??null,$until,$from]);
            $windows=$lessons=$dates=[];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $slot) {
                $day=$week->modify('+'.(int)$slot['weekday'].' days')->format('Y-m-d');
                if ($day>=$today || !attendance_history_in_year($year,$day)
                    || $day<$slot['valid_from'] || $day>=$slot['valid_until']) continue;
                $class=(int)$slot['class_id'];
                $lessons[]=[$day,$slot];
                $dates[$class][$day]=true;
            }
            $classes=array_keys($dates);
            $byClass=[];
            if ($classes) {
                $all=self::slots($db,$classes,$from,$until,false);
                $facts=self::lessonFacts($db,$classes,$all,$from,$until,false);
                foreach ($all as $row) $byClass[$row['class_id']][]=$row;
            }
            foreach ($dates as $class=>$days) {
                $slots=$byClass[$class]??[];
                $ranges=attendance_roster_review($db,$class,$from,$until);
                [$winners,$sets]=self::policies($db,(int)$year['id'],$class,$from,$until,false,false);
                foreach ($days as $day=>$_) {
                    $windows[$class][$day]=[self::candidates($facts,$slots,$ranges,$day),$winners,$sets,
                        attendance_roster_ids($ranges,$day)===[]];
                }
            }
            $rows=[];
            foreach ($lessons as [$day,$slot]) {
                $class=(int)$slot['class_id'];
                $id=(int)$slot['confirmed_id'];
                [$pairs,$winners,$sets,$empty]=$windows[$class][$day];
                $base=self::emptyDecision($teacher,$id,$day)+['class_id'=>$class,'academic_year_id'=>(int)$year['id']];
                $decision=self::resolve($db,$base,$pairs,$winners,$sets);
                if (in_array($decision['code'],['ineligible','inactive'],true)) continue;
                $rows[$day][]=$slot+['decision'=>$decision,'empty'=>$empty,
                    'completion'=>$pairs["$id:$teacher"]['operation']??null];
            }
            $db->commit();
            return $rows;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    private static function matches(array $input, array $pair): bool
    {
        return ($input['subjects']==='*' || in_array($pair['subject_id'],$input['subjects'],true))
            && ($input['teachers']==='*' || in_array($pair['teacher_id'],$input['teachers'],true));
    }

    private static function change(array $input, array $pairs, array $old, array $seen, string $utc): array
    {
        $new=$added=$removed=$extended=$expired=$blocked=$reissued=[];
        $preserved=0;
        $expiry=$input['expires_at_utc'];
        $action=$input['action'];
        if (array_diff_key($old,$pairs)) throw new AttendanceHistoryError('زنگ تصمیم قبلی با شواهد تطبیق ندارد.');
        foreach ($pairs as $key=>$pair) {
            $grant=$old[$key]??null;
            $code=self::status($pair,$grant,$utc);
            $selected=self::matches($input,$pair);
            if ($grant && $grant[3]!==null && $grant[3]<=$utc) $expired[]=$grant;
            if ($grant && ($action==='close' || ($action==='revoke' && $selected))) {
                $removed[]=$grant;
                continue;
            }
            if ($code==='allowed') {
                if ($selected && $action==='extend' && $grant[3]!==null && ($expiry===null || $grant[3]<$expiry)) {
                    $extended[]=[$grant[0],$grant[1],$grant[3],$expiry];
                    $grant[3]=$expiry;
                } else {
                    ++$preserved;
                }
                $new[]=$grant;
                continue;
            }
            if ($selected && $action==='add' && $pair['code']==='eligible'
                && (!isset($seen[$key]) || $input['regrant'])) {
                if (isset($seen[$key])) $reissued[]=$key;
                $new[]=$added[]=[$pair['slot_id'],$pair['teacher_id'],$pair['access_epoch'],$expiry];
                continue;
            }
            if ($selected) $blocked[$key]=isset($seen[$key]) && $code==='not_granted'?'previously_removed':$code;
            // Do not silently drop an unrelated, still-live grant while its lesson evidence is under review.
            // Evidence gates writing independently. Stale generations and elapsed grants are never copied.
            if ($grant && $pair['active'] && $grant[2]===$pair['access_epoch'] && ($grant[3]===null || $grant[3]>$utc)) {
                $new[]=$grant;
            }
        }
        $grants=self::ordered($new);
        return compact('grants','added','removed','extended','expired','blocked','preserved','reissued');
    }

    /** Day-sized, non-overlapping segments never extend a weekly slot into a different evidence window. */
    private static function plan(PDO $db, array $input, array $scope, bool $lock): array
    {
        [$year,$classes]=$scope;
        [$utc,$today]=self::clock($db);
        $from=$input['from'];
        $until=$input['until'];
        $legacy=$input['action']==='legacy';
        if ($from<$year['starts_on'] || $until>$today || $until>attendance_history_year_end($year['starts_on'])
            || ($input['expires_at_utc']!==null && $input['expires_at_utc']<=$utc)) {
            throw new AttendanceHistoryError('تاریخ درس یا زمان انقضا خارج از محدوده است.');
        }
        $segments=$issues=$basis=[];
        $reduction=false;
        $preserved=0;
        foreach ($classes as $class) {
            $slots=self::slots($db,[$class],$from,$until,$lock);
            $ranges=attendance_roster_review($db,$class,$from,$until,$lock);
            $evidence=self::digest([$slots,$ranges]);
            $facts=self::lessonFacts($db,[$class],$slots,$from,$until,$lock);
            [$winners,$sets,$history]=$legacy ? [[],[],[]] :
                self::policies($db,(int)$year['id'],$class,$from,$until,$lock,$input['action']==='add');
            $basis[$class]=[$evidence];
            $number=0;
            for ($day=$from;$day<$until;$day=self::nextDay($day)) {
                $pairs=self::candidates($facts,$slots,$ranges,$day);
                $winner=$winners[$day]??null;
                if (!$pairs && !$winner) continue;
                $old=$winner?self::checkedGrants($winner,$sets[$winner['id']]??[]):[];
                $seen=$history[$day]??[];
                $prior=self::digest([$today,$year,$class,$day,$winner,$old,$evidence,$pairs,$seen]);
                $basis[$class][]=$prior;
                $change=self::change($legacy?array_replace($input,['action'=>'add']):$input,$pairs,$old,$seen,$utc);
                $preserved+=$change['preserved'];
                if ($change['blocked'] || $change['expired']) {
                    $issues[]=['class'=>$class,'day'=>$day,'blocked'=>$change['blocked'],'expired'=>$change['expired']];
                }
                if (!$change['added'] && !$change['removed'] && !$change['extended']) continue;
                $reduction=$reduction || (bool)$change['removed'];
                $mode=$change['grants']?'selected':'closed';
                if (!$legacy && $input['action']==='add' && $input['subjects']==='*' && $input['teachers']==='*'
                    && !$change['blocked']) $mode='all_eligible';
                $segments[]=['class'=>$class,'number'=>++$number,'from'=>$day,'until'=>self::nextDay($day),
                    'mode'=>$mode,'prior'=>$prior]+$change;
            }
        }
        return ['year'=>(int)$year['id'],'today'=>$today,'basis'=>self::digest($basis),'segments'=>$segments,
            'preserved'=>$preserved,'issues'=>$issues,'requires_confirmation'=>$reduction];
    }

    public static function preview(PDO $db, int $actor, array $input): self
    {
        $input=self::normalize($input);
        self::authorize($db,$actor);
        $scope=self::scope($db,$input,$actor,false);
        return new self(self::uuid(),$actor,$input,self::plan($db,$input,$scope,false));
    }

    /** Only the packaged, owner-authorized CLI may use a non-QA connection. */
    private static function sandbox(PDO $db): void
    {
        if (PHP_SAPI!=='cli') throw new LogicException('CLI only');
        [$name,$user,$fk,$checks]=$db->query("SELECT DATABASE(),SUBSTRING_INDEX(CURRENT_USER(),'@',1),
            @@session.foreign_key_checks,@@session.check_constraint_checks")->fetch(PDO::FETCH_NUM);
        $host=class_exists('R35Host',false) && R35Host::admitted($db);
        if ((!$host && (!preg_match('/^qa_[a-f0-9]{16}$/D',$user) || !str_starts_with((string)$name,$user.'_')))
            || !$fk || !$checks || !defined('ATT_R31_TARGET_SCHEMA') || att001_schema_digest($db)!==ATT_R31_TARGET_SCHEMA) {
            throw new LogicException('R3.1 disposable database required');
        }
    }

    /** Reference keys and session facts come from an independent R3.0 enumeration in QA. */
    public static function legacyPreview(PDO $db, array $reference, string $checkpoint, ?string $cutoff=null, ?string $operation=null): self
    {
        self::sandbox($db);
        [$utc,$today]=self::clock($db);
        $year=attendance_history_year($db);
        if (!$year || !$year['starts_on']) throw new AttendanceHistoryError('سال تأییدشده لازم است.');
        $input=self::normalize(['action'=>'add','classes'=>'*','teachers'=>'*','subjects'=>'*',
            'from'=>$year['starts_on'],'until'=>min($today,attendance_history_year_end($year['starts_on'])),
            'reason'=>'تمرین انتقال آزمایشی','evidence_ref'=>$checkpoint]);
        $input['action']='legacy';
        if ($cutoff!==null && (!self::validDate($cutoff,'Y-m-d H:i:s.u') || $cutoff>$utc ||
            (new DateTimeImmutable($cutoff,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('Y-m-d')!==$today)) {
            throw new AttendanceHistoryError('زمان برش معتبر نیست.');
        }
        $input['cutoff_utc']=$cutoff??$utc;
        ksort($reference);
        $input['reference']=$reference;
        $plan=self::plan($db,$input,self::scope($db,$input,null,false),false);
        return new self($operation??self::uuid(),null,$input,$plan);
    }

    private function rows(): array
    {
        $request=self::digest([$this->requestId,$this->actor,$this->input,$this->preview]);
        $rows=[];
        foreach ($this->preview['segments'] as $s) {
            $rows[]=['class_id'=>$s['class'],'academic_year_id'=>$this->preview['year'],'valid_from'=>$s['from'],
                'valid_until'=>$s['until'],'mode'=>$s['mode'],'origin'=>$this->actor===null?'legacy_checkpoint':'operator',
                'actor_id'=>$this->actor,'request_id'=>$this->requestId,'segment_no'=>$s['number'],'request_sha256'=>$request,
                'prior_sha256'=>$s['prior'],'grants_sha256'=>self::digest($s['grants']),
                'reason'=>$this->input['reason'],'evidence_ref'=>$this->input['evidence_ref']];
        }
        return $rows;
    }

    private function existing(PDO $db, array $rows): array
    {
        $sql='SELECT * FROM attendance_history_access_policies';
        $legacy=$this->actor===null;
        $q=$db->prepare($sql.($legacy?'':' WHERE request_id=?').' ORDER BY class_id,segment_no FOR UPDATE');
        $q->execute($legacy?[]:[$this->requestId]);
        $found=$q->fetchAll(PDO::FETCH_ASSOC);
        if (!$found) return [];
        if (count($found)!==count($rows)) throw new AttendanceHistoryError('تعداد قطعه‌های درخواست یکسان نیست.');
        $sets=self::grantSets($db,array_column($found,'id'),true);
        foreach ($found as $i=>$stored) {
            foreach ($rows[$i] as $field=>$value) {
                if ($stored[$field]!==$value) throw new AttendanceHistoryError('درخواست قبلی با پیش‌نمایش یکسان نیست.');
            }
            if (array_values(self::checkedGrants($stored,$sets[$stored['id']]??[]))!==$this->preview['segments'][$i]['grants']) {
                throw new AttendanceHistoryError('حقوق ثبت‌شده با درخواست یکسان نیست.');
            }
        }
        return array_column($found,'id');
    }

    private function insert(PDO $db, array $rows): void
    {
        $columns=implode(',',array_keys($rows[0]));
        $values=implode(',',array_fill(0,count($rows[0]),'?'));
        foreach (array_chunk($rows,100) as $batch) {
            $tuples=implode(',',array_fill(0,count($batch),"($values,UTC_TIMESTAMP(6))"));
            $db->prepare("INSERT INTO attendance_history_access_policies ($columns,created_at_utc) VALUES $tuples")
                ->execute(array_merge(...array_map('array_values',$batch)));
        }
        // Never assume consecutive auto-increment IDs. Verify every segment again in existing().
        $q=$db->prepare('SELECT class_id,segment_no,id FROM attendance_history_access_policies
            WHERE request_id=? ORDER BY class_id,segment_no FOR UPDATE');
        $q->execute([$this->requestId]);
        $ids=[];
        foreach ($q->fetchAll(PDO::FETCH_NUM) as [$class,$number,$id]) $ids[$class][$number]=$id;
        $batch=[];
        foreach ($this->preview['segments'] as $s) {
            $id=$ids[$s['class']][$s['number']]??throw new AttendanceHistoryError('قطعهٔ تصمیم پیدا نشد.');
            foreach ($s['grants'] as $tuple) {
                $batch[]=[$id,...$tuple];
                if (count($batch)===200) {
                    self::insertGrants($db,$batch);
                    $batch=[];
                }
            }
        }
        if ($batch) self::insertGrants($db,$batch);
    }

    private static function insertGrants(PDO $db,array $batch): void
    {
        $values=implode(',',array_fill(0,count($batch),'(?,?,?,?,?)'));
        $db->prepare("INSERT INTO attendance_history_access_grants
            (policy_id,slot_id,teacher_id,access_epoch,expires_at_utc) VALUES $values")->execute(array_merge(...$batch));
    }

    private function compareLegacy(PDO $db): array
    {
        $target=[];
        $q=$db->query('SELECT p.academic_year_id,p.class_id,p.valid_from,g.slot_id,g.teacher_id
            FROM attendance_history_access_policies p JOIN attendance_history_access_grants g ON g.policy_id=p.id');
        foreach ($q->fetchAll(PDO::FETCH_NUM) as $key) {
            [,,$day,$slot,$teacher]=$key;
            $d=self::decision($db,(int)$teacher,(int)$slot,$day);
            if (!$d['allowed']) throw new AttendanceHistoryError('حق انتقال‌یافته معتبر نیست.');
            $target[implode(':',$key)]=[$d['operation'],$d['session_id'],$d['session_revision'],$d['roster_sha256']];
        }
        ksort($target);
        $source=$this->input['reference'];
        if ($source!==$target) {
            $missing=count(array_diff_key($source,$target));
            $extra=count(array_diff_key($target,$source));
            $changed=count(array_filter(array_intersect_key($source,$target),
                static fn($v,$k)=>$target[$k]!==$v,ARRAY_FILTER_USE_BOTH));
            error_log("legacy comparison missing=$missing extra=$extra changed=$changed");
            throw new AttendanceHistoryError('مجموعهٔ دقیق حقوق یا شواهد جلسه تغییر کرده است.');
        }
        return ['source'=>count($this->input['reference']),'target'=>count($target),'sha256'=>self::digest($target)];
    }

    /** One transaction for the whole request. No attendance, roster, session, or charge writes. */
    public function apply(PDO $db, ?int $actor, bool $confirmReduction=false, bool $verifyLegacyOnly=false): array
    {
        if ($actor!==$this->actor || $db->inTransaction()) throw new LogicException('Invalid actor or connection state');
        if ($this->preview['requires_confirmation'] && !$confirmReduction) throw new AttendanceHistoryError('کاهش دسترسی را تأیید کنید.');
        if ($actor===null) self::sandbox($db);
        else self::authorize($db,$actor);
        $rows=$this->rows();
        $db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $db->beginTransaction();
        try {
            $scope=self::scope($db,$this->input,$actor,true);
            $ids=$this->existing($db,$rows);
            if ($verifyLegacyOnly && ($actor!==null || (!$ids && $rows))) {
                throw new AttendanceHistoryError('تصمیم‌های انتقال کامل نیستند.');
            }
            $replay=(bool)$ids;
            if (!$replay || $actor===null) {
                $plan=self::plan($db,$this->input,$scope,true);
                if ($plan!==$this->preview) throw new AttendanceHistoryError('مبنای تصمیم تغییر کرده است. پیش‌نمایش تازه بگیرید.');
                if (!$ids && $rows) {
                    $this->insert($db,$rows);
                    $ids=$this->existing($db,$rows);
                    if (count($ids)!==count($rows)) throw new AttendanceHistoryError('ثبت تصمیم کامل نشد.');
                }
            }
            $result=['request_id'=>$this->requestId,'policy_ids'=>$ids];
            if ($actor===null) $result['comparison']=$this->compareLegacy($db);
            [$utc,$day]=self::clock($db);
            if (!$replay || $actor===null) {
                if ($day!==$this->preview['today']) throw new AttendanceHistoryError('روز تغییر کرد. پیش‌نمایش را تکرار کنید.');
                foreach ($this->preview['segments'] as $segment) {
                    foreach ($segment['grants'] as [,,,$expiry]) {
                        if ($expiry!==null && $expiry<=$utc) throw new AttendanceHistoryError('اعتبار مجوز در زمان ثبت به پایان رسید.');
                    }
                }
            }
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('attendance-access '.$this->requestId.' '.($e instanceof AttendanceHistoryError?'decision_rejected':'transaction_failed'));
            throw $e;
        }
    }
}

const HISTORY_ACTIONS=['add'=>'افزودن مجوز','extend'=>'تمدید','revoke'=>'لغو انتخابی','close'=>'بستن کامل'];
function history_decision_reason(string $action): string
{
    return HISTORY_ACTIONS[$action].' برای ثبت و اصلاح حضور گذشته';
}

/** Display only. Never use an older grant to authorize entry.
 * Compare the last grant with the FIRST covering replacement that omitted it.
 * A later expiry cannot erase an earlier withdrawal, nor can a later close
 * turn an already elapsed deadline into a revocation.
 */
function history_omission_status(PDO $db,array $decision): array
{
    $q=$db->prepare('SELECT g.expires_at_utc,g.access_epoch,u.history_access_epoch,
            replacement.created_at_utc,replacement.mode,replacement.origin,replacement.reason
        FROM attendance_history_access_grants g
        JOIN users u ON u.id=g.teacher_id
        JOIN attendance_history_access_policies prior ON prior.id=g.policy_id
        JOIN attendance_history_access_policies replacement
          ON replacement.class_id=prior.class_id AND replacement.academic_year_id=prior.academic_year_id
         AND replacement.id>prior.id AND replacement.id<=?
         AND replacement.valid_from<=? AND replacement.valid_until>?
        WHERE prior.academic_year_id=? AND prior.class_id=? AND prior.valid_from<=? AND prior.valid_until>?
          AND g.slot_id=? AND g.teacher_id=?
        ORDER BY prior.id DESC,replacement.id ASC LIMIT 1');
    $day=$decision['lesson_date'];
    $q->execute([$decision['history_policy_id'],$day,$day,$decision['academic_year_id'],$decision['class_id'],
        $day,$day,$decision['history_slot_id'],$decision['teacher_id']]);
    $row=$q->fetch(PDO::FETCH_ASSOC);
    if ($row && $row['expires_at_utc']!==null && $row['expires_at_utc']<=$row['created_at_utc']) {
        return ['منقضی',$row['expires_at_utc']];
    }
    // There is no separate per-grant revocation event. Do not infer one from absence alone.
    if ($row && $row['origin']==='operator' && $row['access_epoch']===$row['history_access_epoch']
        && ($row['mode']==='closed' || $row['reason']===history_decision_reason('revoke'))) {
        return ['لغوشده',null];
    }
    return ['فاقد مجوز معتبر',null];
}

/** Teacher-facing description only. Permission comes exclusively from the decision. */
function attendance_teacher_status(PDO $db,array $decision): string
{
    if ($decision['allowed']) return $decision['operation']==='enter'?'ثبت اولیه':'اصلاح حضور و غیاب';
    $code=$decision['code'];
    if (in_array($code,['closed','not_granted'],true)) {
        [$state]=history_omission_status($db,$decision);
        if ($state==='منقضی') $code='expired';
        if ($state==='لغوشده') $code='revoked';
    }
    return match ($code) {
        'expired'=>'مهلت ثبت این زنگ به پایان رسیده است.',
        'revoked'=>'مجوز ثبت این زنگ لغو شده است.',
        'cancelled'=>'این زنگ با تأیید مدیر لغو شده است.',
        'roster_mismatch'=>'مغایرت فهرست هنرجویان با ثبت‌های این جلسه. برای بررسی به مدیر مراجعه کنید.',
        'roster_unavailable'=>'نیازمند بررسی فهرست کلاس توسط مدیر.',
        'not_historical'=>'برای ثبت امروز از برنامهٔ امروز استفاده کنید.',
        'closed','not_granted','no_policy','epoch_changed'=>'مجوز معتبر برای ثبت این زنگ ندارید. به مدیر مراجعه کنید.',
        default=>'ثبت این زنگ ممکن نیست. از مدیر بخواهید برنامه و سوابق را بررسی کند.',
    };
}
