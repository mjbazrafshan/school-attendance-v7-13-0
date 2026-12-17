<?php
declare(strict_types=1);

// An extra school-sized cohort beside the original REL control class.
function rel_r35_population(PDO $db,string $password): void
{
    $db->beginTransaction();
    $db->exec("UPDATE academic_years SET starts_on='2025-09-23',starts_on_confirmed_by=1,starts_on_confirmed_at=NOW() WHERE id=1");
    $user=$db->prepare("INSERT INTO users(id,username,password_hash,role,first_name,last_name,active) VALUES(?,?,?,'teacher','QA','Teacher',1)");
    $hash=password_hash($password,PASSWORD_DEFAULT);
    for ($i=0;$i<28;$i++) $user->execute([100+$i,"faculty$i",$hash]);
    for ($s=2;$s<=9;$s++) $db->exec("INSERT INTO subjects(id,title) VALUES($s,'Subject $s')");
    for ($c=2;$c<=13;$c++) {
        $db->exec("INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES($c,1,1,1,'Group $c','G$c')");
        foreach (['attendance_timetable_ranges','attendance_roster_ranges'] as $table) {
            $label=$table==='attendance_timetable_ranges'?",class_label='Group $c'":'';
            $db->exec("INSERT INTO $table SET id=$c,class_id=$c,academic_year_id=1$label,
                valid_from='2025-09-23',valid_until='2025-12-22',evidence_ref='Synthetic',change_reason='Rehearsal',confirmed_by=1");
        }
        for ($j=0;$j<30;$j++) {
            $id=$c*100+$j;
            $db->exec("INSERT INTO students(id,student_code,first_name,last_name,class_id) VALUES($id,'P$id','QA','Pupil',$c)");
            $db->exec("INSERT INTO student_class_history(student_id,class_id,valid_from,changed_by) VALUES($id,$c,'2025-09-23',1)");
            $db->exec("INSERT INTO attendance_roster_intervals(range_id,student_id,valid_from,valid_until)
                VALUES($c,$id,'2025-09-23','2025-12-22')");
        }
        for ($j=0;$j<8;$j++) {
            $id=10*$c+$j;
            $s=$j+2;
            $teacher=100+(($c-2+$j*3)%28);
            $co=$j===0?100+(($teacher-99)%28):'NULL';
            $weekday=$j%6;
            $period=1+intdiv($j,6);
            $db->exec("INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES($id,$c,$s,$teacher)");
            $db->exec("INSERT INTO attendance_timetable_slots(id,range_id,assignment_id,subject_id,subject_label,teacher_id,co_teacher_id,weekday,shift,period_no)
                VALUES($id,$c,$id,$s,'Subject $s',$teacher,$co,$weekday,'morning',$period)");
            $day=(new DateTimeImmutable('2025-09-27'))->modify("+$weekday days")->format('Y-m-d');
            $db->exec("INSERT INTO attendance_sessions(id,assignment_id,session_date,session_no,created_by,lesson_class_id,lesson_shift,
                confirmed_slot_id,confirmed_slot_linked_by,confirmed_slot_linked_at)
                VALUES($id,$id,'$day',$period,$teacher,$c,'morning',$id,1,NOW())");
            $db->exec("INSERT INTO attendance_session_revisions(session_id,revision,updated_by) VALUES($id,2,$teacher)");
            $db->exec("INSERT INTO attendance_records(session_id,student_id,status,marked_by)
                SELECT $id,id,'present',$teacher FROM students WHERE class_id=$c");
            $db->exec("INSERT INTO attendance_change_log(session_id,student_id,old_status,new_status,changed_by)
                SELECT $id,id,'late','present',$teacher FROM students WHERE class_id=$c");
        }
    }
    $db->commit();
    stab_check((int)$db->query('SELECT COUNT(*) FROM attendance_change_log')->fetchColumn()===2880,
        '96 previous class sessions, 2880 audit rows and 360 pupils in the migration cohort');
}

function rel_r35_upgrade(PDO $pdo,string $db,string $work,array $fresh,string $password): string
{
    require_once "$work/migration/att_r31_migrate.php";
    require_once "$work/full/includes/data_transfer.php";
    $root="$work/installed";
    $run=static fn($action,$point=null)=>rel_operator($work,$action,$root,$point);
    $first="$work/first";
    $second="$work/point";
    mkdir($first,0700);
    mkdir($second,0700);
    stab_check(att001_schema_digest($pdo)===ATT001_TARGET_SCHEMA && count(stab_definitions($pdo))===81,'actual release source');
    $files=rel_hashes($root);
    $business=rel_rows($pdo);
    $before=transfer_snapshot($pdo)['tables'];
    copy("$root/teacher/index.php","$work/original-index.php");
    file_put_contents("$root/teacher/index.php","\n",FILE_APPEND);
    stab_check($run('preflight')!==0,'reject wrong source even at same app version');
    copy("$work/original-index.php","$root/teacher/index.php");
    $pdo->exec('UPDATE attendance_records SET marked_at=marked_at,student_id=1 WHERE session_id=20 AND student_id=200');
    stab_check($run('preflight')!==0,'incomplete historical evidence blocks migration');
    $pdo->exec('UPDATE attendance_records SET marked_at=marked_at,student_id=200 WHERE session_id=20 AND student_id=1');
    stab_check($run('preflight')===0 && transfer_snapshot($pdo)['tables']===$before && rel_hashes($root)===$files,
        'source preflight is read only');
    stab_check($run('checkpoint',$first)!==0 && $run('begin')===0 && $run('checkpoint',$first)===0,'maintenance precedes common checkpoint');
    rel_with_server($root,$work,fn($http)=>rel_reject_cutover($http,'source under maintenance'));
    $backup=file_get_contents("$first/database.backup");
    file_put_contents("$first/database.backup",$backup.'x');
    stab_check($run('apply',$first)!==0 && att001_schema_digest($pdo)===ATT001_TARGET_SCHEMA,'corrupt backup stops before DDL');
    file_put_contents("$first/database.backup",$backup);
    stab_check($run('apply',$first)===0 && stab_definitions($pdo)===$fresh,'complete upgrade matches fresh schema');
    copy("$work/update/teacher/index.php","$root/teacher/index.php");
    stab_check($run('activate',$first)!==0,'interrupted UPDATE cannot activate');
    rel_with_server($root,$work,fn($http)=>rel_reject_cutover($http,'interrupted UPDATE'));
    // Only the disposable database created by this harness is rebuilt.
    $pdo->exec("DROP DATABASE `$db`");
    $pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$db`");
    stab_sql($pdo,file_get_contents("$work/sql/source.sql"));
    $zip=new ZipArchive();
    stab_check($zip->open("$first/files.zip")===true && $zip->extractTo($root) && $zip->close(),'restore exact checkpoint files');
    chmod("$root/config/config.php",0600);
    stab_check($run('recover',$first)===0 && rel_hashes($root)===$files && rel_rows($pdo)===$business &&
        att001_schema_digest($pdo)===ATT001_TARGET_SCHEMA,'81-table backup recovery, config, upload, rules and prior rows');
    // PHP 8.1 retains the isolated CLI. Exercise owner mode only on a disposable PHP 8.4 fixture.
    if (PHP_VERSION_ID>=80400) {
        $scratch=$db.'_r35check';
        $pdo->exec("CREATE DATABASE `$scratch` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $GLOBALS['created'][]=$scratch;
        chmod("$work/migration",0700);
        $config=require "$root/config/config.php";
        $meta=json_decode(file_get_contents("$work/migration/RELEASE-METADATA.json"),true,512,JSON_THROW_ON_ERROR);
        $GLOBALS['relOwner']=['root'=>$root,'webroot'=>$root,'state'=>$work,'uid'=>posix_geteuid(),
            'host'=>$config['db_host'],'account'=>$config['db_user'],'database'=>$db,'scratch'=>$db,
            'server'=>$pdo->query('SELECT @@hostname')->fetchColumn(),'tree'=>$meta['source_tree'],
            'quota_free'=>1,'db_free'=>1073741824,'expires'=>time()+7200,'ingress_closed'=>true,
            'writers_stopped'=>true,'single_host'=>true,'backup_offsite'=>true];
        stab_check($run('preflight')!==0,'scratch cannot alias destination');
        $GLOBALS['relOwner']['scratch']=$scratch;
        stab_check($run('preflight')!==0,'insufficient account quota');
        $GLOBALS['relOwner']['quota_free']=1073741824;
        stab_check($run('begin')!==0 && $run('preflight')===0 && isset($GLOBALS['relPin']),'require explicit authorization');
    }
    stab_check($run('begin')===0 && $run('checkpoint',$second)===0 && $run('apply',$first)!==0,'old checkpoint cannot be reused');
    $steps=explode(';',file_get_contents("$work/migration/upgrade_att_r31.sql"));
    $pdo->exec($steps[0]);
    $pdo->exec($steps[1]);
    stab_check(att001_schema_digest($pdo)===ATT_R31_STATES[2],'interrupted after two approved DDL statements');
    $pdo->exec('ALTER TABLE academic_years ADD COLUMN incompatible_probe INT NULL');
    stab_check($run('apply',$second)!==0,'unknown prefix fails closed');
    $pdo->exec('ALTER TABLE academic_years DROP COLUMN incompatible_probe');
    $pdo->exec("UPDATE finance_student_charges SET amount_toman=123457 WHERE id=1");
    stab_check($run('apply',$second)!==0,'financial drift stops resume');
    $pdo->exec("UPDATE finance_student_charges SET amount_toman=123456 WHERE id=1");
    stab_check($run('apply',$second)===0 && stab_definitions($pdo)===$fresh,'resume to exact fresh destination');
    $snapshot=transfer_snapshot($pdo);
    $access=json_decode(file_get_contents("$second/access.json"),true,512,JSON_THROW_ON_ERROR);
    $rights=$access['rights'];
    $grants=$snapshot['tables']['attendance_history_access_grants']['rows'];
    stab_check(count($rights)===count($grants) && count(array_filter($rights,fn($v)=>$v[0]==='correct' && $v[2]===2))===108
        && count($rights)>1200,'existing teacher and co-teacher correction rights plus initial entries');
    stab_check($run('apply',$second)===0 && transfer_snapshot($pdo)['tables']===$snapshot['tables'],'completed migration replay changes no rows');
    $proof=json_decode(file_get_contents("$second/checkpoint.json"),true,512,JSON_THROW_ON_ERROR);
    $prior=transfer_decrypt(file_get_contents("$second/database.backup"),$proof['backup_password']);
    stab_reject(fn()=>transfer_validate_snapshot($pdo,$prior),'81-table backup rejected on 83-table destination');
    transfer_validate_snapshot($pdo,$snapshot);
    $clone=$db.'_copy';
    $pdo->exec("CREATE DATABASE `$clone` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    try {
        $pdo->exec("USE `$clone`");
        stab_sql($pdo,file_get_contents("$work/full/database/schema.sql"));
        $key=bin2hex(random_bytes(32));
        $backup=transfer_encrypt($snapshot,$key);
        transfer_restore($pdo,transfer_decrypt($backup,$key),'r35_qa',hash('sha256',$backup));
        $restored=transfer_snapshot($pdo);
        $volatile=array_flip(['system_security_state','data_transfer_events']);
        stab_check(att001_schema_digest($pdo)===ATT_R31_TARGET_SCHEMA &&
            array_diff_key($snapshot['tables'],$volatile)===array_diff_key($restored['tables'],$volatile) &&
            $snapshot['tables']['system_security_state']!==$restored['tables']['system_security_state'] &&
            count($restored['tables']['data_transfer_events']['rows'])===count($snapshot['tables']['data_transfer_events']['rows'])+1,
            'encrypted 83-table restore on separate FULL with identical policies, grants, audit and session rotation');
    } finally {
        $pdo->exec("USE `$db`");
        $pdo->exec("DROP DATABASE `$clone`");
    }
    return $second;
}

function rel_r35_verify(PDO $db,string $app,string $work,string $point): void
{
    if (isset($GLOBALS['relOwner'])) {
        $scratch=$GLOBALS['relOwner']['scratch'];
        $db->exec("UPDATE `$scratch`.finance_student_charges SET amount_toman=1 WHERE id=1");
        stab_check(rel_operator($work,'verify',$app,$point)!==0,'failed recovery comparison blocks destination');
        $db->exec("UPDATE `$scratch`.finance_student_charges SET amount_toman=123456 WHERE id=1");
        stab_check(rel_operator($work,'activate',$app,$point)!==0,'activation needs verification receipt');
    }
    $db->exec('UPDATE attendance_session_revisions SET revision=3,updated_at=updated_at WHERE session_id=20');
    stab_check(rel_operator($work,'activate',$app,$point)!==0,'session revision drift blocks activation');
    $db->exec('UPDATE attendance_session_revisions SET revision=2,updated_at=updated_at WHERE session_id=20');
    $q=$db->query('SELECT policy_id,slot_id,teacher_id FROM attendance_history_access_grants ORDER BY policy_id,slot_id,teacher_id LIMIT 1');
    [$p,$s,$t]=$q->fetch(PDO::FETCH_NUM);
    $db->exec("UPDATE attendance_history_access_grants SET teacher_id=2 WHERE policy_id=$p AND slot_id=$s AND teacher_id=$t");
    stab_check(rel_operator($work,'activate',$app,$point)!==0,'equal count with different teacher blocks activation');
    $db->exec("UPDATE attendance_history_access_grants SET teacher_id=$t WHERE policy_id=$p AND slot_id=$s AND teacher_id=2");
    stab_check(rel_operator($work,'verify',$app,$point)===0,'destination runtime, exact permissions, revisions and roster digests verified');
}

function rel_r35_today(PDO $db,SecHttp $teacher,int $slot): void
{
    stab_check((int)$db->query("SELECT COUNT(*) FROM attendance_change_log WHERE history_slot_id=$slot AND history_policy_id IS NOT NULL
        AND session_revision IN (1,2)")->fetchColumn()===4,'new historical attendance audit attribution');
    $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Tehran'));
    $day=min(5,((int)$now->format('w')+1)%7);
    $db->exec("INSERT INTO teaching_schedule(assignment_id,weekday,shift,period_no) VALUES(1,$day,'morning',3)");
    $schedule=(int)$db->lastInsertId();
    if ($now->format('w')==='5') $db->exec('UPDATE attendance_policy_settings SET allow_only_scheduled_day=0');
    $route="/teacher/attendance.php?assignment_id=1&schedule_id=$schedule";
    $post=['_csrf'=>$teacher->csrf($route),'_attendance_date'=>$now->format('Y-m-d'),'_session_revision'=>'0',
        'statuses'=>[1=>'present',2=>'absent',3=>'late']];
    stab_check($teacher->request($route,$post)[0]===302 && (int)$db->query("SELECT COUNT(*) FROM attendance_sessions s
        JOIN attendance_records r ON s.id=r.session_id WHERE s.schedule_id=$schedule")->fetchColumn()===3,
        'ordinary daily attendance without historical grant');
}
