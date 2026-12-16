<?php
declare(strict_types=1);

require_once __DIR__.'/../../includes/attendance_history_access.php';

/** Pre-DDL enumeration using the R3.0-R1 teacher gate, without policy or grant queries. */
function r32_reference(PDO $db): array
{
    $year=attendance_history_year($db);
    $last=min(date('Y-m-d'),attendance_history_year_end($year['starts_on']));
    $result=[];
    $slots=$db->query('SELECT z.id,z.teacher_id,z.co_teacher_id,r.valid_from,r.valid_until
        FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id')->fetchAll();
    foreach ($slots as $slot) {
        for ($date=max($year['starts_on'],$slot['valid_from']);$date<min($slot['valid_until'],$last);
            $date=(new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d')) {
            foreach (array_filter([$slot['teacher_id'],$slot['co_teacher_id']]) as $actor) {
                $context=attendance_history_known_slot($db,$slot['id'],$actor,$date);
                if (!$context || $context['cancelled'] || !attendance_slot_editable(attendance_restrict_to_scheduled_day($db),
                    $context['weekday'],attendance_history_day($date))) continue;
                $students=attendance_history_roster($db,$context['class_id'],$date);
                if (!$students) continue;
                $ids=array_map('intval',array_column($students,'id'));
                sort($ids,SORT_NUMERIC);
                try {
                    $session=attendance_bell_session($db,$context,$date);
                } catch (AttendanceHistoryError) {
                    continue;
                }
                $marks=[];
                if ($session) {
                    $q=$db->prepare('SELECT student_id FROM attendance_records WHERE session_id=?');
                    $q->execute([$session['id']]);
                    $marks=$q->fetchAll(PDO::FETCH_COLUMN);
                    if (attendance_roster_mismatch($db,$session['id'],$ids,$marks)) continue;
                }
                $key=implode(':',[$year['id'],$context['class_id'],$date,$slot['id'],$actor]);
                $result[$key]=[$marks?'correct':'enter',$session['id']??null,(int)($session['revision']??0),
                    hash('sha256',json_encode(['r32-v1',$ids],JSON_THROW_ON_ERROR))];
            }
        }
    }
    ksort($result);
    return $result;
}

function r32_rehearsal(PDO $db, string $root): void
{
    stab_check(att001_schema_digest($db)===ATT001_TARGET_SCHEMA,'R3.2 actual pre-DDL source');
    sec_user($db,'access_admin','admin');
    sec_user($db,'access_teacher');
    sec_user($db,'access_co');
    sec_user($db,'access_other');
    $db->exec("INSERT INTO academic_years(id,name,is_current,starts_on,starts_on_confirmed_by,starts_on_confirmed_at)
        VALUES(1,'Synthetic',1,'2026-01-01',1,NOW());
        INSERT INTO majors(id,title) VALUES(1,'Test');
        INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES
            (1,1,1,1,'One','A'),(2,1,1,1,'Two','B');
        INSERT INTO students(id,student_code,first_name,last_name,class_id) VALUES
            (1,'0001','Synthetic','Pupil',1),(2,'0002','Synthetic','Second',2);
        INSERT INTO student_class_history(student_id,class_id,valid_from,changed_by) VALUES
            (1,1,'2026-01-01',1),(2,2,'2026-01-01',1);
        INSERT INTO subjects(id,title) VALUES(1,'Synthetic'),(2,'Second');
        INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES(1,1,1,4),(2,1,2,2),(3,2,2,4);
        INSERT INTO attendance_timetable_ranges(id,class_id,academic_year_id,class_label,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
            VALUES(1,1,1,'First','2026-01-01','2026-01-14','Synthetic','Fixture',1),
                (2,2,1,'Second','2026-01-01','2026-01-14','Synthetic','Fixture',1);
        INSERT INTO attendance_timetable_slots(id,range_id,assignment_id,subject_id,subject_label,teacher_id,co_teacher_id,weekday,shift,period_no)
            VALUES(1,1,1,1,'Synthetic',2,3,0,'morning',1),(2,1,2,2,'Other',2,NULL,0,'morning',2),
                (3,2,3,2,'Other',4,NULL,0,'morning',1);
        INSERT INTO attendance_timetable_cancellations(slot_id,lesson_date,reason,evidence_ref,confirmed_by)
            VALUES(3,'2026-01-10','Test','Synthetic',1);
        INSERT INTO attendance_roster_ranges(id,class_id,academic_year_id,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
            VALUES(1,1,1,'2026-01-01','2026-01-14','Synthetic','Test',1),(2,2,1,'2026-01-01','2026-01-14','Synthetic','Test',1);
        INSERT INTO attendance_roster_intervals(range_id,student_id,valid_from,valid_until)
            VALUES(1,1,'2026-01-01','2026-01-14'),(2,2,'2026-01-01','2026-01-14');
        INSERT INTO attendance_sessions(id,assignment_id,session_date,created_by,lesson_class_id,lesson_shift,confirmed_slot_id,confirmed_slot_linked_by,confirmed_slot_linked_at)
            VALUES(1,1,'2026-01-03',2,1,'morning',1,2,NOW());
        INSERT INTO attendance_records(session_id,student_id,status,marked_by) VALUES(1,1,'late',2);
        INSERT INTO attendance_session_revisions(session_id,revision,updated_by) VALUES(1,2,2);
        INSERT INTO attendance_change_log(session_id,student_id,new_status,changed_by) VALUES(1,1,'late',2)");
    $source=r32_reference($db);
    stab_check(count($source)===7 && $source['1:1:2026-01-03:1:3'][0]==='correct'
        && $source['1:1:2026-01-10:2:2'][0]==='enter','R3.2 exact reference before R3.1 DDL');
    stab_check(att_r31_apply($db)===4 && att001_schema_digest($db)===ATT_R31_TARGET_SCHEMA,'R3.2 83-table target');
    $state=static function() use ($db): array {
        $state=[];
        foreach (['attendance_sessions','attendance_session_revisions','attendance_records','attendance_change_log',
            'attendance_roster_ranges','attendance_roster_intervals','attendance_timetable_ranges','attendance_timetable_slots',
            'attendance_timetable_cancellations','finance_student_charges'] as $table) {
            $state[$table]=$db->query("SELECT * FROM $table ORDER BY 1,2")->fetchAll();
        }
        return $state;
    };
    $before=$state();
    $count=static fn()=>(int)$db->query('SELECT COUNT(*) FROM attendance_history_access_policies')->fetchColumn();
    $bad=$source;
    $bad['1:1:2026-01-03:1:4']=array_shift($bad);
    stab_reject(fn()=>AttendanceHistoryAccess::legacyPreview($db,$bad,'Synthetic')->apply($db,null),
        'R3.2 same total with swapped teacher rolls back');
    $bad=$source;
    $bad['1:1:2026-01-03:1:3'][2]++;
    stab_reject(fn()=>AttendanceHistoryAccess::legacyPreview($db,$bad,'Synthetic')->apply($db,null),
        'R3.2 changed revision with identical keys rolls back');
    stab_check($count()===0 && !$db->query('SELECT 1 FROM attendance_history_access_grants')->fetchColumn(),
        'R3.2 failed transfers leave both tables empty');
    $legacy=AttendanceHistoryAccess::legacyPreview($db,$source,'Synthetic');
    $receipt=$legacy->apply($db,null);
    stab_check($receipt===$legacy->apply($db,null) && $count()===3 && $receipt['comparison']['target']===7
        && !$db->query("SELECT 1 FROM attendance_history_access_policies WHERE actor_id IS NOT NULL OR origin<>'legacy_checkpoint'")->fetchColumn(),
        'R3.2 exact legacy replay, seven keys and facts identical '.json_encode($receipt['comparison']));
    $decide=static fn(int $teacher,int $slot,string $day='2026-01-03')=>AttendanceHistoryAccess::decision($db,$teacher,$slot,$day);
    stab_check($decide(2,1)['session_revision']===2 && $decide(3,1)['operation']==='correct'
        && $decide(2,2)['operation']==='enter' && !$decide(4,1)['allowed']
        && $decide(4,3,'2026-01-10')['code']==='cancelled' && !$decide(2,1,date('Y-m-d'))['allowed'],
        'R3.2 historical assignment, co-teacher, revision, cancellation and today boundary');
    $input=['classes'=>[1],'subjects'=>'*','teachers'=>'*','from'=>'2026-01-03','until'=>'2026-01-04',
        'reason'=>'Synthetic','evidence_ref'=>'Test'];
    $plan=static fn(string $action,array $fields=[])=>AttendanceHistoryAccess::preview($db,1,['action'=>$action]+$fields+$input);
    stab_reject(fn()=>AttendanceHistoryAccess::preview($db,2,['action'=>'add']+$input),'R3.2 teacher cannot issue decisions');
    stab_reject(fn()=>$plan('add',['subjects'=>[]]),'R3.2 empty selection never broadens to all');
    stab_reject(fn()=>$plan('add',['origin'=>'legacy_checkpoint']),'R3.2 forged origin rejected');
    $only=['subjects'=>[1],'teachers'=>[3]];
    $revoke=$plan('revoke',$only);
    $stale=$plan('close');
    stab_reject(fn()=>$revoke->apply($db,1),'R3.2 reduction requires explicit confirmation');
    $first=$revoke->apply($db,1,true);
    stab_check($revoke->apply($db,1,true)===$first && $count()===4 && !$decide(3,1)['allowed']
        && $decide(2,1)['allowed'] && $decide(2,2)['allowed'] && $decide(3,1,'2026-01-10')['allowed'],
        'R3.2 one teacher, one subject and one date revoked, exact replay is idempotent');
    stab_reject(fn()=>$stale->apply($db,1,true),'R3.2 stale prior version rejected');
    $plan('add')->apply($db,1);
    stab_check(!$decide(3,1)['allowed'] && $count()===4,'R3.2 broad add cannot revive removed rights');
    $expiry=$db->query('SELECT UTC_TIMESTAMP(6)+INTERVAL 1 DAY')->fetchColumn();
    $later=$db->query('SELECT UTC_TIMESTAMP(6)+INTERVAL 2 DAY')->fetchColumn();
    $plan('add',$only+['expires_at_utc'=>$expiry,'regrant'=>true])->apply($db,1);
    $plan('add',['teachers'=>[3]])->apply($db,1);
    stab_check($decide(3,1)['expires_at_utc']===$expiry && $decide(2,1)['expires_at_utc']===null,
        'R3.2 explicit regrant, add preserves previous expiry');
    $plan('extend',$only+['expires_at_utc'=>$later])->apply($db,1);
    stab_check($decide(3,1)['expires_at_utc']===$later && $decide(3,1,'2026-01-10')['expires_at_utc']===null,
        'R3.2 scoped extension leaves adjacent rights unchanged');
    $plan('close')->apply($db,1,true);
    stab_check($decide(3,1)['code']==='closed' && !$decide(2,2)['allowed'] && $decide(4,3)['allowed'],
        'R3.2 closed decision shadows old grants in only the selected class');
    $short=$db->query('SELECT UTC_TIMESTAMP(6)+INTERVAL 1 SECOND')->fetchColumn();
    $plan('add',$only+['regrant'=>true,'expires_at_utc'=>$short])->apply($db,1);
    $plan('add',['subjects'=>[2],'regrant'=>true])->apply($db,1);
    stab_check($decide(3,1)['expires_at_utc']===$short && !$decide(2,1)['allowed'] && $decide(2,2)['allowed'],
        'R3.2 new subject preserves valid co-teacher without reopening first teacher');
    usleep(1100000);
    stab_check($decide(3,1)['code']==='expired','R3.2 expired latest grant never falls back to legacy');
    $plan('extend',['expires_at_utc'=>null])->apply($db,1);
    $plan('add')->apply($db,1);
    stab_check(!$decide(3,1)['allowed'],'R3.2 extend or add cannot revive expired grants');
    $plan('add',['classes'=>'*','until'=>'2026-01-11','regrant'=>true])->apply($db,1);
    $stale=$plan('revoke',['teachers'=>[2]]);
    personnel_password_self_change($db,2,'OldSynthetic42!','NewSynthetic42!');
    stab_check($decide(2,1)['allowed'],'R3.2 password change preserves educational access');
    foreach ([0,1] as $active) {
        $db->beginTransaction();
        personnel_password_set_active($db,2,$active);
        $db->commit();
        stab_check(!$decide(2,1)['allowed'],'R3.2 suspended or reactivated account has no old rights');
    }
    stab_reject(fn()=>$stale->apply($db,1,true),'R3.2 stale account epoch rejects preview');
    $plan('add')->apply($db,1);
    stab_check(!$decide(2,2)['allowed'] && $decide(3,1)['allowed'],'R3.2 unrelated add cannot revive previous epoch');
    $db->beginTransaction();
    personnel_invalidate_history_access($db,3);
    $db->exec("UPDATE users SET role='student' WHERE id=3");
    $db->commit();
    stab_check(!$decide(3,1)['allowed'],'R3.2 loss of teacher role denies historical access');
    $db->exec("UPDATE users SET role='teacher' WHERE id=3");
    stab_check(!$decide(3,1)['allowed'],'R3.2 role restoration cannot revive invalidated grants');
    $plan('add',['classes'=>'*','regrant'=>true])->apply($db,1);
    $bulk=$plan('close',['classes'=>'*','until'=>'2026-01-11']);
    stab_check(count($bulk->preview['segments'])===3,'R3.2 prior decisions split into exact class-day segments');
    $prior=$count();
    $db->exec("CREATE TRIGGER r32_test_failure BEFORE INSERT ON attendance_history_access_policies FOR EACH ROW
        BEGIN IF NEW.class_id=2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic'; END IF; END");
    try {
        $bulk->apply($db,1,true);
        throw new LogicException('Expected synthetic interruption');
    } catch (PDOException $e) {
        if ($e->getCode()!=='45000') throw $e;
    } finally {
        $db->exec('DROP TRIGGER r32_test_failure');
    }
    stab_check($count()===$prior && $decide(2,1)['allowed'] && $decide(4,3)['allowed'],
        'R3.2 second-class failure rolls back every prior segment');
    $db->exec('UPDATE attendance_session_revisions SET revision=3,updated_at=updated_at WHERE session_id=1');
    stab_reject(fn()=>$bulk->apply($db,1,true),'R3.2 stale evidence rejects all classes');
    $db->exec('UPDATE attendance_session_revisions SET revision=2,updated_at=updated_at WHERE session_id=1');
    r32_concurrent($db,$root,$input);
    stab_check($state()===$before && r32_reference($db)===$source,'R3.2 no session, mark, audit, evidence, charge or legacy gate changed');
    $latest=$decide(2,2)['history_policy_id'];
    $db->exec("DELETE FROM attendance_history_access_grants WHERE policy_id=$latest AND slot_id=2");
    stab_check($decide(2,2)['code']==='invalid_policy','R3.2 corrupted newest snapshot denies instead of falling back');
    $db->exec('DELETE FROM attendance_history_access_grants WHERE policy_id='.$first['policy_ids'][0]);
    stab_reject(fn()=>$revoke->apply($db,1,true),'R3.2 partial replay fails closed');
}

/** Force two independent previews against the same committed decision before releasing the year lock. */
function r32_concurrent(PDO $db,string $root,array $input): void
{
    $child=<<<'WORKER'
require $argv[1].'/includes/attendance_history_access.php';
date_default_timezone_set('Asia/Tehran');
$config=require $argv[2];
$db=new PDO('mysql:host=127.0.0.1;port='.$config['port'].';dbname='.$argv[3].';charset=utf8mb4',
    $config['user'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$preview=AttendanceHistoryAccess::preview($db,1,json_decode($argv[4],true,512,JSON_THROW_ON_ERROR));
echo "ready\n";
try {
    $preview->apply($db,1,true);
    echo "saved\n";
} catch (AttendanceHistoryError $e) {
    if (!str_contains($e->getMessage(),'مبنای تصمیم')) throw $e;
    echo "stale\n";
}
WORKER;
    $name=$db->query('SELECT DATABASE()')->fetchColumn();
    $count=static fn()=>(int)$db->query('SELECT COUNT(*) FROM attendance_history_access_policies')->fetchColumn();
    $prior=$count();
    $children=[];
    $db->beginTransaction();
    try {
        $db->query('SELECT id FROM academic_years WHERE id=1 FOR UPDATE')->fetchAll();
        foreach ([2,3] as $teacher) {
            $request=['action'=>'revoke','teachers'=>[$teacher],'subjects'=>[1]]+$input;
            $proc=proc_open([PHP_BINARY,'-r',$child,$root,getenv('STAB001_TEST_CONFIG'),$name,json_encode($request)],
                [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>STDERR],$pipes);
            if (!is_resource($proc)) throw new RuntimeException('Cannot start decision worker');
            $children[]=[$proc,$pipes[1]];
            stream_set_timeout($pipes[1],8);
            if (fgets($pipes[1])!=="ready\n") throw new RuntimeException('Concurrent preview failed');
        }
        $read=array_column($children,1);
        $write=$except=[];
        $blocked=stream_select($read,$write,$except,0,150000)===0;
        $db->commit();
        $out=[];
        foreach ($children as [,$pipe]) $out[]=trim((string)fgets($pipe));
        sort($out);
        $allowed=static fn(int $id)=>AttendanceHistoryAccess::decision($db,$id,1,'2026-01-03')['allowed'];
        stab_check($blocked && $out===['saved','stale'] && $count()===$prior+1 && $allowed(2)!==$allowed(3),
            'R3.2 two concurrent decisions wait, one commits, the stale writer cannot overwrite it');
    } finally {
        if ($db->inTransaction()) $db->rollBack();
        foreach ($children as [$proc,$pipe]) {
            fclose($pipe);
            proc_terminate($proc);
            proc_close($proc);
        }
    }
}

function r32_integrity(PDO $db,string $day,int $legacySlot): void
{
    $end=(new DateTimeImmutable($day))->modify('+1 day')->format('Y-m-d');
    $plan=AttendanceHistoryAccess::preview($db,1,['action'=>'add','classes'=>'*','subjects'=>'*','teachers'=>'*',
        'from'=>$day,'until'=>$end,'reason'=>'Synthetic','evidence_ref'=>'All classes']);
    $receipt=$plan->apply($db,1);
    $decide=static fn(int $teacher,int $slot)=>AttendanceHistoryAccess::decision($db,$teacher,$slot,$day);
    $slot=static fn(int $assignment,int $period)=>(int)$db->query(
        "SELECT id FROM attendance_timetable_slots WHERE assignment_id=$assignment AND period_no=$period")->fetchColumn();
    stab_check(count($receipt['policy_ids'])>1 && $decide(2,$slot(1,1))['allowed'] && $decide(4,$slot(2,2))['allowed'],
        'R3.2 all classes includes independently eligible teachers');
    stab_check($decide(4,$legacySlot)['code']==='roster_unavailable' && $decide(2,$slot(1,2))['code']==='cancelled',
        'R3.2 all classes cannot authorize incomplete 28-of-30 roster or cancelled bell');
    stab_check($decide(2,$slot(3,1))['code']==='roster_mismatch' && $decide(2,$slot(3,3))['code']==='roster_mismatch'
        && $decide(2,$slot(15,2))['code']==='roster_mismatch',
        'R3.2 equal-count swapped roster, missing student and empty prior submission remain blocked');
}
