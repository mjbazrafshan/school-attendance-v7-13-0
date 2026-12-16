<?php
/** Disposable MariaDB round-trip and failpoint checks using real PDO transactions. */
declare(strict_types=1);

define('SEC001_HELPERS_ONLY', true);
require __DIR__ . '/sec001_personnel.php';
require __DIR__ . '/../includes/data_transfer.php';

final class OpsPdo extends PDO
{
    public ?Closure $beforeQuery = null;
    public string $fault = '';
    public int $deletes = 0;
    public bool $reverseConstraints = false;

    public function exec(string $statement): int|false
    {
        if (str_starts_with($statement, 'DELETE FROM ') && ++$this->deletes === 2 && $this->fault === 'delete') {
            throw new RuntimeException('Synthetic failure after the first deletion');
        }
        if ($statement === 'SET SESSION FOREIGN_KEY_CHECKS=1' && $this->fault === 'cleanup') {
            throw new RuntimeException('Synthetic connection cleanup failure');
        }
        return parent::exec($statement);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->fault === 'audit' && str_starts_with($query, 'INSERT INTO data_transfer_events ')) {
            throw new RuntimeException('Synthetic audit failure');
        }
        return parent::prepare($query, $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($this->beforeQuery !== null) ($this->beforeQuery)($query);
        if ($this->reverseConstraints && str_contains($query, 'REFERENTIAL_CONSTRAINTS r')) {
            $query .= ' ORDER BY k.TABLE_NAME DESC,k.CONSTRAINT_NAME DESC,k.ORDINAL_POSITION DESC';
        }
        return parent::query($query, $fetchMode, ...$fetchModeArgs);
    }

    public function commit(): bool
    {
        $committed = parent::commit();
        if ($this->fault === 'commit') throw new RuntimeException('Synthetic lost commit acknowledgement');
        return $committed;
    }
}

function ops_settings(): array
{
    $file = getenv('STAB001_TEST_CONFIG');
    if (!$file || !is_file($file)) throw new RuntimeException('Disposable QA configuration required');
    $settings = require $file;
    if (($settings['disposable'] ?? false) !== true || ($settings['host'] ?? '') !== '127.0.0.1'
        || !preg_match('/\A[a-f0-9]{16}\z/', $settings['database_scope'] ?? '')) {
        throw new RuntimeException('Run through the disposable QA launcher');
    }
    return $settings;
}

function ops_connect(array $config): OpsPdo
{
    $dsn = 'mysql:host=127.0.0.1;port=' . $config['port'] . ';charset=utf8mb4';
    $pdo = new OpsPdo($dsn, $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("SET time_zone='+03:30'");
    return $pdo;
}

function ops_seed(PDO $db, string $password): array
{
    $admin = sec_user($db, 'ops_admin', 'admin', 1, $password);
    $teacher = sec_user($db, 'ops_teacher', 'teacher', 1, $password);
    $student = sec_user($db, 'ops_student', 'student', 1, $password);
    sec_user($db, 'ops_delegate', 'teacher', 1, $password);
    foreach ([
        "INSERT INTO academic_years(id,name,is_current) VALUES(1,'سال آزمایشی',1)",
        "INSERT INTO majors(id,title) VALUES(1,'رشته آزمایشی')",
        "INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES(1,1,1,1,'کلاس آزمایشی','OPS')",
        "INSERT INTO students(id,student_code,first_name,last_name,class_id) VALUES(1,'0007','هنرجوی آزمایشی','ساختگی',1)",
        "INSERT INTO student_accounts(student_id,user_id,must_change_password,auth_version) VALUES(1,$student,0,9)",
        "INSERT INTO subjects(id,title,weekly_hours) VALUES(1,'درس آزمایشی',2.5)",
        "INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES(1,1,1,$teacher)",
        "INSERT INTO attendance_sessions(id,assignment_id,session_date,created_by) VALUES(1,1,CURRENT_DATE,$teacher)",
        "INSERT INTO attendance_records(session_id,student_id,status,marked_by) VALUES(1,1,'present',$teacher)",
        "INSERT INTO finance_rules(id,academic_year_id,code,title,amount_toman,state,created_by) VALUES(1,1,'OPS','هزینه آزمایشی',9007199254740993,'published',$admin)",
        "INSERT INTO finance_student_charges(id,rule_id,student_id,academic_year_id,class_id_snapshot,title_snapshot,amount_toman,created_by)
            VALUES(1,1,1,1,1,'هزینه آزمایشی',9007199254740993,$admin)",
        "INSERT INTO student_login_otp_requests (user_id, session_digest, mobile, otp_digest, otp_sent_at, otp_expires_at)
            VALUES ($student,REPEAT('a',64),'09000000000',REPEAT('b',64),NOW(),DATE_ADD(NOW(),INTERVAL 1 HOUR))",
        "CREATE TABLE ops_exact (id BIGINT UNSIGNED PRIMARY KEY, amount DECIMAL(30,8), label VARCHAR(100), note VARCHAR(100)) ENGINE=InnoDB",
        "INSERT INTO ops_exact VALUES (18446744073709551615,1234567890123456789012.12345678,'آزمایش 🧪',NULL),(0,0,'','')",
    ] as $query) $db->exec($query);
    return [$admin, $teacher, $student];
}

function ops_assert_same(PDO $db, array $before, string $message): void
{
    stab_check(transfer_snapshot($db)['tables'] === $before, $message);
}

function ops_edit_row(array $snapshot, string $table, string $column, mixed $value, int $row = 0): array
{
    $index = array_search($column, $snapshot['tables'][$table]['columns'], true);
    if ($index === false) throw new LogicException('Synthetic column missing');
    $snapshot['tables'][$table]['rows'][$row][$index] = $value;
    return $snapshot;
}

function ops_transfer(OpsPdo $db, OpsPdo $writer, string $password): void
{
    $db->beforeQuery = function (string $sql) use ($db, $writer): void {
        if (!str_ends_with($sql, ' FROM `users`') || !str_starts_with($sql, 'SELECT `id`,')) return;
        $db->beforeQuery = null;
        $writer->beginTransaction();
        $writer->exec("UPDATE academic_years SET name='Later year' WHERE id=1");
        $writer->exec("UPDATE users SET first_name='Later first name' WHERE username='ops_teacher'");
        $writer->commit();
    };
    $snapshot = transfer_snapshot($db);
    $afterWrite = transfer_snapshot($db);
    stab_check($snapshot['tables']['academic_years'] !== $afterWrite['tables']['academic_years']
        && $snapshot['tables']['users'] !== $afterWrite['tables']['users'], 'consistent read sees neither change across two tables');
    stab_check(count($snapshot['tables']) === 84
        && isset($snapshot['tables']['attendance_timetable_ranges'],$snapshot['tables']['attendance_roster_intervals'],
            $snapshot['tables']['attendance_history_access_policies'],$snapshot['tables']['attendance_history_access_grants']),
        '81 prior tables, both R3.1 tables and the precision fixture are included');
    $bytes = transfer_encrypt($snapshot, $password);
    $snapshot = transfer_decrypt($bytes, $password);
    $hash = hash('sha256', $bytes);
    foreach ([[$bytes, 'wrong password'], [substr($bytes, 0, -7), $password],
        [substr_replace($bytes, chr(ord($bytes[64]) ^ 1), 64, 1), $password]] as [$input, $key]) {
        stab_reject(fn() => transfer_decrypt($input, $key), 'wrong password, corrupted or truncated backup rejected');
    }
    try {
        transfer_encrypt(['value'=>"\xff"], $password);
        throw new LogicException('Invalid text silently replaced');
    } catch (JsonException $error) {
        stab_check($error->getCode() === JSON_ERROR_UTF8, 'invalid text is rejected, never substituted');
    }
    $db->exec('CREATE TABLE ops_binary (payload BLOB) ENGINE=InnoDB');
    stab_reject(fn() => transfer_snapshot($db), 'binary schema rejected before serialization');
    $db->exec('DROP TABLE ops_binary');
    $db->exec('CREATE TABLE ops_generated (n INT, derived INT AS (n + 1) STORED) ENGINE=InnoDB');
    stab_reject(fn() => transfer_snapshot($db), 'generated columns rejected before serialization');
    $db->exec('DROP TABLE ops_generated');

    $changed = $afterWrite['tables'];
    $badSchema = array_replace($snapshot, ['schema_hash'=>str_repeat('0',64)]);
    $missing = $snapshot;
    unset($missing['tables']['students']);
    $columns = $snapshot;
    array_pop($columns['tables']['students']['columns']);
    $row = ops_edit_row($snapshot, 'students', 'first_name', ['invalid']);
    $constraint = ops_edit_row($snapshot, 'attendance_records', 'student_id', 999999);
    $noAdmin = ops_edit_row($snapshot, 'users', 'active', 0);
    $badInsert = ops_edit_row($snapshot, 'finance_rules', 'amount_toman', 'invalid');
    foreach ([
        ['schema', $badSchema], ['table', $missing], ['column', $columns], ['row', $row],
        ['delete', $snapshot], ['insert', $badInsert], ['foreign key', $constraint],
        ['no active administrator', $noAdmin], ['audit', $snapshot]
    ] as [$case, $backup]) {
        $db->deletes = 0;
        $db->fault = $case;
        $settings = $db->query('SELECT @@SESSION.foreign_key_checks, @@SESSION.sql_mode')->fetch(PDO::FETCH_NUM);
        try {
            transfer_restore($db, $backup, 'ops_admin', $hash);
            throw new LogicException('Unexpected successful restore ' . $case);
        } catch (RuntimeException $error) {
            if ($error instanceof PDOException && $case !== 'insert') throw $error;
            if ($error instanceof TransferRecoveryState) throw $error;
            stab_check(true, 'reject controlled ' . $case);
        }
        $db->fault = '';
        if (in_array($case, ['schema','table','column','row'], true)) stab_check($db->deletes === 0, 'no destructive SQL for ' . $case);
        if ($case === 'delete') stab_check($db->deletes === 2, 'failure injected after first DELETE');
        ops_assert_same($db, $changed, 'pre-restore rows preserved after ' . $case);
        stab_check(!$db->inTransaction()
            && $db->query('SELECT @@SESSION.foreign_key_checks, @@SESSION.sql_mode')->fetch(PDO::FETCH_NUM) === $settings,
            'transaction and connection settings restored after ' . $case);
        $lockName = 'forsat_restore_' . substr(hash('sha256', (string)$db->query('SELECT DATABASE()')->fetchColumn()), 0, 20);
        $query = $writer->prepare('SELECT IS_FREE_LOCK(?)');
        $query->execute([$lockName]);
        stab_check((int)$query->fetchColumn() === 1, 'advisory lock released after ' . $case);
    }

    // Exercise restoring the original FK and SQL modes even when the caller uses non-default values.
    $db->exec('SET SESSION FOREIGN_KEY_CHECKS=0');
    transfer_restore($db, $snapshot, 'ops_admin', $hash);
    stab_check((int)$db->query('SELECT @@SESSION.foreign_key_checks')->fetchColumn() === 0, 'original non-default FK setting survives success');
    $db->exec('SET SESSION FOREIGN_KEY_CHECKS=1');
    $actual = transfer_snapshot($db)['tables'];
    $intentional = ['system_security_state', 'student_login_otp_requests', 'data_transfer_events'];
    stab_check(array_diff_key($actual, array_flip($intentional)) === array_diff_key($snapshot['tables'], array_flip($intentional)),
        'full row equality preserves Persian, Unicode, NULL, empty text, exact BIGINT and DECIMAL');
    stab_check($actual['system_security_state'] !== $snapshot['tables']['system_security_state'], 'new authentication generation');
    stab_check((int)$db->query('SELECT COUNT(*) FROM student_login_otp_requests WHERE otp_expires_at<NOW()')->fetchColumn() === 1,
        'restored OTP expired');
    stab_check((int)$db->query("SELECT COUNT(*) FROM data_transfer_events WHERE event_type='restore'")->fetchColumn() === 1,
        'restore audit committed');

    foreach (['cleanup'=>'committed','commit'=>'commit-uncertain'] as $fault=>$outcome) {
        $db->fault = $fault;
        try {
            transfer_restore($db, $snapshot, 'ops_admin', $hash);
            throw new LogicException('Expected recovery-state exception');
        } catch (TransferRecoveryState $failure) {
            stab_check($failure->outcome === $outcome, 'distinct recovery outcome for ' . $fault);
        } finally {
            $db->fault = '';
            $db->exec('SET SESSION FOREIGN_KEY_CHECKS=1');
        }
        stab_check((int)$writer->query("SELECT COUNT(*) FROM data_transfer_events WHERE event_type='restore'")->fetchColumn() === 1,
            'actual committed database verified despite ' . $fault);
    }
}

function ops_check_schema_fingerprints(array $config): void
{
    $source = ops_connect($config);
    $target = ops_connect($config);
    $names = [];
    try {
        foreach ([$source, $target] as $db) {
            $name = stab_database_prefix($config, 'ops_fingerprint') . bin2hex(random_bytes(6));
            $db->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $names[] = $name;
            $db->exec("USE `$name`");
            $db->exec('CREATE TABLE users (id INT PRIMARY KEY) ENGINE=InnoDB');
            $db->exec('CREATE TABLE ops_parent (a INT,b INT,PRIMARY KEY(a,b)) ENGINE=InnoDB');
            $db->exec('CREATE TABLE ops_child (id INT PRIMARY KEY,x INT NULL,y INT NULL,
                CONSTRAINT ops_composite FOREIGN KEY(x,y) REFERENCES ops_parent(a,b)
                ON DELETE RESTRICT ON UPDATE RESTRICT) ENGINE=InnoDB');
            $db->exec('INSERT INTO ops_parent VALUES (10,20)');
            $db->exec('INSERT INTO ops_child VALUES (1,10,20)');
        }
        $snapshot = transfer_snapshot($source);
        $trusted = $snapshot['schema_hash'];
        $target->reverseConstraints = true;
        stab_check(transfer_schema_fingerprint($target) === $trusted &&
            transfer_validate_snapshot($target, $snapshot)['table_count'] === 3,
            'identical composite schemas agree across database names and metadata retrieval order');
        foreach (['CASCADE|RESTRICT','SET NULL|RESTRICT','RESTRICT|CASCADE'] as $rules) {
            [$delete,$update] = explode('|',$rules);
            $target->exec('ALTER TABLE ops_child DROP FOREIGN KEY ops_composite');
            $target->exec('ALTER TABLE ops_child ADD CONSTRAINT ops_composite FOREIGN KEY(x,y)
                REFERENCES ops_parent(a,b) ON DELETE ' . $delete . ' ON UPDATE ' . $update);
            stab_check(transfer_schema_fingerprint($target) !== $trusted, 'fingerprint changes for FK rules ' . $rules);
            stab_reject(fn() => transfer_restore($target, $snapshot, 'synthetic', str_repeat('a',64)), 'schema drift rejected before restore');
            stab_check($target->deletes === 0 && (int)$target->query('SELECT COUNT(*) FROM ops_child')->fetchColumn() === 1,
                'no destructive SQL or row loss with changed FK actions');
        }

        $legacy = $snapshot;
        unset($legacy['schema_fingerprint_version']);
        $legacy['schema_hash'] = transfer_legacy_schema_fingerprint($source);
        // Produce the historical wire format independently of the current writer.
        $secret = 'Isolated compatibility phrase';
        $salt = random_bytes(16);
        $nonce = random_bytes(12);
        $key = hash_pbkdf2('sha256',$secret,$salt,300000,32,true);
        $tag = '';
        $cipher = openssl_encrypt(gzencode(json_encode($legacy, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),6),
            'aes-256-gcm',$key,OPENSSL_RAW_DATA,$nonce,$tag,'FORSATBK1',16);
        $opened = transfer_decrypt('FORSATBK1' . $salt . $nonce . $tag . $cipher,$secret);
        stab_check($opened === $legacy, 'independently encoded historical FORSATBK1 decrypts exactly');
        stab_reject(fn() => transfer_restore($source,$opened,'synthetic',str_repeat('a',64)), 'legacy restore without proof rejected');
        stab_reject(fn() => transfer_qualify_legacy_snapshot($source,$opened,str_repeat('0',64)), 'incorrect source evidence rejected');
        stab_reject(fn() => transfer_qualify_legacy_snapshot($target,$opened,$trusted), 'destination-only schema cannot substitute for source evidence');
        $qualified = transfer_qualify_legacy_snapshot($source,$opened,$trusted);
        stab_check($qualified['schema_hash'] === $trusted && $qualified['tables'] === $snapshot['tables'] && $qualified['schema_fingerprint_version'] === TRANSFER_SCHEMA_FINGERPRINT_VERSION, 'trusted original schema qualifies authenticated historical payload');
        stab_reject(fn() => transfer_validate_snapshot($target,$qualified), 'qualified payload still rejects destination FK drift');
        foreach ([null,1,3,'2',[]] as $version) {
            $bad = array_replace($legacy, ['schema_fingerprint_version'=>$version]);
            stab_reject(fn() => transfer_restore($source,$bad,'synthetic',str_repeat('a',64)), 'unsupported or malformed fingerprint version rejected');
        }
        $bad = array_replace($legacy, ['schema_fingerprint_version'=>TRANSFER_SCHEMA_FINGERPRINT_VERSION]);
        stab_reject(fn() => transfer_restore($source,$bad,'synthetic',str_repeat('a',64)), 'current version never falls back to legacy digest');
        stab_check($source->deletes === 0 && (int)$source->query('SELECT COUNT(*) FROM ops_child')->fetchColumn() === 1,
            'legacy and malformed versions rejected before DELETE');
    } finally {
        foreach ($names as $name) $source->exec("DROP DATABASE `$name`");
    }
}

function ops_memory_case(array $config, string $case): void
{
    [$rows, $expect] = match ($case) {
        'small' => [1,'accept'], 'reported-reject' => [112,'memory'], 'reported-accept' => [112,'accept'],
        'mixed' => [48,'accept'], 'boundary' => [204,'accept'], 'oversized' => [210,'size'],
    };
    $db = ops_connect($config);
    $name = stab_database_prefix($config, 'ops_memory') . bin2hex(random_bytes(6));
    $db->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    try {
        $db->exec("USE `$name`");
        stab_sql($db,file_get_contents(__DIR__ . '/../database/schema.sql'));
        $password = 'Isolated backup test password';
        ops_seed($db,$password);
        $db->exec('CREATE TABLE ops_payload (id INT PRIMARY KEY,label MEDIUMTEXT) ENGINE=InnoDB');
        $insert = $db->prepare('INSERT INTO ops_payload VALUES (?,?)');
        for ($i=1; $i<=$rows; $i++) {
            $insert->execute([$i,$case === 'mixed' ? base64_encode(random_bytes(60000)) : str_repeat('synthetic!',10000)]);
        }
        $insert->closeCursor();
        try {
            $snapshot = transfer_snapshot($db);
            $plain = strlen(json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            if (str_starts_with($case,'reported-')) {
                stab_check($snapshot['total_rows'] === 147 && $plain > 11_200_000 && $plain < 11_220_000,
                    'exact reviewed 147-row and 10.7 MiB fixture');
            }
            $encrypted = transfer_encrypt($snapshot,$password);
            if ($expect !== 'accept') {
                stab_check(false, 'creation refuses an archive that cannot be safely restored under the same budget');
            }
        } catch (RuntimeException $error) {
            if ($expect === 'memory' && str_contains($error->getMessage(),'حافظه کافی نیست')) {
                stab_check(true,'creation refuses an archive that cannot be safely restored under the same budget');
                printf("MEMORY %s %s: safely rejected creation
",ini_get('memory_limit'),$case);
                return;
            }
            if ($expect === 'size' && str_contains($error->getMessage(),'بیشتر از ظرفیت')) {
                stab_check(true,'absolute size cap still rejects oversized snapshot');
                printf("MEMORY %s %s: safely rejected creation
",ini_get('memory_limit'),$case);
                return;
            }
            throw $error;
        }
        $shas = [];
        foreach (['ops_payload','finance_rules','ops_exact','students'] as $table) {
            $shas[$table] = hash('sha256',json_encode($snapshot['tables'][$table],JSON_THROW_ON_ERROR));
        }
        unset($snapshot);
        $db->exec('DELETE FROM ops_payload');
        $db->exec('UPDATE finance_rules SET amount_toman=5 WHERE id=1');
        $decoded = transfer_decrypt($encrypted,$password);
        $info = transfer_restore($db,$decoded,'ops_admin',hash('sha256',$encrypted));
        unset($decoded);
        $after = transfer_snapshot($db);
        foreach ($shas as $table=>$digest) {
            stab_check(hash('sha256',json_encode($after['tables'][$table],JSON_THROW_ON_ERROR)) === $digest,
                'complete restore preserves exact rows in ' . $table);
        }
        printf("MEMORY %s %s: %d rows, %d plain bytes, %d archive bytes; complete restore PASS
",
            ini_get('memory_limit'),$case,$info['row_count'],$plain,strlen($encrypted));
    } finally {
        $db->exec("DROP DATABASE `$name`");
    }
}

function ops_memory_matrix(): void
{
    foreach ([
        ['128M','small'],['128M','reported-reject'],['256M','small'],['256M','reported-accept'],
        ['256M','mixed'],['384M','boundary'],['384M','oversized'],
    ] as [$limit,$case]) {
        $started = hrtime(true);
        $child = proc_open([PHP_BINARY,'-d','memory_limit=' . $limit,__FILE__,'--memory-case',$case],
            [0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes);
        stab_check(is_resource($child) && proc_close($child) === 0,'isolated memory subprocess ' . $limit . ' ' . $case);
        printf("MEMORY TIME %s %s %.2fs
",$limit,$case,(hrtime(true)-$started)/1e9);
    }
}

if (defined('OPS002_HELPERS_ONLY')) return;
$started = hrtime(true);
$config = ops_settings();
if (($argv[1] ?? '') === '--memory-case') {
    ops_memory_case($config,$argv[2]);
    exit;
}
$db = ops_connect($config);
$writer = ops_connect($config);
$name = stab_database_prefix($config, 'ops_transfer') . bin2hex(random_bytes(8));
$db->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    $db->exec("USE `$name`");
    $writer->exec("USE `$name`");
    stab_sql($db, file_get_contents(__DIR__ . '/../database/schema.sql'));
    $password = bin2hex(random_bytes(18));
    ops_seed($db, $password);
    ops_transfer($db, $writer, $password);
    ops_check_schema_fingerprints($config);
    ops_memory_matrix();
    printf("OPS-002 transfer checks in %.2fs\n", (hrtime(true)-$started)/1e9);
} finally {
    $db->exec("DROP DATABASE `$name`");
}
