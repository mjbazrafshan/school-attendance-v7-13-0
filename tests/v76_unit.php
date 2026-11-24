<?php
declare(strict_types=1);
/** v7.6 safety checks not requiring the production database. */
function normalize_digits(string $s):string{return strtr($s,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);}
require __DIR__.'/../includes/version.php';
require __DIR__.'/../includes/co_teaching.php';
require __DIR__.'/../includes/personnel_import.php';
$checks=0;
function verify76(bool $value,string $message):void{global $checks;$checks++;if(!$value){fwrite(STDERR,"FAIL v7.6 $message\n");exit(1);}}
verify76(version_compare(APP_VERSION,'7.6','>='),'release version');
foreach([[1,2,1,true],[1,2,2,true],[1,2,3,false],[1,0,1,true],[1,0,0,false]] as [$one,$two,$actor,$allowed])verify76(assignment_member($one,$two,$actor)===$allowed,'shared rights');
verify76(assignment_member_sql()==='(ta.teacher_user_id=? OR ta.co_teacher_user_id=?)','membership SQL');
foreach(['صبح'=>'morning','عصر'=>'afternoon','هردو'=>'both','both'=>'both',''=>'morning'] as $raw=>$expected)verify76(import_personnel_shift((string)$raw)===$expected,'shift '.$raw);
foreach(['1'=>1,'۰'=>0,'فعال'=>1,'غیرفعال'=>0,'yes'=>1,'false'=>0,''=>1] as $raw=>$expected)verify76(import_personnel_active((string)$raw)===$expected,'active '.$raw);
verify76(import_personnel_workdays('شنبه،یکشنبه،دوشنبه')===[0,1,2],'persian days');
verify76(import_personnel_workdays('۰,۲,۵')===[0,2,5],'numeral days');
verify76(import_personnel_workdays('')===[],'empty days');
foreach(['جمعه','6','-1'] as $bad){try{import_personnel_workdays($bad);verify76(false,'invalid days allowed');}catch(RuntimeException){verify76(true,'invalid days rejected');}}
$root=dirname(__DIR__);
$schema=file_get_contents($root.'/database/schema.sql');$sql=file_get_contents($root.'/database/upgrade_access_and_staff_v7_6.sql');
foreach(['is_workshop','co_teacher_user_id','assignment_co_teacher_events','student_discipline_views'] as $part){verify76(str_contains($schema,$part),'schema '.$part);verify76(str_contains($sql,$part),'upgrade '.$part);}
foreach(['student/index.php'=>'unseenDisciplineCount','student/discipline.php'=>'student_discipline_views','student/subjects.php'=>'co_teacher_user_id','student/schedule.php'=>'co_teacher_user_id','teacher/attendance.php'=>'co_teacher_user_id','includes/course_grades.php'=>'co_teacher_user_id','includes/discipline.php'=>'co_teacher_user_id','includes/personnel_attendance_helpers.php'=>'co_teacher_user_id','admin/import.php'=>'import_personnel_row','includes/data_cleanup.php'=>'co_teacher_user_id','includes/teacher_bottom_nav.php'=>'teacher-bottom-nav'] as $file=>$part)verify76(str_contains(file_get_contents($root.'/'.$file),$part),$file.' '.$part);
verify76(!str_contains(file_get_contents($root.'/includes/header.php'),'version-tag'),'no header version');
verify76(str_contains(file_get_contents($root.'/includes/footer.php'),'APP_VERSION'),'footer version');
verify76(is_file($root.'/templates/personnel_comprehensive_v7_6.xlsx'),'personnel workbook exists');
verify76(str_contains(file_get_contents($root.'/admin/weekly_program.php'),'$currentYearId'),'year fixed to current');
verify76(!str_contains(file_get_contents($root.'/admin/weekly_program.php'),'name="year_id"'),'no selectable year filter');
verify76(str_contains(file_get_contents($root.'/teacher/attendance.php'),'attendance-overview-card'),'attendance card');
echo "PASS $checks V7.6 offline checks\n";
