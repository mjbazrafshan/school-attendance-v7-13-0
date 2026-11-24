<?php
/** Read-only integration smoke; run only on a BACKED-UP staging copy with PDO MySQL. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only');}
if(!in_array('mysql',PDO::getAvailableDrivers(),true)){fwrite(STDERR,"SKIP: PDO MySQL driver unavailable.\n");exit(2);}
require __DIR__.'/../includes/app.php';
foreach(['course_assessments','course_marks','course_grade_adjustments','course_grade_audit'] as $table){
 $stmt=$pdo->query("SELECT COUNT(*) FROM `$table`");
 echo "$table: ".(int)$stmt->fetchColumn()."\n";
}
$st=$pdo->query("SELECT COUNT(*) FROM course_marks m JOIN course_assessments a ON a.id=m.assessment_id JOIN teaching_assignments t ON t.id=a.assignment_id JOIN students s ON s.id=m.student_id WHERE s.class_id<>t.class_id");
echo 'Historical or transferred student marks (review, not necessarily erroneous): '.(int)$st->fetchColumn()."\n";
echo "PASS read-only V7.5 schema smoke\n";
