<?php
/** SEC-002 HTTP regression using the disposable QA-001 database and an allowlisted webroot. */
declare(strict_types=1);

define('SEC001_HELPERS_ONLY', true);
require __DIR__.'/sec001_personnel.php';

function export_http_csv(string $bytes): array
{
    $stream=fopen('php://memory','w+b');
    try {
        fwrite($stream,$bytes);
        rewind($stream);
        stab_check(fread($stream,3)==="\xEF\xBB\xBF",'download has UTF-8 BOM');
        $rows=[];
        while (($row=fgetcsv($stream,0,',','"',''))!==false) $rows[]=$row;
        return $rows;
    } finally {
        fclose($stream);
    }
}

function export_http_clean(string $root): bool
{
    $entries=array_values(array_diff(scandir($root),['.','..']));
    return $entries===['unrelated'] && file_get_contents($root.'/unrelated')==='keep';
}

final class Sec002ExportRejection extends RuntimeException {}
final class Sec002StorageBlocked extends RuntimeException {}

function export_http_check_rejection(array $response, string $exportRoot, string $testCase, int $elapsedNs,
    string $downloadMarker = 'Content-Disposition:'): void
{
    [$status, $body, $headers] = $response;
    $expectedMessage = str_contains($body, 'ستون مجاز نیست');
    $unexpectedDownload = $downloadMarker === 'application/zip'
        ? str_contains($headers, $downloadMarker) : stripos($headers, $downloadMarker) !== false;
    $listing = @scandir($exportRoot);
    $entries = $listing === false ? [] : array_values(array_diff($listing, ['.', '..']));
    $sentinel = in_array('unrelated', $entries, true) && @file_get_contents($exportRoot . '/unrelated') === 'keep';
    $otherEntries = count(array_diff($entries, ['unrelated']));
    $clean = $listing !== false && $sentinel && $otherEntries === 0;
    $failed = array_keys(array_filter([
        'http_status' => $status !== 200,
        'rejection_message' => !$expectedMessage,
        'download_header' => $unexpectedDownload,
        'temporary_resources' => !$clean,
    ]));
    if ($failed !== []) {
        throw new Sec002ExportRejection(sprintf(
            'SEC002_REJECTION case=%s failed=%s expected_status=200 actual_status=%d message_present=%d download_header_present=%d temp_readable=%d temp_other_entries=%d sentinel_intact=%d duration_ms=%d',
            $testCase, implode(',', $failed), $status, $expectedMessage, $unexpectedDownload,
            $listing !== false, $otherEntries, $sentinel, intdiv($elapsedNs, 1000000)
        ));
    }
    stab_check(true, 'server rejects direct selection of ' . $testCase);
}

function export_http_assert_rejection(SecHttp $manager, string $route, array $form, string $exportRoot,
    string $testCase, string $downloadMarker = 'Content-Disposition:'): void
{
    $started = hrtime(true);
    try {
        $response = @$manager->request($route, $form);
    } catch (RuntimeException) {
        // A transport or PHP diagnostic remains a failure. Never relay its raw output or request data.
        $response = [0, '', ''];
    }
    export_http_check_rejection($response, $exportRoot, $testCase, hrtime(true) - $started, $downloadMarker);
}

// The 12 MiB size-limit row or successful stored ZIP can coexist with its CSV.
// The additional 4 MiB covers the allowlisted webroot, filesystem blocks, sessions and the synthetic server log.
const SEC002_HTTP_TEMP_BYTES = 28 * 1024 * 1024;

function export_http_storage_preflight(string $directory, ?callable $freeSpace = null): void
{
    $measure = $freeSpace ?? 'disk_free_space';
    $available = @$measure($directory);
    if ($available === false || $available < SEC002_HTTP_TEMP_BYTES) {
        throw new Sec002StorageBlocked(sprintf(
            'SEC002_STORAGE reason=%s available_bytes=%d required_bytes=%d',
            $available === false ? 'temporary_capacity_unavailable' : 'temporary_storage_insufficient',
            $available === false ? 0 : (int)$available, SEC002_HTTP_TEMP_BYTES
        ));
    }
    $probe = $directory . '/.sec002-write-probe';
    $handle = @fopen($probe, 'xb');
    if ($handle === false) {
        throw new Sec002StorageBlocked(sprintf(
            'SEC002_STORAGE reason=temporary_not_writable available_bytes=%d required_bytes=%d',
            (int)$available, SEC002_HTTP_TEMP_BYTES
        ));
    }
    try {
        $written = @fwrite($handle, 'qa') === 2 && @fflush($handle);
    } finally {
        fclose($handle);
        $removed = @unlink($probe);
    }
    if (!$removed) throw new RuntimeException('Cannot remove SEC-002 temporary preflight probe');
    if (!$written) {
        throw new Sec002StorageBlocked(sprintf(
            'SEC002_STORAGE reason=temporary_not_writable available_bytes=%d required_bytes=%d',
            (int)$available, SEC002_HTTP_TEMP_BYTES
        ));
    }
    printf("SEC002_STORAGE available_bytes=%d required_bytes=%d writable=1\n",
        (int)$available, SEC002_HTTP_TEMP_BYTES);
}

function export_http_exit_diagnostic(Sec002ExportRejection|Sec002StorageBlocked $failure): never
{
    $control = @fopen('php://fd/3', 'wb');
    if ($control === false) {
        fwrite(STDERR, $failure->getMessage() . "\n");
    } else {
        fwrite($control, $failure->getMessage() . "\n");
        fclose($control);
    }
    exit($failure instanceof Sec002StorageBlocked ? 78 : 1);
}

function export_http_fixtures(PDO $pdo): array
{
    $admin=sec_user($pdo,'export_admin','admin');
    $delegate=sec_user($pdo,'export_delegate');
    sec_user($pdo,'export_unauthorized');
    $pdo->prepare("INSERT INTO admin_user_permissions VALUES (?,'reports',1),(?,'registration_participation',1)")
        ->execute([$delegate,$delegate]);
    $pdo->exec("INSERT INTO academic_years(id,name,is_current) VALUES (1,'سال جاری',1),(2,'سال پیشین',0)");
    $pdo->exec("INSERT INTO majors(id,title) VALUES (1,'رشته آزمایشی')");
    $pdo->exec("INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES
        (1,1,1,1,'گروه یک','0001'),(2,1,1,1,'گروه دو','0002'),(3,2,1,1,'گروه قدیمی','0003')");
    $first="\u{00A0}\x01=SEC002_TEXT";
    $last="آزمایشی, \"متن\"\nسطر دوم";
    $student=$pdo->prepare('INSERT INTO students(id,student_code,first_name,last_name,national_code,class_id) VALUES (?,?,?,?,?,?)');
    $student->execute([1,'0007',$first,$last,'0012',1]);
    $student->execute([2,'0008','Latin','Student',null,2]);
    $student->execute([3,'0009','پیشین','آزمایشی',null,3]);
    $student->execute([4,'0010','هم‌کلاس','آزمایشی',null,1]);
    $pdo->exec("INSERT INTO subjects(id,title) VALUES (1,'درس آزمایشی')");
    $pdo->exec("INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES
        (1,1,1,$delegate),(2,2,1,$delegate),(3,3,1,$delegate),(4,1,1,$admin)");
    $pdo->exec("INSERT INTO attendance_sessions(id,assignment_id,session_date,created_by) VALUES
        (1,1,'2026-01-03',$delegate),(2,2,'2026-01-03',$delegate),(3,3,'2026-01-03',$delegate),(4,4,'2026-01-05',$admin)");
    $pdo->exec("INSERT INTO attendance_records(session_id,student_id,marked_by) VALUES
        (1,1,$delegate),(2,2,$delegate),(3,3,$delegate),(4,4,$admin)");
    $pdo->exec("INSERT INTO finance_rules (id,academic_year_id,code,title,amount_toman,created_by) VALUES
        (1,1,'F1','Synthetic',9007199254740993,$admin),(2,2,'F2','Synthetic',31,$admin)");
    $pdo->exec("INSERT INTO finance_student_charges (id,rule_id,student_id,academic_year_id,title_snapshot,amount_toman,created_by) VALUES
        (1,1,1,1,'Synthetic',9007199254740993,$admin),(2,2,3,2,'Synthetic',31,$admin)");
    $pdo->exec("INSERT INTO finance_installments (charge_id,installment_no,due_date,amount_toman) VALUES
        (1,1,'2026-02-01',9007199254740993),(2,1,'2026-02-01',31)");
    $pdo->exec("INSERT INTO finance_adjustments (charge_id,amount_toman,reason,created_by,approved_by) VALUES
        (1,20,'Synthetic',$admin,$admin),(1,-7,'Synthetic reversal',$admin,$admin)");
    $pdo->prepare("INSERT INTO user_login_history(user_id,role_snapshot,login_method,user_agent) VALUES (?,'teacher','password',?)")
        ->execute([$delegate,"\u{200B}@SEC002_TEXT"]);
    return [$first,$last];
}

function export_http_selected(PDO $pdo, SecHttp $manager, string $temporary, array $fixture): void
{
    $route='/admin/data_export.php';
    $exportRoot=$temporary.'/exports';
    $detail=['student_code','first_name','last_name','national_code','id'];
    $form=[
        '_csrf'=>$manager->csrf($route), 'academic_year_id'=>1, 'class_id'=>1,
        'tables'=>['students','finance_adjustments','users'],
        'columns'=>['students'=>$detail,'finance_adjustments'=>['amount_toman'],'users'=>['username']],
        'record_ids'=>['students'=>'1,2,3'],
    ];
    stab_check(export_http_clean($exportRoot),'only unrelated files exist before ZIP request');
    [$status,$bytes,$headers]=$manager->request($route,$form);
    stab_check($status===200 && stripos($headers,'Content-Type: application/zip')!==false
        && stripos($headers,'Content-Length: '.strlen($bytes))!==false,'authorized response delivers the complete ZIP');
    $manager->request($route); // The loopback server completes the ZIP request before processing this one.
    stab_check(export_http_clean($exportRoot),'no owned temporary files after ZIP download');
    $path=$temporary.'/downloaded.zip';
    file_put_contents($path,$bytes);
    $zip=new ZipArchive();
    stab_check($zip->open($path,ZipArchive::CHECKCONS)===true,'downloaded ZIP is valid after server cleanup');
    try {
        stab_check($zip->numFiles===4,'ZIP contains exactly the selected CSVs and Persian README');
        $readme=$zip->getFromName('README_FA.txt');
        stab_check(str_contains($readme,'خروجی انتخابی سامانه') && str_contains($readme,'UTF-8'),'Persian README and identifier import instruction');
        $students=export_http_csv($zip->getFromName('students.csv'));
        stab_check($students===[$detail,['0007',"'".$fixture[0],$fixture[1],'0012','1']],
            'ZIP keeps selected columns, class/year/record filters, exact identifier text and multiline data');
        stab_check(export_http_csv($zip->getFromName('finance_adjustments.csv'))===[['amount_toman'],['20'],['-7']],
            'selective ZIP preserves positive and negative integer-toman fields');
        $accounts=export_http_csv($zip->getFromName('users.csv'));
        stab_check($accounts[0]===['username'] && count($accounts)===4,'users export includes only the selected allowed field');
    } finally {
        $zip->close();
        unlink($path);
    }
    $event=$pdo->query('SELECT event_type,actor_username,file_sha256,table_count,row_count,notes FROM data_transfer_events')->fetchAll();
    stab_check($event===[['event_type'=>'export','actor_username'=>'export_admin','file_sha256'=>hash('sha256',$bytes),
        'table_count'=>3,'row_count'=>6,'notes'=>'Selected CSV export']],'audit actor, export event, digest and counts match the download');

    $pdo->exec('CREATE TABLE sec002_columns (id INT, name VARCHAR(20), password_hash VARCHAR(30), otp_value VARCHAR(30), api_key VARCHAR(30), auth_token VARCHAR(30))');
    $pdo->exec("INSERT INTO sec002_columns VALUES (1,'synthetic','PASSWORD_MARKER','OTP_MARKER','KEY_MARKER','TOKEN_MARKER')");
    [, $page]=$manager->request($route);
    foreach (['password_hash','otp_value','api_key','auth_token'] as $field) {
        stab_check(!str_contains($page,'value="'.$field.'"'),'prohibited field absent from export selector');
        $invalid=$form;
        $invalid['tables'][]='sec002_columns';
        $invalid['columns']['sec002_columns']=['name',$field];
        export_http_assert_rejection($manager,$route,$invalid,$exportRoot,'sec002_columns.' . $field,'application/zip');
    }
    stab_check($manager->request($route.'?plaintext_test=1',$form)[0]===403,'plain HTTP export is denied');
    $withoutToken=$form;
    unset($withoutToken['_csrf']);
    foreach (['missing'=>$withoutToken,'invalid string'=>array_replace($form,['_csrf'=>'invalid']),
        'non-string'=>array_replace($form,['_csrf'=>['invalid']])] as $kind=>$request) {
        [$status,$body,$headers]=$manager->request($route,$request);
        stab_check($status===419 && $body==='درخواست معتبر نیست. صفحه را تازه‌سازی کنید و دوباره تلاش کنید.'
            && stripos($headers,'Content-Disposition:')===false && export_http_clean($exportRoot),
            $kind.' CSRF value is rejected without diagnostics');
    }

    $pdo->exec('CREATE TABLE sec002_limits (id INT PRIMARY KEY, label LONGTEXT)');
    $limit=['_csrf'=>$form['_csrf'],'tables'=>['sec002_limits'],'columns'=>['sec002_limits'=>['label']]];
    $pdo->exec("INSERT INTO sec002_limits VALUES (1,REPEAT('S',12*1024*1024))");
    foreach (['size','rows'] as $kind) {
        if ($kind==='rows') {
            $pdo->exec('DELETE FROM sec002_limits');
            $pdo->exec("INSERT INTO sec002_limits SELECT seq,'synthetic' FROM seq_1_to_150001");
        }
        stab_check(export_http_clean($exportRoot),'filesystem baseline before '.$kind.' limit rejection');
        [$status,$body,$headers]=$manager->request($route,$limit);
        stab_check($status===200 && str_contains($body,'حجم خروجی مرورگری بیش از حد مجاز است')
            && !str_contains($headers,'application/zip') && export_http_clean($exportRoot),
            $kind.' limit rejects download and removes all owned files');
    }
    $pdo->exec("CREATE TRIGGER sec002_audit_failure BEFORE INSERT ON data_transfer_events FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC_INTERNAL_EXPORT_ERROR'");
    try {
        [$status,$body,$headers]=$manager->request($route,$form);
        stab_check($status===500 && $body==='دریافت خروجی انجام نشد. دوباره تلاش کنید.'
            && !str_contains($headers,'application/zip') && export_http_clean($exportRoot),
            'failure after ZIP creation returns only the Persian message and removes all resources');
    } finally {
        $pdo->exec('DROP TRIGGER sec002_audit_failure');
    }
    stab_check($pdo->query('SELECT COUNT(*) FROM data_transfer_events')->fetchColumn()===1,'rejected exports leave the existing audit intact');
}

function export_http_reports(SecHttp $manager, SecHttp $anonymous, SecHttp $delegate, SecHttp $unauthorized, array $fixture): void
{
    $finance='/admin/finance_reports.php?format=csv&year_id=1&as_of=2026-03-01';
    $attendance='/admin/export_report.php';
    $participation='/admin/registration_participation.php?format=csv';
    $history='/admin/login_history.php?export=csv&role=teacher';
    foreach ([$finance,$attendance,$participation,$history,'/admin/data_export.php'] as $route) {
        stab_check($anonymous->request($route)[0]===302,'anonymous request requires authentication');
        stab_check($unauthorized->request($route)[0]===403,'unprivileged authenticated request rejected');
    }
    foreach ([$finance,$history,'/admin/data_export.php'] as $route) {
        stab_check($delegate->request($route)[0]===403,'delegated report rights do not grant real-admin export routes');
    }
    [$status,$body,$headers]=$manager->request($finance);
    stab_check($status===200 && str_contains($headers,'school-finance-report.csv'),'real administrator downloads financial CSV');
    $rows=export_http_csv($body);
    stab_check($rows[0]===['Student code','Name','Charges (toman)','Adjustments','Refunds','Debt','Credit','Overdue (as of 2026-03-01)'],
        'finance column order and formatted report date');
    stab_check($rows[1][1]==="'".$fixture[0].' '.$fixture[1],'finance neutralizes the untrusted name');
    stab_check($rows===[
        $rows[0],['0007',"'".$fixture[0].' '.$fixture[1],'9007199254740993','13','0','9007199254740980','0','9007199254740980'],
    ],'financial year filter, leading zeros and exact integer ledger results');

    [$status,$body]=$delegate->request($attendance.'?class_id=1&q=0007&date_to=2026-01-04');
    stab_check($status===200,'delegated administrator with reports ACL can export attendance');
    $rows=export_http_csv($body);
    stab_check($rows[0]===['تاریخ','نوبت جلسه','شیفت','کد دانش‌آموزی','نام','نام خانوادگی','کد ملی','کلاس','کد کلاس','پایه','رشته','سال تحصیلی','درس','نام دبیر','نام خانوادگی دبیر','وضعیت حضور','وضعیت فهرست جلسه'],
        'attendance report column order');
    stab_check(count($rows)===2 && array_slice($rows[1],3,4)===['0007',"'".$fixture[0],$fixture[1],'0012']
        && $rows[1][8]==='0001','attendance text, identifiers, student and class filters');
    [$status,$body]=$delegate->request($attendance);
    $rows=export_http_csv($body);
    stab_check($status===200 && count($rows)===4 && !in_array('0009',array_column($rows,3),true),'attendance remains limited to the current academic year');
    [$status,$body]=$delegate->request($attendance.'?class_id=1&date_to=2026-01-04');
    stab_check($status===200 && count(export_http_csv($body))===2,'attendance honors class and date filters independently of search');
    [$status,$body]=$delegate->request($attendance.'?q=0008');
    $rows=export_http_csv($body);
    stab_check($status===200 && count($rows)===2 && $rows[1][3]==='0008','attendance student search remains in effect');

    [$status,$body]=$delegate->request($participation);
    $rows=export_http_csv($body);
    stab_check($status===200 && count($rows)===3 && count($rows[0])===7 && $rows[0][2]==='دانش‌آموز فعال'
        && !str_contains($body,'0007') && !str_contains($body,'پیشین'),'participation report remains scoped and aggregate-only');

    [$status,$body]=$manager->request($history);
    $rows=export_http_csv($body);
    stab_check($status===200 && count($rows[0])===8 && $rows[0][7]==='مرورگر / دستگاه'
        && in_array("'\u{200B}@SEC002_TEXT",array_column($rows,7),true)
        && !in_array('export_admin',array_column($rows,3),true),'login-history text is protected and role filter applies');
}

function export_http_expected_failure(array $response, string $label): void
{
    [$status,$body,$headers]=$response;
    stab_check($status===500 && $body==='دریافت خروجی انجام نشد. دوباره تلاش کنید.'
        && stripos($headers,'Content-Disposition:')===false,$label.' (HTTP '.$status.', body bytes '.strlen($body).')');
}

function export_http_initial_failures(PDO $pdo, SecHttp $manager, SecHttp $anonymous, string $temporary): void
{
    $routes=[
        '/admin/data_export.php','/admin/export_report.php','/admin/finance_reports.php?format=csv',
        '/admin/login_history.php?export=csv','/admin/registration_participation.php?format=csv',
    ];
    $pdo->exec('RENAME TABLE system_security_state TO sec002_session_unavailable');
    try {
        foreach ($routes as $route) {
            export_http_expected_failure($manager->request($route),'early session database failure has a generic response on '.$route);
        }
    } finally {
        $pdo->exec('RENAME TABLE sec002_session_unavailable TO system_security_state');
    }
    $pdo->exec('RENAME TABLE grades TO sec002_export_unavailable');
    try {
        export_http_expected_failure($manager->request('/admin/data_export.php'),
            'database failure while preparing ZIP selections has a generic response');
    } finally {
        $pdo->exec('RENAME TABLE sec002_export_unavailable TO grades');
    }
    export_http_expected_failure($anonymous->request('/admin/data_export.php?session_storage_fault=1'),
        'session initialization warning is replaced with the generic response');
    export_http_expected_failure($manager->request('/admin/data_export.php?connection_fault_test=1'),
        'database connection failure has a generic response');
    stab_check(export_http_clean($temporary.'/exports'),'early failures leave only the unrelated file');
}

function export_http_read_zip(array $response, string $temporary, callable $inspect): void
{
    [$status,$bytes,$headers]=$response;
    stab_check($status===200 && stripos($headers,'Content-Type: application/zip')!==false,'isolated check receives a ZIP download');
    $path=$temporary.'/readback.zip';
    file_put_contents($path,$bytes);
    $zip=new ZipArchive();
    try {
        stab_check($zip->open($path,ZipArchive::CHECKCONS)===true,'isolated check ZIP parses');
        try {
            $inspect($zip);
        } finally {
            $zip->close();
        }
    } finally {
        unlink($path);
    }
}

function export_http_column_policy(PDO $pdo, SecHttp $manager, string $temporary): void
{
    $route='/admin/data_export.php';
    $blocked=[
        'student_registration_requests'=>['session_digest','identity_digest','otp_digest','guardian_otp_digest'],
        'student_registration_events'=>['ip_digest'],
        'student_registration_rate_limits'=>['rate_key'],
        'login_rate_limits'=>['rate_key'],
        'student_login_otp_requests'=>['session_digest','otp_digest'],
        'student_guardian_verifications'=>['session_digest','otp_digest'],
        'staff_registration_requests'=>['session_digest','otp_digest','password_hash'],
        'users'=>['password_hash'],
        'system_security_state'=>['auth_generation'],
        'student_accounts'=>['auth_version'],
        'personnel_password_state'=>['auth_version'],
    ];
    $markers=[];
    foreach (['session','identity','ip','rate','otp','guardian'] as $label) {
        $markers[$label]=hash('sha256','SEC002-R2 synthetic '.$label);
    }
    $pdo->prepare("INSERT INTO student_registration_requests
        (id,student_id,session_digest,identity_digest,grade_id,major_id,otp_digest,guardian_otp_digest,expires_at)
        VALUES (1,1,?,?,1,1,?,?,'2026-03-01 12:00:00')")
        ->execute([$markers['session'],$markers['identity'],$markers['otp'],$markers['guardian']]);
    $pdo->prepare("INSERT INTO student_registration_events (request_id,student_id,event_type,ip_digest) VALUES (1,1,'identified',?)")
        ->execute([$markers['ip']]);
    $pdo->prepare("INSERT INTO student_registration_rate_limits (rate_key,window_start,attempts) VALUES (?,'2026-03-01 12:00:00',3)")
        ->execute([$markers['rate']]);

    $token=$manager->csrf($route);
    [$status,$page]=$manager->request($route);
    stab_check($status===200,'authorized administrator gets the column selector');
    preg_match_all('~name="columns\[([a-z0-9_]+)\]\[\]" value="([a-z0-9_]+)" checked~',$page,$matches,PREG_SET_ORDER);
    $shown=[];
    foreach ($matches as [, $table,$column]) $shown[$table][]=$column;
    foreach ($blocked as $table=>$fields) {
        stab_check(!empty($shown[$table]),"operational fields visible on the $table selector");
        foreach ($fields as $field) {
            stab_check(!in_array($field,$shown[$table],true),"selector hides $table.$field");
            $invalid=['_csrf'=>$token,'tables'=>[$table],'columns'=>[$table=>[$field]]];
            export_http_assert_rejection($manager,$route,$invalid,$temporary.'/exports',$table.'.'.$field);
        }
    }

    $before=$pdo->query('SELECT COUNT(*) FROM data_transfer_events')->fetchColumn();
    stab_check($before===4,'direct selection of prohibited fields emitted no export audit events');
    $tables=['student_registration_requests','student_registration_events','student_registration_rate_limits','attendance_records'];
    stab_check(in_array('session_id',$shown['attendance_records']??[],true),'selector keeps attendance session_id');
    // Submit every offered checkbox for these tables, as the browser does by default.
    $response=$manager->request($route,[
        '_csrf'=>$token, 'tables'=>$tables, 'columns'=>array_intersect_key($shown,array_flip($tables)),
        'record_ids'=>['attendance_records'=>'1'],
    ]);
    export_http_read_zip($response,$temporary,static function (ZipArchive $zip) use ($blocked,$markers,$tables,$shown): void {
        stab_check($zip->numFiles===count($tables)+1,'column-policy ZIP has exactly the selected CSVs and README');
        $prohibited=array_merge(...array_values($blocked));
        foreach ($tables as $table) {
            $bytes=$zip->getFromName($table.'.csv');
            $rows=export_http_csv($bytes);
            stab_check(count($rows)===2 && $rows[0]===$shown[$table] && !array_intersect($rows[0],$prohibited),
                "$table CSV contains the operational columns and one row");
            stab_check(!array_filter($markers,static fn(string $marker): bool=>str_contains($bytes,$marker)),
                "$table CSV excludes synthetic sensitive values");
            if ($table==='attendance_records') {
                $record=array_combine($rows[0],$rows[1]);
                stab_check($record['session_id']==='1','CSV retains the actual attendance session reference');
            }
        }
    });
    $event=$pdo->query('SELECT event_type,actor_username,file_sha256,table_count,row_count,notes FROM data_transfer_events ORDER BY id DESC LIMIT 1')->fetch();
    stab_check($pdo->query('SELECT COUNT(*) FROM data_transfer_events')->fetchColumn()===$before+1
        && $event===['event_type'=>'export','actor_username'=>'export_admin','file_sha256'=>hash('sha256',$response[1]),
            'table_count'=>4,'row_count'=>4,'notes'=>'Selected CSV export'],'column policy preserves the successful export audit');
}

function export_http_year_only(SecHttp $manager, string $temporary): void
{
    $route='/admin/data_export.php';
    $form=[
        '_csrf'=>$manager->csrf($route), 'academic_year_id'=>1, 'class_id'=>0,
        'tables'=>['students'],'columns'=>['students'=>['student_code']],
        'record_ids'=>['students'=>'1,3'],
    ];
    export_http_read_zip($manager->request($route,$form),$temporary,static function (ZipArchive $zip): void {
        stab_check(export_http_csv($zip->getFromName('students.csv'))===[['student_code'],['0007']],
            'ZIP year restriction alone excludes the matching historical student');
    });
    $form['academic_year_id']=0;
    export_http_read_zip($manager->request($route,$form),$temporary,static function (ZipArchive $zip): void {
        $rows=array_column(array_slice(export_http_csv($zip->getFromName('students.csv')),1),0);
        sort($rows,SORT_STRING);
        stab_check($rows===['0007','0009'],'both students are eligible when no year is selected');
    });
}

function export_http_identifiers(PDO $pdo, SecHttp $manager, string $temporary): void
{
    $codes=['-0007',"'-0007"];
    $national=["'۰۰۱۲",'۰۰۱۲'];
    $classes=['-0001',"'-0001"];
    $usernames=['-label',"'-label"];
    $admin=(int)$pdo->query("SELECT id FROM users WHERE username='export_admin'")->fetchColumn();
    $writeClass=$pdo->prepare('UPDATE school_classes SET code=? WHERE id=?');
    $writeStudent=$pdo->prepare('INSERT INTO students(id,student_code,first_name,last_name,national_code,class_id) VALUES (?,?,?,?,?,?)');
    $writeAttendance=$pdo->prepare('INSERT INTO attendance_records(session_id,student_id,marked_by) VALUES (?,?,?)');
    $writeCharge=$pdo->prepare("INSERT INTO finance_student_charges (id,rule_id,student_id,academic_year_id,title_snapshot,amount_toman,created_by)
        VALUES (?,1,?,1,'Synthetic identifier',100,?)");
    $writeInstallment=$pdo->prepare("INSERT INTO finance_installments (charge_id,installment_no,due_date,amount_toman) VALUES (?,1,'2026-02-01',100)");
    $linkAccount=$pdo->prepare('INSERT INTO student_accounts (student_id,user_id) VALUES (?,?)');
    $writeLogin=$pdo->prepare("INSERT INTO user_login_history (user_id,role_snapshot,login_method) VALUES (?,'student','password')");
    $accounts=[];
    foreach ($codes as $index=>$code) {
        $classId=$index+1;
        $studentId=$index+10;
        $writeClass->execute([$classes[$index],$classId]);
        $writeStudent->execute([$studentId,$code,'آزمایشی','شناسه',$national[$index],$classId]);
        $writeAttendance->execute([$classId,$studentId,$admin]);
        $writeCharge->execute([$studentId,$studentId,$admin]);
        $writeInstallment->execute([$studentId]);
        $accounts[]=sec_user($pdo,$usernames[$index],'student');
        $linkAccount->execute([$studentId,$accounts[$index]]);
        $writeLogin->execute([$accounts[$index]]);
    }

    $zipRoute='/admin/data_export.php';
    $form=[
        '_csrf'=>$manager->csrf($zipRoute), 'tables'=>['students','users'],
        'columns'=>['students'=>['id','student_code','national_code'],'users'=>['username']],
        'record_ids'=>['students'=>'10,11','users'=>implode(',',$accounts)],
    ];
    export_http_read_zip($manager->request($zipRoute,$form),$temporary,static function (ZipArchive $zip): void {
        $students=array_slice(export_http_csv($zip->getFromName('students.csv')),1);
        $users=array_column(array_slice(export_http_csv($zip->getFromName('users.csv')),1),0);
        sort($students);
        sort($users,SORT_STRING);
        stab_check($students===[['10',"'-0007","''۰۰۱۲"],['11',"''-0007",'۰۰۱۲']]
            && $users===["''-label","'-label"],'ZIP identifier columns distinguish sensitive identifiers from original apostrophes');
    });
    $reports=[
        'attendance'=>['/admin/export_report.php',[3,6,8],[["'-0007","''۰۰۱۲","'-0001"],["''-0007",'۰۰۱۲',"''-0001"]]],
        'finance'=>['/admin/finance_reports.php?format=csv&year_id=1&as_of=2026-03-01',[0,2],[["'-0007",'100'],["''-0007",'100']]],
        'login history'=>['/admin/login_history.php?export=csv&role=student',[4,3],[["'-0007","'-label"],["''-0007","''-label"]]],
    ];
    foreach ($reports as $name=>[$route,$columns,$expected]) {
        [$status,$bytes]=$manager->request($route);
        stab_check($status===200,'authorized identifier export for '.$name);
        $observed=[];
        foreach (array_slice(export_http_csv($bytes),1) as $row) {
            if (in_array($row[$columns[0]],["'-0007","''-0007"],true)) {
                $observed[]=array_map(static fn(int $index): string=>$row[$index],$columns);
            }
        }
        sort($observed);
        sort($expected);
        stab_check($observed===$expected,$name.' identifier CSV distinguishes prefixes and preserves related fields');
    }
    stab_check($pdo->query('SELECT student_code FROM students WHERE id IN (10,11) ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)===$codes,
        'the stored identifiers are unchanged by every export');
}

if (PHP_SAPI!=='cli') { http_response_code(403); exit(2); }
if (defined('SEC002_EXPORT_HTTP_HELPERS_ONLY')) return;
$config=getenv('STAB001_TEST_CONFIG');
if (!$config || !is_file($config)) throw new RuntimeException('Run this test through the disposable QA launcher');
$settings=require $config;
if (($settings['disposable']??false)!==true || ($settings['host']??null)!=='127.0.0.1') {
    throw new RuntimeException('Disposable loopback database required');
}
$database=stab_database_prefix($settings,'sec002').bin2hex(random_bytes(8));
$pdo=new PDO('mysql:host=127.0.0.1;port='.$settings['port'].';charset=utf8mb4',$settings['user'],$settings['password'],[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false,
]);
$root=dirname(__DIR__);
$temporary=sys_get_temp_dir().'/sec002_http_'.bin2hex(random_bytes(8));
if (!@mkdir($temporary,0700)) {
    export_http_exit_diagnostic(new Sec002StorageBlocked(sprintf(
        'SEC002_STORAGE reason=temporary_directory_unavailable available_bytes=%d required_bytes=%d',
        (int)@disk_free_space(sys_get_temp_dir()), SEC002_HTTP_TEMP_BYTES
    )));
}
$process=null;
$created=false;
$failure=null;
try {
    export_http_storage_preflight($temporary);
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $created=true;
    $pdo->exec('USE `'.$database.'`');
    stab_sql($pdo,file_get_contents($root.'/database/schema.sql'));
    $fixture=export_http_fixtures($pdo);

    stab_copy_webroot($root,$temporary.'/app');
    stab_expose_downstream_schema_faults($temporary.'/app');
    $paths=['admin/data_export.php','admin/export_report.php','admin/finance_reports.php','admin/login_history.php',
        'admin/registration_participation.php','admin/report_lib.php','includes/attendance_history.php','includes/schedule_helpers.php','includes/data_transfer.php','includes/export_temp_files.php',
        'includes/registration_participation.php','includes/finance_installment_service.php','includes/finance_ledger.php'];
    mkdir($temporary.'/app/admin',0700);
    foreach ($paths as $relative) {
        $target=$temporary.'/app/'.$relative;
        if (!copy(stab_authorized_source($root,$relative),$target) || !chmod($target,0600)) {
            throw new RuntimeException('Cannot copy allowlisted export file');
        }
    }
    stab_webroot_config($settings,$temporary,$database,bin2hex(random_bytes(32)));
    $configPath=$temporary.'/app/config/config.php';
    $syntheticConfig=require $configPath;
    $configScript='<?php $settings='.var_export($syntheticConfig,true).';
        if (isset($_GET["connection_fault_test"])) $settings["db_name"].="_missing";
        return $settings;';
    if (file_put_contents($configPath,$configScript)!==strlen($configScript)) {
        throw new RuntimeException('Cannot initialize synthetic connection fault fixture');
    }
    if (!mkdir($temporary.'/exports',0700) || file_put_contents($temporary.'/exports/unrelated','keep')!==4) {
        throw new RuntimeException('Cannot create private export fixture and sentinel');
    }
    $router=$temporary.'/router.php';
    file_put_contents($router, '<?php
        if (!isset($_GET["plaintext_test"])) $_SERVER["HTTPS"]="on";
        if (isset($_GET["session_storage_fault"])) ini_set("session.save_path", __FILE__);
        return false;');
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
    if ($socket===false) throw new RuntimeException('Cannot reserve HTTP test port');
    $exportAddress=stream_socket_get_name($socket,false);
    fclose($socket);
    $process=proc_open([PHP_BINARY,'-d','sys_temp_dir='.$temporary.'/exports','-d','session.save_path='.$temporary.'/sessions',
        '-d','display_errors=1','-S',$exportAddress,'-t',$temporary.'/app',$router],
        [0=>['file','/dev/null','r'],1=>['file',$temporary.'/server.log','a'],2=>['file',$temporary.'/server.log','a']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start test HTTP server');
    $ready=false;
    for ($i=0;$i<50;$i++) {
        $probe=@stream_socket_client('tcp://'.$exportAddress,$errno,$error,0.1);
        if ($probe!==false) { fclose($probe); $ready=true; break; }
        usleep(100000);
    }
    stab_check($ready,'isolated export HTTP server starts');
    $manager=new SecHttp($exportAddress);
    $delegate=new SecHttp($exportAddress);
    $unauthorized=new SecHttp($exportAddress);
    stab_check($manager->login('export_admin','OldSynthetic42!') && $delegate->login('export_delegate','OldSynthetic42!')
        && $unauthorized->login('export_unauthorized','OldSynthetic42!'),'all synthetic test roles authenticate');
    export_http_selected($pdo,$manager,$temporary,$fixture);
    export_http_reports($manager,new SecHttp($exportAddress),$delegate,$unauthorized,$fixture);
    export_http_initial_failures($pdo,$manager,new SecHttp($exportAddress),$temporary);
    stab_check($pdo->query('SELECT COUNT(*) FROM data_transfer_events')->fetchColumn()===1,'report and rejected requests create no extra transfer events');
    export_http_year_only($manager,$temporary);
    export_http_identifiers($pdo,$manager,$temporary);
    stab_check($pdo->query('SELECT COUNT(*) FROM data_transfer_events')->fetchColumn()===4,'each valid ZIP emits exactly one export event');
    export_http_column_policy($pdo,$manager,$temporary);
    stab_check(export_http_clean($temporary.'/exports'),'downloads leave no owned temporary files');
} catch (Sec002ExportRejection|Sec002StorageBlocked $error) {
    $failure=$error;
} finally {
    try {
        if (is_resource($process)) { proc_terminate($process); proc_close($process); }
        stab_remove_tree($temporary);
    } finally {
        if ($created) $pdo->exec('DROP DATABASE `'.$database.'`');
    }
}
if ($failure !== null) export_http_exit_diagnostic($failure);
