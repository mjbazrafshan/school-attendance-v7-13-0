<?php
/** Permanent SEC-001-R1 regression tests. Only explicitly opted-in disposable databases. */
declare(strict_types=1);
define('SEC001_HELPERS_ONLY',true);
require __DIR__.'/sec001_personnel.php';
$r1Checks=0;
function r1_check(bool $ok,string $message): void {
    global $r1Checks;$r1Checks++;
    if(!$ok)throw new RuntimeException('FAIL: '.$message);
    echo 'PASS: '.$message."\n";
}
function r1_webroot_files(): array {
    return array_merge(sec_webroot_files(),['admin/staff_registrations.php','includes/staff_registration_service.php','staff_register.php']);
}
function r1_copy_webroot(string $source,string $destination): void {
    sec_copy_webroot($source,$destination);
    try {
        foreach(array_diff(r1_webroot_files(),sec_webroot_files()) as $relative) {
            $from=stab_authorized_source(realpath($source),$relative);$to=$destination.'/'.$relative;
            if(!is_dir(dirname($to)))mkdir(dirname($to),0700,true);
            if(!copy($from,$to)||!chmod($to,0600))throw new RuntimeException('R1 allowlist copy failed');
        }
    }catch(Throwable $error){stab_remove_tree($destination);throw $error;}
}
function r1_isolation(): void {
    $temporary=sys_get_temp_dir().'/sec001r1_isolation_'.bin2hex(random_bytes(8));mkdir($temporary,0700);
    try {
        mkdir($temporary.'/source',0700);
        foreach(r1_webroot_files() as $relative) {
            $path=$temporary.'/source/'.$relative;if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);file_put_contents($path,'Synthetic authorized source');
        }
        $sensitive=['config/config.php','.env','.env.local','config/credentials.php','backups/test.sql','database/local.sql','logs/test.log','uploads/local.csv','private/id_rsa','private/tls.key','tmp/local.php','admin/import.php.bak'];
        foreach($sensitive as $relative){$path=$temporary.'/source/'.$relative;if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);file_put_contents($path,'Harmless synthetic sentinel');}
        r1_copy_webroot($temporary.'/source',$temporary.'/webroot');
        foreach($sensitive as $relative)r1_check(!file_exists($temporary.'/webroot/'.$relative),'R1 allowlist excludes '.$relative);
        $actual=[];foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary.'/webroot',FilesystemIterator::SKIP_DOTS)) as $file)$actual[]=substr($file->getPathname(),strlen($temporary.'/webroot/'));
        $expected=r1_webroot_files();sort($expected);sort($actual);r1_check($actual===$expected,'R1 webroot contains exactly authorized files');
        file_put_contents($temporary.'/external','External harmless sentinel');unlink($temporary.'/source/includes/staff_registration_service.php');symlink($temporary.'/external',$temporary.'/source/includes/staff_registration_service.php');
        $rejected=false;try{r1_copy_webroot($temporary.'/source',$temporary.'/unsafe');}catch(RuntimeException $error){$rejected=true;}
        r1_check($rejected&&!file_exists($temporary.'/unsafe'),'R1 extra source symlink rejected and partial copy cleaned');
        r1_check(file_get_contents($temporary.'/external')==='External harmless sentinel','R1 cleanup preserves external file');
    }finally{stab_remove_tree($temporary);}
    r1_check(!file_exists($temporary),'R1 isolation fixture cleaned');
}
function r1_profile(PDO $pdo,int $id): void {
    $position=(int)$pdo->query("SELECT id FROM personnel_positions WHERE title='دبیر'")->fetchColumn();
    $pdo->prepare('INSERT INTO personnel_profiles(user_id,position_id,notes) VALUES(?,?,?)')->execute([$id,$position,'R1 original profile']);
}
function r1_snapshot(PDO $pdo,int $id): array {
    $snapshot=[];
    foreach(['users'=>'id','personnel_profiles'=>'user_id','personnel_password_state'=>'user_id','personnel_workdays'=>'user_id','personnel_password_events'=>'user_id'] as $table=>$key) {
        $q=$pdo->prepare('SELECT * FROM '.$table.' WHERE '.$key.'=?');$q->execute([$id]);$snapshot[$table]=$q->fetchAll();
    }
    return $snapshot;
}
function r1_boundary(PDO $pdo,int $admin): void {
    $q=$pdo->query("SELECT DATA_TYPE,COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='personnel_password_state' AND COLUMN_NAME='auth_version'");$column=$q->fetch();
    r1_check($column['DATA_TYPE']==='int' && str_contains($column['COLUMN_TYPE'],'unsigned'),'RSEC-01 actual column is INT UNSIGNED');
    $original=$pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $maximum=min(4294967295,PHP_INT_MAX);
    // Cheap synthetic legacy hash: these fixtures test generation bounds, not hash cost.
    $fixtureHash=password_hash('OldSynthetic42!',PASSWORD_BCRYPT,['cost'=>4]);
    $hash=password_hash('RegisteredBoundary42!',PASSWORD_DEFAULT);
    $create=$pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,active) VALUES(?,?,'teacher','آزمایشی','ساختگی',?)");
    try {
        foreach(['nonstrict'=>'','strict'=>'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'] as $mode=>$sqlMode) {
            $pdo->prepare('SET SESSION sql_mode=?')->execute([$sqlMode]);
            foreach(['reset','self','deactivate','reactivate','registration'] as $operation) {
                foreach(['missing'=>null,'normal'=>7,'last'=>$maximum-1,'exhausted'=>$maximum] as $case=>$version) {
                    foreach(in_array($operation,['reset','self'],true)?[false,true]:[true] as $outer) {
                        $name='boundary_'.$mode.'_'.$operation.'_'.$case.'_'.(int)$outer;
                        $active=in_array($operation,['reactivate','registration'],true)?0:1;
                        $create->execute([$name,$fixtureHash,$active]);$id=(int)$pdo->lastInsertId();r1_profile($pdo,$id);
                        if($version!==null)$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,?,1,NOW())')->execute([$id,$version]);
                        $before=r1_snapshot($pdo,$id);
                        if($outer)$pdo->beginTransaction();$failure=null;
                        try {
                            match($operation) {
                                'reset'=>personnel_password_admin_reset($pdo,$admin,$id,'ChangedBoundary42!'),
                                'self'=>personnel_password_self_change($pdo,$id,'OldSynthetic42!','ChangedBoundary42!'),
                                'deactivate'=>personnel_password_set_active($pdo,$id,0),
                                'reactivate'=>personnel_password_set_active($pdo,$id,1),
                                'registration'=>personnel_password_registration_activate($pdo,$admin,$id,$hash),
                            };
                        }catch(Throwable $error){$failure=$error;}
                        if($case==='exhausted') {
                            r1_check($failure instanceof RuntimeException && !($failure instanceof PDOException), 'RSEC-01 '.$name.': exhausted capacity rejects independently of SQL mode');
                            r1_check($pdo->inTransaction()===$outer,'RSEC-01 '.$name.': transaction ownership preserved');
                            if($outer)$pdo->commit();
                            r1_check(r1_snapshot($pdo,$id)===$before,'RSEC-01 '.$name.': rejected operation preserves hash state active profile audit');
                        } else {
                            if($failure!==null)throw $failure;
                            r1_check($pdo->inTransaction()===$outer,'RSEC-01 '.$name.': successful transaction ownership');if($outer)$pdo->commit();
                            $state=sec_state($pdo,$id);$expected=$version===null?2:$version+1;
                            r1_check((int)$state['version']===$expected,'RSEC-01 '.$name.': exact generation increment');
                            $forced=$operation==='reset'?1:($operation==='self'?0:($version===null?0:1));
                            $expectedActive=$operation==='deactivate'?0:1;
                            r1_check((int)$state['forced']===$forced && (int)$state['active']===$expectedActive,'RSEC-01 '.$name.': flags and account state');
                            $events=sec_events($pdo,$id);
                            $expectedEvents=in_array($operation,['reset','self'],true)?[['actor_user_id'=>$operation==='self'?$id:$admin,'action'=>$operation==='self'?'self_change':'admin_reset']]:[];
                            r1_check($events===$expectedEvents,'RSEC-01 '.$name.': exact attributed audit');
                            $expectedPassword=$operation==='registration'?'RegisteredBoundary42!':(in_array($operation,['reset','self'],true)?'ChangedBoundary42!':'OldSynthetic42!');
                            r1_check(password_verify($expectedPassword,$state['password_hash']),'RSEC-01 '.$name.': expected credential only');
                        }
                    }
                }
            }
        }
    }finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->prepare('SET SESSION sql_mode=?')->execute([$original]);}
}
function r1_registration(PDO $pdo,string $name): array {
    $id=sec_user($pdo,$name,'teacher',0);r1_profile($pdo,$id);
    $q=$pdo->prepare('SELECT position_id FROM personnel_profiles WHERE user_id=?');$q->execute([$id]);$position=(int)$q->fetchColumn();
    $national=sprintf('%010d',$id);$code='R1_'.$id;
    $pdo->prepare('UPDATE personnel_profiles SET national_code=?,personnel_code=? WHERE user_id=?')->execute([$national,$code,$id]);
    $pdo->prepare("INSERT INTO staff_registration_requests(first_name,last_name,national_code,personnel_code,position_id,mobile,emergency_mobile,session_digest,status,mobile_verified_at,password_hash,expires_at) VALUES('آزمایشی','ساختگی',?,?,?,'09000000001','09000000002',?,'pending',NOW(),?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))")
        ->execute([$national,$code,$position,str_repeat('a',64),password_hash('RegisteredR1Test42!',PASSWORD_DEFAULT)]);
    return [$id,(int)$pdo->lastInsertId()];
}
function r1_request_snapshot(PDO $pdo,int $request): array {
    $q=$pdo->prepare('SELECT * FROM staff_registration_requests WHERE id=?');$q->execute([$request]);$row=$q->fetch();
    $q=$pdo->prepare('SELECT * FROM staff_registration_events WHERE request_id=?');$q->execute([$request]);return [$row,$q->fetchAll()];
}
function r1_safe_response(array $response,string $name): void {
    $generic='عملیات انجام نشد. اطلاعات ورودی و اتصال دیتابیس را بررسی کنید.';
    r1_check(str_contains($response[1],$generic),'RSEC-02 '.$name.': approved generic Persian message');
    foreach(['SQLSTATE','R1_DIAGNOSTIC','constraint_r1','/private/review.php','SELECT synthetic'] as $diagnostic)r1_check(!str_contains($response[1],$diagnostic),'RSEC-02 '.$name.': diagnostic excluded');
}
function r1_errors(PDO $pdo,SecHttp $manager,string $address): void {
    $id=sec_user($pdo,'error_target');r1_profile($pdo,$id);$before=r1_snapshot($pdo,$id);
    $owner=new SecHttp($address);r1_check($owner->login('error_target','OldSynthetic42!'),'RSEC-02 self fixture authenticates');
    $pdo->exec("CREATE TRIGGER r1_fail_event BEFORE INSERT ON personnel_password_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='R1_DIAGNOSTIC constraint_r1 /private/review.php SELECT synthetic'");
    try {
        $response=$manager->request('/admin/teachers.php',['_csrf'=>$manager->csrf('/admin/teachers.php'),'action'=>'reset_password','id'=>$id,'new_password'=>'FailureSynthetic42!','confirm_password'=>'FailureSynthetic42!']);
        r1_safe_response($response,'administrator reset');r1_check(r1_snapshot($pdo,$id)===$before,'RSEC-02 administrator failure rolls back completely');
        $response=$owner->request('/teacher/password.php',['_csrf'=>$owner->csrf('/teacher/password.php'),'old_password'=>'OldSynthetic42!','new_password'=>'FailureSynthetic42!','confirm_password'=>'FailureSynthetic42!']);
        r1_safe_response($response,'self change');r1_check(r1_snapshot($pdo,$id)===$before,'RSEC-02 self failure rolls back completely');
        foreach(['teachers','personnel'] as $kind)foreach(['csv','xlsx'] as $format) {
            $response=$manager->import($kind,[['username','password','first_name','last_name','position_title','notes'],['error_target','FailureSynthetic42!','تغییر','ساختگی','دبیر','Changed profile']],$format);
            r1_safe_response($response,$kind.' '.$format);r1_check(r1_snapshot($pdo,$id)===$before,'RSEC-02 '.$kind.' '.$format.': row failure rolls back completely');
        }
    }finally{$pdo->exec('DROP TRIGGER r1_fail_event');}
    $pdo->exec("CREATE TRIGGER r1_fail_state BEFORE INSERT ON personnel_password_state FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='R1_DIAGNOSTIC constraint_r1 /private/review.php SELECT synthetic'");
    try {
        $response=$manager->request('/admin/teachers.php',['_csrf'=>$manager->csrf('/admin/teachers.php'),'action'=>'toggle','id'=>$id]);
        r1_safe_response($response,'activation');r1_check(r1_snapshot($pdo,$id)===$before,'RSEC-02 activation failure rolls back completely');
    }finally{$pdo->exec('DROP TRIGGER r1_fail_state');}
    [$registration,$request]=r1_registration($pdo,'error_registration');$beforeAccount=r1_snapshot($pdo,$registration);$beforeRequest=r1_request_snapshot($pdo,$request);
    $pdo->exec("CREATE TRIGGER r1_fail_approval BEFORE INSERT ON staff_registration_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='R1_DIAGNOSTIC constraint_r1 /private/review.php SELECT synthetic'");
    try {
        $manager->request('/admin/staff_registrations.php',['_csrf'=>$manager->csrf('/admin/staff_registrations.php'),'action'=>'approve','id'=>$request,'reviewed_note'=>'Synthetic review']);
        $response=$manager->request('/admin/staff_registrations.php');r1_safe_response($response,'registration approval');
        r1_check(r1_snapshot($pdo,$registration)===$beforeAccount && r1_request_snapshot($pdo,$request)===$beforeRequest,'RSEC-02 approval failure preserves account request profile state audit');
    }finally{$pdo->exec('DROP TRIGGER r1_fail_approval');}
    $response=$owner->request('/teacher/password.php',['_csrf'=>$owner->csrf('/teacher/password.php'),'old_password'=>'IncorrectSynthetic42!','new_password'=>'ValidPersonal42!','confirm_password'=>'ValidPersonal42!']);
    r1_check(str_contains($response[1],'رمز فعلی صحیح نیست.') && r1_snapshot($pdo,$id)===$before,'RSEC-02 safe old-password validation message retained');
    $response=$manager->request('/admin/teachers.php',['_csrf'=>$manager->csrf('/admin/teachers.php'),'action'=>'reset_password','id'=>$id,'new_password'=>'Short42!','confirm_password'=>'Short42!']);
    r1_check(str_contains($response[1],'رمز باید ۱۲ تا ۷۲ بایت') && r1_snapshot($pdo,$id)===$before,'RSEC-02 safe password policy message retained');
    r1_check(personnel_password_error_message(new LogicException('R1_DIAGNOSTIC'))==='عملیات انجام نشد. اطلاعات ورودی و اتصال دیتابیس را بررسی کنید.','RSEC-02 unexpected non-domain exception is generic');
}
function r1_wire_password(string $raw,string $format): string {
    if($format==='csv')return $raw;
    // OOXML escapes a literal _xNNNN_ before representing the forbidden NUL.
    $raw=preg_replace('/_x([a-f0-9]{4})_/i','_x005F_x$1_',$raw);
    return str_replace("\0",'_x0000_',$raw);
}
function r1_inputs(PDO $pdo,SecHttp $manager): void {
    foreach(['teachers','personnel'] as $kind)foreach(['csv','xlsx'] as $format) {
        $header=['username','password','first_name','last_name','position_title','notes','active'];$rows=[$header];$existing=[];$new=[];
        foreach(["\0ValidInput42!","Valid\0Input42!","ValidInput42!\0"] as $position=>$invalid) {
            $name='invalid_'.$kind.'_'.$format.'_'.$position;$id=sec_user($pdo,$name);r1_profile($pdo,$id);$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,17,1,NOW())')->execute([$id]);
            $existing[$id]=r1_snapshot($pdo,$id);$rows[]=[$name,r1_wire_password($invalid,$format),'تغییر','ساختگی','دبیر','Changed profile',0];
            $name='invalid_new_'.$kind.'_'.$format.'_'.$position;$new[]=$name;$rows[]=[$name,r1_wire_password($invalid,$format),'آزمایشی','ساختگی','دبیر','Changed profile',1];
        }
        $neighbor='neighbor_'.$kind.'_'.$format;$neighborId=sec_user($pdo,$neighbor);r1_profile($pdo,$neighborId);$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,17,0,NOW())')->execute([$neighborId]);
        $rows[]=[' '.$neighbor.' ',r1_wire_password(" \tNeighborValid42! \r\n",$format),'  آزمایشی  ','  ساختگی  ',' دبیر ','R1 original profile',1];
        $newNeighbor='new_neighbor_'.$kind.'_'.$format;$rows[]=[$newNeighbor,r1_wire_password(" \tCreation New42! \r\n",$format),'آزمایشی','ساختگی','دبیر','R1 original profile',1];
        $blank='blank_r1_'.$kind.'_'.$format;$blankId=sec_user($pdo,$blank);r1_profile($pdo,$blankId);$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,21,1,NOW())')->execute([$blankId]);$blankBefore=r1_snapshot($pdo,$blankId);
        $rows[]=[$blank,r1_wire_password(" \t\r\n",$format),'آزمایشی','ساختگی','دبیر','R1 original profile',1];
        $literal='literal_'.$kind.'_'.$format;$rows[]=[$literal,r1_wire_password('Literal_x0000_42!',$format),'آزمایشی','ساختگی','دبیر','R1 original profile',1];
        $rows[]=['',r1_wire_password("\0",$format),'','','','',''];
        $response=$manager->import($kind,$rows,$format);
        r1_check($response[0]===200,'RSEC-03 '.$kind.' '.$format.': mixed import processed');
        foreach($existing as $id=>$snapshot)r1_check(r1_snapshot($pdo,$id)===$snapshot,'RSEC-03 '.$kind.' '.$format.': rejected existing row preserves credential state profile active audit');
        foreach($new as $name){$q=$pdo->prepare('SELECT COUNT(*) FROM users WHERE username=?');$q->execute([$name]);r1_check((int)$q->fetchColumn()===0,'RSEC-03 '.$kind.' '.$format.': invalid new row creates no account');}
        r1_check(substr_count($response[1],'رمز عبور شامل نویسه نامعتبر است.')===7,'RSEC-03 '.$kind.' '.$format.': all invalid raw inputs reported before trimming');
        $state=sec_state($pdo,$neighborId);r1_check(password_verify('NeighborValid42!',$state['password_hash']) && !password_verify(" \tNeighborValid42! \r\n",$state['password_hash']) && (int)$state['version']===18 && (int)$state['forced']===1 && count(sec_events($pdo,$neighborId))===1,'RSEC-03 '.$kind.' '.$format.': valid neighboring reset retains documented edge-whitespace trim');
        r1_check($state['first_name']==='آزمایشی','RSEC-03 '.$kind.' '.$format.': non-password normalization retained');
        $q=$pdo->prepare('SELECT id FROM users WHERE username=?');$q->execute([$newNeighbor]);$id=(int)$q->fetchColumn();
        r1_check($id>0 && password_verify('Creation New42!',sec_state($pdo,$id)['password_hash']) && !password_verify('CreationNew42!',sec_state($pdo,$id)['password_hash']) && (int)sec_state($pdo,$id)['version']===1 && sec_events($pdo,$id)===[],'RSEC-03 '.$kind.' '.$format.': valid neighboring creation preserves internal space and creation semantics');
        r1_check(r1_snapshot($pdo,$blankId)===$blankBefore,'RSEC-03 '.$kind.' '.$format.': whitespace-only blank preserves complete existing row');
        $q->execute([$literal]);$id=(int)$q->fetchColumn();r1_check($id>0 && password_verify('Literal_x0000_42!',sec_state($pdo,$id)['password_hash']),'RSEC-03 '.$kind.' '.$format.': literal OOXML escape marker is not a forbidden NUL');
    }
}
function r1_http_boundary(PDO $pdo,SecHttp $manager,string $address,int $admin): void {
    $maximum=min(4294967295,PHP_INT_MAX);
    $id=sec_user($pdo,'exhausted_http');r1_profile($pdo,$id);$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,?,0,NOW())')->execute([$id,$maximum]);$before=r1_snapshot($pdo,$id);
    $owner=new SecHttp($address);r1_check($owner->login('exhausted_http','OldSynthetic42!'),'RSEC-01 exhausted HTTP fixture authenticates');
    $response=$manager->request('/admin/teachers.php',['_csrf'=>$manager->csrf('/admin/teachers.php'),'action'=>'reset_password','id'=>$id,'new_password'=>'ExhaustedAttempt42!','confirm_password'=>'ExhaustedAttempt42!']);
    r1_check(str_contains($response[1],'ظرفیت نسل نشست این حساب تکمیل شده است') && r1_snapshot($pdo,$id)===$before,'RSEC-01 HTTP reset aborts without clamping generation');
    $response=$owner->request('/teacher/password.php',['_csrf'=>$owner->csrf('/teacher/password.php'),'old_password'=>'OldSynthetic42!','new_password'=>'ExhaustedAttempt42!','confirm_password'=>'ExhaustedAttempt42!']);
    r1_check(str_contains($response[1],'ظرفیت نسل نشست این حساب تکمیل شده است') && r1_snapshot($pdo,$id)===$before,'RSEC-01 HTTP self change preserves hash generation flags');
    $manager->request('/admin/teachers.php',['_csrf'=>$manager->csrf('/admin/teachers.php'),'action'=>'toggle','id'=>$id]);r1_check(r1_snapshot($pdo,$id)===$before,'RSEC-01 HTTP toggle aborts atomically at exhaustion');
    foreach(['teachers','personnel'] as $kind){$manager->import($kind,[['username','password','first_name','last_name','position_title'],['exhausted_http','ExhaustedAttempt42!','تغییر','ساختگی','دبیر']]);r1_check(r1_snapshot($pdo,$id)===$before,'RSEC-01 '.$kind.' import row rolls back at exhaustion');}
    [$uid,$request]=r1_registration($pdo,'exhausted_registration');$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,?,1,NOW())')->execute([$uid,$maximum]);$account=r1_snapshot($pdo,$uid);$requestBefore=r1_request_snapshot($pdo,$request);
    $manager->request('/admin/staff_registrations.php',['_csrf'=>$manager->csrf('/admin/staff_registrations.php'),'action'=>'approve','id'=>$request,'reviewed_note'=>'Synthetic review']);
    r1_check(r1_snapshot($pdo,$uid)===$account && r1_request_snapshot($pdo,$request)===$requestBefore,'RSEC-01 approval at exhaustion preserves request profile account state audit');
    r1_check($owner->request('/teacher/index.php')[0]===200,'RSEC-01 failed password operations preserve the previously valid session');
    // The highest safe increment must revoke an old real HTTP session.
    $id=sec_user($pdo,'last_increment_http');$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,?,0,NOW())')->execute([$id,$maximum-1]);$old=new SecHttp($address);r1_check($old->login('last_increment_http','OldSynthetic42!'),'RSEC-01 highest safe increment fixture authenticates');
    r1_check(personnel_password_admin_reset($pdo,$admin,$id,'LastIncrement42!')===$maximum,'RSEC-01 highest safe generation commits exactly once');
    $response=$old->request('/teacher/index.php');r1_check($response[0]===302 && str_contains($response[2],'login.php'),'RSEC-01 highest safe increment invalidates the previous HTTP session');
}
if(($argv[1]??'')==='--inventory') {
    echo json_encode(array_values(array_unique(array_merge(r1_webroot_files(),['tests/sec001_r1.php','tests/sec001_personnel.php','tests/stab001_installation.php','database/schema.sql']))),JSON_THROW_ON_ERROR);exit;
}
if(($argv[1]??'')==='--isolation-only'){r1_isolation();exit;}
$finding=str_starts_with($argv[1]??'','--finding=')?substr($argv[1],10):'';
if(!in_array($finding,['','RSEC-01','RSEC-02','RSEC-03'],true))exit(2);
$path=getenv('SEC001_R1_TEST_CONFIG');
if(!$path || !is_file($path)){fwrite(STDERR,"NOT RUN: set SEC001_R1_TEST_CONFIG to private disposable-server configuration\n");exit(2);}
$settings=require $path;if(($settings['disposable']??false)!==true){fwrite(STDERR,"BLOCKED: disposable-server opt-in required\n");exit(2);}
$pdo=new PDO('mysql:host='.$settings['host'].';port='.($settings['port']??3306).';charset=utf8mb4',$settings['user'],$settings['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$php=getenv('SEC001_R1_PHP_BIN')?:PHP_BINARY;
$databasePrefix=stab_database_prefix($settings,'sec001r1');
$database=$databasePrefix.bin2hex(random_bytes(8));$temporary=sys_get_temp_dir().'/sec001r1_http_'.bin2hex(random_bytes(8));$server=null;
$created=false;$ownsTemporary=false;
try {
    echo 'Engine '.$pdo->query('SELECT VERSION()')->fetchColumn().'; PHP '.PHP_VERSION."\n";
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$created=true;$pdo->exec('USE `'.$database.'`');stab_sql($pdo,file_get_contents(__DIR__.'/../database/schema.sql'));
    $admin=sec_user($pdo,'sec_admin','admin');
    if($finding==='' || $finding==='RSEC-01')r1_boundary($pdo,$admin);
    if($finding==='')r1_isolation();
    if(!mkdir($temporary,0700))throw new RuntimeException('Cannot create HTTP directory');$ownsTemporary=true;r1_copy_webroot(dirname(__DIR__),$temporary.'/app');mkdir($temporary.'/sessions',0700);mkdir($temporary.'/app/config',0700);
    $cfg=['db_host'=>$settings['host'].';port='.($settings['port']??3306),'db_name'=>$database,'db_user'=>$settings['user'],'db_pass'=>$settings['password'],'base_url'=>'','registration_enabled'=>false,'registration_otp_pepper'=>'synthetic','limosms_api_key'=>''];
    file_put_contents($temporary.'/app/config/config.php','<?php return '.var_export($cfg,true).';');chmod($temporary.'/app/config/config.php',0600);
    file_put_contents($temporary.'/router.php','<?php $_SERVER["HTTPS"]="on";return false;');$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);
    $server=proc_open([$php,'-d','session.save_path='.$temporary.'/sessions','-d','display_errors=1','-S',$address,'-t',$temporary.'/app',$temporary.'/router.php'],[0=>['file','/dev/null','r'],1=>['file',$temporary.'/server.log','a'],2=>['file',$temporary.'/server.log','a']],$pipes);
    if(!is_resource($server))throw new RuntimeException('R1 HTTP server unavailable');$ready=false;
    for($i=0;$i<60;$i++){$probe=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($probe){fclose($probe);$ready=true;break;}usleep(50000);}r1_check($ready,'R1 isolated HTTP server starts');
    $manager=new SecHttp($address);r1_check($manager->login('sec_admin','OldSynthetic42!'),'R1 real administrator login');
    if($finding==='' || $finding==='RSEC-01')r1_http_boundary($pdo,$manager,$address,$admin);
    if($finding==='' || $finding==='RSEC-02')r1_errors($pdo,$manager,$address);
    if($finding==='' || $finding==='RSEC-03')r1_inputs($pdo,$manager);
    echo 'PASS SEC-001-R1: '.$r1Checks." checks\n";
}finally {
    if($pdo->inTransaction())$pdo->rollBack();
    if(is_resource($server)){proc_terminate($server);proc_close($server);}
    if($ownsTemporary)stab_remove_tree($temporary);
    if($created)$pdo->exec('DROP DATABASE `'.$database.'`');
}
