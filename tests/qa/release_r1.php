<?php
/** Disposable HTTP verification for SEC-04, DB-02 and UX-01. */
declare(strict_types=1);

define('SEC001_HELPERS_ONLY', true);
require __DIR__.'/../sec001_personnel.php';

function release_options(string $body, string $name): array
{
    preg_match('/<select\b[^>]*\bname="'.preg_quote($name,'/').'"[^>]*>(.*?)<\/select>/s',$body,$select);
    preg_match_all('/<option value="([0-9]+)"/',$select[1]??'',$options);
    return array_map('intval',$options[1]);
}

function release_attendance_state(PDO $observer): array
{
    $state=[];
    foreach (['attendance_sessions','attendance_records','attendance_change_log','attendance_session_revisions'] as $table) {
        $state[$table]=$observer->query("SELECT * FROM `$table` ORDER BY 1,2")->fetchAll();
    }
    return $state;
}

function release_attendance_checks(PDO $writer, PDO $observer, SecHttp $teacher, string $log): void
{
    $route='/teacher/attendance.php?assignment_id=1&schedule_id=1';
    [$status,$body]=$teacher->request($route);
    preg_match('/name="_attendance_date" value="([^"]+)"/',$body,$date);
    stab_check($status===200 && isset($date[1]),'authorized attendance form and date');
    $form=['_csrf'=>$teacher->csrf($route),'_attendance_date'=>$date[1],'_session_revision'=>'0','statuses'=>[1=>'present']];
    $initial=release_attendance_state($observer);

    $submit=function (array $input) use ($teacher,$route): string {
        stab_check($teacher->request($route,$input)[0]===302,'attendance POST redirects to its own form');
        [$status,$body]=$teacher->request($route);
        stab_check($status===200,'attendance follow-up page renders');
        return $body;
    };
    $generic=function (string $body): bool {
        return str_contains($body,'عملیات انجام نشد.')
            && !preg_match('/SQLSTATE|Lock wait timeout exceeded|synthetic private audit|PDOException|Stack trace/i',$body);
    };

    $unavailable = 'دریافت اطلاعات حضور و غیاب ممکن نشد. لطفاً دوباره تلاش کنید.';
    $writer->exec('LOCK TABLES teaching_assignments WRITE');
    try {
        foreach ([null, $form] as $input) {
            [$failedStatus,$failedBody] = $teacher->request($route.'&show_fixture_errors=1',$input);
            stab_check($failedStatus===503 && $failedBody===$unavailable,
                'assignment read failure returns only a controlled Persian 503 on '.($input===null?'GET':'POST'));
        }
    } finally {
        $writer->exec('UNLOCK TABLES');
    }
    $writer->exec('LOCK TABLES attendance_session_revisions WRITE');
    try {
        [$failedStatus,$failedBody] = $teacher->request($route.'&show_fixture_errors=1');
        stab_check($failedStatus===503 && $failedBody===$unavailable,
            'attendance rendering read failure returns only a controlled Persian 503');
    } finally {
        $writer->exec('UNLOCK TABLES');
    }
    stab_check(release_attendance_state($observer)===$initial,'failed attendance reads leave no sessions, records, revisions or audits');
    $diagnostic=(string)file_get_contents($log);
    stab_check(substr_count($diagnostic,'Attendance view: database read failure')===3
        && !preg_match('/SQLSTATE|Lock wait timeout exceeded|PDOException|Stack trace/i',$diagnostic),
        'attendance reads log only a fixed database failure classification');

    $writer->beginTransaction();
    try {
        $writer->query('SELECT id FROM attendance_policy_settings WHERE id=1 FOR UPDATE')->fetchColumn();
        $started=hrtime(true);
        $body=$submit($form);
        stab_check((hrtime(true)-$started)/1e9>=0.8 && $generic($body),'actual lock timeout receives only controlled Persian feedback');
        stab_check(release_attendance_state($observer)===$initial,'lock timeout leaves no attendance or audit state');
    } finally {
        $writer->rollBack();
    }

    $writer->exec("CREATE TRIGGER release_r1_audit_failure BEFORE INSERT ON attendance_change_log FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic private audit diagnostic'");
    try {
        stab_check($generic($submit($form)),'controlled database failure after record write hides diagnostic detail');
        stab_check(release_attendance_state($observer)===$initial,'late failure rolls back session, revision, record and audit');
    } finally {
        $writer->exec('DROP TRIGGER release_r1_audit_failure');
    }
    $diagnostic=(string)file_get_contents($log);
    stab_check(substr_count($diagnostic,'Attendance submission: database failure')===2
        && !str_contains($diagnostic,'synthetic private audit diagnostic')
        && !str_contains($diagnostic,'Lock wait timeout exceeded'),'server log records only sanitized database failure classification');

    $invalid=array_replace($form,['statuses'=>[1=>'invalid']]);
    stab_check(str_contains($submit($invalid),'وضعیت همه دانش‌آموزان باید معتبر') && release_attendance_state($observer)===$initial,
        'ordinary domain error stays meaningful and leaves all state unchanged');

    stab_check(str_contains($submit($form),'با ثبت تاریخچه تغییرات ذخیره شد'),'ordinary attendance succeeds');
    $saved=release_attendance_state($observer);
    stab_check(count($saved['attendance_sessions'])===1 && count($saved['attendance_records'])===1
        && $saved['attendance_records'][0]['status']==='present' && count($saved['attendance_change_log'])===1
        && (int)$saved['attendance_session_revisions'][0]['revision']===1,'ordinary committed attendance and audit are exact');
    $correct=array_replace($form,['_session_revision'=>'1','statuses'=>[1=>'late']]);
    stab_check(str_contains($submit($correct),'با ثبت تاریخچه تغییرات ذخیره شد'),'existing record can be corrected');
    $saved=release_attendance_state($observer);
    stab_check(count($saved['attendance_sessions'])===1 && count($saved['attendance_records'])===1
        && $saved['attendance_records'][0]['status']==='late' && count($saved['attendance_change_log'])===2
        && $saved['attendance_change_log'][1]['old_status']==='present' && $saved['attendance_change_log'][1]['new_status']==='late'
        && (int)$saved['attendance_session_revisions'][0]['revision']===2,'correction updates one record and appends exactly one audit');
    stab_check(str_contains($submit($correct),'در این فاصله حضور و غیاب') && release_attendance_state($observer)===$saved,
        'stale revision is still rejected without writes');
}

function release_r1_http(array $settings): void
{
    $root=dirname(__DIR__,2);
    $make=static fn()=>new PDO('mysql:host='.$settings['host'].';port='.$settings['port'].';charset=utf8mb4',
        $settings['user'],$settings['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $writer=$make();
    $observer=$make();
    $database=stab_database_prefix($settings,'release_r1').bin2hex(random_bytes(6));
    $temp=sys_get_temp_dir().'/release_r1_'.bin2hex(random_bytes(6));
    if (!mkdir($temp,0700)) throw new RuntimeException('Cannot create disposable HTTP fixture');
    $server=null;
    $created=false;
    try {
        $writer->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $created=true;
        foreach ([$writer,$observer] as $connection) $connection->exec("USE `$database`");
        stab_sql($writer,file_get_contents("$root/database/schema.sql"));
        echo 'Engine '.$writer->query('SELECT VERSION()')->fetchColumn().'; SQL mode '.$writer->query('SELECT @@sql_mode')->fetchColumn()."; PHP ".PHP_VERSION."\n";
        $admin=sec_user($writer,'release_admin','admin');
        $teacher=sec_user($writer,'release_teacher');
        $other=sec_user($writer,'release_other');
        $emptyTeacher=sec_user($writer,'release_empty_teacher');
        $pupil=sec_user($writer,'release_student','student');
        $emptyPupil=sec_user($writer,'release_empty','student');
        $writer->exec("INSERT INTO academic_years(id,name,is_current) VALUES(1,'Current',1),(2,'Previous',0);
          INSERT INTO majors(id,title,active) VALUES(1,'First',1),(2,'Historic',1),(3,'Inactive',0);
          INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES
          (2,1,1,1,'Same class','B'),(1,1,1,1,'Same class','A'),(3,2,3,2,'Previous','C'),(4,1,2,1,'Excluded','D'),(5,1,3,3,'Inactive','E');
          UPDATE school_classes SET active=0 WHERE id=5;
          INSERT INTO subjects(id,title,weekly_hours) VALUES(1,'Shared subject',2);
          INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id,co_teacher_user_id) VALUES
          (2,1,1,$other,$teacher),(1,1,1,$teacher,NULL),(3,2,1,$teacher,NULL),(4,3,1,$teacher,NULL),(5,4,1,$other,NULL);
          INSERT INTO students(id,student_code,first_name,last_name,class_id) VALUES(1,'000001','آزمون','همنام',1),(2,'000002','آزمون','همنام',NULL);
          INSERT INTO student_accounts(student_id,user_id,must_change_password) VALUES(1,$pupil,0),(2,$emptyPupil,0);
          INSERT INTO course_grade_adjustments(assignment_id,student_id,delta,reason,occurred_on,created_by) VALUES
          (4,1,1,'Synthetic','2026-03-01',$teacher),(4,1,1,'Synthetic duplicate relationship','2026-03-02',$teacher);
          INSERT INTO teaching_schedule (id,assignment_id,weekday,shift,period_no) VALUES(1,1,0,'morning',1);
          UPDATE attendance_policy_settings SET allow_only_scheduled_day=0 WHERE id=1;
          UPDATE panel_activation_settings SET student_enabled=1 WHERE id=1;
          INSERT INTO finance_rules(academic_year_id,code,title,amount_toman,created_by) VALUES(1,'QA','Synthetic draft',100,$admin)");

        $app="$temp/app";
        sec_copy_webroot($root,$app);
        stab_expose_downstream_schema_faults($app);
        foreach (['register.php','teacher/attendance.php','teacher/discipline.php','student/grades.php',
            'includes/discipline_page.php','includes/course_grades.php','includes/finance_ledger.php',
            'includes/finance_installment_service.php','includes/finance_rules_service.php','admin/finance_rules.php',
            'admin/finance_reports.php'] as $path) {
            if (!is_dir(dirname("$app/$path"))) mkdir(dirname("$app/$path"),0700,true);
            if (!copy(stab_authorized_source($root,$path),"$app/$path")) throw new RuntimeException('Cannot copy test route');
        }
        stab_webroot_config($settings,$temp,$database,'');
        $config=require "$app/config/config.php";
        $config+=['limosms_otp_id'=>1];
        $config['registration_otp_pepper']=str_repeat('x',32);
        $config['limosms_api_key']='synthetic-not-an-api-key';
        file_put_contents("$app/config/config.php",'<?php return '.var_export($config,true).';');
        // Shorten the database timeout only in the isolated webroot. The production handler is copied verbatim.
        $bootstrap=file_get_contents("$app/includes/app.php");
        $needle='    // Use the same Iran local clock';
        if (substr_count($bootstrap,$needle)!==1) throw new RuntimeException('Cannot configure disposable lock timeout');
        file_put_contents("$app/includes/app.php",str_replace($needle,"    \$pdo->exec('SET SESSION innodb_lock_wait_timeout=1, SESSION lock_wait_timeout=1');\n".$needle,$bootstrap));
        $router="$temp/router.php";
        file_put_contents($router,'<?php $_SERVER["HTTPS"]="on"; if (isset($_GET["show_fixture_errors"])) ini_set("display_errors","1"); return false;');
        $socket=stream_socket_server('tcp://127.0.0.1:0');
        $address=stream_socket_get_name($socket,false);
        fclose($socket);
        $log="$temp/server.log";
        $server=proc_open([PHP_BINARY,'-d',"session.save_path=$temp/sessions",'-d','display_errors=0','-S',$address,'-t',$app,$router],
          [0=>['file','/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes);
        if (!is_resource($server)) throw new RuntimeException('Cannot launch disposable web server');
        for($i=0;$i<80;$i++) {
            $probe=@stream_socket_client("tcp://$address",$code,$error,0.1);
            if ($probe!==false) { fclose($probe); break; }
            usleep(30000);
        }

        $anonymous=new SecHttp($address);
        [$status,$body]=$anonymous->request('/register.php');
        stab_check($status===200 && release_options($body,'grade_id')===[1,2] && release_options($body,'major_id')===[1],
            'registration excludes historical and inactive relationships and deduplicates current choices');
        $writer->exec('UPDATE academic_years SET is_current=0 WHERE id=1');
        [$status,$body]=$anonymous->request('/register.php');
        stab_check($status===200 && release_options($body,'grade_id')===[] && release_options($body,'major_id')===[],
            'registration permits empty current choices');
        $writer->exec('UPDATE academic_years SET is_current=1 WHERE id=1');

        $clients=[];
        foreach (['teacher','empty_teacher','student','empty','admin'] as $role) {
            $clients[$role]=new SecHttp($address);
            stab_check($clients[$role]->login('release_'.$role,'OldSynthetic42!'),'authenticated fixture '.$role);
        }
        $student=$clients['student'];
        [$status,$body]=$student->request('/student/grades.php');
        stab_check($status===200 && release_options($body,'assignment_id')===[1,2,4],
            'student grades are unique, current first with stable ties, and include only owned historical evidence');
        stab_check($student->request('/student/grades.php?assignment_id=3')[0]===403
            && $student->request('/student/grades.php?assignment_id=4')[0]===200,
            'student only sees assigned or personally recorded courses');
        [$status,$body]=$clients['empty']->request('/student/grades.php');
        stab_check($status===200 && release_options($body,'assignment_id')===[] && $clients['empty']->request('/student/grades.php?assignment_id=4')[0]===403,
            'same-name student has no access to the first student’s history');
        $teacher=$clients['teacher'];
        [$status,$body]=$teacher->request('/teacher/discipline.php');
        stab_check($status===200 && release_options($body,'class_id')===[1,2],
            'discipline choices are unique and stably ordered across same-name classes and duplicate assignment relationships');
        [$status,$body]=$clients['empty_teacher']->request('/teacher/discipline.php');
        stab_check($status===200 && release_options($body,'class_id')===[]
            && $teacher->request('/teacher/discipline.php?class_id=3')[0]===403
            && $teacher->request('/teacher/discipline.php?class_id=4')[0]===403,
            'discipline protects empty, historical and unauthorized scopes');

        foreach (['/admin/finance_rules.php?id=1'=>['rule-academic-year-id','rule-code','rule-title','rule-amount-toman',
            'rule-installment-count','rule-due-dates','rule-grade-id','rule-major-id','rule-class-id'],
            '/admin/finance_reports.php'=>['report-year-id','report-as-of']] as $route=>$ids) {
            [$status,$body]=$clients['admin']->request($route);
            $valid=$status===200;
            foreach ($ids as $id) $valid=$valid && substr_count($body,' id="'.$id.'"')===1 && substr_count($body,'<label for="'.$id.'"')===1;
            stab_check($valid,'rendered financial labels target each unique control on '.$route);
        }
        $attendanceRoute='/teacher/attendance.php?assignment_id=1&schedule_id=1';
        stab_check($clients['empty_teacher']->request($attendanceRoute)[0]===404,
            'attendance retains 404 for teachers outside the assignment');
        stab_check($teacher->request('/teacher/attendance.php?assignment_id=999&schedule_id=1')[0]===404
            && $teacher->request('/teacher/attendance.php?assignment_id=1&schedule_id=999')[0]===404,
            'attendance retains 404 for missing assignments and incompatible slots');
        release_attendance_checks($writer,$observer,$teacher,$log);
    } finally {
        if (is_resource($server)) { proc_terminate($server); proc_close($server); }
        if ($writer->inTransaction()) $writer->rollBack();
        if ($created) $writer->exec("DROP DATABASE `$database`");
        stab_remove_tree($temp);
    }
}

$config=getenv('STAB001_TEST_CONFIG');
if (!$config || !is_file($config)) throw new RuntimeException('Disposable test configuration required');
$settings=require $config;
if (($settings['disposable']??false)!==true || ($settings['host']??null)!=='127.0.0.1') {
    throw new RuntimeException('A loopback disposable database is required');
}
release_r1_http($settings);
