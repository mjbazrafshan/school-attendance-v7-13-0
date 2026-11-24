<?php
/** DB-free structural regression checks for v7.1 student mobile view. */
declare(strict_types=1);
$root=dirname(__DIR__);
$cases=0;
function student_ui_check(bool $condition,string $message): void {
    global $cases; ++$cases;
    if(!$condition){fwrite(STDERR,"FAIL: $message\n");exit(1);}
}
$css=file_get_contents($root.'/assets/css/app.css');
$header=file_get_contents($root.'/includes/header.php');
$footer=file_get_contents($root.'/includes/footer.php');
foreach(['index','subjects','schedule','attendance','password'] as $page){
    $src=file_get_contents($root.'/student/'.$page.'.php');
    student_ui_check(str_contains($src,'require_student('),"RBAC remains in $page");
    student_ui_check(str_contains($src,'includes/footer.php'),"mobile nav rendered on $page");
    student_ui_check(!str_contains($src,'$_GET[\'student_id\']'),"no student selector in $page");
}
foreach(['student-shell','student-bottom-nav','student-metrics','student-record-list','student-filter-form','student-days','student-subject-list','env(safe-area-inset-bottom','prefers-reduced-motion'] as $selector){
    student_ui_check(str_contains($css,$selector),"mobile CSS token $selector");
}
student_ui_check(str_contains($header,'viewport-fit=cover'),'safe viewport');
student_ui_check(str_contains($header,"'student-shell'"),'role-scoped student CSS');
student_ui_check(str_contains($footer,'aria-current="page"'),'active navigation semantics');
student_ui_check(str_contains($footer,'must_change_password'),'navigation hidden on forced password change');
student_ui_check(str_contains($footer,'</main>'),'valid main closing tag');
foreach(['student/index.php','student/subjects.php','student/schedule.php','student/attendance.php'] as $page){
    $src=file_get_contents($root.'/'.$page);
    student_ui_check(!str_contains($src,'<table'),'student pages have no wide tables: '.$page);
}
$attendance=file_get_contents($root.'/student/attendance.php');
student_ui_check(str_contains($attendance,'ar.student_id=?'),'attendance only reads current student');
student_ui_check(str_contains($attendance,'isset($subjectIds'),'subject filter allow-listed');
student_ui_check(str_contains($attendance,'student-record-details'),'individual details expand');
student_ui_check(str_contains($attendance,'http_build_query'),'pagination retains filters');
student_ui_check(str_contains(file_get_contents($root.'/student/schedule.php'),'<details'),'native accessible timetable disclosure');
student_ui_check(str_contains($header,'rawurlencode(APP_VERSION)'),'student styles versioned cache bust');
echo "PASS $cases student UI checks\n";
