<?php
/** V7.5 offline unit and static guards: no database, no network. */
declare(strict_types=1);
function normalize_digits(string $value):string {return strtr($value,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);}
function valid_date(string $date):bool{$d=DateTime::createFromFormat('!Y-m-d',$date);return $d && $d->format('Y-m-d')===$date;}
require __DIR__.'/../includes/version.php';
require __DIR__.'/../includes/course_grades.php';
$root=dirname(__DIR__);$checks=0;
function check75(bool $value,string $label):void {global $checks;$checks++;if(!$value){fwrite(STDERR,"FAIL v7.5: $label\n");exit(1);}}
check75(version_compare(APP_VERSION,'7.5','>='),'release version');
check75(count(course_grade_types())===3,'grade type count');
check75(course_grade_label(['grade_name'=>'دهم','major_title'=>'شبکه و نرم‌افزار','class_name'=>'گروه A'])==='دهم شبکه و نرم‌افزار A','complete class label');
$tests=[
 ['۱۶٫۵۰',0.0,20.0,16.5],['0',0.0,20.0,0.0],['۱۰.۲۵',0,20,10.25],['100',0,100,100.0]
];
foreach($tests as [$input,$min,$max,$result])check75(course_grade_decimal($input,$min,$max,'نمره')===$result,'numeric parsing '.$input);
foreach(['abc','1.234','-1','999','.5','21','1,5'] as $bad){
  try{course_grade_decimal($bad,0,20,'نمره');check75(false,'invalid '.$bad);}catch(RuntimeException $e){check75(true,'reject '.$bad);}
}
$assessment=[['id'=>1,'max_score'=>10,'weight'=>1],['id'=>2,'max_score'=>20,'weight'=>3],['id'=>3,'max_score'=>20,'weight'=>2]];
$sum=course_grade_calculate($assessment,[1=>10.0,2=>14.0], [['delta'=>0.5,'voided_at'=>null],['delta'=>-0.25,'voided_at'=>null],['delta'=>20,'voided_at'=>'2026-01-01']]);
check75($sum['average']===15.5,'weighted average');check75($sum['adjustment']===0.25,'adjustment excluding voided');check75($sum['total']===15.75,'combined total');
check75($sum['marked']===2,'ungraded is not zero');
$none=course_grade_calculate($assessment,[],[['delta'=>2,'voided_at'=>null]]);
check75($none['average']===null && $none['total']===null,'no fabricated grade');
check75(course_grade_calculate($assessment,[1=>10], [['delta'=>4,'voided_at'=>null]])['total']===20.0,'cap upper');
check75(course_grade_calculate($assessment,[1=>0], [['delta'=>-4,'voided_at'=>null]])['total']===0.0,'cap lower');
check75(course_grade_score_string(null)==='ثبت‌نشده','null status');
foreach(['teacher/grades.php','student/grades.php','admin/course_grades.php'] as $path){
  $source=file_get_contents($root.'/'.$path);check75($source!==false,'new screen '.$path);
  check75(str_contains($source,'require_'.match(explode('/',$path)[0]){'teacher'=>'teacher','student'=>'student','admin'=>'admin'}.'()'),'role access '.$path);
}
$teacher=file_get_contents($root.'/teacher/grades.php');
foreach(['verify_csrf()','course_grade_save_marks','course_grade_add_adjustment','course_grade_void_adjustment','course_grade_create_assessment'] as $needle)check75(str_contains($teacher,$needle),'teacher workflow '.$needle);
$helper=file_get_contents($root.'/includes/course_grades.php');
foreach(['FOR UPDATE','beginTransaction','rollBack','course_grade_lock_assignment','course_grade_audit','student_class_history','IN ($placeholders)','student_id'] as $needle)check75(str_contains($helper,$needle),'secure grade flow '.$needle);
$student=file_get_contents($root.'/student/grades.php');
check75(str_contains($student,"$"."studentId=(int)"."$"."user['student_id']"),'student identity from session');
check75(!str_contains($student,"$"."_GET['student_id']"),'no direct object reference');
$header=file_get_contents($root.'/includes/header.php');
foreach(['admin-nav-group','course_grades.php','teacher/grades.php','student/grades.php','ساختار آموزشی','ارزشیابی و انضباط'] as $needle)check75(str_contains($header,$needle),'menu '.$needle);
$scopes=file_get_contents($root.'/admin/discipline_scopes.php');
check75(str_contains($scopes,'course_grade_label($row)'),'full class granted list');
$schema=file_get_contents($root.'/database/schema.sql');
$sql=file_get_contents($root.'/database/upgrade_course_grades_v7_5.sql');
foreach(['course_assessments','course_marks','course_grade_adjustments','course_grade_audit'] as $table){
 check75(str_contains($schema,'CREATE TABLE IF NOT EXISTS '.$table),'fresh '.$table);
 check75(str_contains($sql,'CREATE TABLE IF NOT EXISTS '.$table),'migration '.$table);
}
$cleanup=file_get_contents($root.'/includes/data_cleanup.php');
foreach(['course_marks','course_grade_adjustments','course_grade_audit','course_assessments'] as $table)check75(str_contains($cleanup,$table),'cleanup integration '.$table);
echo "PASS $checks V7.5 checks\n";
