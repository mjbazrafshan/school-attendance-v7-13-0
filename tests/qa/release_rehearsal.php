<?php
/** Executes only on validated package copies with a disposable launcher environment. */
declare(strict_types=1);

define('SEC001_HELPERS_ONLY', true);
require __DIR__ . '/../sec001_personnel.php';
require __DIR__ . '/../../tools/qa/process.php';
require __DIR__ . '/../../tools/qa/environment.php';

function rel_with_server(string $app, string $work, callable $checks, ?string $prepend = null): void
{
    $router = $work . '/router.php';
    file_put_contents($router, '<?php if (!isset($_GET["plaintext_test"])) $_SERVER["HTTPS"]="on"; return false;');
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    if ($socket === false) throw new RuntimeException('Cannot reserve a synthetic HTTP listener');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $sessions = $work . '/session-' . bin2hex(random_bytes(5));
    if (!mkdir($sessions, 0700)) throw new RuntimeException('Cannot create private session directory');
    $startup = [PHP_BINARY, '-d', "session.save_path=$sessions", '-d', 'display_errors=1'];
    if ($prepend !== null) array_push($startup, '-d', "auto_prepend_file=$prepend");
    $server = proc_open([...$startup,
        '-S', $address, '-t', $app, $router], [
        0 => ['file', '/dev/null', 'r'], 1 => ['file', "$sessions/server.log", 'a'],
        2 => ['file', "$sessions/server.log", 'a'],
    ], $pipes);
    if (!is_resource($server)) throw new RuntimeException('Cannot start the synthetic application');
    try {
        for ($i = 0; $i < 100; $i++) {
            $probe = @stream_socket_client("tcp://$address", $errno, $error, 0.1);
            if ($probe !== false) {
                fclose($probe);
                $checks(new SecHttp($address), $address);
                return;
            }
            usleep(50000);
        }
        throw new RuntimeException('Synthetic application did not become ready');
    } finally {
        proc_terminate($server);
        proc_close($server);
        stab_remove_tree($sessions);
    }
}

function rel_config(string $app, array $settings, string $db, string $key): void
{
    $cfg = [
        'db_host' => '127.0.0.1;port=' . $settings['port'], 'db_name' => $db,
        'db_user' => $settings['user'], 'db_pass' => $settings['password'],
        'base_url' => '', 'setup_key' => $key, 'registration_enabled' => false, 'limosms_api_key' => '',
    ];
    $file = "$app/config/config.php";
    $stream = fopen($file, 'xb');
    if ($stream === false) throw new RuntimeException('Refusing to overwrite configuration');
    $data = '<?php return ' . var_export($cfg, true) . ';';
    $written = fwrite($stream, $data);
    fclose($stream);
    if ($written !== strlen($data) || !chmod($file, 0600)) throw new RuntimeException('Cannot write private configuration');
}

function rel_expect_page(SecHttp $http, string $route, string $text = ''): void
{
    [$status, $html] = $http->request($route);
    stab_check($status === 200 && str_contains($html, $text), 'HTTP response and expected content ' . $route);
}

function rel_check_installed_version(SecHttp $http, string $version): void
{
    [$status, $html] = $http->request('/index.php');
    stab_check($status === 200 && str_contains($html, 'نسخه ' . $version), 'installed runtime displays APP_VERSION ' . $version);
}

function rel_check_historical_attendance(PDO $pdo, string $app, string $work, string $password): void
{
    $r35=is_file($app.'/includes/attendance_history_access.php');
    $day = new DateTimeImmutable($r35?'2025-10-04':'-7 days', new DateTimeZone('Asia/Tehran'));
    if ($day->format('w') === '5') $day = $day->modify('-1 day');
    $lesson = $day->format('Y-m-d');
    $start = $day->modify('-9 days')->format('Y-m-d');
    $weekday = ((int)$day->format('w') + 1) % 7;
    $finance = static fn() => array_filter(rel_rows($pdo), static fn($table) => str_starts_with($table, 'finance_'), ARRAY_FILTER_USE_KEY);
    $beforeFinance = $finance();
    rel_with_server($app, $work, function (SecHttp $admin, string $address) use ($pdo, $password, $lesson, $start, $weekday, $app, $r35): void {
        $teacher = new SecHttp($address);
        stab_check($admin->login('rel_admin', $password) && $teacher->login('rel_teacher', $password),
            'administrator and teacher authenticate on the activated UPDATE');
        $financeRoute = '/admin/finance_reports.php?format=csv';
        [$financeStatus, $beforeBalance] = $admin->request($financeRoute);
        stab_check($financeStatus === 200 && str_contains($beforeBalance, '123456'), 'financial balance is visible before retrospective attendance');
        $year = '/admin/academic_years.php';
        if (!$r35) stab_check($admin->request($year, ['_csrf'=>$admin->csrf($year),'action'=>'confirm_start','id'=>1,'starts_on'=>$start])[0] === 302,
            'packaged administrator confirms the school year start');
        $confirmation = '/admin/attendance_history.php';
        $range = ['classes'=>[1], 'from'=>$start, 'last'=>$lesson];
        $form = $range + ['_csrf'=>$admin->csrf($confirmation.'?'.http_build_query($range)), 'year'=>1,
            'reviewed'=>'yes', 'kind'=>'both', 'source_type'=>'school', 'source_ref'=>'Synthetic rehearsal register', 'reason_type'=>'activation',
            'review_data'=>json_encode([1=>[
                'plan'=>[['assignment'=>'1','day'=>(string)$weekday,'shift'=>'morning','period'=>'1','co'=>'']],
                'members'=>[['student'=>'1','start'=>$start,'end'=>$lesson]],
            ]])];
        if ($r35) {
            $draft=json_decode($form['review_data'],true);
            foreach ([2,3] as $student) $draft[1]['members'][]=['student'=>(string)$student,'start'=>$start,'end'=>$lesson];
            $form['review_data']=json_encode($draft);
        }
        stab_check($admin->request($confirmation, $form)[0] === 302, 'packaged administrator confirms the historical timetable and roster');
        $slot = (int)$pdo->query('SELECT id FROM attendance_timetable_slots WHERE assignment_id=1')->fetchColumn();
        stab_check($slot > 0, 'synthetic confirmed slot exists');
        // Older ATT-001 packages have no access service. Exercise the packaged UI when present.
        if (is_file($app.'/includes/attendance_history_access.php')) {
            $access='/admin/attendance_access.php';
            $csrf=$admin->csrf($access);
            $actor=(int)$pdo->query("SELECT id FROM users WHERE username='rel_teacher'")->fetchColumn();
            [$status,$preview]=$admin->request($access,['_csrf'=>$csrf,'step'=>'preview','complete'=>'yes','year'=>1,
                'classes'=>[1],'subjects'=>[1],'teachers'=>[$actor],'operation'=>'add','duration'=>'open','from'=>$lesson,'last'=>$lesson]);
            stab_check($status===200 && preg_match('/name="ticket" value="([a-f0-9]{48})"/',$preview,$ticket)
                && $admin->request($access,['_csrf'=>$csrf,'step'=>'apply','ticket'=>$ticket[1]])[0]===302,
                'packaged administrator grants historical entry for the selected lesson');
        }
        $route = "/teacher/attendance.php?confirmed_slot=$slot&date=$lesson";
        rel_expect_page($teacher, $route, 'statuses[1]');
        $form = ['_csrf'=>$teacher->csrf($route), '_attendance_date'=>$lesson, '_session_revision'=>'0', 'statuses'=>[1=>'present']];
        if ($r35) $form['statuses']+=[2=>'present',3=>'absent'];
        stab_check($teacher->request($route, $form)[0] === 302, 'teacher enters packaged historical attendance');
        $form['_session_revision'] = '1';
        $form['statuses'][1] = 'late';
        stab_check($teacher->request($route, $form)[0] === 302
            && $pdo->query("SELECT r.status FROM attendance_records r JOIN attendance_sessions s ON s.id=r.session_id
                WHERE s.confirmed_slot_id=$slot AND r.student_id=1")->fetchColumn() === 'late',
            'teacher corrects the actual historical session');
        $filters = http_build_query(['class_id'=>1, 'subject_id'=>1, 'period_no'=>1, 'date_from'=>$lesson, 'date_to'=>$lesson]);
        rel_expect_page($admin, '/admin/reports.php?'.$filters, 'REL Synthetic Subject');
        [$code, $csv] = $admin->request('/admin/export_report.php?view=daily&'.$filters);
        stab_check($code === 200 && str_contains($csv, 'REL Synthetic Subject') && substr_count(trim($csv), "\n") === ($r35?3:1),
            'packaged detailed report and CSV identify the filtered historical session');
        stab_check(array_slice($admin->request($financeRoute), 0, 2) === [200, $beforeBalance],
            'exported financial balances are unchanged by historical entry and correction');
        if ($r35) {
            rel_r35_today($pdo,$teacher,$slot);
            $co=new SecHttp($address);
            stab_check($co->login('faculty1',$password),'transferred co-teacher authenticates');
            $old='/teacher/attendance.php?confirmed_slot=20&date=2025-09-27';
            $marks=array_fill_keys(range(200,229),'present');
            $marks[200]='late';
            $post=['_csrf'=>$co->csrf($old),'_session_revision'=>'2','_attendance_date'=>'2025-09-27','statuses'=>$marks];
            stab_check($co->request($old,$post)[0]===302 && (int)$pdo->query("SELECT COUNT(*) FROM attendance_change_log l
                JOIN attendance_history_access_policies p ON l.history_policy_id=p.id
                WHERE p.origin='legacy_checkpoint' AND l.history_slot_id=20 AND l.session_id=20 AND l.session_revision=3
                    AND l.changed_by=101 AND l.student_id=200 AND l.new_status='late'")->fetchColumn()===1,
                'transferred co-teacher corrects the original session under the migrated policy');
        }
    });
    stab_check($finance() === $beforeFinance, 'persisted financial data are unchanged by historical entry and correction');
}

function rel_check_extracted_php(string $full): void
{
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS)) as $entry) {
        if ($entry->getExtension() !== 'php') continue;
        $check = proc_open([PHP_BINARY, '-l', $entry->getPathname()], [
            0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => STDERR,
        ], $pipes);
        if (!is_resource($check) || proc_close($check) !== 0) throw new RuntimeException('Packaged PHP lint failed');
    }
    stab_check(true, 'all extracted FULL PHP files pass syntax checks');
    $code = 'require $argv[1]."/includes/import_helpers.php";
        $r=read_xlsx_rows($argv[1]."/templates/personnel_comprehensive_v7_6.xlsx");
        exit(count($r)===1 && count($r[0])===12 && $r[0][0]==="username" && $r[0][11]==="active" ? 0 : 1);';
    $check = proc_open([PHP_BINARY, '-r', $code, $full], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes);
    stab_check(is_resource($check) && proc_close($check) === 0, 'packaged XLSX works with the packaged importer');
}

function rel_seed(PDO $pdo, string $password, string $date): void
{
    $admin = sec_user($pdo, 'rel_admin', 'admin', 1, $password);
    $teacher = sec_user($pdo, 'rel_teacher', 'teacher', 1, $password);
    foreach ([
        "UPDATE users SET first_name='REL Teacher' WHERE id=$teacher",
        "UPDATE school_settings SET school_name='REL Synthetic School' WHERE id=1",
        "INSERT INTO academic_years(id,name,is_current) VALUES(1,'REL Synthetic Year',1)",
        "INSERT INTO majors(id,title) VALUES(1,'REL Synthetic Program')",
        "INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES(1,1,1,1,'REL Class A','REL-A')",
        "INSERT INTO subjects(id,title,weekly_hours) VALUES(1,'REL Synthetic Subject',2)",
        "INSERT INTO students(id,student_code,first_name,last_name,class_id) VALUES(1,'0007','REL Student','Fixture',1)",
        "INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES(1,1,1,$teacher)",
        "INSERT INTO personnel_profiles(user_id,position_id,personnel_code) VALUES($teacher,1,'REL-PERSONNEL')",
        "INSERT INTO personnel_attendance(user_id,attendance_date,status,recorded_by) VALUES($teacher,'$date','present',$admin)",
        "INSERT INTO attendance_sessions(id,assignment_id,session_date,created_by) VALUES(1,1,'$date',$teacher)",
        "INSERT INTO attendance_records(session_id,student_id,status,marked_by) VALUES(1,1,'present',$teacher)",
        "INSERT INTO finance_rules(id,academic_year_id,code,title,amount_toman,state,created_by) VALUES(1,1,'REL-FEE','REL Synthetic Fee',123456,'published',$admin)",
        "INSERT INTO finance_student_charges(id,rule_id,student_id,academic_year_id,class_id_snapshot,title_snapshot,amount_toman,created_by)
            VALUES(1,1,1,1,1,'REL Synthetic Fee',123456,$admin)",
        "INSERT INTO finance_installments(charge_id,installment_no,due_date,amount_toman) VALUES(1,1,'$date',123456)",
    ] as $query) $pdo->exec($query);

    $addStudent = $pdo->prepare(
        'INSERT INTO students (id,student_code,first_name,last_name,class_id) VALUES (?,?,?,?,1)'
    );
    $linkAccount = $pdo->prepare(
        'INSERT INTO student_accounts (student_id,user_id,auth_version,must_change_password,provisioned_by)
            VALUES (?,?,?,?,?)'
    );
    $addStudent->execute([2, '0008', 'REL Forced', 'Fixture']);
    $addStudent->execute([3, '0009', 'REL Inactive', 'Fixture']);
    $student = sec_user($pdo, 'rel_student', 'student', 1, $password);
    $forced = sec_user($pdo, 'rel_student_forced', 'student', 1, $password);
    $inactive = sec_user($pdo, 'rel_student_inactive', 'student', 0, $password);
    $linkAccount->execute([1, $student, 7, 0, $admin]);
    $linkAccount->execute([2, $forced, 11, 1, $admin]);
    $linkAccount->execute([3, $inactive, 13, 0, $admin]);
}

function rel_student_accounts(PDO $pdo): array
{
    return $pdo->query("SELECT u.id, u.username, u.role, u.password_hash, u.active,
        sa.student_id, sa.auth_version, sa.must_change_password
        FROM users u LEFT JOIN student_accounts sa ON sa.user_id=u.id
        WHERE u.role='student' ORDER BY u.id")->fetchAll(PDO::FETCH_ASSOC);
}

function rel_check_student_portal(string $app, string $work, string $password): void
{
    rel_with_server($app, $work, function (SecHttp $http) use ($password): void {
        stab_check($http->login('rel_student', $password), 'student authenticates with the original password');
        rel_expect_page($http, '/student/index.php', 'REL Student');
        rel_expect_page($http, '/student/grades.php', 'REL Synthetic Subject');

        $http->cookie = '';
        stab_check($http->login('rel_student_forced', $password), 'forced-change student authenticates with the original password');
        [$status, , $headers] = $http->request('/student/index.php');
        stab_check($status === 302 && str_contains($headers, 'student/password.php'),
            'forced-change student is redirected away from the dashboard');
        rel_expect_page($http, '/student/password.php', 'تغییر رمز');

        $http->cookie = '';
        stab_check(!$http->login('rel_student_inactive', $password), 'inactive student account cannot sign in');
    });
}

function rel_rows(PDO $pdo): array
{
    $data = [];
    foreach (['school_settings', 'academic_years', 'school_classes', 'students', 'users', 'student_accounts', 'personnel_profiles',
        'personnel_attendance', 'attendance_sessions', 'attendance_records', 'finance_rules',
        'finance_student_charges', 'finance_installments', 'finance_settings', 'finance_audit_events'] as $table) {
        $data[$table] = $pdo->query("SELECT * FROM `$table` ORDER BY 1")->fetchAll(PDO::FETCH_ASSOC);
    }
    return $data;
}

function rel_hashes(string $root): array
{
    $hashes = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isLink() || !$file->isFile()) throw new RuntimeException('Unexpected rehearsal entry');
        $hashes[substr($file->getPathname(), strlen($root) + 1)] = hash_file('sha256', $file->getPathname());
    }
    ksort($hashes);
    return $hashes;
}

function rel_operator(string $work,string $action,string $app,?string $checkpoint=null): int
{
    $cli=is_file("$work/migration/att_r35_migrate.php")?'att_r35_migrate.php':'att001_migrate.php';
    $command = [PHP_BINARY,"$work/migration/$cli",$action,$app];
    if (isset($GLOBALS['relOwner'])) {
        $plan=$GLOBALS['relOwner'];
        $plan['authorize']=$action.':'.($GLOBALS['relPin']??'');
        file_put_contents("$work/owner.json",json_encode($plan,JSON_THROW_ON_ERROR));
        chmod("$work/owner.json",0600);
        array_splice($command,2,0,['--host',"$work/owner.json"]);
    }
    if ($checkpoint!==null) $command[]=$checkpoint;
    if (isset($GLOBALS['relOwner']) && $action==='preflight') {
        $process=proc_open($command,[0=>STDIN,1=>['pipe','w'],2=>STDERR],$pipes);
        $line=stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $code=proc_close($process);
        if ($code===0 && preg_match('/"owner_pin":"([0-9a-f]{64})"/',$line,$match)) {
            $GLOBALS['relPin']=$match[1];
            echo "PASS read-only host preflight and destination binding\n";
        }
        return $code;
    }
    $process = proc_open($command,[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot launch packaged migration.');
    return proc_close($process);
}

function rel_copy_update(string $from,string $to,array $hashes): void
{
    foreach ($hashes as $name=>$hash) {
        $path = "$to/$name";
        if (!is_dir(dirname($path))) mkdir(dirname($path),0700,true);
        if (!copy("$from/$name",$path) || !chmod($path,fileperms("$from/$name") & 0777)
            || hash_file('sha256',$path)!==$hash) throw new RuntimeException('Synthetic file install differs.');
    }
}

function rel_reject_cutover(SecHttp $http,string $phase,array $post=[]): void
{
    foreach (['/login.php','/teacher/index.php','/student/index.php','/admin/finance_reports.php',
        '/admin/export_report.php','/admin/subjects.php'] as $path) {
        [$code,$message] = $http->request($path,$path==='/admin/subjects.php' ? $post : null);
        stab_check($code===503 && $message==='سامانه در دوره نگهداری است یا وضعیت بازیابی به بررسی مسئول سامانه نیاز دارد.',
            "controlled cutover rejection $phase $path");
    }
    [$code,$message] = $http->request('/login.php',['_csrf'=>'synthetic']);
    stab_check($code===503 && $message==='سامانه در دوره نگهداری است یا وضعیت بازیابی به بررسی مسئول سامانه نیاز دارد.',
        "controlled cutover rejection $phase login POST");
}

function rel_source_schema(PDO $pdo,string $work): void
{
    for ($i=0;$i<=8;$i++) stab_sql($pdo,file_get_contents(sprintf('%s/sql/%02d.sql',$work,$i)));
}

function rel_cutover_drain(PDO $pdo, string $installed, string $work, string $password): void
{
    $ready = "$work/admitted-writer";
    $probe = "$installed/qa-drain.php";
    $target = "$work/migration/att001_admission.php";
    file_put_contents($probe, '<?php require __DIR__."/includes/app.php"; require_admin(); '
        .'touch('.var_export($ready,true).'); usleep(1200000); '
        .'$pdo->exec("INSERT INTO subjects (title,weekly_hours) VALUES (\'Committed before checkpoint\',2)"); echo "committed";');
    try {
        rel_with_server($installed,$work,function (SecHttp $http,string $address) use ($pdo,$installed,$work,$ready,$password): void {
            stab_check($http->login('rel_admin',$password),'packaged compatibility entry admits original authenticated runtime');
            $form = ['_csrf'=>$http->csrf('/admin/subjects.php'),'action'=>'save','title'=>'Rejected cutover write',
                'grade_id'=>1,'subject_type'=>'general','weekly_hours'=>2];
            $socket = stream_socket_client('tcp://'.$address,$errno,$message,2);
            if ($socket===false) throw new RuntimeException('Cannot start the asynchronous admitted writer.');
            stream_set_timeout($socket,5);
            try {
                fwrite($socket,"GET /qa-drain.php HTTP/1.1\r\nHost: $address\r\nCookie: {$http->cookie}\r\nConnection: close\r\n\r\n");
                for ($i=0;$i<100 && !is_file($ready);$i++) usleep(10000);
                stab_check(is_file($ready),'authenticated asynchronous writer took the shared lock');
                stab_check(rel_operator($work,'begin',$installed)===0,'persistent maintenance drains the admitted writer');
                stab_check(str_ends_with(stream_get_contents($socket),'committed')
                    && (int)$pdo->query("SELECT COUNT(*) FROM subjects WHERE title='Committed before checkpoint'")->fetchColumn()===1,
                    'existing admitted request committed before begin returned');
                $marker = "$work/school-recovery-".substr(hash('sha256',$installed),0,32).'/maintenance';
                stab_check(touch($marker,time()-36000),'synthetic marker ages beyond the old timeout');
                $lock = new RecoveryMaintenance($installed,$work,$installed);
                try {
                    $lock->holdUpgrade();
                    rel_reject_cutover($http,'held shared maintenance on original runtime',$form);
                } finally {
                    unset($lock);
                }
                stab_check((int)$pdo->query("SELECT COUNT(*) FROM subjects WHERE title='Rejected cutover write'")->fetchColumn()===0,
                    'independent connection confirms authenticated rejected POST changed no records');
            } finally {
                fclose($socket);
            }
        },$target);
    } finally {
        unlink($probe);
    }
}

function rel_rehearse_migration(PDO $pdo, string $db, string $work, array $freshDefinitions, string $password): string
{
    require_once "$work/migration/att001_migrate.php";
    if (!function_exists('transfer_snapshot')) require_once "$work/full/includes/data_transfer.php";
    $meta = json_decode(file_get_contents("$work/migration/att001-schema.json"),true,512,JSON_THROW_ON_ERROR);
    $steps = att001_migration_steps(file_get_contents("$work/migration/upgrade_att001.sql"));
    $installed = "$work/installed";
    $shadow = "$work/admission-probe";
    rel_copy_update($installed,$shadow,rel_hashes($installed));
    rel_copy_update("$work/update",$shadow,rel_hashes("$work/update"));
    rel_with_server($shadow,$work,fn(SecHttp $http)=>rel_reject_cutover($http,'source schema'));
    $first = "$work/recovery-point";
    mkdir($first,0700);
    stab_check(rel_operator($work,'checkpoint',$installed,$first)!==0,'checkpoint rejects missing maintenance evidence');
    rel_cutover_drain($pdo,$installed,$work,$password);
    $businessBefore = rel_rows($pdo);
    $subjects = $pdo->query('SELECT * FROM subjects ORDER BY id')->fetchAll();
    $originalFiles = rel_hashes($installed);
    stab_check(rel_operator($work,'checkpoint',$installed,$first)===0,'persistent maintenance before combined checkpoint');
    $pdo->exec($steps[0]);
    $pdo->exec($steps[1]);
    stab_check(att001_schema_digest($pdo)===$meta['schema_sha256'][2],'intentional interrupted migration leaves a recognized prefix');
    rel_with_server($shadow,$work,fn(SecHttp $http)=>rel_reject_cutover($http,'partial schema'));
    $pdo->exec('ALTER TABLE academic_years ADD COLUMN incompatible_probe INT NULL');
    rel_with_server($shadow,$work,fn(SecHttp $http)=>rel_reject_cutover($http,'unknown schema'));
    stab_check(rel_operator($work,'apply',$installed,$first)!==0,'migration rejects unknown partial schema');
    copy("$work/update/teacher/index.php","$installed/teacher/index.php");
    stab_check(rel_hashes($installed)!==$originalFiles,'interrupted UPDATE modifies only part of the installed runtime');
    rel_with_server($installed,$work,fn(SecHttp $http)=>rel_reject_cutover($http,'interrupted UPDATE'),
        "$work/migration/att001_admission.php");
    stab_check($pdo->query('SELECT * FROM subjects ORDER BY id')->fetchAll()===$subjects,'rejected writes create no records');
    $pdo->exec("DROP DATABASE `$db`");
    $pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$db`");
    rel_source_schema($pdo,$work);
    rename($installed,"$work/interrupted-files");
    mkdir($installed,0700);
    $archive = new ZipArchive();
    if ($archive->open("$first/files.zip")!==true || !$archive->extractTo($installed)) throw new RuntimeException('Unable to restore private checkpoint files.');
    $archive->close();
    chmod("$installed/config/config.php",0600);
    stab_check(rel_operator($work,'recover',$installed,$first)===0 && rel_hashes($installed)===$originalFiles
        && rel_rows($pdo)===$businessBefore
        && $pdo->query('SELECT * FROM subjects ORDER BY id')->fetchAll()===$subjects,
        'actual rollback restores original schema, files, business data and the pre-checkpoint committed write');

    $second = "$work/final-checkpoint";
    mkdir($second,0700);
    stab_check(rel_operator($work,'begin',$installed)===0
        && rel_operator($work,'checkpoint',$installed,$second)===0,'second checkpoint is bound to the new maintenance window');
    stab_check(rel_operator($work,'activate',$installed,$first)!==0,'old checkpoint cannot activate a new maintenance window');
    $pdo->exec($steps[0]);
    $pdo->exec($steps[1]);
    stab_check(rel_operator($work,'apply',$installed,$second)===0,'packaged CLI resumes the recognized prefix');
    stab_check(stab_definitions($pdo)===$freshDefinitions,'migrated historical schema exactly matches packaged FULL');
    stab_check(rel_operator($work,'activate',$installed,$second)!==0,'DDL alone cannot activate the old runtime');
    $private = "$work/school-recovery-".substr(hash('sha256',$installed),0,32).'/maintenance';
    stab_check(is_file($private),'maintenance marker survives the separate migration and failed activation processes');
    $marker = file_get_contents($private);
    file_put_contents($private,'invalid');
    rel_with_server($installed,$work,fn(SecHttp $http)=>rel_reject_cutover($http,'invalid maintenance evidence'),
        "$work/migration/att001_admission.php");
    stab_check(rel_operator($work,'activate',$installed,$second)!==0,'activation rejects invalid maintenance evidence');
    file_put_contents($private,$marker);
    $after = rel_rows($pdo);
    foreach ($businessBefore as $table=>$rows) {
        stab_check(count($rows)===count($after[$table]) && $rows===array_map(
            static fn(array $row)=>array_intersect_key($row,$rows[0] ?? []),$after[$table]),'migration preserves prior columns in '.$table);
    }
    $proof = json_decode(file_get_contents("$second/checkpoint.json"),true,512,JSON_THROW_ON_ERROR);
    $snapshot = transfer_decrypt(file_get_contents("$second/database.backup"),$proof['backup_password']);
    stab_reject(fn()=>transfer_validate_snapshot($pdo,$snapshot),'pre-migration backup is incompatible with the new schema');
    transfer_validate_snapshot($pdo,transfer_snapshot($pdo));
    return $second;
}

if (PHP_SAPI !== 'cli' || $argc !== 3) exit(2);
$root = dirname(__DIR__, 2);
$work = $argv[2];
if (!qa_private_directory($work, $root)) throw new RuntimeException('Rehearsal requires a private source directory');
$probeDirectory = qa_new_temp($root);
try {
    [$settings, $reason] = qa_database_preflight($argv[1], $root, $probeDirectory, static fn() => false);
} finally {
    qa_remove_temp($probeDirectory);
}
if ($settings === null) throw new RuntimeException('Disposable rehearsal database preflight failed: ' . $reason);
$pdo = new PDO('mysql:host=127.0.0.1;port=' . $settings['port'] . ';charset=utf8mb4', $settings['user'], $settings['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
]);
echo 'Engine ' . $pdo->query('SELECT VERSION()')->fetchColumn() . '; PHP ' . PHP_VERSION . "\n";

$r35=is_file("$work/migration/att_r35_migrate.php");
if ($r35) {
    require_once __DIR__.'/release_r35.php';
    require_once "$work/migration/att001_schema.php";
}
$migrationRequired = is_dir("$work/migration");
$expectedVersion = trim(file_get_contents("$work/expected-version.txt"));
$created = [];
try {
    foreach (['full', 'update'] as $phase) {
        $db = stab_database_prefix($settings, 'release') . $phase . '_' . bin2hex(random_bytes(8));
        $pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $created[] = $db;
        $pdo->exec("USE `$db`");
        $started = hrtime(true);
        $password = bin2hex(random_bytes(16));
        if ($phase === 'full') {
            $full = "$work/full";
            rel_check_extracted_php($full);
            $sql = file_get_contents("$full/database/schema.sql");
            stab_sql($pdo, $sql);
            $freshDefinitions = stab_definitions($pdo);
            if ($r35) stab_check(att001_schema_digest($pdo)===ATT_R31_TARGET_SCHEMA,'FULL approved R3.1 fingerprint');
            stab_check(count($freshDefinitions) === ($r35 ? 83 : ($migrationRequired ? 81 : 76)), 'packaged schema creates all expected tables');
            try {
                stab_sql($pdo, $sql);
                throw new RuntimeException('Repeated schema import unexpectedly succeeded');
            } catch (PDOException $error) {
                stab_check($error->getCode() === '42S01', 'packaged fresh schema refuses a second import');
            }

            $key = bin2hex(random_bytes(32));
            rel_config($full, $settings, $db, $key);
            rel_with_server($full, $work, function (SecHttp $http) use ($password, $key, $pdo, $full, $expectedVersion): void {
                stab_check($http->request('/create_admin.php?plaintext_test=1')[0] === 403, 'setup requires HTTPS');
                [$status, $html] = $http->request('/create_admin.php');
                stab_check($status === 200 && !str_contains($html, $key), 'setup form keeps the private key out of HTML');
                stab_check($http->request('/create_admin.php', ['_csrf' => 'invalid'])[0] === 419, 'setup rejects invalid CSRF');
                $form = ['_csrf' => $http->csrf('/create_admin.php'), 'setup_key' => 'invalid', 'username' => 'rel_admin',
                    'first_name' => 'Synthetic', 'last_name' => 'Administrator', 'password' => $password, 'password_confirm' => $password];
                stab_check($http->request('/create_admin.php', $form)[0] === 422, 'setup rejects wrong key');
                $form['setup_key'] = $key;
                stab_check($http->request('/create_admin.php', $form)[0] === 302, 'real packaged setup creates the administrator');
                stab_check($http->request('/create_admin.php')[0] === 403 && $http->request('/create_admin.php', $form)[0] === 403,
                    'setup refuses reuse by GET and POST');
                stab_check($http->login('rel_admin', $password), 'fresh packaged admin login works');
                rel_check_installed_version($http, $expectedVersion);
                rel_expect_page($http, '/admin/import.php', 'templates/personnel_comprehensive_v7_6.xlsx');
                rel_expect_page($http, '/assets/css/app.css');
                rel_expect_page($http, '/assets/fonts/vazirmatn-regular.woff2', 'wOF2');
                if (is_file("$full/admin/finance_charge_review.php")) {
                    rel_expect_page($http, '/admin/finance_settings.php', 'دومدیر');
                    rel_expect_page($http, '/admin/finance_charge_review.php', 'بررسی بدهی‌های احتمالی');
                    stab_check((int)$pdo->query('SELECT enabled FROM finance_settings WHERE id=1')->fetchColumn()===0,
                        'packaged FULL starts with dual administrators and student visibility disabled');
                }
                stab_check((int)$pdo->query('SELECT COUNT(*) FROM user_login_history')->fetchColumn() === 1, 'fresh login is audited');
            });
        } else {
            // Provision the historical staging fixture before seeding data or applying the UPDATE.
            if ($r35) stab_sql($pdo,file_get_contents("$work/sql/source.sql"));
            else for ($i = 0; $i <= 8; $i++) stab_sql($pdo, file_get_contents(sprintf('%s/sql/%02d.sql', $work, $i)));
            $checks = stab_definitions($pdo); // Read-only compatibility preflight.
            if (!$migrationRequired) {
                stab_check($checks === $freshDefinitions, 'read-only preflight matches packaged schema, indexes and constraints');
            }
            $installed = "$work/installed";
            rel_config($installed, $settings, $db, '');
            $date = (new DateTimeImmutable('now', new DateTimeZone('Asia/Tehran')))->format('Y-m-d');
            rel_seed($pdo, $password, $date);
            if ($r35) rel_r35_population($pdo,$password);
            $withFinancePolicy=$r35 || is_file("$work/update/admin/finance_charge_review.php");
            if ($withFinancePolicy) $pdo->exec('UPDATE finance_settings SET enabled=1 WHERE id=1');
            mkdir("$installed/uploads", 0700);
            file_put_contents("$installed/uploads/synthetic.txt", 'Preserve this synthetic upload.');
            file_put_contents("$installed/.htaccess", "\n# Synthetic host override\n", FILE_APPEND);
            rel_with_server($installed, $work, function (SecHttp $http) use ($password): void {
                stab_check($http->login('rel_admin', $password), 'login on the exact historical runtime before update');
                rel_expect_page($http, '/index.php', 'REL Synthetic School');
            });
            rel_check_student_portal($installed, $work, $password);

            if (is_file("$work/update/includes/recovery_maintenance.php")) {
                require_once __DIR__ . '/ops002_failed_update.php';
                ops_failed_update($pdo, $installed, $work, $password);
            }

            if ($migrationRequired) {
                $activation = $r35 ? rel_r35_upgrade($pdo,$db,$work,$freshDefinitions,$password) : rel_rehearse_migration($pdo,$db,$work,$freshDefinitions,$password);
                $checks = stab_definitions($pdo);
            }
            $beforeRows = rel_rows($pdo);
            $beforeStudentAccounts = rel_student_accounts($pdo);
            stab_check(count($beforeStudentAccounts) === 3 &&
                array_column($beforeStudentAccounts, 'student_id') === [1, 2, 3] &&
                array_column($beforeStudentAccounts, 'auth_version') === [7, 11, 13] &&
                array_column($beforeStudentAccounts, 'must_change_password') === [0, 1, 0] &&
                array_column($beforeStudentAccounts, 'active') === [1, 1, 0],
                'historical student fixtures have distinct relationships, generations and account states');
            $beforeFiles = rel_hashes($installed);
            $updates = rel_hashes("$work/update");
            foreach ($updates as $name => $hash) {
                if ($r35 && str_starts_with($name,'docs/')) continue;
                if (in_array($name, ['PACKAGE-MANIFEST.json', 'RELEASE-METADATA.json', 'TEST-BUILD.txt', 'RELEASE-CANDIDATE.txt'], true)) continue;
                if (str_ends_with($name, '.sql') || in_array($name, ['create_admin.php', 'config/config.php'], true)) {
                    throw new RuntimeException('Unexpected UPDATE member');
                }
                $destination = "$installed/$name";
                if (!is_dir(dirname($destination))) mkdir(dirname($destination), 0700, true);
                if (!copy("$work/update/$name", $destination) || hash_file('sha256', $destination) !== $hash) {
                    throw new RuntimeException('Failed to apply a verified UPDATE member');
                }
            }
            $afterFiles = rel_hashes($installed);
            foreach (array_diff_key($beforeFiles, $updates) as $name => $hash) {
                if (($afterFiles[$name] ?? null) !== $hash) throw new RuntimeException('Untouched file or operational data changed');
            }
            foreach (json_decode(file_get_contents("$work/runtime.json"), true, 512, JSON_THROW_ON_ERROR) as $name) {
                if (($afterFiles[$name] ?? null) !== hash_file('sha256', "$work/full/$name")) {
                    throw new RuntimeException('Updated runtime differs at ' . $name);
                }
            }
            stab_check(true, 'complete target runtime matches FULL while configuration, upload and host rules are preserved');
            stab_check(!is_file("$installed/create_admin.php") && !is_file("$installed/database/schema.sql"),
                'UPDATE did not deploy installer or fresh schema');
            stab_check(rel_student_accounts($pdo) === $beforeStudentAccounts,
                'student identity, relationship, password hash, activation, generation and forced-change state survive UPDATE');
            stab_check(rel_rows($pdo) === $beforeRows && stab_definitions($pdo) === $checks,
                'exact business records and database structure survive UPDATE with no SQL replay');

            if ($migrationRequired) {
                rel_with_server($installed,$work,fn(SecHttp $http)=>rel_reject_cutover($http,'target schema awaiting activation'));
                if ($r35) rel_r35_verify($pdo,$installed,$work,$activation);
                stab_check(rel_operator($work,'activate',$installed,$activation)===0,'verified target runtime and schema explicitly reopen admission');
            }

            rel_with_server($installed, $work, function (SecHttp $http) use ($password, $date, $withFinancePolicy, $expectedVersion): void {
                stab_check($http->login('rel_admin', $password), 'existing administrator login survives upgrade');
                rel_expect_page($http, '/index.php', 'REL Synthetic School');
                rel_check_installed_version($http, $expectedVersion);
                rel_expect_page($http, '/admin/teachers.php', 'rel_teacher');
                rel_expect_page($http, '/admin/personnel_attendance.php?date=' . $date, 'REL Teacher');
                rel_expect_page($http, '/admin/reports.php', 'REL Class A');
                rel_expect_page($http, '/admin/finance_reports.php', '0007');
                if ($withFinancePolicy) {
                    rel_expect_page($http, '/admin/finance_settings.php', 'دومدیر');
                    rel_expect_page($http, '/admin/finance_charge_review.php?year_id=1', 'تعرفه قبلاً اعمال شده');
                }
                [$status, $csv, $headers] = $http->request('/admin/finance_reports.php?format=csv');
                stab_check($status === 200 && str_contains($headers, 'text/csv') &&
                    str_contains($csv, '0007') && str_contains($csv, '123456'), 'SEC-002 financial CSV preserves identifier and amount');
            });
            rel_check_student_portal($installed, $work, $password);
            if ($withFinancePolicy) stab_check((int)$pdo->query('SELECT enabled FROM finance_settings WHERE id=1')->fetchColumn()===1, 'packaged UPDATE preserves enabled finance visibility');
            stab_check(rel_rows($pdo) === $beforeRows, 'school, student, personnel, attendance and financial data remain intact after HTTP checks');
            if ($migrationRequired) rel_check_historical_attendance($pdo, $installed, $work, $password);
        }
        printf("PASS %s rehearsal in %.2f seconds\n", strtoupper($phase), (hrtime(true) - $started) / 1e9);
    }
} finally {
    foreach ($created as $db) $pdo->exec("DROP DATABASE `$db`");
}
