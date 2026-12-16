<?php
declare(strict_types=1);

define('SEC001_HELPERS_ONLY',true);
require __DIR__.'/../sec001_personnel.php';
require __DIR__.'/../../tools/att001_migrate.php';
require __DIR__.'/../../tools/att_r31_migrate.php';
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
    stab_check(att_r31_apply($pdo)===4 && att001_schema_digest($pdo)===ATT_R31_TARGET_SCHEMA,
        'attendance HTTP tests run on the upgraded R3.1 schema');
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

/** Grant only real occurrences in this one-day synthetic HTTP fixture. */
function att_test_access(PDO $db,int $class,string $day,array $teachers,array $options=[]): array
{
    $until=(new DateTimeImmutable($day))->modify('+1 day')->format('Y-m-d');
    return AttendanceHistoryAccess::preview($db,1,$options+['action'=>'add','classes'=>[$class],
        'subjects'=>'*','teachers'=>$teachers,'from'=>$day,'until'=>$until,
        'reason'=>'Synthetic attendance','evidence_ref'=>'QA fixture'])->apply($db,1,true);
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
    $oldRanges = $pdo->query('SELECT * FROM attendance_roster_ranges ORDER BY id')->fetchAll();
    $oldPlan = $pdo->query('SELECT * FROM attendance_timetable_ranges ORDER BY id')->fetchAll();
    stab_check($admin->request($confirmation,$structured)[0]===302
        && str_contains($admin->request($confirmation)[1],'با همین شواهد قبلاً تأیید شده است.')
        && $pdo->query('SELECT * FROM attendance_roster_ranges ORDER BY id')->fetchAll()===$oldRanges
        && $pdo->query('SELECT * FROM attendance_timetable_ranges ORDER BY id')->fetchAll()===$oldPlan,
        'equivalent structured repeat is a successful no-op preserving the original audit rows');
    $slots=$pdo->query('SELECT id FROM attendance_timetable_slots WHERE assignment_id=1 ORDER BY period_no')->fetchAll(PDO::FETCH_COLUMN);
    $route='/teacher/attendance.php?confirmed_slot='.$slots[0].'&date='.$lesson;
    stab_check(!str_contains($teacher->request($route)[1],'id="attendance-form"')
        && str_contains($teacher->request('/teacher/index.php?date='.$lesson)[1],'مجوز معتبر'),
        'R3.4 evidence without a policy is read-only on both teacher pages');
    $grant=att_test_access($pdo,1,$lesson,[2]);
    stab_check(!str_contains($former->request($route)[1],'id="attendance-form"'),
        'R3.4 granting the teacher does not grant the historical co-teacher');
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
    stab_check(str_contains($body,'ثبت حضور و غیاب ') && !str_contains($body,'ذخیره حضور و غیاب امروز')
        && preg_match('~<button class="btn" type="submit">ثبت حضور و غیاب ([^<]+)</button>~u',$body,$label)
        && str_contains($body,'تاریخ جلسه <strong>'.$label[1].'</strong>'),'initial historical submit button names the actual Jalali lesson date');
    $entry=['_csrf'=>$teacher->csrf($route),'_attendance_date'=>$lesson,'_session_revision'=>'0','statuses'=>[1=>'present',2=>'late']];
    stab_check($teacher->request($route,$entry)[0]===302,'historical submission returns to its form');
    $saved=$pdo->query('SELECT s.id,s.session_date,DATE(a.marked_at) actual_day,COUNT(*) n FROM attendance_sessions s
        JOIN attendance_records a ON a.session_id=s.id GROUP BY s.id,s.session_date,DATE(a.marked_at)')->fetch();
    stab_check($saved && $saved['session_date']===$lesson && $saved['actual_day']!==$lesson && (int)$saved['n']===2,
        'single historical session stores both statuses with actual entry timestamp');
    stab_check(str_contains($teacher->request($route)[1],'ذخیرهٔ اصلاح حضور و غیاب '.$label[1]),'correction is clearly labelled for the same historical date');
    $entry['_session_revision']='1';
    $entry['statuses'][2]='absent';
    $teacher->request($route,$entry);
    $entry['statuses'][2]='late';
    $teacher->request($route,$entry);
    stab_check((int)$pdo->query('SELECT COUNT(*) FROM attendance_sessions')->fetchColumn()===1
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_change_log')->fetchColumn()===3
        && $pdo->query('SELECT status FROM attendance_records WHERE student_id=2')->fetchColumn()==='absent',
        'correction preserves identity and stale revision does not overwrite the record');
    $audit=$pdo->query('SELECT history_policy_id,history_slot_id,changed_by,session_revision FROM attendance_change_log ORDER BY id')->fetchAll(PDO::FETCH_NUM);
    $expected=static fn(int $revision)=>[(int)$grant['policy_ids'][0],(int)$slots[0],2,$revision];
    stab_check($audit===[$expected(1),$expected(1),$expected(2)],'R3.4 first entry and correction audit exact policy, slot, actor and resulting revision');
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
    att_test_access($pdo,1,$lesson,[2]);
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
    att_test_access($pdo,3,$lesson,[2]);
    att_test_access($pdo,3,$date->modify('-7 days')->format('Y-m-d'),[2]);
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
    $pdo->exec("INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES
        (6,1,1,1,'Extend','HG6'),(7,1,1,1,'Bulk new','HG7'),(8,1,1,1,'Previously incomplete','HG8');
        INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES(6,6,2,4);
        INSERT INTO teaching_schedule(assignment_id,weekday,shift,period_no) VALUES(6,$weekday,'afternoon',3)");
    foreach ([6=>134,7=>135,8=>136] as $class=>$pupil) {
        $insert->execute([$pupil,(string)$pupil,$class]);
        $membership->execute([$pupil,$class,$start,null]);
    }
    $baseLife=array_replace($form,['classes'=>[6],'source_type'=>'review']);
    $lifePost=static fn(array $draft,array $options=[]) =>
        $admin->request($confirmation,array_replace($baseLife,['review_data'=>json_encode($draft)],$options));
    $planLast=$date->modify('-3 days')->format('Y-m-d');
    $rosterLast=$date->modify('-1 day')->format('Y-m-d');
    $lessonRows=[$slot(6,'afternoon',3,'')];
    stab_check($lifePost([6=>['plan'=>$lessonRows]],['kind'=>'timetable','last'=>$planLast])[0]===302
        && $lifePost([6=>['members'=>[$row(134,$start,$rosterLast)]]],['kind'=>'roster','last'=>$rosterLast])[0]===302,
        'first confirmation supports independent timetable and roster date bounds');
    $lifeSnapshot=static function() use($pdo): array {
        return array_map(static fn(string $table)=>$pdo->query("SELECT * FROM $table ORDER BY 1,2")->fetchAll(),
            ['attendance_timetable_ranges','attendance_timetable_slots','attendance_roster_ranges','attendance_roster_intervals',
            'attendance_sessions','attendance_records','attendance_change_log','finance_student_charges']);
    };
    $before=$lifeSnapshot();
    $lifePreview=$confirmation.'?'.http_build_query(['classes'=>[6],'from'=>$start,'last'=>$end]);
    [$status,$body]=$admin->request($lifePreview);
    stab_check($status===200 && str_contains($body,'نیازمند تمدید')
        && str_contains($body,'تاریخ‌های بدون پوشش در پیش‌نمایش تمدید'),'administrator sees distinct existing and proposed extension bounds');
    preg_match_all('/name="coverage\[6\]\[(timetable|roster)\]" value="([a-f0-9]{64})"/',$body,$keys,PREG_SET_ORDER);
    $token=[];
    foreach ($keys as [,$scope,$value]) $token[$scope]=$value;
    $fullDraft=[6=>['plan'=>$lessonRows,'members'=>[$row(134,$start,$end)]]];
    [$status,$message]=$lifePost($fullDraft,['coverage'=>[6=>$token]]);
    stab_check($status===200 && str_contains($message,'برای تمدید') && $lifeSnapshot()===$before,
        'extension requires an explicit current preview acknowledgement');
    [$status,$message]=$lifePost($fullDraft,['extension_reviewed'=>'yes','coverage'=>[6=>['timetable'=>str_repeat('0',64)]]]);
    stab_check($status===200 && str_contains($message,'دوباره پیش‌نمایش') && $lifeSnapshot()===$before,
        'forged extension preview is rejected without any database mutation');
    $conflicting=$fullDraft;
    $conflicting[6]['plan'][0]['co']='3';
    [$status,$message]=$lifePost($conflicting,['extension_reviewed'=>'yes','coverage'=>[6=>$token],'source_type'=>'school']);
    stab_check($status===200 && str_contains($message,'با ردیف‌های درخواست تفاوت دارد') && $lifeSnapshot()===$before,
        'a documented changed teacher cannot overwrite existing historical evidence');
    $ack=['extension_reviewed'=>'yes','coverage'=>[6=>$token]];
    stab_check($lifePost($fullDraft,$ack)[0]===302,'confirmed extension succeeds across two different uncovered intervals');
    $planBounds=$pdo->query('SELECT valid_from,valid_until FROM attendance_timetable_ranges WHERE class_id=6 ORDER BY valid_from')->fetchAll(PDO::FETCH_NUM);
    $rosterBounds=$pdo->query('SELECT valid_from,valid_until FROM attendance_roster_ranges WHERE class_id=6 ORDER BY valid_from')->fetchAll(PDO::FETCH_NUM);
    $planEnd=$date->modify('-2 days')->format('Y-m-d');
    stab_check($planBounds===[[$start,$planEnd],[$planEnd,$until]] && $rosterBounds===[[$start,$lesson],[$lesson,$until]],
        'exact independent range boundaries are stored, preserving the original range dates');
    $afterExtension=$lifeSnapshot();
    stab_check($lifePost($fullDraft)[0]===302 && $lifeSnapshot()===$afterExtension,
        'repeat across separately stored adjacent intervals is a no-op');
    foreach ($before as $i=>$rows) {
        stab_check(!array_filter($rows,static fn(array $r): bool=>!in_array($r,$afterExtension[$i],true)),
            'extension preserves existing rows in snapshot table '.($i+1));
    }

    $pdo->prepare("INSERT INTO attendance_roster_ranges(class_id,academic_year_id,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES(8,1,?,?,'Synthetic R1 record','Preexisting incomplete',1)")->execute([$start,$until]);
    $oldIncomplete=$lifeSnapshot();
    [$status,$body]=$admin->request($confirmation.'?'.http_build_query(['view'=>'ranges','classes'=>[8],'from'=>$start,'last'=>$end]));
    stab_check($status===200 && str_contains($body,'نیازمند بررسی تعارض') && str_contains($body,'هنرجو با بخشی از سابقهٔ بدون پوشش')
        && $lifeSnapshot()===$oldIncomplete,'read-only review detects previously incomplete confirmation without altering the record');
    $bulkRoster=[6=>['members'=>[$row(134,$start,$end)]],7=>['members'=>[$row(135,$start,$end)]],
        8=>['empty'=>true,'excluded_members'=>[$row(136,$start,$end)]]];
    [$status,$message]=$lifePost($bulkRoster,['kind'=>'roster','classes'=>[6,7,8],'source_type'=>'school']);
    stab_check($status===200 && str_contains($message,'رسید کنارگذاری') && $lifeSnapshot()===$oldIncomplete,
        'mixed bulk with a questionable prior range rolls back its new class and rejects retroactive invented exclusion');
    unset($bulkRoster[8]);
    stab_check($lifePost($bulkRoster,['kind'=>'roster','classes'=>[6,7]])[0]===302
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_roster_ranges WHERE class_id=7')->fetchColumn()===1
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_roster_ranges WHERE class_id=6')->fetchColumn()===2,
        'mixed bulk can confirm a new class while preserving already equivalent classes');

    $sunday = (new DateTimeImmutable($start))->modify('next sunday');
    $firstSaturday = $sunday->modify('-1 day')->format('Y-m-d');
    $lastBeforeSaturday = $sunday->modify('+4 days')->format('Y-m-d');
    $secondSaturday = $sunday->modify('+6 days')->format('Y-m-d');
    $pdo->exec("INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES
        (10,1,1,1,'Saturday before overlap','HG10'),(11,1,1,1,'Saturday after overlap','HG11');
        INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES(10,10,2,4),(11,11,2,4);
        INSERT INTO teaching_schedule(assignment_id,weekday,shift,period_no) VALUES
        (10,0,'morning',3),(11,0,'morning',3)");
    $saturdaySlot = static fn(int $id): array => ['plan'=>[array_replace($slot($id,'morning',3,''),['day'=>'0'])]];
    stab_check($lifePost([10=>$saturdaySlot(10)],['kind'=>'timetable','classes'=>[10],
        'from'=>$firstSaturday,'last'=>$lastBeforeSaturday])[0]===302
        && $lifePost([11=>$saturdaySlot(11)],['kind'=>'timetable','classes'=>[11],
            'from'=>$sunday->format('Y-m-d'),'last'=>$secondSaturday])[0]===302,
        'overlapping dates without a common Saturday do not reject either timetable or underflow unsigned weekday arithmetic');

    // R2.1: confirmed legacy rows are evidence to assess, never a membership shortcut.
    $pdo->exec("INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES
        (12,1,1,1,'Incomplete roster','HG12'),(13,1,1,1,'Undated pupil','HG13'),(14,1,1,1,'Empty gaps','HG14');
        INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES(12,12,1,4);
        INSERT INTO teaching_schedule(assignment_id,weekday,shift,period_no) VALUES(12,$weekday,'morning',1)");
    $priorRange = $pdo->prepare("INSERT INTO attendance_roster_ranges(class_id,academic_year_id,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES(?,1,?,?,'Synthetic source','Legacy',1)");
    $priorInterval = $pdo->prepare('INSERT INTO attendance_roster_intervals(range_id,student_id,valid_from,valid_until) VALUES(?,?,?,?)');
    $priorRange->execute([12,$start,$until]);
    $legacy = (int)$pdo->lastInsertId();
    foreach (range(201,230) as $pupil) {
        $insert->execute([$pupil,(string)$pupil,12]);
        $membership->execute([$pupil,12,$start,null]);
        if ($pupil<=228) $priorInterval->execute([$legacy,$pupil,$start,$until]);
    }
    $overview = static fn(int $id) => $admin->request($confirmation.'?'.http_build_query([
        'view'=>'ranges','classes'=>[$id],'from'=>$start,'last'=>$end]))[1];
    $prior = $lifeSnapshot();
    [$result,$rejected] = $lifePost([12=>['plan'=>[$slot(12,'morning',1,'')]]],['classes'=>[12],'kind'=>'timetable']);
    stab_check($result===200 && str_contains($rejected,'نیازمند بررسی فهرست') && $prior===$lifeSnapshot(),
        'timetable-only approval cannot enable a legacy 28 of 30 roster');
    $pdo->prepare("INSERT INTO attendance_timetable_ranges(class_id,academic_year_id,class_label,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES(12,1,'Incomplete roster',?,?,'Synthetic source','Legacy',1)")->execute([$start,$until]);
    $rangeId = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO attendance_timetable_slots(range_id,assignment_id,subject_id,subject_label,teacher_id,weekday,shift,period_no)
        VALUES($rangeId,12,1,'Legacy class',4,$weekday,'morning',1)");
    $legacySlot = (int)$pdo->lastInsertId();
    $legacyRoute = "/teacher/attendance.php?confirmed_slot=$legacySlot&date=$lesson";
    att_test_access($pdo,2,$lesson,[4]);
    $send = ['_csrf'=>$outside->csrf('/teacher/attendance.php?confirmed_slot='.$pdo->query('SELECT id FROM attendance_timetable_slots WHERE assignment_id=2 LIMIT 1')->fetchColumn().'&date='.$lesson),
        '_attendance_date'=>$lesson,'_session_revision'=>'0','statuses'=>array_fill_keys(range(201,228),'present')];
    $prior = $lifeSnapshot();
    $screen = $outside->request($legacyRoute)[1];
    $dashboard = $outside->request('/teacher/index.php?date='.$lesson)[1];
    stab_check(str_contains($overview(12),'<strong>نیازمند بررسی فهرست</strong>') && str_contains($screen,'نیازمند بررسی فهرست')
        && !str_contains($screen,'id="attendance-form"') && str_contains($dashboard,'نیازمند بررسی فهرست')
        && !str_contains(html_entity_decode($dashboard),$legacyRoute),'admin, dashboard and direct GET agree on legacy integrity hold');
    stab_check($outside->request($legacyRoute,$send)[0]===302 && $prior===$lifeSnapshot(),
        'valid teacher POST with the obsolete roster creates neither session nor records');
    $pdo->prepare("INSERT INTO attendance_sessions(assignment_id,session_date,session_no,created_by,lesson_class_id,lesson_shift,
        confirmed_slot_id,confirmed_slot_linked_by,confirmed_slot_linked_at) VALUES(12,?,1,4,12,'morning',?,4,NOW())")->execute([$lesson,$legacySlot]);
    $savedId = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO attendance_records(session_id,student_id,status,marked_by)
        SELECT $savedId,student_id,'late',4 FROM attendance_roster_intervals WHERE range_id=$legacy");
    $prior = $lifeSnapshot();
    $outside->request($legacyRoute,$send);
    $query = "?class_id=12&date_from=$lesson&date_to=$lesson";
    $report = $admin->request('/admin/reports.php'.$query)[1];
    $csv = $admin->request('/admin/export_report.php'.$query)[1];
    stab_check(str_contains($report,'data-attendance-state="roster_review"') && str_contains($report,'data-attendance-count="total">28<')
        && substr_count(trim($csv),"\n")===28 && substr_count($csv,'تأخیر')===28 && $prior===$lifeSnapshot(),
        'legacy correction blocked and all 28 saved late marks remain visible in flagged report and CSV');
    $insert->execute([231,'231',13]);
    $insert->execute([232,'232',13]);
    $membership->execute([231,13,$start,null]);
    $priorRange->execute([13,$start,$until]);
    $priorInterval->execute([(int)$pdo->lastInsertId(),231,$start,$until]);
    stab_check(str_contains($overview(13),'<strong>نیازمند بررسی فهرست</strong>') && str_contains($overview(13),'بدون سابقهٔ تاریخ‌دار'),
        'undated current pupil triggers review without inferring historic membership');
    $evidenceDay = $date->modify('-1 day')->format('Y-m-d');
    $documentedSlot=(int)$pdo->query('SELECT id FROM attendance_timetable_slots WHERE assignment_id=4')->fetchColumn();
    $docRange=$pdo->query('SELECT * FROM attendance_roster_ranges WHERE class_id=4')->fetch();
    $docRange['rows']=[[131,$start,$lesson],[131,$after,$until]];
    $pupils=[['id'=>131,'valid_from'=>$start,'valid_until'=>$lesson],['id'=>131,'valid_from'=>$after,'valid_until'=>null],
        ['id'=>132,'valid_from'=>null,'valid_until'=>null]];
    stab_check($documentedSlot && !attendance_roster_issues($docRange,$pupils) && !str_contains($overview(4),'نیازمند بررسی فهرست'),
        'original receipt verifies an excluded pupil without erasing inactivity or creating membership');
    $docRange['change_reason']=str_replace('SHA-256 ','SHA-256 0',$docRange['change_reason']);
    stab_check((bool)attendance_roster_issues($docRange,$pupils),'a mismatched receipt cannot clear the review hold');

    // Empty intervals on either side of one confirmed day require separate decisions.
    $insert->execute([233,'233',14]);
    $membership->execute([233,14,$evidenceDay,$lesson]);
    $inner=[14=>['members'=>[$row(233,$evidenceDay,$evidenceDay)]]];
    $options=['classes'=>[14],'kind'=>'roster'];
    stab_check($lifePost($inner,$options+['from'=>$evidenceDay,'last'=>$evidenceDay])[0]===302,'verified nonempty centre interval');
    $preview=$admin->request($confirmation.'?'.http_build_query(['classes'=>[14],'from'=>$start,'last'=>$end]))[1];
    preg_match('/name="coverage\[14\]\[roster\]" value="([a-f0-9]{64})"/',$preview,$key);
    $options+=['extension_reviewed'=>'yes','coverage'=>[14=>['roster'=>$key[1]]]];
    $prior=$lifeSnapshot();
    $decisions=[$start.'/'.$evidenceDay,$lesson.'/'.$until];
    stab_check(substr_count($preview,'data-empty-gap=')===2 && $lifePost($inner,$options)[0]===200 && $prior===$lifeSnapshot(),
        'no implicit empty confirmation after clipping a nonempty roster');
    $onlyOne=$inner;
    $onlyOne[14]['empty_gaps']=[$decisions[0]];
    $withDoc=$options+['source_type'=>'school','source_ref'=>'Synthetic register'];
    stab_check($lifePost($onlyOne,$withDoc)[0]===200 && $prior===$lifeSnapshot(),'no partial writes if only one of two empty gaps is acknowledged');
    $allEmpty=$inner;
    $allEmpty[14]['empty_gaps']=$decisions;
    stab_check($lifePost($allEmpty,$options)[0]===200 && $prior===$lifeSnapshot(),'gap-specific empty decisions require a documentary source');
    $contradiction=$allEmpty;
    $contradiction[14]['members'][]=$row(233,$lesson,$end);
    stab_check($lifePost($contradiction,$withDoc)[0]===200 && $prior===$lifeSnapshot(),'empty gap with a member is rejected');
    stab_check($lifePost($allEmpty,$withDoc)[0]===302
        && (int)$pdo->query("SELECT COUNT(*) FROM attendance_roster_ranges WHERE class_id=14 AND change_reason LIKE '%فهرست خالی تأیید شد%'")->fetchColumn()===2,
        'two independent documented empty decisions are accepted and audited');
    // Use real requests for the calendar-aware assessment. Never bootstrap app.php in this CLI fixture.
    $emptyRoute="/teacher/attendance.php?confirmed_slot=$documentedSlot&date=$lesson";
    $emptyScreen=$former->request($emptyRoute)[1];
    $emptyReport=$admin->request("/admin/reports.php?class_id=4&date_from=$lesson&date_to=$lesson")[1];
    $emptyWeek=$former->request('/teacher/index.php?date='.$lesson)[1];
    stab_check(str_contains($emptyScreen,'فهرست تأییدشده در این تاریخ هنرجویی ندارد')
        && !str_contains($emptyScreen,'id="attendance-form"')
        && str_contains($emptyReport,'data-attendance-state="roster_empty"')
        && str_contains($emptyWeek,'بدون هنرجو در این تاریخ') && !str_contains(html_entity_decode($emptyWeek),$emptyRoute),
        'documented inactivity has no editable form and is distinct from an unresolved roster in the report and dashboard');
    $gapDates=$pdo->query('SELECT r.valid_from,r.valid_until,i.student_id FROM attendance_roster_ranges r
        LEFT JOIN attendance_roster_intervals i ON i.range_id=r.id WHERE r.class_id=14 ORDER BY r.valid_from')->fetchAll(PDO::FETCH_NUM);
    stab_check($gapDates===[[$start,$evidenceDay,null],[$evidenceDay,$lesson,233],[$lesson,$until,null]],
        'two verified empty intervals surround exactly one documented membership day');
    $confirmedGaps=$lifeSnapshot();
    stab_check($lifePost($allEmpty,$withDoc)[0]===302 && $confirmedGaps===$lifeSnapshot(),'repeated documented gap request preserves audit decisions');

    $state=static fn()=>[$lifeSnapshot(),$pdo->query('SELECT * FROM attendance_session_revisions ORDER BY session_id')->fetchAll()];
    att_test_identity($pdo,$admin,$teacher,$lesson,$state);
    att_test_empty_sessions($pdo,$admin,$teacher,$lesson,$state);
    r32_integrity($pdo,$lesson,$legacySlot);
    require_once __DIR__.'/attendance_r33.php';
    r33_admin($pdo,$admin,$teacher,$lesson,$state);
}

function att_test_identity(PDO $pdo, SecHttp $admin, SecHttp $teacher, string $lesson, callable $state): void
{
    $previous=(new DateTimeImmutable($lesson))->modify('-7 days')->format('Y-m-d');
    $expected=range(101,130);
    $slots=$pdo->query('SELECT z.period_no,z.id FROM attendance_timetable_slots z
        JOIN attendance_timetable_ranges r ON r.id=z.range_id WHERE r.class_id=3')->fetchAll(PDO::FETCH_KEY_PAIR);
    $csvRows=static function(string $scope) use($admin): array {
        [$http,$csv]=$admin->request('/admin/export_report.php'.$scope);
        if ($http!==200) throw new RuntimeException('Expected an attendance CSV');
        return array_map(static fn($line)=>str_getcsv($line,',','"',''),array_slice(explode("\n",trim($csv)),1));
    };
    $warning='مغایرت فهرست هنرجویان';
    foreach ([
        ['swapped',$lesson,1,[4,...range(101,129)]],
        ['missing',$lesson,3,range(101,129)],
        ['extra',$previous,1,[4,...$expected]],
        ['complete',$previous,3,$expected],
    ] as [$case,$day,$period,$ids]) {
        $slot=(int)$slots[$period];
        $path="/teacher/attendance.php?confirmed_slot=$slot&date=$day";
        $scope="?class_id=3&date_from=$day&date_to=$day&period_no=$period";
        $payload=['_csrf'=>$teacher->csrf($path),'_attendance_date'=>$day,'_session_revision'=>'0',
            'statuses'=>array_fill_keys(array_reverse($expected),'present')];
        if ($case==='complete') {
            stab_check($teacher->request($path,$payload)[0]===302,'first historical entry for all 30 pupils');
            $sid=(int)$pdo->query("SELECT id FROM attendance_sessions WHERE confirmed_slot_id=$slot AND session_date='$day'")->fetchColumn();
        } else {
            if ($case==='swapped') {
                // A failed correction must also roll back a provisional link to an old scheduled bell.
                $pdo->prepare("INSERT INTO attendance_sessions(assignment_id,session_date,session_no,schedule_id,created_by)
                    SELECT 3,?,1,id,2 FROM teaching_schedule WHERE assignment_id=3 AND period_no=1")->execute([$day]);
            } else {
                $pdo->prepare("INSERT INTO attendance_sessions(assignment_id,session_date,session_no,created_by,
                    lesson_class_id,lesson_shift,confirmed_slot_id,confirmed_slot_linked_by,confirmed_slot_linked_at)
                    VALUES(3,?,?,2,3,'afternoon',?,2,NOW())")->execute([$day,$period,$slot]);
            }
            $sid=(int)$pdo->lastInsertId();
            $insert=$pdo->prepare("INSERT INTO attendance_records(session_id,student_id,status,marked_by) VALUES(?,?,'present',2)");
            foreach ($ids as $id) $insert->execute([$sid,$id]);
            $pdo->exec("INSERT INTO attendance_change_log(session_id,student_id,old_status,new_status,changed_by)
                SELECT $sid,student_id,NULL,status,2 FROM attendance_records WHERE session_id=$sid;
                INSERT INTO attendance_session_revisions(session_id,revision,updated_by) VALUES($sid,1,2)");
        }
        $records=static fn()=>$pdo->query("SELECT student_id,status FROM attendance_records WHERE session_id=$sid ORDER BY student_id")->fetchAll(PDO::FETCH_KEY_PAIR);
        stab_check($records()===array_fill_keys($ids,'present'),"$case exact initial database identities");
        $before=$state();
        $report=$admin->request('/admin/reports.php'.$scope)[1];
        $form=$teacher->request($path)[1];
        $payload['_session_revision']='1';
        $payload['statuses'][101]='late';
        $filtered=$csvRows($scope.'&q=009101');
        if ($case==='complete') {
            $week=html_entity_decode($teacher->request('/teacher/index.php?date='.$day)[1]);
            stab_check(str_contains($form,'حضور و غیاب ثبت شده') && str_contains($week,$path.'">ثبت‌شده</a>'),
                'complete session shows saved status on both teacher pages');
            stab_check(str_contains($report,'data-attendance-session="'.$sid.'" data-attendance-state="registered"')
                && str_contains($form,'id="attendance-form"') && count($filtered)===1 && $filtered[0][16]==='مطابق فهرست تاریخی',
                'valid session stays editable and a filtered CSV still checks the entire roster');
            $marks=array_fill_keys($expected,'present');
            $marks[101]='late';
            stab_check($teacher->request($path,$payload)[0]===302 && $records()===$marks
                && (int)$pdo->query("SELECT COUNT(*) FROM attendance_change_log WHERE session_id=$sid")->fetchColumn()===31
                && (int)$pdo->query("SELECT revision FROM attendance_session_revisions WHERE session_id=$sid")->fetchColumn()===2
                && $csvRows($scope.'&q=009101')[0][15]==='تأخیر','valid correction changes only the requested mark with one audit and revision');
            continue;
        }
        stab_check(!str_contains($form,'حضور و غیاب ثبت شده'),"$case mismatch has no simultaneous success badge");
        $week=$teacher->request('/teacher/index.php?date='.$day)[1];
        stab_check(str_contains($form,$warning) && !str_contains($form,'id="attendance-form"')
            && str_contains($week,$warning) && !str_contains(html_entity_decode($week),$path),"$case teacher warning and no editable form or link");
        stab_check(str_contains($report,'data-attendance-session="'.$sid.'" data-attendance-state="roster_mismatch"')
            && str_contains($report,$warning) && str_contains($admin->request("/admin/missing_attendance.php?class_id=3&date=$day&period_no=$period")[1],$warning)
            && str_contains($admin->request('/admin/class_report.php'.$scope.'&id=3')[1],$warning),"$case flagged in session, pending and class reports");
        stab_check(count($filtered)===1 && $filtered[0][16]===$warning,"$case searching one pupil cannot hide another pupil's discrepancy");
        $codes=array_map(static fn($id)=>$id===4?'0104':"009$id",$ids);
        sort($codes,SORT_STRING);
        foreach (['','daily','class_history'] as $view) {
            $rows=$csvRows($scope.'&view='.$view);
            $actual=array_column($rows,3);
            sort($actual,SORT_STRING);
            stab_check($actual===$codes && array_column($rows,15)===array_fill(0,count($ids),'حاضر')
                && array_column($rows,16)===array_fill(0,count($ids),$warning),"$case $view CSV preserves recorded identities and marks with warning");
        }
        stab_check($teacher->request($path,$payload)[0]===302 && $before===$state(),
            "$case direct correction cannot change sessions, links, revisions, marks, audits, evidence or charges");
    }
}

function att_test_empty_sessions(PDO $pdo, SecHttp $admin, SecHttp $teacher, string $lesson, callable $state): void
{
    // One active pupil today. Both pupils belong to the approved dated roster.
    $previous=(new DateTimeImmutable($lesson))->modify('-7 days')->format('Y-m-d');
    $tomorrow=(new DateTimeImmutable('tomorrow'))->format('Y-m-d');
    $weekday=attendance_history_day($lesson);
    $pdo->exec("INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES(15,1,1,1,'Empty sessions','HG15');
        INSERT INTO students(id,student_code,first_name,last_name,class_id,active) VALUES
            (301,'00301','Synthetic','Active',15,1),(302,'00302','Synthetic','Inactive',15,0);
        INSERT INTO student_class_history(student_id,class_id,valid_from,changed_by) VALUES(301,15,'$previous',1),(302,15,'$previous',1);
        INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES(15,15,1,2);
        INSERT INTO teaching_schedule(assignment_id,weekday,shift,period_no) VALUES(15,$weekday,'morning',2)");
    $schedule=(int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO attendance_timetable_ranges(class_id,academic_year_id,class_label,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES(15,1,'Empty sessions','$previous','$tomorrow','Synthetic','Test',1);
        INSERT INTO attendance_timetable_slots(range_id,assignment_id,source_schedule_id,subject_id,subject_label,teacher_id,weekday,shift,period_no)
        VALUES(LAST_INSERT_ID(),15,$schedule,1,'Synthetic',2,$weekday,'morning',2)");
    $slot=(int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO attendance_roster_ranges(class_id,academic_year_id,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES(15,1,'$previous','$tomorrow','Synthetic','Test',1);
        INSERT INTO attendance_roster_intervals(range_id,student_id,valid_from,valid_until)
        VALUES(LAST_INSERT_ID(),301,'$previous','$tomorrow'),(LAST_INSERT_ID(),302,'$previous','$tomorrow')");
    foreach (['revision'=>$lesson,'audit'=>$previous] as $case=>$day) {
        $path="/teacher/attendance.php?confirmed_slot=$slot&date=$day";
        att_test_access($pdo,15,$day,[2]);
        $scope="?class_id=15&date_from=$day&date_to=$day";
        $pdo->exec("INSERT INTO attendance_sessions(assignment_id,session_date,session_no,schedule_id,created_by)
            VALUES(15,'$day',2,$schedule,2)");
        $sid=(int)$pdo->lastInsertId();
        $form=$teacher->request($path)[1];
        $week=html_entity_decode($teacher->request('/teacher/index.php?date='.$day)[1]);
        stab_check(str_contains($form,'id="attendance-form"') && str_contains($form,'آماده ثبت')
            && !str_contains($form,'حضور و غیاب ثبت شده') && str_contains($week,$path.'">ثبت‌نشده</a>'),
            "$case pristine session is unmarked and open for first entry on both teacher pages");
        $payload=['_csrf'=>$teacher->csrf($path),'_attendance_date'=>$day,'_session_revision'=>$case==='revision'?'2':'0',
            'statuses'=>[301=>'present',302=>'late']];
        if ($case==='revision') {
            $pdo->exec("INSERT INTO attendance_session_revisions(session_id,revision,updated_by) VALUES($sid,2,2)");
        } else {
            $pdo->exec("INSERT INTO attendance_change_log(session_id,student_id,old_status,new_status,changed_by)
                VALUES($sid,301,NULL,'present',2)");
        }
        $before=$state();
        $form=$teacher->request($path)[1];
        $week=html_entity_decode($teacher->request('/teacher/index.php?date='.$day)[1]);
        $report=$admin->request('/admin/reports.php'.$scope)[1];
        $csv=$admin->request('/admin/export_report.php'.$scope)[1];
        stab_check(str_contains($form,'مغایرت') && !str_contains($form,'id="attendance-form"')
            && !str_contains($form,'حضور و غیاب ثبت شده') && !str_contains($week,$path)
            && str_contains($week,'مغایرت'),"$case evidence alone blocks empty session without a success badge");
        stab_check(str_contains($report,'data-attendance-session="'.$sid.'" data-attendance-state="roster_mismatch"')
            && str_contains($report,'data-attendance-count="total">0<') && str_contains($csv,'وضعیت فهرست جلسه')
            && !str_contains(trim($csv),"\n"),"$case report flags loss without inventing any CSV rows");
        stab_check($teacher->request($path,$payload)[0]===302 && $before===$state(),
            "$case direct POST cannot repopulate lost marks, bind the slot or alter audit and revision");
    }
    $today=date('Y-m-d');
    // Friday cannot have a confirmed timetable slot.
    if (attendance_history_day($today)!==$weekday) return;
    $path="/teacher/attendance.php?assignment_id=15&schedule_id=$schedule";
    $post=['_csrf'=>$teacher->csrf($path),'_attendance_date'=>$today,'_session_revision'=>'0','statuses'=>[301=>'present']];
    $teacher->request($path,$post);
    $post['_session_revision']='1';
    $post['statuses'][301]='late';
    $teacher->request($path,$post);
    $sid=(int)$pdo->query("SELECT id FROM attendance_sessions WHERE confirmed_slot_id=$slot AND session_date='$today' AND schedule_id=$schedule")->fetchColumn();
    $scope="?class_id=15&date_from=$today&date_to=$today";
    $report=$admin->request('/admin/reports.php'.$scope)[1];
    $csv=$admin->request('/admin/export_report.php'.$scope.'&view=daily')[1];
    stab_check($sid && $pdo->query("SELECT student_id,status FROM attendance_records WHERE session_id=$sid")->fetchAll(PDO::FETCH_KEY_PAIR)===[301=>'late']
        && (int)$pdo->query("SELECT COUNT(*) FROM attendance_change_log WHERE session_id=$sid")->fetchColumn()===2,
        'ordinary entry and correction use only active pupils today even with a confirmed slot');
    stab_check(str_contains($report,'data-attendance-session="'.$sid.'" data-attendance-state="registered"')
        && !str_contains($report,'data-attendance-state="roster_mismatch"') && substr_count(trim($csv),"\n")===1
        && str_contains($csv,'فهرست امروز') && str_contains($csv,'تأخیر') && !str_contains($csv,'مغایرت'),
        'today report and CSV use the live roster even with a confirmed slot');
}

function att_test_server(string $temp): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    if (!$socket) throw new RuntimeException('No test port available.');
    $address = stream_socket_get_name($socket,false);
    fclose($socket);
    $server=proc_open([PHP_BINARY,'-d',"session.save_path=$temp/sessions",'-S',$address,'-t',"$temp/app","$temp/router.php"],
        [0=>['file','/dev/null','r'],1=>['file',"$temp/server.log",'a'],2=>['file',"$temp/server.log",'a']],$pipes);
    if (!is_resource($server)) throw new RuntimeException('Cannot run test server.');
    for ($i=0;$i<80;$i++) {
        $probe=@stream_socket_client("tcp://$address",$code,$error,0.1);
        if ($probe) { fclose($probe); return [$server,$address]; }
        usleep(30000);
    }
    proc_terminate($server);
    proc_close($server);
    throw new RuntimeException('Test server did not start.');
}

function att_test_concurrent_activation(PDO $pdo, string $address, string $temp, string $root): void
{
    $date = (string)$pdo->query('SELECT starts_on FROM academic_years WHERE id=1')->fetchColumn();
    $pdo->exec("INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES(9,1,1,1,' concurrent ','HG9');
        INSERT INTO students(id,student_code,first_name,last_name,class_id,active) VALUES(137,'00137','Synthetic','Concurrent',9,1)");
    $pdo->prepare("INSERT INTO student_class_history(student_id,class_id,valid_from,source,changed_by)
        VALUES(137,9,?,'manual',1)")->execute([$date]);
    [$mirror,$secondAddress] = att_test_server($temp);
    $child = "$temp/confirmation-client.php";
    file_put_contents($child, <<<'CHILD'
<?php
define('SEC001_HELPERS_ONLY',true);
require $argv[1].'/tests/sec001_personnel.php';
[$address,$cookie,$form]=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);
$http=new SecHttp($address);
$http->cookie=$cookie;
echo $http->request('/admin/attendance_history.php',$form)[0]."\n";
CHILD);
    $workers = [];
    try {
        $form = ['year'=>'1','classes'=>['9'],'from'=>$date,'last'=>$date,'kind'=>'roster','reviewed'=>'yes',
            'review_data'=>json_encode([9=>['members'=>[['student'=>'137','start'=>$date,'end'=>$date]]]])];
        foreach ([$address,$secondAddress] as $i=>$site) {
            $http = new SecHttp($site);
            if (!$http->login('hist_admin','OldSynthetic42!')) throw new RuntimeException('Concurrent admin login failed.');
            $form['_csrf'] = $http->csrf('/admin/attendance_history.php');
            file_put_contents("$temp/confirmation-$i.json",json_encode([$site,$http->cookie,$form]));
        }
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM academic_years WHERE id=1 FOR UPDATE')->fetchColumn();
        for ($i=0;$i<2;$i++) {
            $proc = proc_open([PHP_BINARY,$child,$root,"$temp/confirmation-$i.json"],
                [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file',"$temp/concurrency.log",'a']],$pipes);
            if (!is_resource($proc)) throw new RuntimeException('Cannot start confirmation client.');
            $workers[] = [$proc,$pipes[1]];
        }
        for ($i=0;$i<150;$i++) {
            $arrived = count(glob("$temp/activation-arrived-*"));
            if ($arrived===2) break;
            usleep(25000);
        }
        $read = array_column($workers,1);
        $write = $except = [];
        $waiting = stream_select($read,$write,$except,0,180000)===0;
        $before = (int)$pdo->query('SELECT COUNT(*) FROM attendance_roster_ranges WHERE class_id=9')->fetchColumn();
        $pdo->commit();
        $statuses=[];
        foreach ($workers as [$proc,$output]) {
            stream_set_timeout($output,5);
            $statuses[] = trim((string)fgets($output));
        }
        stab_check($arrived===2 && $waiting && $before===0 && $statuses===['302','302'],
            'both HTTP requests reach separate servers before the year lock is released and finish with success');
        stab_check((int)$pdo->query('SELECT COUNT(*) FROM attendance_roster_ranges WHERE class_id=9')->fetchColumn()===1
            && (int)$pdo->query('SELECT COUNT(*) FROM attendance_roster_intervals WHERE student_id=137')->fetchColumn()===1,
            'concurrent activation creates exactly one authoritative range and membership');
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach ($workers as [$proc,$output]) { fclose($output); proc_terminate($proc); proc_close($proc); }
        proc_terminate($mirror);
        proc_close($mirror);
    }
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
    require __DIR__.'/attendance_r31.php';
    r31_rehearsal($settings,$root);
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
    foreach (['admin/attendance_access.php','includes/attendance_access_admin.php','includes/attendance_history_access.php',
        'assets/css/attendance-access.css','assets/js/attendance-access.js','admin/class_report.php','admin/missing_attendance.php','admin/academic_years.php','admin/attendance_history.php','admin/reports.php','admin/export_report.php',
        'admin/report_lib.php','teacher/index.php','teacher/attendance.php','includes/attendance_confirmation.php','includes/attendance_confirmation_view.php','assets/js/attendance-history.js'] as $name) {
        $path = "$temp/app/$name";
        if (!is_dir(dirname($path))) mkdir(dirname($path),0700,true);
        if (!copy(stab_authorized_source($root,$name),$path)) throw new RuntimeException('Cannot copy the verified web fixture.');
    }
    stab_webroot_config($settings,$temp,$db,'');
    file_put_contents("$temp/router.php", <<<'ROUTER'
<?php
$_SERVER['HTTPS']='on';
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['classes'] ?? [])===['9']) {
    touch(__DIR__.'/activation-arrived-'.hash('sha256',$_POST['_csrf']));
}
return false;
ROUTER);
    [$server,$address] = att_test_server($temp);
    att_test_request($address,$pdo);
    att_test_concurrency($pdo,$db,$temp,$root);
    att_test_concurrent_activation($pdo,$address,$temp,$root);
    require __DIR__."/attendance_r34.php";
    r34_teacher($pdo,$address,$temp);
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $pdo->exec("DROP DATABASE IF EXISTS `$db`");
    stab_remove_tree($temp);
}
