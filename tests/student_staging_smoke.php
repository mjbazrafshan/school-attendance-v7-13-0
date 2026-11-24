<?php
declare(strict_types=1);
/** Read-only database integration smoke test for staging. php tests/student_staging_smoke.php */
$config=require dirname(__DIR__).'/config/config.php';
try {
    if(!in_array('mysql',PDO::getAvailableDrivers(),true)) throw new RuntimeException('PDO MySQL driver missing.');
    $pdo=new PDO('mysql:host='.$config['db_host'].';dbname='.$config['db_name'].';charset=utf8mb4',
        $config['db_user'],$config['db_pass'],[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false,
        ]);
    $pdo->exec("SET time_zone='+03:30'");
    $schema=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    if(in_array($schema,['information_schema','performance_schema','mysql','sys',''],true)) throw new RuntimeException('Not the application database.');
    $q=$pdo->query('SELECT id,role FROM users LIMIT 5');$q->fetchAll();
    $q=$pdo->query('SELECT student_id,user_id,must_change_password,auth_version FROM student_accounts LIMIT 5');$q->fetchAll();
    $q=$pdo->query('SELECT student_id,event_type FROM student_account_events LIMIT 5');$q->fetchAll();
    $q=$pdo->query("SELECT COUNT(*) FROM student_accounts sa JOIN users u ON u.id=sa.user_id
        JOIN students s ON s.id=sa.student_id WHERE u.role='student'");
    $n=(int)$q->fetchColumn();
    $invalid=(int)$pdo->query("SELECT COUNT(*) FROM student_accounts sa LEFT JOIN users u ON u.id=sa.user_id WHERE u.role IS NULL OR u.role<>'student'")->fetchColumn();
    if($invalid!==0) throw new RuntimeException('Inconsistent student account role links.');
    $probe=$pdo->prepare('SELECT ar.status FROM attendance_records ar WHERE ar.student_id=? LIMIT 1');
    $probe->execute([0]);$probe->fetchAll();
    $q=$pdo->prepare('SELECT ts.weekday,ts.shift,ts.period_no FROM teaching_schedule ts
        JOIN teaching_assignments ta ON ta.id=ts.assignment_id WHERE ta.class_id=? LIMIT 1');
    $q->execute([0]);$q->fetchAll();
    $q=$pdo->prepare('SELECT sa.student_id FROM student_accounts sa JOIN students s ON s.id=sa.student_id
        JOIN users u ON u.id=sa.user_id WHERE sa.user_id=? AND u.role=? AND u.active=1 AND s.active=1');
    $q->execute([0,'student']);$q->fetchAll();
    echo "PASS V7 read-only staging DB smoke ($schema, $n mapped student accounts).\n";
} catch(Throwable $e) {
    fwrite(STDERR,"FAIL V7 staging DB smoke: ".$e->getMessage()."\n");exit(1);
}
