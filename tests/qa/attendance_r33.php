<?php
declare(strict_types=1);

/** Exercise the real administrator route against the R3.2 historical HTTP fixtures. */
function r33_admin(PDO $db, SecHttp $admin, SecHttp $teacher, string $day, callable $state): void
{
    $route='/admin/attendance_access.php';
    $before=$state();
    stab_check($teacher->request($route)[0]===403,'R3.3 only a real administrator may open access management');
    $token=$admin->csrf($route);
    $base=['_csrf'=>$token,'year'=>'1','step'=>'preview','complete'=>'yes','from'=>$day,'last'=>$day,'classes'=>[1],
        'subjects'=>[1],'teachers'=>[3],'duration'=>'open'];
    $fetch=static function(array $fields) use ($route,$admin,$base,$token): array {
        [$code,$body]=$admin->request($route,$fields+$base);
        if ($code!==200 || !preg_match('/name="ticket" value="([a-f0-9]{48})"/',$body,$matches)) {
            throw new RuntimeException('R3.3 expected valid preview for '.$fields['operation']);
        }
        return ['_csrf'=>$token,'step'=>'apply','ticket'=>$matches[1]];
    };
    $count=static fn()=>(int)$db->query('SELECT COUNT(*) FROM attendance_history_access_policies')->fetchColumn();
    $slot=(int)$db->query('SELECT id FROM attendance_timetable_slots WHERE assignment_id=1 AND period_no=1')->fetchColumn();
    $allowed=static fn(int $id)=>AttendanceHistoryAccess::decision($db,$id,$slot,$day)['allowed'];
    $prior=$count();
    stab_check($admin->request($route,['_csrf'=>'bad','operation'=>'revoke']+$base)[0]===419,'R3.3 invalid CSRF refused');
    $revoke=$fetch(['operation'=>'revoke']);
    $restored=$admin->request($route.'?edit=1')[1];
    stab_check(str_contains($restored,'name="operation" value="revoke" checked') &&
        str_contains($restored,'name="teachers[]" value="3" checked') && !str_contains($restored,'name="teachers[]" value="2" checked'),
        'R3.3 return to draft keeps only the selected teacher and action');
    $admin->request($route,$revoke);
    stab_check($count()===$prior && $allowed(3),'R3.3 missing reduction confirmation makes no change');
    $revoke['confirm_loss']='yes';
    stab_check($admin->request($route,$revoke+['teachers'=>[2]])[0]===302 && $allowed(2) && !$allowed(3),
        'R3.3 apply uses only the previewed co-teacher, ignoring posted selection changes');
    $admin->request($route,$revoke);
    stab_check($count()===$prior+1,'R3.3 duplicate submit adds no rows');
    $again=$fetch(['operation'=>'add','regrant'=>'yes','duration'=>'date','deadline'=>date('Y-m-d')]);
    $admin->request($route,$again);
    stab_check(!$allowed(3),'R3.3 reissue requires separate confirmation');
    $again['confirm_reissue']='yes';
    stab_check($admin->request($route,$again)[0]===302 && $allowed(3) && $allowed(2),'R3.3 one grant reissued with end of local day');
    $extend=$fetch(['operation'=>'extend']);
    $db->exec('UPDATE users SET history_access_epoch=history_access_epoch+1 WHERE id=3');
    stab_check(str_contains($admin->request($route,$extend)[1],'مبنای تصمیم تغییر کرده') && $count()===$prior+2,
        'R3.3 changed account rejects stale preview');
    $again=$fetch(['operation'=>'add','regrant'=>'yes','duration'=>'date','deadline'=>date('Y-m-d')]);
    $admin->request($route,$again+['confirm_reissue'=>'yes']);
    $extend=$fetch(['operation'=>'extend']);
    stab_check($admin->request($route,$extend)[0]===302 && AttendanceHistoryAccess::decision($db,3,$slot,$day)['expires_at_utc']===null,
        'R3.3 selective extension to open deadline');
    stab_check(str_contains($admin->request($route.'?view=history')[1],'تمدید برای ثبت')
        && str_contains($admin->request($route.'?view=status')[1],'فعال'),'R3.3 admin sees decisions and effective rights');
    $filtered=$admin->request($route."?view=status&class=1&from=$day&last=$day")[1];
    stab_check(str_contains($filtered,'Hist Group') && !str_contains($filtered,'Second Group ·'),
        'R3.3 status filter by selected class and inclusive lesson date');
    stab_check($before===$state(),'R3.3 no evidence, session, attendance, audit or charge changes');
    r33_labels($db,$admin,$day,$state);
}

/** One real lesson on the selected day. The second subject and teacher only occur earlier. */
function r33_labels(PDO $db,SecHttp $admin,string $day,callable $state): void
{
    $from=date('Y-m-d',strtotime("$day -3 days"));
    $until=date('Y-m-d',strtotime("$day +1 day"));
    $weekday=attendance_history_day($day);
    $other=($weekday+5)%6;
    $owner=sec_user($db,'labels_owner');
    $co=sec_user($db,'labels_co');
    $otherTeacher=sec_user($db,'labels_other');
    $db->exec("UPDATE users SET last_name=CASE id WHEN $owner THEN 'یک' WHEN $co THEN 'دو' ELSE 'سه' END
        WHERE id IN ($owner,$co,$otherTeacher);
        INSERT INTO school_classes(academic_year_id,grade_id,major_id,name,code) VALUES(1,1,1,'Label fixture','R33R1')");
    $class=(int)$db->lastInsertId();
    $db->exec("INSERT INTO students(student_code,first_name,last_name,class_id) VALUES('R33R1','Synthetic','Pupil',$class)");
    $student=(int)$db->lastInsertId();
    $db->exec("INSERT INTO student_class_history(student_id,class_id,valid_from,changed_by) VALUES($student,$class,'$from',1);
        INSERT INTO attendance_roster_ranges(class_id,academic_year_id,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES($class,1,'$from','$until','Synthetic','Fixture',1);
        INSERT INTO attendance_roster_intervals(range_id,student_id,valid_from,valid_until)
        VALUES(LAST_INSERT_ID(),$student,'$from','$until');
        INSERT INTO attendance_timetable_ranges(class_id,academic_year_id,class_label,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES($class,1,'Label fixture','$from','$until','Synthetic','Fixture',1)");
    $range=(int)$db->lastInsertId();
    $subjects=$slots=[];
    foreach (['ریاضی'=>[$owner,$co,$weekday],'هنر'=>[$otherTeacher,'NULL',$other]] as $name=>[$teacher,$second,$week]) {
        $db->exec("INSERT INTO subjects(title) VALUES('$name')");
        $subject=(int)$db->lastInsertId();
        $subjects[]=$subject;
        $db->exec("INSERT INTO teaching_assignments(class_id,subject_id,teacher_user_id,co_teacher_user_id)
            VALUES($class,$subject,$teacher,$second);
            INSERT INTO attendance_timetable_slots(range_id,assignment_id,subject_id,subject_label,teacher_id,co_teacher_id,weekday,shift,period_no)
            VALUES($range,LAST_INSERT_ID(),$subject,'$name',$teacher,$second,$week,'morning',1)");
        $slots[]=(int)$db->lastInsertId();
    }
    $snapshot=$state();
    $route='/admin/attendance_access.php';
    $token=$admin->csrf($route);
    $base=['_csrf'=>$token,'year'=>1,'step'=>'preview','complete'=>'yes','from'=>$day,'last'=>$day,
        'classes'=>[$class],'subjects'=>$subjects,'teachers'=>[$owner,$otherTeacher],'duration'=>'open','operation'=>'add'];
    $preview=static fn(array $fields)=>$admin->request($route,$fields+$base)[1];
    $html=$preview([]);
    stab_check(substr_count($html,'درس «هنر»')===1 && substr_count($html,'دبیر «آزمایشی سه»')===1
        && !str_contains($html,'درس «ریاضی»') && !str_contains($html,'دبیر «آزمایشی یک»')
        && substr_count($html,'جدید ·')===1,'R3.3-R1 mixed preview identifies both uncovered selections exactly once');
    $html=$preview(['from'=>$from]);
    stab_check(!str_contains($html,'موارد نیازمند بررسی') && substr_count($html,'جدید ·')===2,
        'R3.3-R1 two actual assignments do not imply a cross product');
    $html=$preview(['teachers'=>[$owner,$co]]);
    stab_check(str_contains($html,'درس «هنر»') && !str_contains($html,'دبیر «') && substr_count($html,'جدید ·')===2,
        'R3.3-R1 valid co-teacher covered independently of absent subject');
    $html=$preview(['subjects'=>[$subjects[0]]]);
    stab_check(str_contains($html,'دبیر «آزمایشی سه»') && !str_contains($html,'درس «'),
        'R3.3-R1 uncovered teacher alone is identified');

    $status=static function(string $suffix) use ($route,$admin,$class,$day): string {
        [$code,$body]=$admin->request($route."?view=status&class=$class&from=$day&last=$day");
        preg_match_all('~<article class="ha-record">(.*?)</article>~s',$body,$matches);
        foreach ($matches[1] as $entry) if ($code===200 && str_contains($entry,'آزمایشی '.$suffix)) return $entry;
        throw new RuntimeException('Missing synthetic grant row');
    };
    $submit=static function(array $fields) use ($preview,$admin,$route,$token,$subjects): void {
        $body=$preview($fields+['subjects'=>[$subjects[0]]]);
        if (!preg_match('/name="ticket" value="([a-f0-9]{48})"/',$body,$m) ||
            $admin->request($route,['_csrf'=>$token,'step'=>'apply','ticket'=>$m[1],'confirm_loss'=>'yes','confirm_reissue'=>'yes'])[0]!==302) {
            throw new RuntimeException('Expected historical decision');
        }
    };
    // Backdate only the isolated fixture connection. The HTTP server keeps its normal clock.
    // Fix seconds away from zero so the timed case cannot land on local midnight.
    $db->exec('SET timestamp='.(intdiv(time(),60)*60-7200+15));
    try {
        $expiry=$db->query('SELECT UTC_TIMESTAMP(6)+INTERVAL 30 MINUTE')->fetchColumn();
        AttendanceHistoryAccess::preview($db,1,['action'=>'add','classes'=>[$class],'subjects'=>[$subjects[0]],
            'teachers'=>[$owner],'from'=>$day,'until'=>$until,'expires_at_utc'=>$expiry,'reason'=>'Synthetic','evidence_ref'=>'Test'])
            ->apply($db,1);
    } finally {
        $db->exec('SET timestamp=0');
    }
    $expired=$status('یک');
    stab_check(str_contains($expired,'>منقضی<') && str_contains($expired,'پایان مهلت در') && str_contains($expired,'ساعت'),
        'R3.3-R1 elapsed timed grant shows its actual deadline');
    $submit(['teachers'=>[$co]]);
    $decision=static fn(int $id)=>AttendanceHistoryAccess::decision($db,$id,$slots[0],$day);
    stab_check($status('یک')===$expired && !$decision($owner)['allowed'] && $decision($co)['allowed']
        && str_contains($status('دو'),'تا زمان لغو'),'R3.3-R1 unrelated grant preserves expired label without restoring access');
    $submit(['teachers'=>[$co],'operation'=>'revoke']);
    stab_check($status('یک')===$expired && str_contains($status('دو'),'>لغوشده<') && !str_contains($status('دو'),'<small>'),
        'R3.3-R1 later close cannot reclassify an earlier expiration');
    $submit(['teachers'=>[$owner,$co],'regrant'=>'yes','duration'=>'date','deadline'=>date('Y-m-d')]);
    [$jy,$jm,$jd]=gregorian_to_jalali((int)date('Y'),(int)date('m'),(int)date('d'));
    stab_check(str_contains(normalize_digits($status('یک')),sprintf('آخرین روز مجاز %04d/%02d/%02d',$jy,$jm,$jd)) && $decision($owner)['allowed'],
        'R3.3-R1 reissue replaces old deadline and local midnight uses inclusive date');
    $submit(['teachers'=>[$owner],'operation'=>'revoke']);
    stab_check(str_contains($status('یک'),'>لغوشده<') && $decision($co)['allowed'],
        'R3.3-R1 selective withdrawal leaves co-teacher active');
    $db->beginTransaction();
    personnel_invalidate_history_access($db,$co);
    $db->commit();
    stab_check(str_contains($status('دو'),'>فاقد مجوز معتبر<') && !str_contains($status('دو'),'<small>')
        && !$decision($co)['allowed'],'R3.3-R1 changed epoch is not an explicit revocation');
    stab_check($state()===$snapshot,'R3.3-R1 unchanged attendance, revisions, audit, charges and confirmed evidence');
}
