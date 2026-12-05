<?php
declare(strict_types=1);
require __DIR__.'/../includes/academic_bulk_reset.php';
function check(bool $ok,string $label): void {
 if(!$ok)throw new RuntimeException('FAIL '.$label);
 echo 'PASS '.$label."\n";
}
$modeNames=array_keys(academic_reset_modes());
check($modeNames===['attendance','teaching','classes','catalog'],'four distinct reset levels');
$previous=[];
foreach($modeNames as $mode){
 $tables=academic_reset_tables($mode);
 check(count($tables)===count(array_unique($tables)),'no duplicate reset tables '.$mode);
 check(count(array_diff($previous,$tables))===0,'each reset level contains earlier tier '.$mode);
 check(!array_intersect(['users','students','finance_payments','finance_student_charges','personnel_attendance','user_login_history','academic_years','majors','grades'], $tables),'protected data remains untouched '.$mode);
 $previous=$tables;
}
$all=academic_reset_tables('catalog');
check(array_search('course_grade_audit',$all)<array_search('course_assessments',$all),'audit removed before assessment');
check(array_search('course_assessment_plans',$all)<array_search('course_assessments',$all),'plan removed before assessment');
check(array_search('attendance_records',$all)<array_search('attendance_sessions',$all),'attendance leaves before session');
check(array_search('teaching_schedule',$all)<array_search('teaching_assignments',$all),'schedule before assignment');
check(array_search('student_class_history',$all)<array_search('school_classes',$all),'membership history before class');
check(array_search('program_subjects',$all)<array_search('subjects',$all),'program association before subject');
$first=academic_reset_digest('attendance',['attendance_records'=>3],[],'aaa');
check($first!==academic_reset_digest('attendance',['attendance_records'=>4],[],'aaa'),'count mismatch invalidates preview');
check($first!==academic_reset_digest('attendance',['attendance_records'=>3],[],'bbb'),'row identity mismatch invalidates preview');
try{academic_reset_tables('secret');check(false,'unknown mode denied');}catch(InvalidArgumentException $e){check(true,'unknown mode denied');}
function normalize_digits(string $s):string{return strtr($s,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);}
function valid_date(string $s):bool{$d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);return $d && $d->format('Y-m-d')===$s;}
function ui_date_to_gregorian(string $s):?string{return valid_date($s)?$s:null;}
require __DIR__.'/../includes/admin_assessment_service.php';
$data=['title'=>'آزمون پودمان اول','assessment_type'=>'exam','held_on'=>'2026-12-03','max_score'=>'20','weight'=>'1','starts_at'=>'08:05','duration_minutes'=>'90','venue'=>'کارگاه شبکه','instructions'=>'همراه داشتن خودکار'];
$v=assessment_admin_validate($data);
check($v['date']==='2026-12-03' && $v['time']==='08:05:00' && $v['duration']===90,'valid assessment metadata');
foreach([
 ['assessment_type'=>'arbitrary'],['duration_minutes'=>'601'],['starts_at'=>'25:40'],['max_score'=>'0'],['held_on'=>'not-date'],['title'=>'']
] as $mut){
 $rejected=false;
 try{assessment_admin_validate(array_replace($data,$mut));}catch(RuntimeException $e){$rejected=true;}
 check($rejected,'bad assessment data rejected');
}
$rejected=false;
try{assessment_admin_guard(['role'=>'teacher','active'=>1]);}catch(RuntimeException $e){$rejected=true;}
check($rejected,'teacher not admin');
assessment_admin_guard(['role'=>'admin','active'=>1]);check(true,'admin accepted');
$root=dirname(__DIR__);
$nav=file_get_contents($root.'/includes/header.php');
check(str_contains($nav,'admin/bulk_reset.php') && str_contains($nav,'admin/assessments.php') && str_contains($nav,'student/assessments.php'),'navigation integrated');
foreach(['admin/assessments.php','admin/bulk_reset.php'] as $path){
 check(str_contains(file_get_contents($root.'/'.$path),'require_real_admin()'),'primary admin only '.$path);
}
check(str_contains(file_get_contents($root.'/student/assessments.php'),'require_student()'),'student page authenticated');
check(str_contains(file_get_contents($root.'/includes/academic_bulk_reset.php'),'beginTransaction()') && !str_contains(file_get_contents($root.'/includes/academic_bulk_reset.php'),'FOREIGN_KEY_CHECKS=0'),'reset is transactional FK-on');
