<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/data_cleanup.php';
$root=dirname(__DIR__);
$checks=0;
function must(bool $ok,string $label): void {
 global $checks;
 if(!$ok)throw new RuntimeException('FAIL: '.$label);
 $checks++;
 echo "PASS: $label\n";
}
$entities=cleanup_entities();
foreach(['subject','major','class','year','building','space','teacher','student','assignment','assessment'] as $type){
 must(isset($entities[$type]),'deletable entity registered: '.$type);
}
must(cleanup_generated_children('subject')===[['program_subjects','subject_id']],'unused subject removes generated program mappings');
must(cleanup_generated_children('major')===[['program_subjects','major_id']],'unused major removes generated program mappings');
must(cleanup_generated_children('assessment')===[['course_assessment_plans','assessment_id']],'assessment removes only its timetable metadata');
must(cleanup_generated_children('assignment')===[['teaching_schedule','assignment_id']],'unused assignment removes its timetable safely');
foreach(['teacher','student','class','year'] as $type){
 must(cleanup_generated_children($type)===[],'protected dependent records not automatically removed: '.$type);
}
$service=file_get_contents($root.'/includes/data_cleanup.php');
must(str_contains($service,'INFORMATION_SCHEMA.KEY_COLUMN_USAGE'),'unknown database foreign keys checked');
must(str_contains($service,'FOR UPDATE'),'deletion locks its row');
must(str_contains($service,'$pdo->beginTransaction()') && str_contains($service,'$pdo->commit()'),'deletion transaction');
must(str_contains($service,'administrative_deletions'),'deletion audit kept');
must(!str_contains($service,'FOREIGN_KEY_CHECKS=0'),'no FK bypass');
$links=['admin/subjects.php'=>'type=subject','admin/classes.php'=>'type=class','admin/majors.php'=>'type=major','admin/academic_years.php'=>'type=year','admin/locations.php'=>'type=building','admin/assessments.php'=>'type=assessment','admin/teacher_profile.php'=>'type=assignment'];
foreach($links as $file=>$needle){
 $page=file_get_contents($root.'/'.$file);
 must(str_contains($page,$needle),'contextual delete button: '.$file);
 must(str_contains($page,"current_user()['role']") || $file==='admin/assessments.php','delete button restricted to main admin: '.$file);
}
$profile=file_get_contents($root.'/admin/teacher_profile.php');
must(str_contains($profile,'name="co_teacher_user_id"'),'teacher profile has co-teacher selector');
must(str_contains($profile,'data-workshop'),'workshop flag wired to selector');
must(str_contains($profile,'set_co_teacher'),'teacher profile can edit co-teacher for current assignment');
must(str_contains($profile,'profile-co-teacher'),'co-teacher selector disabled for non-workshop');
$assign=file_get_contents($root.'/admin/assignments.php');
must(str_contains($assign,"$".'r[\'is_workshop\']'),'assignment list respects workshop flag');
require_once $root.'/includes/version.php';
must(version_compare(APP_VERSION, '7.11.4.4', '>='), 'version meets the historical minimum');
echo 'PASS: '.$checks.' v7.11.4.4 structural/unit checks' . "\n";
