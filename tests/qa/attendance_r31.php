<?php
declare(strict_types=1);

// Loaded by the disposable attendance_history job. Fail immediately after real MariaDB DDL.
final class R31InterruptedConnection extends PDO
{
    public bool $interrupt = false;

    public function exec(string $statement): int|false
    {
        $result = parent::exec($statement);
        if ($this->interrupt && preg_match('/^(ALTER|CREATE) TABLE /',$statement)) {
            throw new RuntimeException('Synthetic post-DDL interruption');
        }
        return $result;
    }
}

function r31_constraint(PDO $pdo, string $sql, int $errno, string $label): void
{
    try {
        $pdo->exec($sql);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null)!==$errno) throw $e;
        stab_check(true,$label);
        return;
    }
    throw new RuntimeException("Constraint missed: $label");
}

function r31_rehearsal(array $settings, string $root): void
{
    if (PHP_SAPI!=='cli' || ($settings['disposable'] ?? false)!==true || $settings['host']!=='127.0.0.1'
        || empty($settings['database_scope'])) throw new RuntimeException('Disposable QA scope required.');
    $prefix = stab_database_prefix($settings,'r31').bin2hex(random_bytes(5));
    $connect = static fn()=>new R31InterruptedConnection(
        'mysql:host=127.0.0.1;port='.$settings['port'].';charset=utf8mb4',$settings['user'],$settings['password'],
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $fresh = file_get_contents($root.'/database/schema.sql');
    [$source,$delta] = explode("\n-- ATT-R3.1: schema only, no historical permissions issued.\n",$fresh,2);
    stab_check(hash('sha256',$source)==='7863368efb2c844ff4d15ec9caf0a30176bad6cecdc684685f5bc51355da0e0b'
        && $delta===file_get_contents($root.'/database/upgrade_att_r31.sql'),'R3.1 starts at the approved SQL and shares fresh DDL');
    $owner = $connect();
    $created = [];
    $create = static function(string $suffix,string $schema) use ($owner,$prefix,$connect,&$created): PDO {
        $name = $prefix.$suffix;
        $owner->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $created[] = $name;
        $db = $connect();
        $db->exec("USE `$name`");
        stab_sql($db,$schema);
        return $db;
    };
    try {
        require_once __DIR__.'/attendance_r32.php';
        r32_rehearsal($create('d',$source),$root);
        $db = $create('a',$source);
        stab_check(att001_schema_digest($db)===ATT001_TARGET_SCHEMA && count(transfer_tables($db))===81,'R3.1 exact 81-table input');
        sec_user($db,'fixture_admin','admin');
        sec_user($db,'fixture_teacher');
        $db->exec("INSERT INTO academic_years(id,name,is_current) VALUES(1,'Synthetic',1);
            INSERT INTO majors(id,title) VALUES(1,'Test');
            INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES(1,1,1,1,'Test','R31');
            INSERT INTO students(id,student_code,first_name,last_name,class_id) VALUES(1,'0001','Synthetic','Pupil',1);
            INSERT INTO student_class_history(student_id,class_id,valid_from,changed_by) VALUES(1,1,'2026-01-01',1);
            INSERT INTO subjects(id,title) VALUES(1,'Synthetic');
            INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id) VALUES(1,1,1,2);
            INSERT INTO attendance_timetable_ranges(id,class_id,academic_year_id,class_label,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
                VALUES(1,1,1,'Test','2026-01-01','2026-02-01','Synthetic','Fixture',1);
            INSERT INTO attendance_timetable_slots(id,range_id,assignment_id,subject_id,subject_label,teacher_id,weekday,shift,period_no)
                VALUES(1,1,1,1,'Synthetic',2,0,'morning',1);
            INSERT INTO attendance_sessions(id,assignment_id,session_date,created_by,lesson_class_id,lesson_shift,confirmed_slot_id,confirmed_slot_linked_by,confirmed_slot_linked_at)
                VALUES(1,1,'2026-01-03',2,1,'morning',1,2,NOW());
            INSERT INTO attendance_records(session_id,student_id,status,marked_by) VALUES(1,1,'late',2);
            INSERT INTO attendance_session_revisions(session_id,revision,updated_by) VALUES(1,1,2);
            INSERT INTO attendance_change_log(session_id,student_id,new_status,changed_by) VALUES(1,1,'late',2);
            INSERT INTO finance_rules(id,academic_year_id,code,title,amount_toman,created_by) VALUES(1,1,'R31','Synthetic',9007199254740993,1);
            INSERT INTO finance_student_charges(id,rule_id,student_id,academic_year_id,title_snapshot,amount_toman,created_by)
                VALUES(1,1,1,1,'Synthetic',9007199254740993,1);
            INSERT INTO finance_installments(charge_id,installment_no,due_date,amount_toman) VALUES(1,1,'2026-01-03',9007199254740993);
            INSERT INTO finance_payments(student_id,academic_year_id,amount_toman,method,receipt_no,received_on,recorded_by)
                VALUES(1,1,100,'cash',1,'2026-01-03',1)");
        $key = bin2hex(random_bytes(24));
        $backup = transfer_encrypt(transfer_snapshot($db),$key);
        $old = transfer_decrypt($backup,$key);
        transfer_validate_snapshot($db,$old);
        $db->exec('CREATE TABLE unexpected_drift (id INT) ENGINE=InnoDB');
        stab_reject(fn()=>att_r31_apply($db),'R3.1 rejects unknown schema before DDL');
        $db->exec('DROP TABLE unexpected_drift');
        $db->exec('CREATE VIEW unexpected_view AS SELECT id FROM users');
        stab_reject(fn()=>att_r31_apply($db),'R3.1 refuses a view invisible to the table digest');
        $db->exec('DROP VIEW unexpected_view');
        $lock = 'att_r31_'.substr(hash('sha256',$prefix.'a'),0,32);
        stab_check((int)$owner->query("SELECT GET_LOCK('$lock',0)")->fetchColumn()===1,'competing migrator owns the lock');
        stab_reject(fn()=>att_r31_apply($db),'R3.1 concurrent migration refused');
        $owner->query("SELECT RELEASE_LOCK('$lock')")->fetchColumn();
        foreach ([1,2,3,4] as $i) {
            $db->interrupt = true;
            try {
                att_r31_apply($db);
                throw new LogicException('Expected interruption');
            } catch (RuntimeException $error) {
                if ($error->getMessage()!=='Synthetic post-DDL interruption') throw $error;
            }
            $db = $connect();
            $db->exec("USE `{$prefix}a`");
            stab_check(att001_schema_digest($db)===ATT_R31_STATES[$i],"R3.1 reconnect after DDL $i verifies exact prefix");
            if ($i===1) {
                $db->exec('UPDATE users SET history_access_epoch=2,updated_at=updated_at WHERE id=2');
                stab_reject(fn()=>att_r31_apply($db),'R3.1 refuses an altered epoch at a recognized intermediate schema');
                $db->exec('UPDATE users SET history_access_epoch=1,updated_at=updated_at WHERE id=2');
                $rollback = $create('b',$source);
                transfer_restore($rollback,$old,'fixture_admin',hash('sha256',$backup));
                r31_compare($old,transfer_snapshot($rollback),true);
                stab_check(att_r31_apply($rollback)===4,'restored 81-table checkpoint upgrades in one pass');
            }
        }
        $installed = $create('c',$fresh);
        stab_check(count(transfer_tables($installed))===83 && stab_definitions($db)===stab_definitions($installed)
            && stab_definitions($rollback)===stab_definitions($installed) && att001_schema_digest($installed)===ATT_R31_TARGET_SCHEMA,
            'fresh, uninterrupted and resumed installations have identical 83-table definitions');
        stab_reject(fn()=>transfer_validate_snapshot($installed,$old),'R3.1 rejects direct 81-to-83 backup import');
        $migrated = transfer_snapshot($db);
        r31_compare($old,$migrated,false);
        stab_check(!$migrated['tables']['attendance_history_access_policies']['rows']
            && !$migrated['tables']['attendance_history_access_grants']['rows']
            && (int)$db->query('SELECT COUNT(*) FROM users WHERE history_access_epoch=1')->fetchColumn()===2
            && (int)$db->query('SELECT COUNT(*) FROM attendance_change_log WHERE history_policy_id IS NULL AND history_slot_id IS NULL AND session_revision IS NULL')->fetchColumn()===1,
            'no policy or grant minted, initial epochs set and old audit fields remain NULL');

        // Inert relational fixtures only. No application entitlement checks or account activation.
        $policy = "INSERT INTO attendance_history_access_policies(class_id,academic_year_id,valid_from,valid_until,mode,origin,
            actor_id,request_id,segment_no,request_sha256,prior_sha256,grants_sha256,reason,evidence_ref,created_at_utc)
            VALUES(1,1,'2026-01-01','2026-02-01','selected','operator',1,'00000000-0000-4000-8000-000000000001',1,
            SHA2('request',256),SHA2('prior',256),SHA2('grants',256),'Synthetic','Test',UTC_TIMESTAMP(6))";
        $db->exec($policy);
        r31_constraint($db,$policy,1062,'duplicate request segment rejected');
        $db->exec("INSERT INTO attendance_history_access_grants(policy_id,slot_id,teacher_id,access_epoch,expires_at_utc)
            VALUES(1,1,2,1,'2026-02-01 01:02:03.456789')");
        r31_constraint($db,'UPDATE users SET history_access_epoch=0 WHERE id=2',4025,'invalid user epoch rejected');
        r31_constraint($db,'UPDATE attendance_history_access_grants SET access_epoch=0',4025,'invalid grant epoch rejected');
        r31_constraint($db,"UPDATE attendance_history_access_policies SET actor_id=NULL",4025,'operator requires actor');
        r31_constraint($db,"UPDATE attendance_history_access_policies SET origin='legacy_checkpoint'",4025,'checkpoint cannot impersonate operator');
        r31_constraint($db,"UPDATE attendance_history_access_policies SET prior_sha256='bad'",4025,'malformed digest rejected');
        r31_constraint($db,"UPDATE attendance_history_access_policies SET valid_until=valid_from",4025,'empty policy range rejected');
        $audit = "INSERT INTO attendance_change_log(session_id,student_id,new_status,changed_by,history_policy_id,history_slot_id,session_revision)
            VALUES(1,1,'late',";
        r31_constraint($db,$audit.'2,1,NULL,1)',4025,'partial audit rejected');
        r31_constraint($db,$audit.'1,1,1,1)',1452,'audit for a different actor rejected');
        $db->exec($audit.'2,1,1,1)');
        $db->exec('UPDATE users SET history_access_epoch=2 WHERE id=2');
        $saved = transfer_snapshot($db);
        stab_check(att_r31_apply($db)===0 && transfer_snapshot($db)['tables']===$saved['tables'],
            'replay leaves audit, stale epoch and policy fixtures intact');
        $bytes = transfer_encrypt($saved,$key);
        $snapshot = transfer_decrypt($bytes,$key);
        $info = transfer_restore($installed,$snapshot,'fixture_admin',hash('sha256',$bytes));
        $restored = transfer_snapshot($installed);
        r31_compare($saved,$restored,true);
        stab_check($info['table_count']===83 && att001_schema_digest($installed)===ATT_R31_TARGET_SCHEMA,
            'R3.1 encrypted restore preserves all 83 tables and target digest');
        $invalid = $snapshot;
        $grant = &$invalid['tables']['attendance_history_access_grants'];
        $grant['rows'][0][array_search('teacher_id',$grant['columns'],true)] = 1;
        stab_reject(fn()=>transfer_restore($installed,$invalid,'fixture_admin',hash('sha256',$bytes)),
            'restore detects an orphaned composite audit reference');
        stab_check(transfer_snapshot($installed)['tables']===$restored['tables'],'failed R3.1 restore rolls back completely');
    } finally {
        foreach ($created as $name) $owner->exec("DROP DATABASE `$name`");
    }
}

function r31_compare(array $before, array $after, bool $restore): void
{
    foreach ($before['tables'] as $name=>$table) {
        if ($restore && in_array($name,['system_security_state','data_transfer_events'],true)) continue;
        $current = $after['tables'][$name];
        $width = count($table['columns']);
        if (array_slice($current['columns'],0,$width)!==$table['columns']
            || array_map(static fn($row)=>array_slice($row,0,$width),$current['rows'])!==$table['rows']) {
            throw new RuntimeException("R3.1 data changed: $name");
        }
    }
    if ($restore) {
        stab_check($before['tables']['system_security_state']!==$after['tables']['system_security_state']
            && count($after['tables']['data_transfer_events']['rows'])===count($before['tables']['data_transfer_events']['rows'])+1,
            'restore rotates session generation and records one recovery event');
    }
    stab_check(true,'all original columns and rows preserved including students, marks, audit, charges and payments');
}
