<?php
declare(strict_types=1);

/** Real simultaneous POSTs. Hold the year until each loopback server is waiting on the writer's first lock. */
function r34_waiting_posts(PDO $db,string $path,array $clients,?string $expiry=null): void
{
    $sockets=[];
    $db->beginTransaction();
    try {
        $db->query('SELECT id FROM academic_years WHERE is_current=1 FOR UPDATE')->fetchAll();
        foreach ($clients as [$address,$client,$form]) {
            $socket=stream_socket_client("tcp://$address",$errno,$error,3);
            if (!$socket) throw new RuntimeException('Cannot connect to test server');
            $sockets[]=$socket;
            $body=http_build_query($form);
            fwrite($socket,"POST $path HTTP/1.1\r\nHost: $address\r\nCookie: $client->cookie\r\nConnection: close\r\n".
                "Content-Type: application/x-www-form-urlencoded\r\nContent-Length: ".strlen($body)."\r\n\r\n".$body);
        }
        for ($i=0;$i<150;$i++) {
            $waiting=(int)$db->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB=DATABASE()
                AND ID<>CONNECTION_ID() AND INFO LIKE 'SELECT id,starts_on FROM academic_years%FOR UPDATE%'")->fetchColumn();
            if ($waiting===count($clients)) break;
            usleep(20000);
        }
        $now=static fn()=>$db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
        stab_check($waiting===count($clients) && (!$expiry || $now()<$expiry),'R3.4 submitted requests wait for year before deciding');
        if ($expiry) while ($now()<$expiry) usleep(50000);
        $db->commit();
        foreach ($sockets as $socket) {
            stream_set_timeout($socket,10);
            if (!str_contains((string)fgets($socket),' 302 ')) throw new RuntimeException('Expected attendance redirect');
        }
    } finally {
        if ($db->inTransaction()) $db->rollBack();
        foreach ($sockets as $socket) fclose($socket);
    }
}

function r34_teacher(PDO $db,string $address,string $temp): void
{
    // One Mehr 1404 (Tuesday). Distinct subjects for the same teacher.
    $day='2025-09-23';
    $db->exec("UPDATE academic_years SET is_current=0;
        INSERT INTO academic_years(id,name,is_current,starts_on,starts_on_confirmed_by,starts_on_confirmed_at)
            VALUES(34,'Mehr',1,'$day',1,NOW());
        INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES(34,34,1,1,'Mehr','R34');
        INSERT INTO students(id,student_code,first_name,last_name,class_id) VALUES(3401,'003401','Synthetic','Pupil',34);
        INSERT INTO student_class_history(student_id,class_id,valid_from,changed_by) VALUES(3401,34,'$day',1);
        INSERT INTO finance_rules(academic_year_id,code,title,amount_toman,created_by) VALUES(34,'R34','Synthetic',34000,1);
        INSERT INTO finance_student_charges(rule_id,student_id,academic_year_id,title_snapshot,amount_toman,created_by)
            VALUES(LAST_INSERT_ID(),3401,34,'Synthetic',34000,1);
        INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id,co_teacher_user_id)
            VALUES(3401,34,1,2,3),(3402,34,2,2,NULL);
        INSERT INTO attendance_timetable_ranges(class_id,academic_year_id,class_label,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
            VALUES(34,34,'Mehr','$day','2025-09-24','Synthetic','Test',1);
        INSERT INTO attendance_timetable_slots(range_id,assignment_id,subject_id,subject_label,teacher_id,co_teacher_id,weekday,shift,period_no)
            VALUES(LAST_INSERT_ID(),3401,1,'One',2,3,3,'morning',1),(LAST_INSERT_ID(),3402,2,'Two',2,NULL,3,'morning',2);
        INSERT INTO attendance_roster_ranges(class_id,academic_year_id,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
            VALUES(34,34,'$day','2025-09-24','Synthetic','Test',1);
        INSERT INTO attendance_roster_intervals(range_id,student_id,valid_from,valid_until)
            VALUES(LAST_INSERT_ID(),3401,'$day','2025-09-24')");
    $tables=$db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME LIKE 'finance_%' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN);
    $snapshot=static fn(array $names)=>array_map(static fn($t)=>$db->query("SELECT * FROM `$t` ORDER BY 1,2")->fetchAll(PDO::FETCH_NUM),$names);
    $marks=static fn()=>$snapshot(['attendance_sessions','attendance_session_revisions','attendance_records','attendance_change_log']);
    $finance=$snapshot($tables);
    $slot=(int)$db->query('SELECT id FROM attendance_timetable_slots WHERE assignment_id=3401')->fetchColumn();
    $second=(int)$db->query('SELECT id FROM attendance_timetable_slots WHERE assignment_id=3402')->fetchColumn();
    $path="/teacher/attendance.php?confirmed_slot=$slot&date=$day";
    $other="/teacher/attendance.php?confirmed_slot=$second&date=$day";
    $week="/teacher/index.php?date=$day";
    $grant=static fn(array $teachers,array $options=[])=>att_test_access($db,34,$day,$teachers,$options+['subjects'=>[1]]);
    [$mirror,$address2]=att_test_server($temp);
    try {
        $teacher=new SecHttp($address);
        $co=new SecHttp($address2);
        stab_check($teacher->login('hist_teacher','OldSynthetic42!') && $co->login('hist_former','OldSynthetic42!'),
            'R3.4 independent teacher sessions');
        $grant([2],['expires_at_utc'=>$db->query('SELECT UTC_TIMESTAMP(6)+INTERVAL 1 DAY')->fetchColumn()]);
        $form=static fn(SecHttp $who,string $revision,string $status)=>['_csrf'=>$who->csrf($path),'_attendance_date'=>$day,
            '_session_revision'=>$revision,'statuses'=>[3401=>$status]];
        $initial=$form($teacher,'0','present');
        $before=$marks();
        stab_check(str_contains($teacher->request($path)[1],'۱۴۰۴/۰۷/۰۱') && !str_contains($co->request($path)[1],'id="attendance-form"')
            && !str_contains($teacher->request($other)[1],'id="attendance-form"')
            && $teacher->request($other,$initial)[0]===302 && $marks()===$before,'R3.4 first Mehr only selected subject and teacher');
        stab_check(str_contains(html_entity_decode($co->request($week)[1]),$path.'">ثبت‌نشده</a> · فقط مشاهده'),
            'R3.5-A unmarked lesson identifiable without a grant');
        $grant([2],['action'=>'extend','expires_at_utc'=>null]);
        $policy=$grant([3])['policy_ids'][0];
        $teacher->request($path,$initial+['history_policy_id'=>0,'history_slot_id'=>$second]);
        $audit=static fn()=>$db->query('SELECT session_id,changed_by,history_policy_id,history_slot_id,session_revision,new_status
            FROM attendance_change_log WHERE student_id=3401 ORDER BY id')->fetchAll(PDO::FETCH_NUM);
        $first=$audit();
        $id=$first[0][0]??0;
        stab_check($id && $first===[[$id,2,(int)$policy,$slot,1,'present']],'R3.4 first Mehr entry uses effective policy after extension and addition');
        $one=$form($teacher,'1','absent');
        $two=$form($co,'1','late');
        r34_waiting_posts($db,$path,[[$address,$teacher,$one],[$address2,$co,$two]]);
        $rows=$audit();
        $actor=$rows[1][1]??0;
        $messages=$teacher->request($path)[1].$co->request($path)[1];
        stab_check(count($rows)===2 && in_array($actor,[2,3],true)
            && $rows[1]===[$id,$actor,(int)$policy,$slot,2,$actor===2?'absent':'late']
            && substr_count($messages,'توسط کاربر دیگری تغییر کرده')===1,
            'R3.4 concurrent authorized corrections advance one session once with one audit and one conflict');
        $payload=$form($co,'2','present');
        $before=$marks();
        $admin=new SecHttp($address);
        $access='/admin/attendance_access.php';
        if (!$admin->login('hist_admin','OldSynthetic42!')) throw new RuntimeException('Missing QA administrator');
        $csrf=$admin->csrf($access);
        [$code,$preview]=$admin->request($access,['_csrf'=>$csrf,'step'=>'preview','complete'=>'yes','operation'=>'revoke',
            'year'=>34,'from'=>$day,'last'=>$day,'classes'=>[34],'subjects'=>[1],'teachers'=>[3]]);
        stab_check($code===200 && preg_match('/name="ticket" value="([a-f0-9]{48})"/',$preview,$ticket)
            && $admin->request($access,['_csrf'=>$csrf,'step'=>'apply','ticket'=>$ticket[1],'confirm_loss'=>'yes'])[0]===302,
            'R3.4 real administrator withdraws only the co-teacher grant via HTTP');
        $co->request($path,$payload);
        $view=$co->request($path)[1];
        stab_check($marks()===$before && str_contains($view,'لغو شده') && str_contains($view,'003401')
            && str_contains($view,$actor===2?'غایب':'تأخیر') && !str_contains($view,'id="attendance-form"')
            && str_contains($co->request($week)[1],'فقط مشاهده') && str_contains($teacher->request($path)[1],'id="attendance-form"'),
            'R3.4 withdrawal after GET refuses POST, keeps prior marks readable and other grant usable');
        $recorded=static fn()=>str_contains(html_entity_decode($co->request($week)[1]),$path.'">ثبت‌شده</a> · فقط مشاهده');
        stab_check($recorded(),'R3.5-A recorded lesson stays identified after withdrawal');
        $expiry=$db->query('SELECT UTC_TIMESTAMP(6)+INTERVAL 4 SECOND')->fetchColumn();
        $grant([3],['regrant'=>true,'expires_at_utc'=>$expiry]);
        $payload=$form($co,'2','present');
        r34_waiting_posts($db,$path,[[$address2,$co,$payload]],$expiry);
        $view=$co->request($path)[1];
        stab_check($marks()===$before && str_contains($view,'مهلت ثبت') && str_contains($view,'003401')
            && !str_contains($view,'id="attendance-form"') && str_contains($co->request($week)[1],'مهلت ثبت'),
            'R3.4 expiry during lock wait keeps existing session read-only with no changes');
        stab_check($recorded(),'R3.5-A recorded lesson stays identified after expiry');
        $grant([2],['subjects'=>[2]]);
        stab_check(str_contains($co->request($path)[1],'مهلت ثبت') && str_contains($teacher->request($other)[1],'id="attendance-form"'),
            'R3.4 unrelated grant preserves expiration reason');
        foreach ([2,3] as $actorId) {
            $weekRows=AttendanceHistoryAccess::teacherWeek($db,$actorId,new DateTimeImmutable('2025-09-20'));
            $items=$weekRows[$day]??[];
            stab_check(count($items)===($actorId===2?2:1),'R3.5-A weekly access follows historical assignment');
            foreach ($items as $item) {
                $single=AttendanceHistoryAccess::decision($db,$actorId,(int)$item['confirmed_id'],$day);
                stab_check($single===$item['decision'],'R3.5-A weekly and single decisions agree including session, epoch and expiry');
            }
        }
        $co->request($path,$payload);
        stab_check($marks()===$before && $finance===$snapshot($tables),'R3.4 no stale overwrite or change to any finance table including seeded balance');
        r35_batches($db);
    } finally {
        proc_terminate($mirror);
        proc_close($mirror);
    }
}

/** 35 teaching weeks cross both batch boundaries, with deliberately non-contiguous policy IDs. */
function r35_batches(PDO $db): void
{
    $from='2025-09-27';
    $until=(new DateTimeImmutable($from))->modify('+35 weeks')->format('Y-m-d');
    $db->exec("INSERT INTO attendance_timetable_ranges(class_id,academic_year_id,class_label,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES(34,34,'Mehr','$from','$until','Synthetic','Batch',1)");
    $range=(int)$db->lastInsertId();
    for ($weekday=0;$weekday<6;$weekday++) {
        $db->exec("INSERT INTO attendance_timetable_slots(range_id,assignment_id,subject_id,subject_label,teacher_id,co_teacher_id,weekday,shift,period_no)
            VALUES($range,3401,1,'One',2,3,$weekday,'morning',1)");
    }
    $db->exec("INSERT INTO attendance_roster_ranges(class_id,academic_year_id,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES(34,34,'$from','$until','Synthetic','Batch',1);
        INSERT INTO attendance_roster_intervals(range_id,student_id,valid_from,valid_until)
        VALUES(LAST_INSERT_ID(),3401,'$from','$until')");
    $input=['classes'=>[34],'subjects'=>'*','teachers'=>'*','from'=>$from,'until'=>$until,
        'reason'=>'Synthetic','evidence_ref'=>'Batch','action'=>'add'];
    $plan=AttendanceHistoryAccess::preview($db,1,$input);
    $increment=(int)$db->query('SELECT @@SESSION.auto_increment_increment')->fetchColumn();
    try {
        $db->exec('SET SESSION auto_increment_increment=3');
        $receipt=$plan->apply($db,1);
    } finally {
        $db->exec("SET SESSION auto_increment_increment=$increment");
    }
    $ids=$receipt['policy_ids'];
    stab_check(count($ids)===210 && $ids[1]-$ids[0]>1 && $plan->apply($db,1)===$receipt,
        'R3.5-A 210 decisions replay exactly across non-contiguous batches');
    $again=AttendanceHistoryAccess::preview($db,1,$input)->preview;
    stab_check($again['segments']===[] && $again['preserved']===420,'R3.5-A all 420 teacher and co-teacher rights survive a repeat preview');
    $close=AttendanceHistoryAccess::preview($db,1,['action'=>'close']+$input);
    $close->apply($db,1,true);
    $again=AttendanceHistoryAccess::preview($db,1,$input)->preview;
    stab_check(!$again['segments'] && !$again['preserved'] && count($again['issues'])===210,
        'R3.5-A bulk closure shadows every earlier right without implicit reissue');
}
