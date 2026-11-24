<?php
/** V7.8.3 safe demo employee cleanup regression assertions. */
declare(strict_types=1);
$root=dirname(__DIR__);
require $root.'/includes/version.php';
require $root.'/includes/cleanup_test_teacher.php';
$service=file_get_contents($root.'/includes/cleanup_test_teacher.php');
$admin=file_get_contents($root.'/admin/data_cleanup.php');
$checks=0;
function check783(bool $test,string $message):void{global $checks;$checks++;if(!$test){fwrite(STDERR,"FAIL V7.8.3: $message\n");exit(1);}}
check783(version_compare(APP_VERSION,'7.8.3','>='),'version bump');
check783(function_exists('cleanup_test_teacher_preview'),'preview exists');
check783(function_exists('cleanup_test_teacher_shared'),'shared guard exists');
check783(function_exists('cleanup_test_teacher_execute'),'purge transaction exists');
check783(str_contains($service,'WHERE id=? AND role=\'teacher\' FOR UPDATE'),'locks teacher row');
check783(str_contains($service,'co_teacher_user_id IS NOT NULL'),'blocks shared teaching');
check783(str_contains($service,'$pdo->beginTransaction()') && str_contains($service,'$pdo->rollBack()'),'transaction and rollback');
check783(str_contains($service,'REFERENCED_TABLE_NAME=\'users\''),'all foreign keys interrogated');
check783(!str_contains($service,'FOREIGN_KEY_CHECKS=0') && !str_contains($service,'SET FOREIGN_KEY_CHECKS'),'cannot bypass constraints');
foreach(['attendance_change_log','attendance_records','legacy_session_link_log','attendance_session_revisions','attendance_sessions','course_grade_audit','course_marks','course_grade_adjustments','course_assessments','teaching_schedule','teaching_assignments','personnel_attendance','personnel_attendance_event_log','staff_registration_requests','assignment_co_teacher_events'] as $table){check783(str_contains($service,$table),'relationship purged or checked: '.$table);}
check783(str_contains($service,"'safe_delete'"),'uses preexisting audit enum, no migration');
check783(str_contains($admin,'verify_csrf()') && str_contains($admin,'password_verify('),'request CSRF and re-auth');
check783(str_contains($admin,'PURGE TEST TEACHER '),'distinct confirmation text');
check783(str_contains($admin,'demo_acknowledged'),'double acknowledgement');
check783(str_contains($admin,'cleanup_test_teacher_execute('),'admin invokes service');
check783(str_contains($service,'old_teacher_id') && str_contains($service,'new_teacher_id'),'non-FK historical attribution checked');
echo "PASS $checks V7.8.3 cleanup checks\n";
