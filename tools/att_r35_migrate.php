<?php
declare(strict_types=1);

// Only runs from a verified, privately extracted 7.13.0 migration package.
if (PHP_SAPI!=='cli' || realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__) exit(1);
umask(0077);
date_default_timezone_set('Asia/Tehran');
ini_set('display_errors','0');
require_once __DIR__.'/att001_migrate.php';
require_once __DIR__.'/att_r31_migrate.php';
require_once __DIR__.'/recovery_maintenance.php';
require_once __DIR__.'/data_transfer.php';
require_once __DIR__.'/attendance_history_access.php';

require_once __DIR__.'/att_r35_host.php';

final class R35Stop extends RuntimeException {}

function r35_check(bool $ok,string $reason): void
{
    if (!$ok) throw new R35Stop($reason);
}

function r35_json(string $path): array
{
    return json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
}

function r35_seal(string $path,array $record): void
{
    $bytes=json_encode($record,JSON_THROW_ON_ERROR);
    $f=fopen($path,'xb');
    r35_check($f && fwrite($f,$bytes)===strlen($bytes) && fflush($f) && fsync($f),'checkpoint write');
    fclose($f);
}

function r35_runtime(string $root,bool $target): string
{
    [$destination,$digest]=att001_runtime_manifest();
    $source=r35_json(__DIR__.'/source-runtime-sha256.json');
    r35_check(isset($source['includes/version.php'],$source['includes/app.php']) && !array_diff_key($source,$destination),
        'source inventory');
    $optional=[
        'includes/initial_admin.php'=>'e74c577142c5564ae01fbf931ac84d65d24e393a060195f23b16106ae7f0dec3',
        'config/config.example.php'=>'ff0b6d02db3b9a0b79074b18d6aef14f1a4c0933257cbd45abc399e578ba9d08',
    ];
    foreach ($optional as $name=>$hash) {
        r35_check(!file_exists("$root/$name") || hash_file('sha256',"$root/$name")===$hash,'unexpected installer helper');
    }
    foreach ($destination as $name=>$hash) {
        $path="$root/$name";
        $expected=$target?$hash:($source[$name]??null);
        r35_check($expected===null ? !file_exists($path) && !is_link($path) :
            is_file($path) && realpath($path)===$path && hash_file('sha256',$path)===$expected,'runtime mismatch');
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $file) {
        $path=substr($file->getPathname(),strlen($root)+1);
        r35_check(!$file->isLink() && (!preg_match('/\.(php[0-9]*|phtml|phar|js|mjs|css)$/iD',$path) ||
            isset($destination[$path]) || in_array($path,['config/config.php','config/config.example.php','includes/initial_admin.php'],true)),
            'unrecognized executable or symlink');
    }
    return $digest;
}

function r35_day(PDO $db): array
{
    $utc=$db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
    $today=(new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('Y-m-d');
    r35_check($today===date('Y-m-d'),'clock mismatch');
    return [$utc,$today];
}

/** Enumerate the approved R3.0-R1 gate before any ALTER. No new access tables consulted. */
function r35_reference(PDO $db,string $today): array
{
    $year=attendance_history_year($db);
    r35_check($year && $year['starts_on'] && $year['starts_on']<$today,'confirmed year and elapsed school day required');
    $last=min($today,attendance_history_year_end($year['starts_on']));
    $q=$db->prepare('SELECT z.*,r.class_id,r.valid_from,r.valid_until,a.class_id assigned_class,a.subject_id assigned_subject
        FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
        JOIN teaching_assignments a ON a.id=z.assignment_id WHERE r.academic_year_id=? ORDER BY z.id');
    $q->execute([$year['id']]);
    $slots=$q->fetchAll();
    $rights=$excluded=$bells=[];
    $restrict=attendance_restrict_to_scheduled_day($db);
    foreach ($slots as $slot) {
        $date=max($year['starts_on'],$slot['valid_from']);
        $offset=($slot['weekday']-attendance_history_day($date)+7)%7;
        for ($d=new DateTimeImmutable("$date +$offset days"); ($day=$d->format('Y-m-d'))<min($slot['valid_until'],$last);
            $d=$d->modify('+7 days')) {
            $bell=implode(':',[$slot['class_id'],$day,$slot['shift'],$slot['period_no']]);
            r35_check(!isset($bells[$bell]) && $slot['assigned_class']===$slot['class_id'] &&
                $slot['assigned_subject']===$slot['subject_id'],'ambiguous timetable or assignment');
            $bells[$bell]=true;
            foreach (array_filter([$slot['teacher_id'],$slot['co_teacher_id']]) as $teacher) {
                $key=implode(':',[$year['id'],$slot['class_id'],$day,$slot['id'],$teacher]);
                $context=attendance_history_known_slot($db,$slot['id'],$teacher,$day);
                if (!$context || $context['cancelled'] || !attendance_slot_editable($restrict,$slot['weekday'],attendance_history_day($day))) {
                    $excluded[$key]=!$context?'inactive':($context['cancelled']?'cancelled':'restricted');
                    continue;
                }
                $students=attendance_history_roster($db,$slot['class_id'],$day);
                r35_check($students!==null,'missing or ambiguous roster');
                if (!$students) {
                    $excluded[$key]='empty';
                    continue;
                }
                $ids=array_map('intval',array_column($students,'id'));
                sort($ids,SORT_NUMERIC);
                $session=attendance_bell_session($db,$context,$day);
                $marks=[];
                if ($session) {
                    $records=$db->prepare('SELECT student_id FROM attendance_records WHERE session_id=?');
                    $records->execute([$session['id']]);
                    $marks=$records->fetchAll(PDO::FETCH_COLUMN);
                    r35_check(!attendance_roster_mismatch($db,$session['id'],$ids,$marks),'session roster mismatch');
                }
                $rights[$key]=[$marks?'correct':'enter',$session['id']??null,(int)($session['revision']??0),
                    hash('sha256',json_encode(['r32-v1',$ids],JSON_THROW_ON_ERROR))];
            }
        }
    }
    ksort($rights);
    return [$rights,$excluded];
}

// Row order can change under ALTER. Compare the multiset of all prior columns, including duplicates.
function r35_preserved(PDO $db,array $snapshot,int $step,bool $recovered=false): void
{
    $volatile=['system_security_state','data_transfer_events','student_login_otp_requests',
        'student_registration_requests','student_guardian_verifications','staff_registration_requests'];
    foreach ($snapshot['tables'] as $name=>$entry) {
        if ($recovered && in_array($name,$volatile,true)) continue;
        $fields=implode(',',array_map('transfer_identifier',$entry['columns']));
        $rows=$db->query("SELECT $fields FROM ".transfer_identifier($name))->fetchAll(PDO::FETCH_NUM);
        $expected=$entry['rows'];
        sort($expected);
        sort($rows);
        r35_check($expected===$rows,"prior rows differ in $name");
    }
    if ($step>0) r35_check(!$db->query('SELECT 1 FROM users WHERE history_access_epoch<>1 LIMIT 1')->fetchColumn(),'account epoch changed');
    if ($step===4) r35_check(!$db->query('SELECT 1 FROM attendance_change_log WHERE history_policy_id IS NOT NULL
        OR history_slot_id IS NOT NULL OR session_revision IS NOT NULL LIMIT 1')->fetchColumn(),'prior audit changed');
    transfer_assert_foreign_keys($db);
}

function r35_run(array $args): array
{
    $hostPath=null;
    if (($args[1]??null)==='--host') {
        $hostPath=$args[2]??'';
        array_splice($args,1,2);
    }
    [, $action,$root]=$args+[1=>null,2=>null];
    r35_check(in_array($action,['preflight','begin','checkpoint','apply','verify','activate','recover'],true)
        && count($args)===(in_array($action,['preflight','begin'],true)?3:4),'arguments');
    r35_check(is_string($root) && realpath($root)===$root && is_dir($root),'canonical app path');
    $manifest=r35_json(__DIR__.'/PACKAGE-MANIFEST.json');
    foreach ($manifest['files'] as $file=>$info) {
        r35_check(basename($file)===$file && hash_file('sha256',__DIR__.'/'.$file)===$info['sha256'],'migration package mismatch');
    }
    $config=require att001_private_file("$root/config/config.php");
    $copy=$pin=null;
    $owner=[];
    $storage=dirname($root);
    if ($hostPath!==null) {
        [$db,$copy,$pin,$owner]=R35Host::connect($hostPath,$root,$config,$action,$args[3]??null);
        $storage=dirname($hostPath);
    } else {
        r35_check(preg_match('/^127\.0\.0\.1;port=[0-9]{1,5}$/D',$config['db_host']??'')===1 &&
            preg_match('/^qa_[a-f0-9]{16}$/D',$config['db_user']??'')===1 &&
            preg_match('/^qa_[a-f0-9]{16}_[a-z0-9_]+$/D',$config['db_name']??'')===1 &&
            str_starts_with($config['db_name'],$config['db_user'].'_'),'disposable local QA only');
        $db=new PDO('mysql:host='.$config['db_host'].';dbname='.$config['db_name'].';charset=utf8mb4',
            $config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    }
    [$version,$user,$fk,$checks]=$db->query("SELECT VERSION(),SUBSTRING_INDEX(CURRENT_USER(),'@',1),
        @@session.foreign_key_checks,@@session.check_constraint_checks")->fetch(PDO::FETCH_NUM);
    r35_check(preg_match('/^(10\.11|11\.4)\.\d+-MariaDB/i',$version)===1 && $user===$config['db_user'] && $fk && $checks,
        'database identity or integrity settings');
    if ($action==='preflight') {
        $db->exec('SET SESSION TRANSACTION READ ONLY');
    } else {
        $guard=new RecoveryMaintenance($root,$config['recovery_state_root']??dirname($root),$root);
        if ($action!=='begin') {
            [$folder,$uid]=ExportTempFiles::privateLocation($args[3],[$root]);
            r35_check(fileowner($folder)===$uid && (fileperms($folder)&07777)===0700,'private checkpoint required');
            $id=$guard->holdUpgrade();
            if ($copy) r35_check(r35_json(att001_private_file("$storage/window.json"))===['id'=>$id,'pin'=>$pin],
                'maintenance window differs');
        }
    }
    $schema=att001_schema_digest($db);
    $step=array_search($schema,ATT_R31_STATES,true);
    r35_check($step!==false,'unknown schema');
    r35_check(!$db->query("SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
        UNION ALL SELECT 1 FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE()
        UNION ALL SELECT 1 FROM information_schema.EVENTS WHERE EVENT_SCHEMA=DATABASE()
        UNION ALL SELECT 1 FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE() LIMIT 1")->fetchColumn(),'unexpected objects');
    [$utc,$today]=r35_day($db);
    if (in_array($action,['preflight','begin','checkpoint'],true)) {
        r35_check($step===0,'81-table source required');
        $runtime=r35_runtime($root,false);
        if ($copy) {
            foreach (['.htaccess','config/.htaccess','database/.htaccess','includes/.htaccess','docs/.htaccess'] as $name) {
                r35_check(is_file("$root/$name") && filesize("$root/$name")>0,'missing protection file');
            }
        }
        transfer_assert_transactional_schema($db);
        transfer_assert_serializable_schema($db);
        transfer_assert_foreign_keys($db);
        $capacity=r35_ready($db,$root,$storage,$copy,$owner);
        if ($action==='begin') {
            if ($copy) r35_check(!file_exists("$storage/window.json"),'fresh private directory required');
            $window=$guard->beginUpgrade();
            if ($copy) r35_seal("$storage/window.json",['id'=>$window,'pin'=>$pin]);
            return ['maintenance'=>true];
        }
        if ($action==='preflight') $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        [$rights,$excluded]=r35_reference($db,$today);
        r35_check(r35_day($db)[1]===$today,'cutoff crossed midnight');
        if ($action==='preflight') {
            $db->rollBack();
        } else {
            r35_check(count(scandir($folder))===2,'new empty checkpoint directory required');
            att001_checkpoint($folder,$root,$db,$id,$runtime);
            [$proof,$snapshot]=att001_load_checkpoint($folder,$root,$db,$id);
            transfer_validate_snapshot($db,$snapshot);
            r35_preserved($db,$snapshot,0);
            $drill=$copy?r35_drill($copy,$snapshot,$proof['db_sha256']):null;
            $uuid=substr($id,0,32);
            $uuid[12]='4';
            $uuid[16]='8';
            $operation=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split($uuid,4));
            $binding=hash_file('sha256',__DIR__.'/PACKAGE-MANIFEST.json');
            $record=compact('id','binding','pin','drill','operation','utc','today','rights','excluded');
            $record['proof']=hash_file('sha256',"$folder/checkpoint.json");
            $record['mac']=hash_hmac('sha256',json_encode($record,JSON_THROW_ON_ERROR),$proof['backup_password']);
            r35_seal("$folder/access.json",$record);
        }
        return ['capacity'=>$capacity,'owner_pin'=>$pin,'schema'=>$schema,'rights'=>count($rights),'excluded'=>array_count_values($excluded),'day'=>$today];
    }
    [$proof,$snapshot]=att001_load_checkpoint($folder,$root,$db,$id);
    $record=r35_json(att001_private_file("$folder/access.json"));
    $mac=$record['mac']??'';
    unset($record['mac']);
    r35_check(hash_equals(hash_hmac('sha256',json_encode($record,JSON_THROW_ON_ERROR),$proof['backup_password']),$mac),
        'access checkpoint integrity');
    r35_check($record['pin']===$pin && $record['id']===$id && $record['binding']===hash_file('sha256',__DIR__.'/PACKAGE-MANIFEST.json')
        && $record['proof']===hash_file('sha256',"$folder/checkpoint.json"),'checkpoint binding');
    if ($action==='recover') {
        r35_check($step===0 && att001_files($root)===$proof['files'],'restore original files and recreate exact source schema first');
        transfer_restore($db,$snapshot,'r35_recovery',$proof['db_sha256']);
        r35_preserved($db,$snapshot,0,true);
        $guard->complete();
        return ['recovered'=>$schema];
    }
    r35_check($record['today']===$today,'cutoff crossed midnight');
    if ($copy) {
        r35_check(att001_schema_digest($copy)===ATT001_TARGET_SCHEMA,'rehearsal database schema changed');
        r35_check(hash_equals($record['drill'],r35_drill_digest(transfer_snapshot($copy))),
            'rehearsal data changed');
    }
    $applying=$action==='apply';
    r35_check($applying || $step===4,'83-table destination required');
    r35_check(r35_runtime($root,!$applying)===$proof['runtime_sha256'],'runtime binding');
    $files=att001_files($root);
    [$targetFiles]=att001_runtime_manifest();
    r35_check(!array_diff_key($files,$proof['files'],$targetFiles),'unrecognized file added during migration');
    foreach ($proof['files'] as $name=>$hash) {
        if ($applying || !isset($targetFiles[$name])) {
            r35_check(($files[$name]??null)===$hash,'private or unchanged file differs');
        }
    }
    r35_preserved($db,$snapshot,$step);
    r35_check(!file_exists("$folder/applied.json") || $step===4,'completed schema changed');
    $steps=$applying?att_r31_apply($db):0;
    r35_check(att001_schema_digest($db)===ATT_R31_TARGET_SCHEMA,'target fingerprint');
    if ($steps) r35_preserved($db,$snapshot,4);
    $plan=AttendanceHistoryAccess::legacyPreview($db,$record['rights'],'R35-C '.$id,$record['utc'],$record['operation']);
    $seal="$folder/applied.json";
    $completed=file_exists($seal);
    r35_check($applying || $completed,'apply receipt required');
    if ($completed || $db->query('SELECT 1 FROM attendance_history_access_policies LIMIT 1')->fetchColumn()) {
        $stored=[];
        foreach ($db->query('SELECT p.academic_year_id,p.class_id,p.valid_from,g.slot_id,g.teacher_id
            FROM attendance_history_access_policies p JOIN attendance_history_access_grants g ON g.policy_id=p.id')
            ->fetchAll(PDO::FETCH_NUM) as $row) $stored[implode(':',$row)]=true;
        $missing=count(array_diff_key($record['rights'],$stored));
        $extra=count(array_diff_key($stored,$record['rights']));
        r35_check(!$missing && !$extra,"grant difference missing=$missing extra=$extra");
    }
    $receipt=$plan->apply($db,null,false,$completed || !$applying);
    if ($completed) {
        r35_check(r35_json(att001_private_file($seal))===$receipt,'changed migration receipt');
    } else {
        r35_seal($seal,$receipt);
    }
    r35_check(r35_day($db)[1]===$today,'cutoff crossed midnight');
    if ($copy && $action==='activate') {
        r35_check(is_file("$folder/verified.json") && $owner['expires']>time() && r35_json(att001_private_file("$folder/verified.json"))===$receipt,
            'fresh destination verification required');
    }
    if ($copy && $action==='verify' && !file_exists("$folder/verified.json")) r35_seal("$folder/verified.json",$receipt);
    if ($action==='activate') $guard->complete();
    return ['schema'=>ATT_R31_TARGET_SCHEMA,'ddl'=>$steps,'policies'=>count($receipt['policy_ids'])]+$receipt['comparison'];
}

$start=hrtime(true);
try {
    $result=r35_run($argv);
    printf("R35 %s %s %.2f ms peak=%d bytes\n",$argv[1]==='--host'?$argv[3]:$argv[1],json_encode($result,JSON_THROW_ON_ERROR),
        (hrtime(true)-$start)/1e6,memory_get_peak_usage(true));
} catch (Throwable $e) {
    $reason=$e instanceof R35Stop || $e instanceof AttendanceHistoryError ? $e->getMessage() :
        'check private backup, schema, access and locks';
    fwrite(STDERR,"R35 stopped: $reason. Keep ingress closed.\n");
    exit(1);
}
