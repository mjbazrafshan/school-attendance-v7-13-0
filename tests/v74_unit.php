<?php
/** V7.4 unit and structural smoke test. No database connection is made. */
declare(strict_types=1);
require __DIR__.'/../includes/version.php';
require __DIR__.'/../includes/discipline.php';
require __DIR__.'/../includes/data_cleanup.php';
$root=dirname(__DIR__);$checks=0;
function check74(bool $ok,string $message):void{global $checks;$checks++;if(!$ok){fwrite(STDERR,"FAIL V7.4: $message\n");exit(1);}}
check74(version_compare(APP_VERSION,'7.4','>='),'central release version');
foreach([[-30,0],[-20,0],[-1.5,18.5],[0,20],[3,20],[100,20],[.12,20]] as [$delta,$expected]) check74(discipline_score((float)$delta)===(float)$expected,'score bounds and credit');
check74(discipline_score_label(19)==='19','integer score formatting');
check74(discipline_score_label(19.5)==='19.50','fractional score formatting');
$entities=cleanup_entities();
foreach(['student','teacher','assignment','schedule','class','subject','major','year','space','building','discipline_category','attendance_session'] as $key)check74(isset($entities[$key]),'whitelisted cleanup '.$key);
foreach(['admin/discipline.php','admin/discipline_categories.php','admin/discipline_scopes.php','admin/data_cleanup.php','teacher/discipline.php','student/discipline.php'] as $file){
 $src=file_get_contents($root.'/'.$file);
 check74(str_contains($src,'require_admin()') || str_contains($src,'require_real_admin()') || str_contains($src,'require_teacher()') || str_contains($src,'require_student()'),'role guard '.$file);
 check74(str_contains($src,'includes/discipline') || str_contains($src,'data_cleanup'),'helper use '.$file);
}
$src=file_get_contents($root.'/includes/discipline.php');
foreach(['discipline_is_authorized','ta.teacher_user_id=?','discipline_staff_classes','FOR UPDATE','discipline_void','point_delta_snapshot','academic_year_id','discipline_student_score'] as $token)check74(str_contains($src,$token),'discipline service '.$token);
$src=file_get_contents($root.'/includes/data_cleanup.php');
foreach(['FOR UPDATE','cleanup_blockers','cleanup_student_counts','attendance_change_log','student_registration_events','discipline_incident_events','administrative_deletions','purgeHistory','beginTransaction','rollBack','FOREIGN_KEY_CHECKS'] as $token){
 if($token==='FOREIGN_KEY_CHECKS')check74(!str_contains($src,'SET FOREIGN_KEY_CHECKS'),'no FK disable');
 else check74(str_contains($src,$token),'cleanup service '.$token);
}
$src=file_get_contents($root.'/admin/data_cleanup.php');
foreach(['verify_csrf()','password_verify','DELETE ','purge_history','student','cleanup_execute'] as $token)check74(str_contains($src,$token),'deletion UI '.$token);
$src=file_get_contents($root.'/student/discipline.php');check74(str_contains($src,'$actor[\'student_id\']'),'student id from session');check74(!str_contains($src,'$_GET[\'student_id\']'),'no student selector');
$header=file_get_contents($root.'/includes/header.php');
foreach(['APP_VERSION','admin/discipline.php','admin/data_cleanup.php','student/discipline.php','teacher/discipline.php'] as $token)check74(str_contains($header,$token),'navigation '.$token);
$migration=file_get_contents($root.'/database/upgrade_discipline_cleanup_v7_4.sql');
$schema=file_get_contents($root.'/database/schema.sql');
foreach(['discipline_categories','discipline_staff_classes','discipline_incidents','discipline_incident_events','administrative_deletions'] as $table){
 check74(str_contains($migration,"CREATE TABLE IF NOT EXISTS $table"),'upgrade '.$table);
 check74(str_contains($schema,"CREATE TABLE IF NOT EXISTS $table"),'fresh schema '.$table);
}
echo "PASS $checks V7.4 checks\n";
