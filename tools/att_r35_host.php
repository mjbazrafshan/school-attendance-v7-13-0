<?php
declare(strict_types=1);

/** Private CLI only. Never loaded by the application. */
final class R35Host
{
    private static ?PDO $admitted=null;
    public static function admitted(PDO $db): bool
    {
        return PHP_SAPI==='cli' && self::$admitted===$db;
    }

    private static function privateDir(string $path,array $public): void
    {
        [$canonical,$uid]=ExportTempFiles::privateLocation($path,$public);
        r35_check($path===$canonical && fileowner($path)===$uid && (fileperms($path)&07777)===0700
            && is_writable($path),'private writable 0700 directory required');
    }

    public static function connect(string $planPath,string $root,array $config,string $action,?string $checkpoint): array
    {
        r35_check(PHP_SAPI==='cli' && realpath($_SERVER['SCRIPT_FILENAME'])===__DIR__.'/att_r35_migrate.php',
            'packaged CLI only');
        $plan=r35_json(att001_private_file($planPath));
        $meta=r35_json(__DIR__.'/RELEASE-METADATA.json');
        $public=[$root,$plan['webroot']];
        $parent=dirname($planPath);
        $state=$config['recovery_state_root']??dirname($root);
        self::privateDir($parent,$public);
        self::privateDir($parent.'/point',$public);
        self::privateDir($state,$public);
        self::privateDir(__DIR__,$public);
        r35_check(realpath($plan['webroot'])===$plan['webroot'] &&
            str_starts_with($root.'/',$plan['webroot'].'/') && $root===$plan['root'] &&
            $state===$plan['state'] && $plan['uid']===posix_geteuid() &&
            ($checkpoint===null || $checkpoint===$parent.'/point') &&
            $meta['application_version']==='7.13.0' && $meta['source_tree']===$plan['tree'] &&
            $meta['source_schema_sha256']===ATT001_TARGET_SCHEMA && $meta['target_schema_sha256']===ATT_R31_TARGET_SCHEMA,
            'destination paths, UID or package differ');
        if (in_array($action,['preflight','begin'],true)) {
            $gate=$state.'/school-recovery-'.substr(hash('sha256',$root),0,32);
            r35_check(count(scandir($parent.'/point'))===2 && !file_exists("$parent/window.json") &&
                !is_link($gate) && !file_exists("$gate/maintenance") && !is_link("$gate/maintenance"),
                'empty checkpoint and no existing maintenance required');
        }
        $host=$config['db_host'];
        $name=$config['db_name'];
        $user=$config['db_user'];
        $scratch=$plan['scratch'];
        r35_check(in_array($host,['localhost','127.0.0.1'],true)
            || (preg_match('/^127\.0\.0\.1;port=[0-9]{1,5}$/D',$host) && preg_match('/^qa_[a-f0-9]{16}$/D',$user)),
            'local database required');
        r35_check($name===$plan['database'] && $host===$plan['host'] && $user===$plan['account'] &&
            preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$name) && preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$user)
            && preg_match('/^[a-zA-Z0-9_]{1,55}_r35check$/D',$scratch) && strcasecmp($scratch,$name)!==0,
            'database or rehearsal target differs');
        $open=static fn(string $schema)=>new PDO("mysql:host=$host;dbname=$schema;charset=utf8mb4",
            $user,$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false]);
        $db=$open($name);
        $copy=$open($scratch);
        foreach ([$name=>$db,$scratch=>$copy] as $expected=>$connection) {
            [$actual,$server,$account,$charset,$fk,$checks]=$connection->query("SELECT DATABASE(),@@hostname,
                SUBSTRING_INDEX(CURRENT_USER(),'@',1),@@character_set_database,@@foreign_key_checks,@@check_constraint_checks")
                ->fetch(PDO::FETCH_NUM);
            r35_check($actual===$expected && $server===$plan['server'] && $account===$user && $charset==='utf8mb4'
                && $fk && $checks,'database server, account, charset or constraints differ');
        }
        $binding=$plan;
        unset($binding['authorize'],$binding['expires']);
        ksort($binding);
        $pin=hash('sha256',json_encode([$binding,$parent,hash_file('sha256',__DIR__.'/PACKAGE-MANIFEST.json'),
            hash_file('sha256',"$root/config/config.php")],JSON_THROW_ON_ERROR));
        if ($action!=='preflight') {
            r35_check($plan['ingress_closed']===true && $plan['writers_stopped']===true && $plan['single_host']===true
                && $plan['backup_offsite']===true && is_int($plan['expires']) && $plan['expires']>time()
                && $plan['expires']<=time()+86400 && hash_equals("$action:$pin",$plan['authorize']??''),
                'explicit owner authorization or external maintenance missing');
            if (in_array($action,['apply','verify','activate'],true)) self::$admitted=$db;
        }
        return [$db,$copy,$pin,$plan];
    }
}

function r35_ready(PDO $db,string $root,string $storage,?PDO $copy,array $plan): array
{
    r35_check(PHP_INT_SIZE===8 && in_array(PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,['8.1','8.4'],true)
        && (!$copy || PHP_MINOR_VERSION===4),'64-bit PHP 8.4 required on host');
    foreach (['pdo_mysql','openssl','zip','zlib','posix','mbstring','simplexml','session'] as $module) {
        r35_check(extension_loaded($module),"missing PHP extension $module");
    }
    if ($copy) {
        r35_check(!$copy->query('SHOW FULL TABLES')->fetchColumn() &&
            !$copy->query("SELECT 1 FROM information_schema.EVENTS WHERE EVENT_SCHEMA=DATABASE()
             UNION ALL SELECT 1 FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE() LIMIT 1")->fetchColumn(),
            'rehearsal database must be empty');
    }
    $dbBytes=(int)$db->query('SELECT SUM(DATA_LENGTH+INDEX_LENGTH) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn();
    $files=0;
    $largest=0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $file) {
        $size=$file->getSize();
        $largest=max($size,$largest);
        $files+=$size;
    }
    $required=3*$files+3*TRANSFER_MAX_UPLOAD_BYTES+67108864;
    $available=disk_free_space($storage);
    r35_check($available!==false && $available>=$required && disk_free_space($root)>=$files+33554432,'insufficient filesystem capacity');
    if ($copy) {
        r35_check(is_int($plan['quota_free']) && $plan['quota_free']>=$required &&
            is_int($plan['db_free']) && $plan['db_free']>=3*$dbBytes+67108864,'insufficient confirmed hosting quota');
    }
    transfer_require_memory($largest+TRANSFER_MAX_PLAIN_BYTES);
    // Exercise the real encoder, limits, decryption and validation without writing a backup.
    $snapshot=transfer_snapshot($db);
    $key=bin2hex(random_bytes(32));
    $bytes=transfer_encrypt($snapshot,$key);
    $restored=transfer_decrypt($bytes,$key);
    transfer_validate_snapshot($db,$restored);
    r35_check($restored===$snapshot,'backup round trip failed');
    return ['php'=>PHP_VERSION,'sql_mode'=>$db->query('SELECT @@session.sql_mode')->fetchColumn(),
        'plain_limit'=>TRANSFER_MAX_PLAIN_BYTES,'row_limit'=>250000,'owner_mode'=>(bool)$copy,'database_version'=>$db->query('SELECT VERSION()')->fetchColumn(),
        'memory_limit'=>ini_get('memory_limit'),'db_bytes_estimate'=>$dbBytes,'rows'=>$snapshot['total_rows'],
        'backup_bytes'=>strlen($bytes),'backup_limit'=>TRANSFER_MAX_UPLOAD_BYTES,'runtime_bytes'=>$files,
        'free_bytes'=>$available,'required_bytes'=>$required,'private_storage'=>is_writable($storage),
        'peak_bytes'=>memory_get_peak_usage(true)];
}

/** Restore only into the independently named, previously empty scratch database. */
function r35_drill(PDO $copy,array $snapshot,string $hash): string
{
    $sql=file_get_contents(__DIR__.'/source-81.sql');
    r35_check(hash('sha256',$sql)==='7863368efb2c844ff4d15ec9caf0a30176bad6cecdc684685f5bc51355da0e0b'
        && !$copy->query('SHOW FULL TABLES')->fetchColumn(),'scratch changed');
    $copy->setAttribute(PDO::ATTR_EMULATE_PREPARES,true);
    $q=$copy->query($sql);
    do { if ($q->columnCount()) $q->fetchAll(); } while ($q->nextRowset());
    $copy->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    r35_check(att001_schema_digest($copy)===ATT001_TARGET_SCHEMA,'recovery schema mismatch');
    transfer_restore($copy,$snapshot,'r35_drill',$hash);
    r35_preserved($copy,$snapshot,0,true);
    $after=transfer_snapshot($copy);
    r35_check($after['tables']['system_security_state']!==$snapshot['tables']['system_security_state'] &&
        count($after['tables']['data_transfer_events']['rows'])===count($snapshot['tables']['data_transfer_events']['rows'])+1,
        'recovery audit or session rotation failed');
    return r35_drill_digest($after);
}

// Pin even the rotated security generation, expired OTPs and new recovery audit event.
function r35_drill_digest(array $snapshot): string
{
    $context=hash_init('sha256');
    foreach ($snapshot['tables'] as $name=>$table) {
        sort($table['rows']);
        hash_update($context,serialize([$name,$table]));
    }
    return hash_final($context);
}
