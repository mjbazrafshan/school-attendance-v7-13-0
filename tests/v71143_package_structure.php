<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$files=['admin/assessments.php','admin/bulk_reset.php','student/assessments.php',
 'includes/admin_assessment_service.php','includes/academic_bulk_reset.php',
 'database/upgrade_school_admin_v7_11_4_3.sql','database/verify_school_admin_v7_11_4_3.sql'];
foreach($files as $file){if(!is_file($root.'/'.$file))throw new RuntimeException('Missing: '.$file);}
$m=file_get_contents($root.'/database/upgrade_school_admin_v7_11_4_3.sql');
foreach(['administrative_bulk_resets','course_assessment_plans'] as $name){
 if(!str_contains($m,'CREATE TABLE IF NOT EXISTS '.$name))throw new RuntimeException('Missing migration '.$name);
}
$schema=file_get_contents($root.'/database/schema.sql');
foreach(['course_assessments','course_marks','teaching_assignments'] as $name){
 if(!str_contains($schema,'CREATE TABLE IF NOT EXISTS '.$name))throw new RuntimeException('Base missing '.$name);
}
$version=file_get_contents($root.'/includes/version.php');
if(!preg_match("/APP_VERSION = '7\.11\.4\.(\d+)'/",$version,$match) || (int)$match[1]<3)throw new RuntimeException('wrong version');
echo "PASS package structure and migration dependencies\n";
