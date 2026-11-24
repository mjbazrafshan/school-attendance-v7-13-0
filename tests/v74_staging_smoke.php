<?php
/** Read-only staging checks. Run only with `php tests/v74_staging_smoke.php` on a private host. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only');}
require __DIR__.'/../includes/app.php';
require __DIR__.'/../includes/discipline.php';
$expect=['discipline_categories','discipline_staff_classes','discipline_incidents','discipline_incident_events','administrative_deletions'];
$results=[];
foreach($expect as $table){
    $q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    $q->execute([$table]);
    if((int)$q->fetchColumn()!==1){fwrite(STDERR,"MISSING TABLE: $table\n");exit(2);}
    $results[$table]=(int)$pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
}
$years=(int)$pdo->query('SELECT COUNT(*) FROM academic_years WHERE is_current=1')->fetchColumn();
$orphans=(int)$pdo->query('SELECT COUNT(*) FROM discipline_incidents di LEFT JOIN students s ON s.id=di.student_id WHERE s.id IS NULL')->fetchColumn();
if($orphans!==0){fwrite(STDERR,"ERROR: discipline FK integrity anomaly\n");exit(3);}
echo 'VERSION '.APP_VERSION."\n";
echo "Current school years: $years (expected 1 before operating)\n";
foreach($results as $name=>$count)echo "$name: $count\n";
echo "PASS read-only database smoke checks. This is not a full concurrent integration test.\n";
