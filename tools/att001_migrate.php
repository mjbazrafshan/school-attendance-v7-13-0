<?php
declare(strict_types=1);

require_once is_file(__DIR__.'/att001_schema.php')
    ? __DIR__.'/att001_schema.php' : dirname(__DIR__).'/includes/att001_schema.php';

function att001_migration_steps(string $sql): array
{
    $sql = preg_replace('/^--[^\r\n]*\R/','',$sql);
    $steps = array_values(array_filter(array_map('trim',explode(';',$sql))));
    if (count($steps)!==8) throw new RuntimeException('Unexpected ATT-001 migration step count.');
    return $steps;
}

/** Execute only from a known complete prefix. Used under a private maintenance lock or by disposable QA. */
function att001_apply(PDO $pdo, string $sql, array $metadata): int
{
    $steps = att001_migration_steps($sql);
    $states = $metadata['schema_sha256'] ?? [];
    if (!is_array($states) || count($states)!==count($steps)+1 ||
        count(array_unique($states))!==count($states) || !hash_equals($metadata['sql_sha256'] ?? '',hash('sha256',$sql))) {
        throw new RuntimeException('Migration checksums are invalid.');
    }
    $start = array_search(att001_schema_digest($pdo),$states,true);
    if ($start===false) throw new RuntimeException('Unrecognized source or partial schema. Recover the verified source before proceeding.');
    for ($i=$start; $i<count($steps); $i++) {
        if (!hash_equals($states[$i],att001_schema_digest($pdo))) throw new RuntimeException('Migration preflight changed.');
        $pdo->exec($steps[$i]);
        if (!hash_equals($states[$i+1],att001_schema_digest($pdo))) throw new RuntimeException('Unexpected schema after DDL. Keep maintenance active.');
    }
    return count($steps)-$start;
}

function att001_private_file(string $path): string
{
    $stat = @lstat($path);
    if ($stat===false || ($stat['mode'] & 0170077)!==0100000 || $stat['nlink']!==1
        || !function_exists('posix_geteuid') || $stat['uid']!==posix_geteuid() || realpath($path)!==$path) {
        throw new RuntimeException('A private, owner-only regular file with an absolute path is required.');
    }
    return $path;
}

function att001_files(string $root): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isLink() || !$file->isFile()) throw new RuntimeException('Unexpected checkpoint member.');
        $files[substr($file->getPathname(),strlen($root)+1)] = hash_file('sha256',$file->getPathname());
    }
    ksort($files);
    return $files;
}

function att001_runtime_manifest(): array
{
    $bytes = file_get_contents(__DIR__.'/runtime-sha256.json');
    $files = json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
    foreach (['includes/app.php','includes/att001_schema.php','includes/recovery_maintenance.php',
        'admin/attendance_history.php','admin/workload_helpers.php','teacher/index.php','teacher/attendance.php'] as $required) {
        if (!isset($files[$required])) throw new RuntimeException('Runtime manifest is incomplete.');
    }
    foreach ($files as $name=>$hash) {
        if (!is_string($name) || !preg_match('~\A[a-zA-Z0-9_.-]+(?:/[a-zA-Z0-9_.-]+)*\z~',$name)
            || array_intersect(['.','..'],explode('/',$name))
            || !is_string($hash) || !preg_match('/\A[a-f0-9]{64}\z/',$hash)) throw new RuntimeException('Runtime manifest is invalid.');
    }
    return [$files,hash('sha256',$bytes)];
}

function att001_checkpoint(string $folder,string $root,PDO $pdo,string $id,string $runtimeHash): void
{
    $files = att001_files($root);
    $archive = new ZipArchive();
    if ($archive->open("$folder/files.zip",ZipArchive::CREATE|ZipArchive::EXCL)!==true) throw new RuntimeException('Checkpoint archive already exists or could not be opened.');
    foreach ($files as $name=>$hash) {
        if (!$archive->addFile("$root/$name",$name)) throw new RuntimeException('Checkpoint file could not be added.');
    }
    if (!$archive->close() || $archive->open("$folder/files.zip")!==true) throw new RuntimeException('Checkpoint archive could not be sealed.');
    foreach ($files as $name=>$hash) {
        if (hash('sha256',$archive->getFromName($name))!==$hash) throw new RuntimeException('Checkpoint member differs.');
    }
    $archive->close();
    $snapshot = transfer_snapshot($pdo);
    $password = bin2hex(random_bytes(32));
    $encrypted = transfer_encrypt($snapshot,$password);
    transfer_validate_snapshot($pdo,transfer_decrypt($encrypted,$password));
    foreach (['database.backup'=>$encrypted,'checkpoint.json'=>json_encode([
        'id'=>$id,'root'=>$root,'database'=>$pdo->query('SELECT DATABASE()')->fetchColumn(),'runtime_sha256'=>$runtimeHash,
        'files'=>$files,'archive_sha256'=>hash_file('sha256',"$folder/files.zip"),
        'db_sha256'=>hash('sha256',$encrypted),'backup_password'=>$password,
    ],JSON_THROW_ON_ERROR)] as $name=>$bytes) {
        $handle = fopen("$folder/$name",'xb');
        if (!$handle || fwrite($handle,$bytes)!==strlen($bytes) || !fflush($handle) || !fsync($handle)) {
            throw new RuntimeException('Checkpoint could not be sealed.');
        }
        fclose($handle);
    }
}

function att001_load_checkpoint(string $folder,string $root,PDO $pdo,string $id): array
{
    $proof = json_decode(file_get_contents(att001_private_file("$folder/checkpoint.json")),true,512,JSON_THROW_ON_ERROR);
    $backup = file_get_contents(att001_private_file("$folder/database.backup"));
    $archive = att001_private_file("$folder/files.zip");
    if (($proof['id'] ?? null)!==$id || ($proof['root'] ?? null)!==$root
        || ($proof['database'] ?? null)!==$pdo->query('SELECT DATABASE()')->fetchColumn()
        || !hash_equals($proof['files']['config/config.php'],hash_file('sha256',"$root/config/config.php"))
        || !hash_equals($proof['archive_sha256'],hash_file('sha256',$archive))
        || !hash_equals($proof['db_sha256'],hash('sha256',$backup))) throw new RuntimeException('Checkpoint identity differs.');
    return [$proof,transfer_decrypt($backup,$proof['backup_password'])];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (is_file(__DIR__.'/att_r35_host.php') && is_file(__DIR__.'/PACKAGE-MANIFEST.json')) exit(1);
    if (PHP_SAPI !== 'cli' || !in_array($argc,[3,4],true)) {
        exit("Usage: php att001_migrate.php begin /app | {checkpoint,apply,activate,recover} /app /private/checkpoint-directory\n");
    }
    umask(0077);
    ini_set('display_errors','0');
    try {
        $shared = is_file(__DIR__.'/recovery_maintenance.php') ? __DIR__ : dirname(__DIR__).'/includes';
        require_once "$shared/recovery_maintenance.php";
        require_once "$shared/data_transfer.php";
        $action = $argv[1];
        $root = realpath($argv[2]);
        if ($root===false || $root!==$argv[2] || !is_dir($root)) throw new RuntimeException('Use the canonical installed root.');
        $config = require att001_private_file("$root/config/config.php");
        if (!preg_match('/\A127\.0\.0\.1;port=[0-9]{1,5}\z/',$config['db_host'] ?? '')
            || !preg_match('/\Aqa_[a-z0-9_]+\z/',$config['db_name'] ?? '')) {
            throw new RuntimeException('This test build requires a disposable local database.');
        }
        $maintenance = new RecoveryMaintenance($root,$config['recovery_state_root'] ?? dirname($root),$root);
        if ($action==='begin' && $argc===3) {
            $maintenance->beginUpgrade();
            echo "ATT-001 maintenance active and admitted requests drained.\n";
            exit(0);
        }
        if ($argc!==4 || !in_array($action,['checkpoint','apply','activate','recover'],true)) throw new RuntimeException('Unknown operator action.');
        [$folder,$uid] = ExportTempFiles::privateLocation($argv[3],[$root]);
        $stat = lstat($folder);
        if ($stat['uid']!==$uid || ($stat['mode'] & 0170777)!==0040700) throw new RuntimeException('Checkpoint directory is not private.');
        $id = $maintenance->holdUpgrade();
        $pdo = new PDO('mysql:host='.$config['db_host'].';dbname='.$config['db_name'].';charset=utf8mb4',
            $config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES=>false]);
        if (!preg_match('/\A10\.11\..*MariaDB/i',$pdo->query('SELECT VERSION()')->fetchColumn())) {
            throw new RuntimeException('ATT-001 requires the verified MariaDB series.');
        }
        $sqlPath = is_file(__DIR__.'/upgrade_att001.sql') ? __DIR__.'/upgrade_att001.sql' : dirname(__DIR__).'/database/upgrade_att001.sql';
        $sql = file_get_contents($sqlPath);
        $metadata = json_decode(file_get_contents(__DIR__.'/att001-schema.json'),true,512,JSON_THROW_ON_ERROR);
        $current = att001_schema_digest($pdo);
        if ($action==='checkpoint') {
            if ($current!==$metadata['schema_sha256'][0]) throw new RuntimeException('Checkpoint requires the exact source schema.');
            [, $runtimeHash] = att001_runtime_manifest();
            att001_checkpoint($folder,$root,$pdo,$id,$runtimeHash);
        } else {
            [$proof,$snapshot] = att001_load_checkpoint($folder,$root,$pdo,$id);
            if ($action==='apply') {
                att001_apply($pdo,$sql,$metadata);
            } elseif ($action==='activate') {
                if ($current!==ATT001_TARGET_SCHEMA) throw new RuntimeException('Target schema has not been verified.');
                [$expected,$runtimeHash] = att001_runtime_manifest();
                if (!hash_equals($proof['runtime_sha256'],$runtimeHash)) throw new RuntimeException('Runtime manifest differs from the checkpoint.');
                foreach ($expected as $name=>$hash) {
                    $file = "$root/$name";
                    if (!is_file($file) || realpath($file)!==$file || !hash_equals($hash,hash_file('sha256',$file))) {
                        throw new RuntimeException('Installed runtime differs.');
                    }
                }
                $maintenance->complete();
            } else {
                if ($current!==$metadata['schema_sha256'][0] || att001_files($root)!==$proof['files']) {
                    throw new RuntimeException('Restore the original files and recreate the original schema before recovery.');
                }
                transfer_restore($pdo,$snapshot,'att001_recovery',$proof['db_sha256']);
                $after = transfer_snapshot($pdo);
                $volatile = array_flip(['system_security_state','data_transfer_events','student_login_otp_requests',
                    'student_registration_requests','student_guardian_verifications','staff_registration_requests']);
                if ($current!==att001_schema_digest($pdo) || array_diff_key($after['tables'],$volatile)!==array_diff_key($snapshot['tables'],$volatile)) {
                    throw new RuntimeException('Recovered checkpoint does not match.');
                }
                $maintenance->complete();
            }
        }
        echo "ATT-001 $action verified.\n";
    } catch (Throwable) {
        fwrite(STDERR,"ATT-001 stopped. Review private preflight, checkpoints and schema state before reopening.\n");
        exit(1);
    }
}
