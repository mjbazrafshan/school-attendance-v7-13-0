<?php
/** SEC-001: real disposable MariaDB + HTTP tests. No production configuration is loaded. */
declare(strict_types=1);
define('STAB001_HELPERS_ONLY', true);
require __DIR__.'/stab001_installation.php';
require_once __DIR__.'/../includes/personnel_password_service.php';
require_once __DIR__.'/../includes/import_helpers.php';
require_once __DIR__.'/../includes/personnel_import.php';
require_once __DIR__.'/../includes/staff_registration_service.php';

// Production defines this pure helper in app.php, which this CLI harness must not load.
function normalize_digits(string $value): string {
    return strtr($value,array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')));
}
function sec_webroot_files(): array {
    return array_merge(stab_webroot_files(), [
        'admin/teachers.php','admin/import.php','admin/workload_helpers.php','teacher/index.php',
        'includes/import_helpers.php','includes/personnel_import.php','includes/student_history.php',
        'includes/personnel_profile_service.php',
        'includes/student_username.php','includes/student_registration_helpers.php',
        'includes/student_registration_service.php','includes/student_portal_helpers.php',
        'includes/sms_limosms.php','includes/schedule_helpers.php','includes/attendance_history.php',
    ]);
}
function sec_copy_webroot(string $root,string $destination): void {
    stab_copy_webroot($root,$destination);
    try {
        foreach(array_diff(sec_webroot_files(),stab_webroot_files()) as $relative) {
            $source=stab_authorized_source(realpath($root),$relative);
            $target=$destination.'/'.$relative;
            if(!is_dir(dirname($target))) mkdir(dirname($target),0700,true);
            if(!copy($source,$target) || !chmod($target,0600)) throw new RuntimeException('Allowlisted copy failed');
        }
    } catch(Throwable $error) { stab_remove_tree($destination);throw $error; }
}
function sec_isolation(): void {
    stab_isolation_tests();
    $temporary=sys_get_temp_dir().'/sec001_isolation_'.bin2hex(random_bytes(8));
    mkdir($temporary,0700);
    try {
        mkdir($temporary.'/source',0700);
        foreach(sec_webroot_files() as $relative) {
            $path=$temporary.'/source/'.$relative;
            if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);
            file_put_contents($path,'Synthetic authorized source');
        }
        $sensitive=['config/config.php','config/credentials.php','.env','.env.local','backups/test.sql',
            'database/test.sql','logs/test.log','uploads/test.csv','private/id_rsa','private/tls.key',
            'tmp/test.php','includes/local_secret.php','admin/import.php.bak','tests/local.env'];
        foreach($sensitive as $relative) {
            $path=$temporary.'/source/'.$relative;
            if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);
            file_put_contents($path,'Harmless synthetic sensitive sentinel');
        }
        sec_copy_webroot($temporary.'/source',$temporary.'/webroot');
        foreach($sensitive as $relative)stab_check(!file_exists($temporary.'/webroot/'.$relative),'SEC allowlist excludes '.$relative);
        $actual=[];
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary.'/webroot',FilesystemIterator::SKIP_DOTS)) as $file) {
            $actual[]=substr($file->getPathname(),strlen($temporary.'/webroot/'));
        }
        $expected=sec_webroot_files();sort($expected);sort($actual);
        stab_check($actual===$expected,'SEC webroot contains exactly authorized files, including untracked service');
        unlink($temporary.'/source/admin/import.php');
        symlink($temporary.'/source/.env',$temporary.'/source/admin/import.php');
        stab_reject(fn()=>sec_copy_webroot($temporary.'/source',$temporary.'/unsafe'),'SEC extra-file symlink rejected');
        stab_check(!file_exists($temporary.'/unsafe'),'SEC failed copy cleaned');
    } finally { stab_remove_tree($temporary); }
    stab_check(!file_exists($temporary),'SEC isolation fixtures cleaned');
}
function sec_user(PDO $pdo,string $name,string $role='teacher',int $active=1,string $password='OldSynthetic42!'): int {
    $pdo->prepare('INSERT INTO users(username,password_hash,role,first_name,last_name,active) VALUES(?,?,?,?,?,?)')
        ->execute([$name,password_hash($password,PASSWORD_DEFAULT),$role,'آزمایشی','ساختگی',$active]);
    return (int)$pdo->lastInsertId();
}
function sec_state(PDO $pdo,int $id): array {
    $q=$pdo->prepare('SELECT COALESCE(s.auth_version,1) version,COALESCE(s.must_change_password,0) forced,u.password_hash,u.active,u.first_name FROM users u LEFT JOIN personnel_password_state s ON s.user_id=u.id WHERE u.id=?');
    $q->execute([$id]);return $q->fetch();
}
function sec_events(PDO $pdo,int $id): array {
    $q=$pdo->prepare('SELECT actor_user_id,action FROM personnel_password_events WHERE user_id=? ORDER BY id');$q->execute([$id]);return $q->fetchAll();
}
function sec_controls(PDO $pdo,int $admin,string $only=''): void {
    $id=sec_user($pdo,'controls');
    $pdo->prepare('INSERT INTO personnel_password_state VALUES(?,17,0,NOW())')->execute([$id]);
    if($only==='' || $only==='actor') {
        foreach([sec_user($pdo,'delegate'),sec_user($pdo,'inactive_admin','admin',0),sec_user($pdo,'student_actor','student'),PHP_INT_MAX] as $actor) {
            $before=sec_state($pdo,$id);
            stab_reject(fn()=>personnel_password_admin_reset($pdo,$actor,$id,'AuthorizedNew42!'),'unauthorized actor rejected independently');
            stab_check(sec_state($pdo,$id)===$before && sec_events($pdo,$id)===[],'unauthorized reset leaves no changes');
        }
    }
    if($only==='' || $only==='password') {
        foreach(['Short42!','abcdefghijklm','1234567890123',str_repeat('a',72).'1',str_repeat('ژ',36).'A1',"ValidPassword42!\0"] as $invalid) {
            $before=sec_state($pdo,$id);
            stab_reject(fn()=>personnel_password_admin_reset($pdo,$admin,$id,$invalid),'invalid new password rejected independently');
            stab_check(sec_state($pdo,$id)===$before && sec_events($pdo,$id)===[],'invalid password leaves no changes');
        }
    }
    if($only==='' || in_array($only,['generation','forced','audit'],true)) {
        $version=personnel_password_admin_reset($pdo,$admin,$id,'AuthorizedNew42!');
        $state=sec_state($pdo,$id);
        if($only==='' || $only==='generation')stab_check($version===18 && (int)$state['version']===18,'nondefault generation increments exactly once');
        if($only==='' || $only==='forced')stab_check((int)$state['forced']===1,'reset forces password change');
        if($only==='' || $only==='audit')stab_check(sec_events($pdo,$id)===[['actor_user_id'=>$admin,'action'=>'admin_reset']],'one attributed reset audit event');
        stab_check(password_verify('AuthorizedNew42!',$state['password_hash']) && !password_verify('OldSynthetic42!',$state['password_hash']),'only new password verifies');
    }
}
function sec_database_tests(PDO $pdo,int $admin): void {
    sec_controls($pdo,$admin);
    foreach(['admin','student'] as $role) {
        $id=sec_user($pdo,'target_'.$role,$role);$before=sec_state($pdo,$id);
        stab_reject(fn()=>personnel_password_admin_reset($pdo,$admin,$id,'AuthorizedNew42!'),'non-personnel target rejected: '.$role);
        stab_check(sec_state($pdo,$id)===$before && sec_events($pdo,$id)===[],'other-role credentials preserved');
    }
    stab_reject(fn()=>personnel_password_admin_reset($pdo,$admin,PHP_INT_MAX,'AuthorizedNew42!'),'missing target rejected');
    $id=sec_user($pdo,'absent');
    stab_check(personnel_password_admin_reset($pdo,$admin,$id,'AuthorizedNew42!')===2,'absent state advances default 1 to 2');
    $before=sec_state($pdo,$id);$events=sec_events($pdo,$id);
    $pdo->beginTransaction();personnel_password_admin_reset($pdo,$admin,$id,'RolledBackNew42!');
    stab_check($pdo->inTransaction(),'service preserves caller transaction ownership');$pdo->rollBack();
    stab_check(sec_state($pdo,$id)===$before && sec_events($pdo,$id)===$events,'caller rollback restores hash state and audit');
    $pdo->exec("CREATE TRIGGER sec_fail_event BEFORE INSERT ON personnel_password_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic injected event failure'");
    foreach([false,true] as $outer) {
        if($outer)$pdo->beginTransaction();
        $failed=false;try {personnel_password_admin_reset($pdo,$admin,$id,'FailedAtomic42!');}catch(PDOException $error){$failed=true;}
        stab_check($failed && $pdo->inTransaction()===$outer,'injected failure preserves transaction owner');
        if($outer)$pdo->commit();
        stab_check(sec_state($pdo,$id)===$before && sec_events($pdo,$id)===$events,'savepoint/owned rollback prevents partial reset');
    }
    $pdo->exec('DROP TRIGGER sec_fail_event');
    // Correct old password and a valid new password isolate the target and old-password controls.
    stab_reject(fn()=>personnel_password_self_change($pdo,$id,'IncorrectOld42!','PersonalFinal42!'),'self change rejects wrong old password');
    stab_reject(fn()=>personnel_password_self_change($pdo,$id,'AuthorizedNew42!','AuthorizedNew42!'),'self change rejects reused password');
    stab_check(personnel_password_self_change($pdo,$id,'AuthorizedNew42!','PersonalFinal42!')===3,'self change increments generation');
    stab_check((int)sec_state($pdo,$id)['forced']===0 && sec_events($pdo,$id)[1]===['actor_user_id'=>$id,'action'=>'self_change'],'self change clears gate and attributes event');
    foreach(['1234567890',str_repeat('a',70).'A1',str_repeat('ژ',35).'A1'] as $valid) {
        personnel_password_validate($valid,false);stab_check(true,'creation policy accepts valid byte boundaries without reset complexity');
    }
    foreach(['123456789',str_repeat('a',73),str_repeat('ژ',36).'1',"Synthetic42\0"] as $invalid)stab_reject(fn()=>personnel_password_validate($invalid,false),'creation rejects invalid byte boundaries');
    // Legacy hashes are verified unchanged; only newly hashed input is capped at 72 bytes.
    $legacy=str_repeat('L',71).'1'.'LegacySuffix';
    $id=sec_user($pdo,'legacy','teacher',1,$legacy);
    stab_check(personnel_password_self_change($pdo,$id,$legacy,'LegacyReplaced42!')===2,'legacy bcrypt remains usable for old-password verification');
}
final class SecHttp {
    public string $cookie='';
    public function __construct(private string $address) {}
    public function request(string $path,?array $form=null,?array $rows=null,string $format='csv'): array {
        $headers=['Cookie: '.$this->cookie];$body='';
        if($rows!==null) {
            $boundary='sec001'.bin2hex(random_bytes(8));
            foreach($form??[] as $name=>$value)$body.='--'.$boundary."\r\nContent-Disposition: form-data; name=\"".$name."\"\r\n\r\n".$value."\r\n";
            if($format==='xlsx') {
                $file=tempnam(sys_get_temp_dir(),'sec001_xlsx_');
                try {
                    $zip=new ZipArchive();if($zip->open($file,ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Synthetic XLSX creation failed');
                    $xml='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
                    foreach($rows as $i=>$row) {
                        $xml.='<row r="'.($i+1).'">';
                        foreach($row as $j=>$cell)$xml.='<c r="'.chr(65+$j).($i+1).'" t="inlineStr"><is><t>'.htmlspecialchars((string)$cell,ENT_XML1|ENT_QUOTES,'UTF-8').'</t></is></c>';
                        $xml.='</row>';
                    }
                    $zip->addFromString('xl/worksheets/sheet1.xml',$xml.'</sheetData></worksheet>');$zip->close();$data=file_get_contents($file);
                } finally {unlink($file);}
            } else {
                $stream=fopen('php://temp','r+');foreach($rows as $row)fputcsv($stream,$row,',','"','');rewind($stream);$data=stream_get_contents($stream);fclose($stream);
            }
            $body.='--'.$boundary."\r\nContent-Disposition: form-data; name=\"spreadsheet\"; filename=\"synthetic.".$format."\"\r\nContent-Type: application/octet-stream\r\n\r\n".$data."\r\n--".$boundary."--\r\n";
            $headers[]='Content-Type: multipart/form-data; boundary='.$boundary;
        } elseif($form!==null) {$headers[]='Content-Type: application/x-www-form-urlencoded';$body=http_build_query($form);}
        $context=stream_context_create(['http'=>['method'=>$form===null?'GET':'POST','header'=>implode("\r\n",$headers),'content'=>$body,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
        $html=file_get_contents('http://'.$this->address.$path,false,$context);$response=$http_response_header??[];
        foreach($response as $header)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$header,$m))$this->cookie=$m[1];
        preg_match('/^HTTP\/\S+\s+(\d{3})/',$response[0]??'',$m);
        if(preg_match('/(?:Fatal error|Warning:|Deprecated:)/',(string)$html))throw new RuntimeException('HTTP PHP diagnostic on '.$path);
        return [(int)($m[1]??0),(string)$html,implode("\n",$response)];
    }
    public function csrf(string $path): string {
        [$status,$html]=$this->request($path);
        if($status!==200 || !preg_match('/name="_csrf" value="([^"]+)"/',$html,$m))throw new RuntimeException('Missing HTTP CSRF on '.$path);
        return $m[1];
    }
    public function login(string $username,string $password): bool {
        [$status,$html]=$this->request('/login.php');
        if($status!==200 || !preg_match('/name="_csrf" value="([^"]+)"/',$html,$token)
            || !preg_match('/aria-label="حاصل جمع (\S+) و (\S+) را وارد کنید"/',$html,$captcha))throw new RuntimeException('Login fixture form missing');
        $answer=(int)normalize_digits($captcha[1])+(int)normalize_digits($captcha[2]);
        return $this->request('/login.php',['_csrf'=>$token[1],'username'=>$username,'password'=>$password,'captcha'=>(string)$answer])[0]===302;
    }
    public function import(string $kind,array $rows,string $format='csv'): array {
        return $this->request('/admin/import.php',['_csrf'=>$this->csrf('/admin/import.php'),'kind'=>$kind],$rows,$format);
    }
}
function sec_http_tests(PDO $pdo,array $settings,string $database,int $admin,string $php): void {
    $temporary=sys_get_temp_dir().'/sec001_http_'.bin2hex(random_bytes(8));if(!mkdir($temporary,0700))throw new RuntimeException('Cannot create SEC HTTP directory');$process=null;
    try {
        sec_copy_webroot(dirname(__DIR__),$temporary.'/app'); stab_expose_downstream_schema_faults($temporary.'/app');mkdir($temporary.'/sessions',0700);mkdir($temporary.'/app/config',0700);
        $configuration=['db_host'=>$settings['host'].';port='.($settings['port']??3306),'db_name'=>$database,'db_user'=>$settings['user'],'db_pass'=>$settings['password'],'base_url'=>'','registration_enabled'=>false,'limosms_api_key'=>'','registration_otp_pepper'=>'synthetic'];
        file_put_contents($temporary.'/app/config/config.php','<?php return '.var_export($configuration,true).';');chmod($temporary.'/app/config/config.php',0600);
        file_put_contents($temporary.'/router.php','<?php $_SERVER["HTTPS"]="on"; return false;');
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);
        $process=proc_open([$php,'-d','session.save_path='.$temporary.'/sessions','-d','display_errors=1','-S',$address,'-t',$temporary.'/app',$temporary.'/router.php'],[0=>['file','/dev/null','r'],1=>['file',$temporary.'/server.log','a'],2=>['file',$temporary.'/server.log','a']],$pipes);
        if(!is_resource($process))throw new RuntimeException('Cannot start SEC HTTP server');
        $ready=false;for($i=0;$i<50;$i++) { $probe=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($probe){fclose($probe);$ready=true;break;}usleep(100000); }
        stab_check($ready,'SEC real HTTP server starts');
        $manager=new SecHttp($address);stab_check($manager->login('sec_admin','OldSynthetic42!'),'administrator authenticates');
        sec_registration_tests($pdo,$admin,$address);
        $unrelated=sec_user($pdo,'unrelated');$other=new SecHttp($address);stab_check($other->login('unrelated','OldSynthetic42!'),'unrelated account authenticates');$unrelatedBefore=sec_state($pdo,$unrelated);
        foreach(['reset','teachers','personnel'] as $kind) {
            $name='http_'.$kind;$id=sec_user($pdo,$name);
            if($kind!=='reset')$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,23,0,NOW())')->execute([$id]);
            $a=new SecHttp($address);$b=new SecHttp($address);
            stab_check($a->login($name,'OldSynthetic42!') && $b->login($name,'OldSynthetic42!') && $a->cookie!==$b->cookie,$kind.': two independent authenticated sessions');
            stab_check($a->request('/teacher/index.php')[0]===200 && $b->request('/teacher/index.php')[0]===200,$kind.': both sessions initially work');
            if($kind==='reset')$response=$manager->request('/admin/teachers.php',['_csrf'=>$manager->csrf('/admin/teachers.php'),'action'=>'reset_password','id'=>$id,'new_password'=>'TemporaryReset42!','confirm_password'=>'TemporaryReset42!']);
            else $response=$manager->import($kind,[['username','password','first_name','last_name','position_title'],[$name,'TemporaryReset42!','آزمایشی','ساختگی','دبیر']]);
            stab_check($response[0]===($kind==='reset'?302:200),$kind.': real entry point completes');
            $state=sec_state($pdo,$id);
            stab_check((int)$state['version']===($kind==='reset'?2:24) && (int)$state['forced']===1 && sec_events($pdo,$id)===[['actor_user_id'=>$admin,'action'=>'admin_reset']],$kind.': generation gate and exactly one attributed event');
            foreach([$a,$b] as $session) { $r=$session->request('/teacher/index.php');stab_check($r[0]===302 && str_contains($r[2],'login.php'),$kind.': previous session rejected on next protected request'); }
            $old=new SecHttp($address);stab_check(!$old->login($name,'OldSynthetic42!'),$kind.': old password rejected through login');
            $fresh=new SecHttp($address);$second=new SecHttp($address);stab_check($fresh->login($name,'TemporaryReset42!') && $second->login($name,'TemporaryReset42!'),$kind.': temporary password authenticates');
            $r=$fresh->request('/teacher/index.php');stab_check($r[0]===302 && str_contains($r[2],'teacher/password.php'),$kind.': forced change blocks protected functionality');
            $token=$fresh->csrf('/teacher/password.php');
            $before=sec_state($pdo,$id);
            foreach([
                ['TemporaryReset42!','Short42!','Short42!'],
                ['TemporaryReset42!','PersonalFinal42!','DifferentFinal42!'],
                ['IncorrectOld42!','PersonalFinal42!','PersonalFinal42!'],
            ] as [$oldPassword,$new,$confirm]) {
                stab_check($fresh->request('/teacher/password.php',['_csrf'=>$token,'old_password'=>$oldPassword,'new_password'=>$new,'confirm_password'=>$confirm])[0]===200 && sec_state($pdo,$id)===$before,$kind.': independent self-change negative preserves credentials');
            }
            stab_check($fresh->request('/teacher/password.php',['_csrf'=>$token,'old_password'=>'TemporaryReset42!','new_password'=>'PersonalFinal42!','confirm_password'=>'PersonalFinal42!'])[0]===302,$kind.': self-service change succeeds');
            stab_check($fresh->request('/teacher/index.php')[0]===200 && $second->request('/teacher/index.php')[0]===302,$kind.': current session rebound and other temporary session revoked');
            stab_check((int)sec_state($pdo,$id)['forced']===0 && count(sec_events($pdo,$id))===2,$kind.': self change clears gate and adds one event');
            $finalLogin=new SecHttp($address);$temporaryLogin=new SecHttp($address);
            stab_check($finalLogin->login($name,'PersonalFinal42!') && $finalLogin->request('/teacher/index.php')[0]===200 && !$temporaryLogin->login($name,'TemporaryReset42!'),$kind.': final password authenticates and temporary password is retired');
            stab_check(sec_state($pdo,$unrelated)===$unrelatedBefore && $other->request('/teacher/index.php')[0]===200,$kind.': unrelated account and session unchanged');
        }
        sec_import_tests($pdo,$manager,$address,$admin);
        // Deactivate then reactivate before the old client makes any request.
        $id=sec_user($pdo,'toggle');$session=new SecHttp($address);stab_check($session->login('toggle','OldSynthetic42!'),'activation fixture authenticates');
        foreach([0,1] as $active)$manager->request('/admin/teachers.php',['_csrf'=>$manager->csrf('/admin/teachers.php'),'action'=>'toggle','id'=>$id]);
        stab_check((int)sec_state($pdo,$id)['version']===3 && (int)sec_state($pdo,$id)['active']===1 && $session->request('/teacher/index.php')[0]===302,'deactivation/reactivation cannot revive an unobserved stale session');
        stab_check(sec_history_epoch($pdo,$id)===3,'R3.2 toggle invalidates former educational rights');
        // Administrator form negatives: each uses matching passwords except the isolated mismatch.
        foreach([['Short42!','Short42!'],['StrongValid42!','DifferentValid42!'],[str_repeat('a',72).'1',str_repeat('a',72).'1']] as [$new,$confirm]) {
            $before=sec_state($pdo,$id);$events=sec_events($pdo,$id);
            $manager->request('/admin/teachers.php',['_csrf'=>$manager->csrf('/admin/teachers.php'),'action'=>'reset_password','id'=>$id,'new_password'=>$new,'confirm_password'=>$confirm]);
            stab_check(sec_state($pdo,$id)===$before && sec_events($pdo,$id)===$events,'administrator independent negative preserves state and audit');
        }
    } finally {
        if(is_resource($process)){proc_terminate($process);proc_close($process);}
        stab_remove_tree($temporary);
    }
    stab_check(!file_exists($temporary),'SEC HTTP webroot sessions uploads and synthetic configuration cleaned');
}
function sec_history_epoch(PDO $pdo,int $id): int {
    return (int)$pdo->query("SELECT history_access_epoch FROM users WHERE id=$id")->fetchColumn();
}

function sec_import_tests(PDO $pdo,SecHttp $manager,string $address,int $admin): void {
    $header=['username','password','first_name','last_name','position_title','active'];
    foreach(['teachers','personnel'] as $kind) {
        $id=sec_user($pdo,'blank_'.$kind);$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,41,1,NOW())')->execute([$id]);$before=sec_state($pdo,$id);
        $manager->import($kind,[$header,['blank_'.$kind,'','آزمایشی','ساختگی','دبیر',1]]);
        stab_check(sec_state($pdo,$id)===$before && sec_events($pdo,$id)===[],$kind.': blank password preserves hash generation forced state');
        $idAbsent=sec_user($pdo,'blank_absent_'.$kind);$beforeAbsent=sec_state($pdo,$idAbsent);
        $manager->import($kind,[$header,['blank_absent_'.$kind,'','آزمایشی','ساختگی','دبیر',1]]);
        stab_check(sec_state($pdo,$idAbsent)===$beforeAbsent && (int)$pdo->query('SELECT COUNT(*) FROM personnel_password_state WHERE user_id='.$idAbsent)->fetchColumn()===0,$kind.': blank password preserves absent state');
        $formats=class_exists('ZipArchive')?['csv','xlsx']:['csv'];
        foreach($formats as $format) {
            $name='new_'.$kind.'_'.$format;$manager->import($kind,[$header,[$name,'1234567890','آزمایشی','ساختگی','دبیر',1]],$format);
            $q=$pdo->prepare('SELECT id FROM users WHERE username=?');$q->execute([$name]);$newId=(int)$q->fetchColumn();
            stab_check($newId>0 && password_verify('1234567890',sec_state($pdo,$newId)['password_hash']) && (int)sec_state($pdo,$newId)['version']===1 && (int)sec_state($pdo,$newId)['forced']===0 && sec_events($pdo,$newId)===[],$kind.': '.$format.' creation preserves initial semantics');
            $manager->import($kind,[$header,[$name,'ImportedReset42!','آزمایشی','ساختگی','دبیر',1]],$format);
            stab_check((int)sec_state($pdo,$newId)['version']===2 && (int)sec_state($pdo,$newId)['forced']===1 && sec_events($pdo,$newId)===[['actor_user_id'=>$admin,'action'=>'admin_reset']],$kind.': '.$format.' existing account uses reset policy');
            stab_check(sec_history_epoch($pdo,$newId)===1,$kind.': '.$format.' password-only import preserves educational rights');
        }
        if(!class_exists('ZipArchive'))echo "NOT RUN: XLSX HTTP import; zip extension unavailable\n";
        $fail=sec_user($pdo,'fail_'.$kind);$ok=sec_user($pdo,'mixed_'.$kind);$before=sec_state($pdo,$fail);
        $pdo->exec("CREATE TRIGGER sec_fail_profile BEFORE INSERT ON personnel_profiles FOR EACH ROW BEGIN IF NEW.user_id=".$fail." THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic profile failure'; END IF; END");
        $manager->import($kind,[$header,['fail_'.$kind,'ImportedReset42!','تغییر','ساختگی','دبیر',1],['mixed_'.$kind,'ImportedReset42!','آزمایشی','ساختگی','دبیر',1],['sec_admin','ImportedReset42!','آزمایشی','ساختگی','دبیر',1],['target_student','ImportedReset42!','آزمایشی','ساختگی','دبیر',1],['bad_'.$kind,'tiny','آزمایشی','ساختگی','دبیر',1]]);
        $pdo->exec('DROP TRIGGER sec_fail_profile');
        stab_check(sec_state($pdo,$fail)===$before && sec_events($pdo,$fail)===[],$kind.': failed profile row rolls back credentials profile state audit');
        stab_check((int)$pdo->query('SELECT COUNT(*) FROM personnel_profiles WHERE user_id='.$fail)->fetchColumn()===0 && (int)sec_state($pdo,$ok)['version']===2,$kind.': mixed rows retain success and reject failure');
        stab_check(password_verify('OldSynthetic42!',sec_state($pdo,$admin)['password_hash']),$kind.': administrator username conflict cannot reset admin');
        $q=$pdo->query("SELECT id FROM users WHERE username='target_student'");$student=(int)$q->fetchColumn();
        stab_check(password_verify('OldSynthetic42!',sec_state($pdo,$student)['password_hash']) && sec_events($pdo,$student)===[],$kind.': student username conflict cannot reset student');
        $profileId=sec_user($pdo,'profile_update_'.$kind);
        $pdo->prepare('INSERT INTO personnel_profiles(user_id,notes) VALUES(?,?)')->execute([$profileId,'Synthetic original profile']);
        $beforeProfile=sec_state($pdo,$profileId);
        $pdo->exec("CREATE TRIGGER sec_fail_profile_update BEFORE UPDATE ON personnel_profiles FOR EACH ROW BEGIN IF NEW.user_id=".$profileId." THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic existing profile failure'; END IF; END");
        $manager->import($kind,[$header,['profile_update_'.$kind,'ImportedReset42!','تغییر','ساختگی','دبیر',1]]);
        $pdo->exec('DROP TRIGGER sec_fail_profile_update');
        $q=$pdo->prepare('SELECT notes FROM personnel_profiles WHERE user_id=?');$q->execute([$profileId]);
        stab_check(sec_state($pdo,$profileId)===$beforeProfile && sec_events($pdo,$profileId)===[] && $q->fetchColumn()==='Synthetic original profile',$kind.': existing profile failure restores original hash profile generation audit');
        $inactive=sec_user($pdo,'reactivate_'.$kind);$client=new SecHttp($address);stab_check($client->login('reactivate_'.$kind,'OldSynthetic42!'),$kind.': reactivation client authenticates');
        $pdo->beginTransaction();personnel_password_set_active($pdo,$inactive,0);$pdo->commit();
        $hash=sec_state($pdo,$inactive)['password_hash'];$manager->import($kind,[$header,['reactivate_'.$kind,'','آزمایشی','ساختگی','دبیر',1]]);
        stab_check((int)sec_state($pdo,$inactive)['active']===1 && (int)sec_state($pdo,$inactive)['version']===3 && sec_state($pdo,$inactive)['password_hash']===$hash && sec_events($pdo,$inactive)===[] && $client->request('/teacher/index.php')[0]===302,$kind.': blank reactivation revokes stale session without resetting password');
        stab_check(sec_history_epoch($pdo,$inactive)===3,$kind.': reactivation through import advances history epoch');
    }
    $comprehensive=['username','password','first_name','last_name','position_title','workdays','notes','active'];
    $manager->import('personnel',[$comprehensive,['new_non_teaching','1234567890','آزمایشی','ساختگی','کارمند ساختگی','0,2','Synthetic profile',1]]);
    $id=(int)$pdo->query("SELECT id FROM users WHERE username='new_non_teaching'")->fetchColumn();
    $q=$pdo->prepare('SELECT weekday FROM personnel_workdays WHERE user_id=? ORDER BY weekday');$q->execute([$id]);
    stab_check($id>0 && $q->fetchAll(PDO::FETCH_COLUMN)===[0,2] && (int)sec_state($pdo,$id)['version']===1,'new non-teaching comprehensive profile and workdays remain supported');
    $pdo->prepare('INSERT INTO personnel_password_state VALUES(?,9,1,NOW())')->execute([$id]);$hash=sec_state($pdo,$id)['password_hash'];
    $manager->import('personnel',[$comprehensive,['new_non_teaching','','آزمایشی','ساختگی','کارمند ساختگی','0,2','Synthetic profile',0]]);
    stab_check((int)sec_state($pdo,$id)['active']===0 && (int)sec_state($pdo,$id)['version']===10 && (int)sec_state($pdo,$id)['forced']===1 && sec_state($pdo,$id)['password_hash']===$hash && sec_events($pdo,$id)===[],'comprehensive blank deactivation preserves password and forced flag while revoking generation');
    stab_check(sec_history_epoch($pdo,$id)===2,'R3.2 bulk deactivation advances history epoch');
    $delegate=sec_user($pdo,'http_delegate');
    $pdo->prepare("INSERT INTO admin_user_permissions(user_id,permission_key) VALUES(?,'import'),(?,'teachers')")->execute([$delegate,$delegate]);
    $client=new SecHttp($address);stab_check($client->login('http_delegate','OldSynthetic42!'),'delegated import actor authenticates');
    foreach(['teachers','personnel'] as $kind) {
        $before=sec_state($pdo,$delegate);$client->import($kind,[$header,['http_delegate','ImportedReset42!','آزمایشی','ساختگی','دبیر',1]]);
        stab_check(sec_state($pdo,$delegate)===$before && sec_events($pdo,$delegate)===[],'delegated HTTP '.$kind.' import cannot reset personnel');
    }
    $response=$client->request('/admin/teachers.php',['_csrf'=>$client->csrf('/admin/teachers.php'),'action'=>'reset_password','id'=>$delegate,'new_password'=>'ImportedReset42!','confirm_password'=>'ImportedReset42!']);
    stab_check($response[0]===403 && sec_events($pdo,$delegate)===[],'delegated HTTP direct reset denied');
}
function sec_registration_tests(PDO $pdo,int $admin,string $address): void {
    $position=(int)$pdo->query("SELECT id FROM personnel_positions WHERE title='دبیر'")->fetchColumn();
    foreach([false,true] as $existing) {
        $code=$existing?'SYN_EXIST':'SYN_NEW';$national=$existing?'0000000019':'0000000027';$key=bin2hex(random_bytes(16));
        $id=0;
        if($existing) {
            $id=sec_user($pdo,'registration_existing');
            $pdo->prepare('INSERT INTO personnel_profiles(user_id,position_id,personnel_code,national_code) VALUES(?,?,?,?)')->execute([$id,$position,$code,$national]);
            $pdo->prepare('INSERT INTO personnel_password_state VALUES(?,55,0,NOW())')->execute([$id]);
            $a=new SecHttp($address);$b=new SecHttp($address);
            stab_check($a->login('registration_existing','OldSynthetic42!') && $b->login('registration_existing','OldSynthetic42!'),'registration fixture establishes two independent old sessions');
            $pdo->beginTransaction();personnel_password_set_active($pdo,$id,0);$pdo->commit();
        }
        $pdo->prepare("INSERT INTO staff_registration_requests(first_name,last_name,national_code,personnel_code,position_id,mobile,emergency_mobile,session_digest,status,mobile_verified_at,expires_at) VALUES('آزمایشی','ساختگی',?,?,?,'09000000001','09000000002',?,'verified',NOW(),DATE_ADD(NOW(),INTERVAL 30 MINUTE))")
            ->execute([$national,$code,$position,registration_key_digest($key)]);
        $request=(int)$pdo->lastInsertId();$_SESSION['_staff_registration']=['id'=>$request,'key'=>$key];
        foreach([str_repeat('a',73),str_repeat('ژ',36).'1',"Synthetic42!\0"] as $invalid)stab_check(!staff_registration_submit($pdo,$invalid,$invalid),'registration submission rejects invalid byte length/NUL independently');
        stab_check(!staff_registration_submit($pdo,'Registered42!','Different42!'),'registration confirmation mismatch isolated');
        stab_check(staff_registration_submit($pdo,'Registered42!','Registered42!'),'verified registration accepts self-selected password');
        $delegate=sec_user($pdo,'reg_delegate_'.(int)$existing);
        stab_reject(fn()=>staff_registration_review($pdo,$request,$delegate,true,'synthetic'),'registration approval checks administrator in database');
        $result=staff_registration_review($pdo,$request,$admin,true,'synthetic');
        $q=$pdo->prepare('SELECT linked_user_id,password_hash FROM staff_registration_requests WHERE id=?');$q->execute([$request]);$r=$q->fetch();$id=(int)$r['linked_user_id'];
        stab_check($result['approved'] && $id>0 && $r['password_hash']===null && password_verify('Registered42!',sec_state($pdo,$id)['password_hash']),'registration approval activates selected password and clears request hash');
        stab_check((int)sec_state($pdo,$id)['version']===($existing?57:1) && (int)sec_state($pdo,$id)['forced']===0 && sec_events($pdo,$id)===[],'registration retains creation/approval semantics and revokes existing generation');
        stab_check(sec_history_epoch($pdo,$id)===($existing?3:1),'R3.2 registration never restores old educational rights');
        $fresh=new SecHttp($address);
        stab_check($fresh->login($result['username'],'Registered42!') && $fresh->request('/teacher/index.php')[0]===200,'approved self-selected registration password authenticates without temporary-password gate');
        if($existing)stab_check($a->request('/teacher/index.php')[0]===302 && $b->request('/teacher/index.php')[0]===302,'registration reactivation rejects both stale sessions');
        $q=$pdo->prepare("SELECT actor_user_id FROM staff_registration_events WHERE request_id=? AND event_type='approved'");$q->execute([$request]);
        stab_check($q->fetchAll(PDO::FETCH_COLUMN)===[$admin],'registration approval has exactly one attributed registration audit');
    }
}
function sec_concurrency(PDO $pdo,array $settings,string $database,int $admin,string $php): void {
    $observer=new PDO('mysql:host='.$settings['host'].';port='.($settings['port']??3306).';charset=utf8mb4',$settings['user'],$settings['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    // Test-only writes give both transactions InnoDB IDs before their credential operation.
    $pdo->exec('CREATE TABLE sec001_concurrency_barrier(id INT PRIMARY KEY,attempt INT NOT NULL) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO sec001_concurrency_barrier VALUES(0,0),(1,0)');
    foreach([false,true] as $mixed) {
        $id=sec_user($pdo,'concurrent_'.(int)$mixed);$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,71,0,NOW())')->execute([$id]);
        $pdo->beginTransaction();personnel_password_lock_target($pdo,$id);$children=[];
        try {
            foreach([0,1] as $i) {
                $child=proc_open([$php,__FILE__,'--worker',$database], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                if(!is_resource($child))throw new RuntimeException('Cannot start concurrent worker');
                stream_set_timeout($pipes[1],15);stream_set_timeout($pipes[2],15);
                fwrite($pipes[0],json_encode(['actor'=>$admin,'id'=>$id,'worker'=>$i,'mixed'=>$mixed && $i===1,'password'=>$i===0?'ConcurrentFirst42!':'ConcurrentSecond42!'],JSON_THROW_ON_ERROR));fclose($pipes[0]);
                $children[]=[$child,$pipes];
            }
            // Both workers block on the parent-held target row; release only once both reached their operation.
            $connections=[];
            foreach($children as [$child,$pipes]) {
                $ready=trim((string)fgets($pipes[1]));
                stab_check(preg_match('/\Aready ([0-9]+)\z/',$ready,$match)===1,'concurrent worker starts operation');
                $connections[]=(int)$match[1];
            }
            $waiting=0;
            for($attempt=0;$attempt<50;$attempt++) {
                // InnoDB may queue the second waiter behind the first, rather than the parent.
                $q=$observer->prepare("SELECT COUNT(DISTINCT w.requesting_trx_id) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id JOIN information_schema.INNODB_LOCKS l ON l.lock_id=w.requested_lock_id WHERE t.trx_mysql_thread_id IN (?,?) AND l.lock_index='PRIMARY' AND l.lock_table=? AND l.lock_data=?");
                $q->execute([$connections[0],$connections[1],'`'.$database.'`.`users`',(string)$id]);
                $waiting=(int)$q->fetchColumn();
                if($waiting===2)break;usleep(100000);
            }
            stab_check($waiting===2,'two independent DB transactions overlap and wait for the same target lock (observed '.$waiting.')');
            $pdo->commit();
            foreach($children as [$child,$pipes]) {
                $output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
                stab_check(proc_close($child)===0 && trim($output)==='done' && $errors==='','concurrent operation completes without partial failure');
            }
        } finally {
            if($pdo->inTransaction())$pdo->rollBack();
            foreach($children as [$child,$pipes])if(is_resource($child)) {
                proc_terminate($child);
                foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);
                proc_close($child);
            }
        }
        $state=sec_state($pdo,$id);$events=sec_events($pdo,$id);
        stab_check((int)$state['version']===73 && (int)$state['forced']===1 && count($events)===2 && $events[0]===['actor_user_id'=>$admin,'action'=>'admin_reset'] && $events[1]===$events[0],$mixed?'import/reset concurrency preserves both increments and audits':'reset/reset concurrency preserves both increments and audits');
        stab_check(password_verify('ConcurrentFirst42!',$state['password_hash']) xor password_verify('ConcurrentSecond42!',$state['password_hash']),'concurrent final hash belongs to exactly one complete operation');
    }
}

if(defined('SEC001_HELPERS_ONLY') && SEC001_HELPERS_ONLY===true)return;
if(($argv[1]??'')==='--isolation-only'){sec_isolation();exit;}
if(($argv[1]??'')==='--inventory') {
    echo json_encode(array_merge(sec_webroot_files(),['includes/staff_registration_service.php','tests/sec001_personnel.php','tests/stab001_installation.php','database/schema.sql']),JSON_THROW_ON_ERROR);exit;
}
$path=getenv('SEC001_TEST_CONFIG');
if(!$path || !is_file($path)){fwrite(STDERR,"NOT RUN: set SEC001_TEST_CONFIG to private disposable-server configuration\n");exit(2);}
$settings=require $path;
if(($settings['disposable']??false)!==true){fwrite(STDERR,"BLOCKED: disposable-server opt-in required\n");exit(2);}
$pdo=new PDO('mysql:host='.$settings['host'].';port='.($settings['port']??3306).';charset=utf8mb4',$settings['user'],$settings['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$php=getenv('SEC001_PHP_BIN')?:PHP_BINARY;
$databasePrefix=stab_database_prefix($settings,'sec001');

if(($argv[1]??'')==='--worker') {
    $database=$argv[2]??'';if(!preg_match('/\A'.$databasePrefix.'[a-f0-9]{16}\z/',$database))exit(2);$pdo->exec('USE `'.$database.'`');
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=10');
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE sec001_concurrency_barrier SET attempt=attempt+1 WHERE id=?')->execute([(int)$input['worker']]);
        echo 'ready '.$pdo->query('SELECT CONNECTION_ID()')->fetchColumn()."\n";flush();
        if($input['mixed'])import_personnel_row($pdo,['concurrent_1',$input['password'],'آزمایشی','ساختگی','دبیر'],['username'=>0,'password'=>1,'first_name'=>2,'last_name'=>3,'position_title'=>4],(int)$input['actor']);
        else personnel_password_admin_reset($pdo,(int)$input['actor'],(int)$input['id'],$input['password']);
        $pdo->commit();
    } catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    echo "done\n";exit;
}
$database=$databasePrefix.bin2hex(random_bytes(8));
$created=false;
try {
    echo 'Engine '.$pdo->query('SELECT VERSION()')->fetchColumn().'; PHP '.PHP_VERSION."\n";
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$created=true;$pdo->exec('USE `'.$database.'`');
    stab_sql($pdo,file_get_contents(__DIR__.'/../database/schema.sql'));
    $admin=sec_user($pdo,'sec_admin','admin');
    $only=str_starts_with($argv[1]??'','--control=')?substr($argv[1],10):'';
    if(($argv[1]??'')==='--concurrency-only') {
        sec_concurrency($pdo,$settings,$database,$admin,$php);
    } elseif($only!=='') {
        if(!in_array($only,['generation','forced','audit','actor','password'],true))throw new RuntimeException('Invalid control');
        sec_controls($pdo,$admin,$only);
    } else {
        sec_isolation();sec_database_tests($pdo,$admin);
        sec_http_tests($pdo,$settings,$database,$admin,$php);sec_concurrency($pdo,$settings,$database,$admin,$php);
        stab_check((int)$pdo->query('SELECT COUNT(*) FROM personnel_password_events e LEFT JOIN users u ON u.id=e.user_id LEFT JOIN users a ON a.id=e.actor_user_id WHERE u.id IS NULL OR a.id IS NULL')->fetchColumn()===0,'no orphan password audit records');
    }
    echo "PASS: SEC-001 complete\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();
    if($created)$pdo->exec('DROP DATABASE `'.$database.'`');
}
