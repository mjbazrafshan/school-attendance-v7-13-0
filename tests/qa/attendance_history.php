<?php
declare(strict_types=1);

define('SEC001_HELPERS_ONLY',true);
require __DIR__.'/../sec001_personnel.php';
require __DIR__.'/../../tools/att001_migrate.php';
require __DIR__.'/../../includes/data_transfer.php';
require __DIR__.'/../../includes/attendance_history.php';

function att_test_schema(PDO $pdo, string $root): void
{
    $schema = file_get_contents($root.'/database/schema.sql');
    [$baseline] = explode("\n-- ATT-001: confirmed historical attendance.\n",$schema,2);
    stab_sql($pdo,$baseline);
    $sql = file_get_contents($root.'/database/upgrade_att001.sql');
    $meta = json_decode(file_get_contents($root.'/tools/att001-schema.json'),true,512,JSON_THROW_ON_ERROR);
    $old = transfer_snapshot($pdo);
    $pdo->exec('ALTER TABLE academic_years ADD COLUMN unrelated_probe INT NULL');
    stab_reject(fn()=>att001_apply($pdo,$sql,$meta),'unrecognized partial migration is rejected');
    $pdo->exec('ALTER TABLE academic_years DROP COLUMN unrelated_probe');
    $steps = att001_migration_steps($sql);
    $pdo->exec($steps[0]);
    $pdo->exec($steps[1]);
    stab_check(att001_schema_digest($pdo)===$meta['schema_sha256'][2],'interrupted migration ends at an exact recognized prefix');
    stab_check(att001_apply($pdo,$sql,$meta)===6 && att001_apply($pdo,$sql,$meta)===0,'migration resumes and verified replay is idempotent');
    stab_reject(fn()=>transfer_validate_snapshot($pdo,$old),'previous schema backup is rejected by new schema');
    $new = transfer_snapshot($pdo);
    transfer_validate_snapshot($pdo,$new);
    stab_check(count($new['tables'])===81,'new backup verifies all 81 tables');
}

function att_test_concurrency(PDO $pdo, string $db, string $temp, string $root): void
{
    $child = "$temp/concurrent.php";
    file_put_contents($child, <<<'CHILD'
<?php
require $argv[1].'/includes/attendance_history.php';
$config = require $argv[2];
$pdo=new PDO('mysql:host=127.0.0.1;port='.$config['port'].';dbname='.$argv[3].';charset=utf8mb4',
    $config['user'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
echo "waiting\n";
$pdo->beginTransaction();
attendance_lock_class($pdo,2,1);
$id=attendance_bind_bell($pdo,['assignment_id'=>2,'class_id'=>2,'shift'=>'morning','period_no'=>2],$argv[4],4);
$pdo->commit();
echo $id."\n";
CHILD);
    $date=date('Y-m-d');
    $pdo->beginTransaction();
    attendance_lock_class($pdo,2,1);
    $id=attendance_bind_bell($pdo,['assignment_id'=>2,'class_id'=>2,'shift'=>'morning','period_no'=>2],$date,4);
    $process=proc_open([PHP_BINARY,$child,$root,getenv('STAB001_TEST_CONFIG'),$db,$date],[
        0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file',"$temp/concurrency.log",'a']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start the synthetic concurrent writer');
    try {
        stream_set_timeout($pipes[1],5);
        $ready=fgets($pipes[1]);
        $read=[$pipes[1]];$write=$except=[];
        $blocked=stream_select($read,$write,$except,0,180000)===0;
        $pdo->commit();
        $second=fgets($pipes[1]);
        stab_check(trim((string)$ready)==='waiting' && $blocked && (int)$second===$id,
            'concurrent writers wait and resolve to one physical session identifier');
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        fclose($pipes[1]);proc_terminate($process);proc_close($process);
    }
}

function att_test_request(string $address,PDO $pdo): void
{
    $admin = new SecHttp($address);
    $teacher = new SecHttp($address);
    $former = new SecHttp($address);
    $outside = new SecHttp($address);
    foreach ([[$admin,'hist_admin'],[$teacher,'hist_teacher'],[$former,'hist_former'],[$outside,'hist_outside']] as [$who,$name]) {
        stab_check($who->login($name,'OldSynthetic42!'),'authenticated disposable role '.$name);
    }
    $today = new DateTimeImmutable('today');
    $date = $today->modify('-7 days');
    if ($date->format('w')==='5') $date=$date->modify('-1 day');
    $lesson = $date->format('Y-m-d');
    $weekday = ((int)$date->format('w')+1)%7;
    // A year beginning ten days before the lesson also works when the suite runs near Mehr.
    $start = $date->modify('-9 days')->format('Y-m-d');
    $after = $date->modify('+3 days')->format('Y-m-d');
    $until = $date->modify('+4 days')->format('Y-m-d');
    $pdo->prepare("INSERT INTO teaching_schedule (id,assignment_id,weekday,shift,period_no) VALUES(20,1,?,'morning',2)")
        ->execute([min(5,((int)$today->format('w')+1)%7)]);
    $pdo->exec('UPDATE subjects SET weekly_hours=2.5 WHERE id=1');
    $dashboard = $teacher->request('/teacher/index.php');
    stab_check($dashboard[0]===200 && str_contains($dashboard[1],'Hist Subject')
        && str_contains($dashboard[1],'۲.۵ ساعت هفتگی') && str_contains($dashboard[1],'</html>')
        && str_contains(html_entity_decode($dashboard[1]),'/teacher/attendance.php?assignment_id=1&schedule_id=20')
        && $teacher->request('/teacher/attendance.php?assignment_id=1&schedule_id=20')[0]===200,
        'default week renders the entire active teaching dashboard, Persian hours and usable attendance link');
    $yearRoute='/admin/academic_years.php';
    $confirmation='/admin/attendance_history.php';
    stab_check($outside->request($confirmation)[0]===403,'approval is reserved for the real administrator');
    $yearForm = ['_csrf'=>$admin->csrf($yearRoute),'action'=>'confirm_start','id'=>1,'starts_on'=>$start];
    stab_check($admin->request($yearRoute,$yearForm)[0]===302 && $pdo->query('SELECT starts_on FROM academic_years WHERE id=1')->fetchColumn()===$start,
        'authoritative start date is explicitly saved');
    $admin->request($yearRoute,array_replace($yearForm,['starts_on'=>$lesson]));
    stab_check($pdo->query('SELECT starts_on FROM academic_years WHERE id=1')->fetchColumn()===$start,'confirmation can neither silently change nor backfill the year');
    $pdo->exec('UPDATE teaching_schedule SET active=0 WHERE id=20');
    $membership = $pdo->prepare("INSERT INTO student_class_history(student_id,class_id,valid_from,valid_until,source,changed_by)
        VALUES(?,?,?,?,'manual',1)");
    foreach ([[2,1,$start,$after],[2,2,$after,null],[3,1,$after,null]] as $interval) $membership->execute($interval);
    $preview=$confirmation.'?'.http_build_query(['classes'=>[1,2],'from'=>$start,'last'=>$after]);
    [$status,$body]=$admin->request($preview);
    stab_check($status===200 && str_contains($body,'data-review-class="1"') && str_contains($body,'data-review-class="2"')
        && str_contains($body,'data-review-kind="plan"') && str_contains($body,'data-review-kind="members"')
        && !str_contains($body,'<textarea'),'range preview supports multiple classes');
    $form=['_csrf'=>$admin->csrf($preview),'year'=>1,'classes'=>[1,2],'from'=>$start,'last'=>$after,
        'reviewed'=>'yes','kind'=>'both','source_type'=>'school','source_ref'=>'Synthetic school register','reason_type'=>'activation'];
    $end = (new DateTimeImmutable($until))->modify('-1 day')->format('Y-m-d');
    $beforeTransfer = (new DateTimeImmutable($after))->modify('-1 day')->format('Y-m-d');
    $row = static fn($student,$begin,$last)=>['student'=>(string)$student,'start'=>$begin,'end'=>$last];
    $slot = static fn($assignment,$shift,$period,$co)=>['assignment'=>(string)$assignment,'day'=>(string)$weekday,
        'shift'=>$shift,'period'=>(string)$period,'co'=>$co];
    $proposed = [
        1=>['plan'=>[$slot(1,'morning',1,'3'),$slot(1,'afternoon',2,'3')],
            'members'=>[$row(1,$start,$end),$row(2,$start,$beforeTransfer),$row(3,$after,$end)]],
        2=>['plan'=>[$slot(2,'morning',2,'')],'members'=>[$row(4,$start,$end),$row(2,$after,$end)]],
    ];
    $conflicted = $proposed;
    $conflicted[2]['members'][] = $row(2,$start,$end);
    $admin->request($confirmation,$form+['review_data'=>json_encode($conflicted)]);
    stab_check((int)$pdo->query('SELECT COUNT(*) FROM attendance_timetable_ranges')->fetchColumn()===0
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_roster_ranges')->fetchColumn()===0
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_roster_intervals')->fetchColumn()===0,
        'cross-class roster conflict in the second class rolls back the entire bulk confirmation');
    $structured = $form+['review_data'=>json_encode($proposed)];
    foreach ($proposed as &$rosterOnly) $rosterOnly['plan'] = [];
    unset($rosterOnly);
    $structured['source_type'] = 'review';
    $structured['reason_type'] = 'activation';
    [$undocumented,$message] = $admin->request($confirmation,array_replace($structured,['kind'=>'roster','review_data'=>json_encode($proposed)]));
    stab_check($undocumented === 200 && str_contains($message,'مرجع مدرک')
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_timetable_ranges')->fetchColumn()===0,
        'structured review alone cannot approve undocumented rows');
    $structured['source_type'] = 'school';
    $structured['source_ref'] = 'Synthetic school register';
    stab_check($admin->request($confirmation,$structured)[0]===302
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_timetable_ranges')->fetchColumn()===2,
        'bulk approval records both class ranges from the reviewed table rows');
    stab_check((int)$pdo->query('SELECT COUNT(*) FROM attendance_sessions')->fetchColumn()===0
        && (int)$pdo->query('SELECT COUNT(*) FROM finance_student_charges')->fetchColumn()===0,
        'activation creates neither attendance sessions nor financial charges');
    [$duplicate,$message] = $admin->request($confirmation,$structured);
    stab_check($duplicate===200 && str_contains($message,'هم‌پوشانی'),'a valid structured request cannot re-confirm the same range');
    stab_check((int)$pdo->query('SELECT COUNT(*) FROM attendance_roster_ranges')->fetchColumn()===2,
        'overlapping confirmation leaves timetable and roster unchanged');
    $slots=$pdo->query('SELECT id FROM attendance_timetable_slots WHERE assignment_id=1 ORDER BY period_no')->fetchAll(PDO::FETCH_COLUMN);
    $route='/teacher/attendance.php?confirmed_slot='.$slots[0].'&date='.$lesson;
    [$code,$week]=$former->request('/teacher/index.php?date='.$lesson);
    stab_check($code===200 && str_contains($week,'هفتهٔ قبل') && str_contains($week,'هفتهٔ آغاز سال') && str_contains(html_entity_decode($week),$route),
        'historical co-teacher sees week navigation and original slot after reassignment');
    stab_check($outside->request($route)[0]===404 && $teacher->request($route)[0]===200 && $former->request($route)[0]===200,
        'historic teacher and co-teacher permitted and unrelated teacher refused');
    $before=$date->modify('-15 days')->format('Y-m-d');
    $future=$today->modify('+7 days')->format('Y-m-d');
    stab_check($teacher->request('/teacher/attendance.php?confirmed_slot='.$slots[0].'&date='.$future)[0]===422
        && $teacher->request('/teacher/attendance.php?confirmed_slot='.$slots[0].'&date='.$before)[0]===404,
        'future date and date before start are rejected');
    $body=$teacher->request($route)[1];
    stab_check($teacher->request('/teacher/index.php?date='.rawurlencode('۱۴۰۵/۰۷/۰۱'))[0]===200,
        'teacher navigation accepts Persian digits and the first day of Mehr');
    stab_check(str_contains($body,'statuses[1]') && str_contains($body,'statuses[2]') && !str_contains($body,'statuses[3]'),
        'former student remains in the historical roster and late enrolment is excluded');
    $entry=['_csrf'=>$teacher->csrf($route),'_attendance_date'=>$lesson,'_session_revision'=>'0','statuses'=>[1=>'present',2=>'late']];
    stab_check($teacher->request($route,$entry)[0]===302,'historical submission returns to its form');
    $saved=$pdo->query('SELECT s.id,s.session_date,DATE(a.marked_at) actual_day,COUNT(*) n FROM attendance_sessions s
        JOIN attendance_records a ON a.session_id=s.id GROUP BY s.id,s.session_date,DATE(a.marked_at)')->fetch();
    stab_check($saved && $saved['session_date']===$lesson && $saved['actual_day']!==$lesson && (int)$saved['n']===2,
        'single historical session stores both statuses with actual entry timestamp');
    $entry['_session_revision']='1';
    $entry['statuses'][2]='absent';
    $teacher->request($route,$entry);
    $entry['statuses'][2]='late';
    $teacher->request($route,$entry);
    stab_check((int)$pdo->query('SELECT COUNT(*) FROM attendance_sessions')->fetchColumn()===1
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_change_log')->fetchColumn()===3
        && $pdo->query('SELECT status FROM attendance_records WHERE student_id=2')->fetchColumn()==='absent',
        'correction preserves identity and stale revision does not overwrite the record');
    // A previous live-timetable write can acquire its confirmed identity on the same row.
    $pdo->prepare("INSERT INTO teaching_schedule(id,assignment_id,weekday,shift,period_no) VALUES(23,1,?,'morning',3)")
        ->execute([$weekday]);
    $pdo->prepare("INSERT INTO attendance_sessions(assignment_id,session_date,session_no,schedule_id,created_by)
        VALUES(1,?,3,23,2)")->execute([$lesson]);
    $liveId=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO attendance_timetable_slots(range_id,assignment_id,source_schedule_id,subject_id,subject_label,teacher_id,weekday,shift,period_no)
        SELECT range_id,1,23,1,'Hist Subject',2,?,'morning',3 FROM attendance_timetable_slots WHERE id=?")
        ->execute([$weekday,$slots[0]]);
    $bridged=(int)$pdo->lastInsertId();
    $bridgeRoute='/teacher/attendance.php?confirmed_slot='.$bridged.'&date='.$lesson;
    $bridgeEntry=['_csrf'=>$teacher->csrf($bridgeRoute),'_attendance_date'=>$lesson,'_session_revision'=>'0','statuses'=>[1=>'present',2=>'present']];
    $pdo->exec("CREATE TRIGGER att001_test_rollback BEFORE INSERT ON attendance_change_log FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic rollback'");
    $teacher->request($bridgeRoute,$bridgeEntry);
    stab_check(!$pdo->query("SELECT confirmed_slot_id FROM attendance_sessions WHERE id=$liveId")->fetchColumn()
        && (int)$pdo->query("SELECT COUNT(*) FROM attendance_records WHERE session_id=$liveId")->fetchColumn()===0,
        'failed historical write rolls back bridged identity, revision and statuses');
    $pdo->exec('DROP TRIGGER att001_test_rollback');
    $teacher->request($bridgeRoute,$bridgeEntry);
    stab_check((int)$pdo->query("SELECT id FROM attendance_sessions WHERE confirmed_slot_id=$bridged")->fetchColumn()===$liveId
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_sessions')->fetchColumn()===2,
        'historical path reuses and keys a matching older live-timetable session');
    $cancel=['_csrf'=>$admin->csrf($confirmation),'action'=>'cancel','slot'=>$slots[1],'lesson_date'=>$lesson,
        'evidence'=>'Synthetic holiday register','reason'=>'School closure'];
    stab_check($admin->request($confirmation,$cancel)[0]===302,'administrator records documented cancelled lesson');
    $cancelled='/teacher/attendance.php?confirmed_slot='.$slots[1].'&date='.$lesson;
    stab_check(!str_contains($teacher->request($cancelled)[1],'id="attendance-form"'),'cancelled lesson has no editable form');
    $report=$admin->request('/admin/reports.php?class_id=1&date_from='.$lesson.'&date_to='.$lesson)[1];
    stab_check(str_contains($report,'data-attendance-state="cancelled"') && str_contains($report,'Hist Subject')
        && str_contains($report,'data-attendance-count="total">2<'),'historical report shows cancellation and exact marked population');
    [$code,$csv]=$admin->request('/admin/export_report.php?view=daily&class_id=1&date_from='.$lesson.'&date_to='.$lesson);
    stab_check($code===200 && str_contains($csv,'Hist Subject') && substr_count(trim($csv),"\n")===4,
        'historical CSV contains the same four marked rows');
    stab_check((int)$pdo->query('SELECT COUNT(*) FROM finance_student_charges')->fetchColumn()===0,'historical attendance creates no finance charges');
    $pdo->exec("INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES
        (3,1,1,1,'Thirty synthetic students','HG3'),(4,1,1,1,'Documented exceptions','HG4'),(5,1,1,1,'Documented empty','HG5');
        INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES(3,3,1,2);
        INSERT INTO teaching_schedule(assignment_id,weekday,shift,period_no) VALUES
        (3,$weekday,'afternoon',1),(3,$weekday,'afternoon',3)");
    $insert=$pdo->prepare("INSERT INTO students(id,student_code,first_name,last_name,class_id,active) VALUES(?,?,'Synthetic','Student',?,1)");
    $roster=[];
    foreach (range(101,130) as $student) {
        $insert->execute([$student,"009$student",3]);
        $membership->execute([$student,3,$start,null]);
        $roster[]=$row($student,$start,$end);
    }
    $lessons=[$slot(3,'afternoon',1,''),$slot(3,'afternoon',3,'')];
    $form30=array_replace($form,['classes'=>[3],'source_type'=>'review']);
    $check30 = static function(array $draft,array $overrides = []) use($admin,$confirmation,$form30): array {
        return $admin->request($confirmation,array_replace($form30,['review_data'=>json_encode([3=>$draft])],$overrides));
    };
    $noRanges=static fn() => (int)$pdo->query('SELECT COUNT(*) FROM attendance_timetable_ranges WHERE class_id=3')->fetchColumn()===0
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_roster_ranges WHERE class_id=3')->fetchColumn()===0;
    $complete=['plan'=>$lessons,'members'=>$roster,'empty'=>false];
    [$status,$message]=$check30(array_replace($complete,['members'=>array_slice($roster,0,28)]));
    stab_check($status===200 && str_contains($message,'فهرست کامل نیست') && $noRanges(),
        '28 of 30 pupils cannot authorize a range, including the timetable written earlier in the transaction');
    [$status,$message]=$check30(array_replace($complete,['plan'=>[$lessons[0]]]));
    stab_check($status===200 && str_contains($message,'برنامه کامل نیست') && $noRanges(),'an omitted live lesson prevents authorization');
    [$status,$message]=$check30(array_replace($complete,['empty'=>true]));
    stab_check($status===200 && str_contains($message,'با هم سازگار نیستند') && $noRanges(),'empty roster contradicts confirmed membership');
    [$status,$message]=$check30(array_replace($complete,['members'=>[],'empty'=>true]),['source_type'=>'school']);
    stab_check($status===200 && str_contains($message,'فهرست کامل نیست') && $noRanges(),
        'even a documented empty roster cannot silently discard the expected pupils');
    $tampered=$complete;
    $tampered['members'][0]['end']=$lesson;
    [$status,$message]=$check30($tampered);
    stab_check($status===200 && str_contains($message,'فهرست کامل نیست') && $noRanges(),'partial coverage of one dated membership is also rejected');
    $tampered=array_replace($complete,['plan'=>[$lessons[0]],'excluded_plan'=>[$lessons[1]]]);
    [$status,$message]=$check30($tampered);
    stab_check($status===200 && str_contains($message,'کنارگذاری زنگ') && $noRanges(),'unaudited exclusions cannot replace timetable evidence');
    $tampered['excluded_plan'][0]['assignment']='1';
    [$status,$message]=$check30($tampered,['source_type'=>'school']);
    stab_check($status===200 && str_contains($message,'کنارگذاری زنگ') && $noRanges(),'stale lesson identity cannot exclude a different locked lesson');
    [$status]=$admin->request($confirmation,$form30+['plan'=>[3=>"3|$weekday|afternoon|1|"],
        'members'=>[3=>"101|$start|$until|Synthetic roster"]]);
    stab_check($status===200 && $noRanges(),'legacy direct POST cannot authorize any range');
    [$status]=$check30($complete,['_csrf'=>'invalid']);
    stab_check($status===419 && $noRanges(),'structured approval retains CSRF enforcement');
    $sessionsBefore=(int)$pdo->query('SELECT COUNT(*) FROM attendance_sessions')->fetchColumn();
    stab_check($check30($complete)[0]===302,'all 30 pupils and both lessons can be approved in bulk');
    $firstSlot=(int)$pdo->query('SELECT z.id FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
        WHERE r.class_id=3 AND z.period_no=1')->fetchColumn();
    [$status,$body]=$teacher->request("/teacher/attendance.php?confirmed_slot=$firstSlot&date=$lesson");
    preg_match_all('/name="statuses\[(\d+)\]"/',$body,$rendered);
    $recorded=$pdo->query('SELECT i.student_id FROM attendance_roster_intervals i JOIN attendance_roster_ranges r ON r.id=i.range_id
        WHERE r.class_id=3 ORDER BY i.student_id')->fetchAll(PDO::FETCH_COLUMN);
    stab_check($status===200 && array_map('intval',$recorded)===range(101,130)
        && array_map('intval',array_values(array_unique($rendered[1])))===range(101,130),
        'database and real teacher attendance form each contain precisely the 30 approved pupils');

    $insert->execute([131,'009131',4]);
    $insert->execute([132,'009132',4]);
    $membership->execute([131,4,$start,$lesson]);
    $membership->execute([131,4,$after,null]);
    $rosterForm=array_replace($form,['classes'=>[4],'kind'=>'roster']);
    $exceptions=['members'=>[$row(131,$start,$date->modify('-1 day')->format('Y-m-d')),$row(131,$after,$end)],
        'excluded_members'=>[$row(132,$start,$end)]];
    $evidencePost=$rosterForm+['review_data'=>json_encode([4=>$exceptions])];
    [$status,$message]=$admin->request($confirmation,array_replace($evidencePost,['source_type'=>'review']));
    stab_check($status===200 && str_contains($message,'کنارگذاری هنرجو'),'a pupil exclusion requires documentary evidence');
    stab_check($admin->request($confirmation,$evidencePost)[0]===302,'dated inactivity gap and documented pupil exclusion remain supported');
    $rows=$pdo->query('SELECT i.student_id,i.valid_from,i.valid_until FROM attendance_roster_intervals i
        JOIN attendance_roster_ranges r ON r.id=i.range_id WHERE r.class_id=4 ORDER BY i.valid_from')->fetchAll(PDO::FETCH_NUM);
    stab_check(array_map(static fn(array $r)=>[(int)$r[0],$r[1],$r[2]],$rows)===[[131,$start,$lesson],[131,$after,$until]]
        && str_contains($pdo->query('SELECT change_reason FROM attendance_roster_ranges WHERE class_id=4')->fetchColumn(),'SHA-256'),
        'stored membership preserves the dated gap and the range retains an exclusion receipt');
    $pdo->exec("INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES(4,4,1,3);
        INSERT INTO teaching_schedule(assignment_id,weekday,shift,period_no) VALUES
        (4,$weekday,'afternoon',1),(4,$weekday,'afternoon',3)");
    $planForm=array_replace($rosterForm,['kind'=>'timetable']);
    $documentedPlan=[4=>['plan'=>[$slot(4,'afternoon',1,'')],'excluded_plan'=>[$slot(4,'afternoon',3,'')]]];
    stab_check($admin->request($confirmation,$planForm+['review_data'=>json_encode($documentedPlan)])[0]===302
        && $pdo->query('SELECT z.period_no FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
            WHERE r.class_id=4')->fetchAll(PDO::FETCH_COLUMN)===[1]
        && str_contains($pdo->query('SELECT change_reason FROM attendance_timetable_ranges WHERE class_id=4')->fetchColumn(),'SHA-256'),
        'documented timetable exclusion preserves the confirmed lesson and an audit receipt');
    $insert->execute([133,'009133',5]);
    $membership->execute([133,5,$until,null]);
    $emptyForm=array_replace($rosterForm,['classes'=>[5]]);
    stab_check($admin->request($confirmation,$emptyForm+['review_data'=>json_encode([5=>['empty'=>true]])])[0]===302
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_roster_ranges WHERE class_id=5')->fetchColumn()===1
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_roster_intervals i JOIN attendance_roster_ranges r ON r.id=i.range_id
            WHERE r.class_id=5')->fetchColumn()===0,'a documented empty roster before the first dated enrolment remains supported');
    stab_check((int)$pdo->query('SELECT COUNT(*) FROM attendance_sessions')->fetchColumn()===$sessionsBefore
        && (int)$pdo->query('SELECT COUNT(*) FROM finance_student_charges')->fetchColumn()===0,
        'completeness checks and successful activation create neither sessions nor charges');
}

$config = getenv('STAB001_TEST_CONFIG');
if (!$config || !is_file($config)) throw new RuntimeException('Run with disposable QA.');
$settings = require $config;
if (($settings['disposable'] ?? false)!==true || ($settings['host'] ?? null)!=='127.0.0.1') throw new RuntimeException('Disposable loopback environment required.');
date_default_timezone_set('Asia/Tehran');

$pdo = new PDO('mysql:host=127.0.0.1;port='.$settings['port'].';charset=utf8mb4',$settings['user'],$settings['password'],
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo->exec("SET time_zone='+03:30'");
$root = dirname(__DIR__,2);
$db = stab_database_prefix($settings,'att_history').bin2hex(random_bytes(6));
$temp = sys_get_temp_dir().'/att_history_'.bin2hex(random_bytes(6));
mkdir($temp,0700);
$server = null;
try {
    $pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$db`");
    att_test_schema($pdo,$root);
    foreach (['hist_admin'=>'admin','hist_teacher'=>'teacher','hist_former'=>'teacher','hist_outside'=>'teacher'] as $name=>$role) {
        sec_user($pdo,$name,$role);
    }
    $pdo->exec("INSERT INTO academic_years(id,name,is_current) VALUES(1,'Hist Year',1);
        INSERT INTO majors(id,title) VALUES(1,'Hist Major');
        INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES
            (1,1,1,1,'Hist Group','HG1'),(2,1,1,1,'Second Group','HG2');
        INSERT INTO subjects(id,title) VALUES(1,'Hist Subject'),(2,'Second Subject');
        INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id,co_teacher_user_id) VALUES(1,1,1,2,NULL),(2,2,2,4,NULL);
        INSERT INTO students(id,student_code,first_name,last_name,class_id,active) VALUES
            (1,'0101','Present','Student',1,1),(2,'0102','Former','Student',2,0),(3,'0103','Late','Student',1,1),
            (4,'0104','Other','Student',2,1)");
    sec_copy_webroot($root,"$temp/app");
    foreach (['admin/academic_years.php','admin/attendance_history.php','admin/reports.php','admin/export_report.php',
        'admin/report_lib.php','teacher/index.php','teacher/attendance.php','includes/attendance_confirmation.php','includes/attendance_confirmation_view.php','assets/js/attendance-history.js'] as $name) {
        $path = "$temp/app/$name";
        if (!is_dir(dirname($path))) mkdir(dirname($path),0700,true);
        if (!copy(stab_authorized_source($root,$name),$path)) throw new RuntimeException('Cannot copy the verified web fixture.');
    }
    stab_webroot_config($settings,$temp,$db,'');
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    if (!$socket) throw new RuntimeException('No test port available.');
    $address = stream_socket_get_name($socket,false);
    fclose($socket);
    $router = "$temp/router.php";
    file_put_contents($router,'<?php $_SERVER["HTTPS"]="on"; return false;');
    $server=proc_open([PHP_BINARY,'-d',"session.save_path=$temp/sessions",'-S',$address,'-t',"$temp/app",$router],
        [0=>['file','/dev/null','r'],1=>['file',"$temp/server.log",'a'],2=>['file',"$temp/server.log",'a']],$pipes);
    if (!is_resource($server)) throw new RuntimeException('Cannot run test server.');
    for ($i=0;$i<80;$i++) {
        $probe=@stream_socket_client("tcp://$address",$code,$error,0.1);
        if ($probe) { fclose($probe); break; }
        usleep(30000);
    }
    att_test_request($address,$pdo);
    att_test_concurrency($pdo,$db,$temp,$root);
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $pdo->exec("DROP DATABASE IF EXISTS `$db`");
    stab_remove_tree($temp);
}
