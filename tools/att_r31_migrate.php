<?php
declare(strict_types=1);

require_once is_file(__DIR__.'/att001_schema.php') ? __DIR__.'/att001_schema.php' : dirname(__DIR__).'/includes/att001_schema.php';

// Ordered SHOW CREATE TABLE digests. The original ATT-001 plan still ends at 81 tables.
const ATT_R31_STATES = [
    ATT001_TARGET_SCHEMA,
    '46c7ab758ca81e07ec7374c3d042680be28a8fa2c4ef12b803d0ad1c9ae13191',
    '57590b4799138367fed98b8988eadce184abefa7b0b503f885b1cce1d994771d',
    'd23c576067bd184e5a44f06e0db27781cbe1a6f5a19704b558d6c0d55cf2a54a',
    ATT_R31_TARGET_SCHEMA,
];

/** Only disposable QA or the exact connection admitted by the packaged CLI. */
function att_r31_apply(PDO $pdo): int
{
    if (PHP_SAPI!=='cli' || $pdo->inTransaction()) throw new RuntimeException('An idle QA connection is required.');
    [$db,$user,$fk,$checks] = $pdo->query("SELECT DATABASE(),SUBSTRING_INDEX(CURRENT_USER(),'@',1),
        @@session.foreign_key_checks,@@session.check_constraint_checks")->fetch(PDO::FETCH_NUM);
    $host=class_exists('R35Host',false) && R35Host::admitted($pdo);
    if ((!$host && (!preg_match('/^qa_[a-f0-9]{16}$/D',$user) || !str_starts_with((string)$db,$user.'_'))) || !$fk || !$checks) {
        throw new RuntimeException('Expected an isolated QA database with integrity checks enabled.');
    }
    $sql = file_get_contents(is_file(__DIR__.'/upgrade_att_r31.sql') ? __DIR__.'/upgrade_att_r31.sql' : dirname(__DIR__).'/database/upgrade_att_r31.sql');
    if (hash('sha256',$sql)!=='b2eaffbdc31e11ec607b9c90b20fd7843b942990be95c7995497a57e7feb004f') {
        throw new RuntimeException('Unexpected R3.1 migration checksum.');
    }
    $steps = explode(';',rtrim($sql,";\n"));
    $lock = 'att_r31_'.substr(hash('sha256',$db),0,32);
    if ((int)$pdo->query("SELECT GET_LOCK('$lock',0)")->fetchColumn()!==1) {
        throw new RuntimeException('R3.1 migration already running.');
    }
    try {
        // SHOW CREATE TABLE digests do not cover ancillary objects. Reject them before DDL.
        if ($pdo->query("SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
            UNION ALL SELECT 1 FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE()
            UNION ALL SELECT 1 FROM information_schema.EVENTS WHERE EVENT_SCHEMA=DATABASE()
            UNION ALL SELECT 1 FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE() LIMIT 1")->fetchColumn()) {
            throw new RuntimeException('Unexpected objects outside the R3.1 table inventory.');
        }
        $start = array_search(att001_schema_digest($pdo),ATT_R31_STATES,true);
        if ($start===false) throw new RuntimeException('Unknown R3.1 source or intermediate schema.');
        for ($i=$start; $i<count($steps); ++$i) {
            // A schema-only run cannot have populated policy data or advanced account epochs.
            if (($i>=1 && $pdo->query('SELECT 1 FROM users WHERE history_access_epoch<>1 LIMIT 1')->fetchColumn())
                || ($i>=2 && $pdo->query('SELECT 1 FROM attendance_history_access_policies LIMIT 1')->fetchColumn())
                || ($i>=3 && $pdo->query('SELECT 1 FROM attendance_history_access_grants LIMIT 1')->fetchColumn())) {
                throw new RuntimeException('Unexpected access data during R3.1 migration.');
            }
            if (att001_schema_digest($pdo)!==ATT_R31_STATES[$i]) throw new RuntimeException('R3.1 preflight changed.');
            $pdo->exec(trim($steps[$i]));
            if (att001_schema_digest($pdo)!==ATT_R31_STATES[$i+1]) throw new RuntimeException('Unexpected R3.1 DDL result.');
        }
        return count($steps)-$start;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('$lock')")->fetchColumn();
    }
}
