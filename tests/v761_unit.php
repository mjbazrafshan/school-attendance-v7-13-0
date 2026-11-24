<?php
declare(strict_types=1);
/** v7.6.1: class-name consistency and mobile teacher navigation regression tests, database-free. */
require __DIR__.'/../includes/class_labels.php';
require __DIR__.'/../includes/version.php';
$root=dirname(__DIR__);
$count=0;
function assert761(bool $pass,string $why):void{
    global $count;
    ++$count;
    if(!$pass){fwrite(STDERR,"FAIL V7.6.1: $why\n");exit(1);}
}
assert761(version_compare(APP_VERSION,'7.8.3','>='),'release version bump');
$cases=[
    [['grade_name'=>'دهم','major_title'=>'شبکه و نرم‌افزار','class_name'=>'گروه A'],'دهم شبکه و نرم‌افزار A'],
    [['grade_name'=>'یازدهم','major_title'=>'مکانیک','name'=>'کلاس C'],'یازدهم مکانیک C'],
    [['grade_name'=>'دهم','major_title'=>'شبکه و نرم‌افزار','class_name'=>'A'],'دهم شبکه و نرم‌افزار A'],
    [['grade_name'=>'دهم','major_title'=>'شبکه و نرم‌افزار','class_name'=>'دهم شبکه و نرم‌افزار گروه A'],'دهم شبکه و نرم‌افزار A'],
    [['grade_name'=>'دهم','major_title'=>'شبکه و نرم‌افزار','class_name'=>'Group B'],'دهم شبکه و نرم‌افزار B'],
    [['grade_name'=>'دهم','major_title'=>'شبکه و نرم‌افزار','class_name'=>null],'بدون کلاس'],
    [['grade_name'=>'دهم','class_name'=>'گروه A'],'کلاس نامشخص'],
];
foreach($cases as [$input,$expected]) assert761(school_class_label($input)===$expected,'canonical format '.$expected);
assert761(school_class_label(['old_grade_name'=>'دهم','old_major_title'=>'مکانیک','old_class_name'=>'گروه C'],'بدون کلاس','old_')==='دهم مکانیک C','historical transfer old class');
assert761(school_class_label(['new_grade_name'=>'یازدهم','new_major_title'=>'مکانیک','new_class_name'=>null],'بدون کلاس','new_')==='بدون کلاس','null new class');
$areas=[
  'admin/students.php','admin/student_accounts.php','admin/classes.php','admin/assignments.php',
  'admin/weekly_program.php','admin/teacher_profile.php','admin/class_report.php','admin/reports.php',
  'admin/export_report.php','admin/missing_attendance.php','admin/legacy_sessions.php','admin/audit_log.php',
  'admin/student_registrations.php','admin/readiness.php','admin/data_cleanup.php','student/index.php','student/subjects.php',
  'student/schedule.php','student/attendance.php','student/discipline.php','teacher/index.php',
  'teacher/attendance.php','teacher/personnel.php','includes/schedule_helpers.php',
  'includes/discipline_page.php','includes/course_grades.php'
];
foreach($areas as $name){
    $src=file_get_contents($root.'/'.$name);
    assert761($src!==false && str_contains($src,'school_class_label('),'canonical class label in '.$name);
}
// The helper is called by course_grade_label(), and all grade screens use that service.
assert761(str_contains(file_get_contents($root.'/includes/course_grades.php'),'return school_class_label($class);'),'course-grade service delegates');
foreach(['student/attendance.php','student/discipline.php','teacher/personnel.php',
         'admin/legacy_sessions.php','admin/student_accounts.php','admin/audit_log.php','admin/readiness.php'] as $name){
    $src=file_get_contents($root.'/'.$name);
    assert761(str_contains($src,'JOIN grades g') && str_contains($src,'JOIN majors m'),'missing major/grade joins '.$name);
}
$header=file_get_contents($root.'/includes/header.php');
$footer=file_get_contents($root.'/includes/footer.php');
$css=file_get_contents($root.'/assets/css/app.css');
assert761(str_contains($header,"'teacher-shell'"),'teacher body scope');
assert761(str_contains(file_get_contents($root.'/includes/teacher_bottom_nav.php'),'<nav class="teacher-bottom-nav"'),'teacher menu exists');
assert761(str_contains($footer,'<nav class="student-bottom-nav"'),'student menu preserved');
assert761(str_contains(file_get_contents($root.'/includes/teacher_bottom_nav.php'),'in_array($teacherCurrentPage'),'attendance highlights schedule tab');
assert761(substr_count(file_get_contents($root.'/includes/teacher_bottom_nav.php'),'<svg aria-hidden="true" viewBox="0 0 24 24">')===5,'five inline teacher SVG icons');
assert761(str_contains($css,'@media(max-width:860px)') && str_contains($css,'.teacher-shell .main-nav{display:none}'),'same breakpoint as student');
assert761(str_contains($css,'.teacher-bottom-nav a[aria-current="page"]'),'active tab styling');
assert761(str_contains($header,"rawurlencode(APP_VERSION)"),'cache bust after mobile CSS update');
assert761(!str_contains($header,'version-tag'),'no header version label');
echo "PASS $count V7.6.1 offline assertions\n";
