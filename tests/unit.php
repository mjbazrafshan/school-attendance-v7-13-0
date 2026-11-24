<?php
/** DB-free regression tests. Run: php tests/unit.php */
declare(strict_types=1);
date_default_timezone_set('Asia/Tehran');
require dirname(__DIR__).'/includes/schedule_helpers.php';
require dirname(__DIR__).'/includes/personnel_attendance_helpers.php';
require dirname(__DIR__).'/includes/auth_security.php';
function valid_date(string $date): bool {
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d')===$date;
}
$tests=0;
function same(mixed $expected,mixed $actual,string $title): void {
    global $tests;
    $tests++;
    if ($expected!==$actual) {
        fwrite(STDERR,"FAILED: $title - expected ".var_export($expected,true)." got ".var_export($actual,true)."\n");
        exit(1);
    }
}
function throws(callable $callable,string $title): void {
    global $tests;
    $tests++;
    try { $callable(); } catch (RuntimeException $e) { return; }
    fwrite(STDERR,"FAILED: $title did not reject invalid input\n");
    exit(1);
}
same('شنبه',school_day_label(0),'Iran school weekday starts Saturday');
same('پنجشنبه',school_day_label(5),'Iran school weekday Thursday');
same([1,2,3],school_periods_for_subject_hours(8,1),'8h fills complete shift');
same([1,2,3],school_periods_for_subject_hours(8,2),'8h always starts first bell');
same([1,2],school_periods_for_subject_hours(4,1),'4h first double bell');
same([2,3],school_periods_for_subject_hours(4,2),'4h second double bell');
throws(static fn()=>school_periods_for_subject_hours(4,3),'4h cannot start third');
same([3],school_periods_for_subject_hours(2,3),'2h single bell');
foreach ([2=>1,4=>2,6=>3,8=>3,10=>5] as $hours=>$expected) same($expected,school_expected_bells((float)$hours),"weekly hours $hours");
same(null,school_expected_bells(3),'unknown curriculum odd hours');
same(null,school_expected_bells(0),'invalid zero hours');
same(true,attendance_slot_editable(false,4,0),'admin policy off allows another weekday');
same(true,attendance_slot_editable(true,4,4),'scheduled day permits edits');
same(false,attendance_slot_editable(true,4,0),'different day is readonly');
same(false,attendance_slot_editable(true,6,6),'Friday is not a school day');
validate_school_slot(0,'morning',1); $tests++;
validate_school_slot(5,'afternoon',3); $tests++;
throws(static fn()=>validate_school_slot(6,'morning',1),'reject Friday');
throws(static fn()=>validate_school_slot(3,'night',1),'reject unknown shift');
throws(static fn()=>validate_school_slot(3,'afternoon',4),'reject unknown bell');
same('none',personnel_record_fingerprint(null),'empty staff record');
$record=['status'=>'present','check_in'=>'08:00:00','check_out'=>null,'note'=>null,'recorded_by'=>1,'updated_at'=>null,'created_at'=>'2026-11-01 08:00:00'];
$a=personnel_record_fingerprint($record);
same(64,strlen($a),'staff fingerprint size');
$record['note']='updated';
same(false,hash_equals($a,personnel_record_fingerprint($record)),'note changes fingerprint');
$record['note']=null;$record['status']='late';
same(false,hash_equals($a,personnel_record_fingerprint($record)),'status changes fingerprint');
$today=date('Y-m-d');
personnel_validate_fields($today,'present','08:00','14:00'); $tests++;
personnel_validate_fields($today,'leave','',''); $tests++;
throws(static fn()=>personnel_validate_fields(date('Y-m-d',strtotime('+1 day')),'present','',''),'reject future');
throws(static fn()=>personnel_validate_fields($today,'present','14:00','08:00'),'reject reversed times');
throws(static fn()=>personnel_validate_fields($today,'absent','08:00',''),'reject absence with clock');
throws(static fn()=>personnel_validate_fields($today,'leave','','08:00'),'reject logout without login');
throws(static fn()=>personnel_validate_fields($today,'arrived','',''),'reject invalid personnel status');
throws(static fn()=>personnel_validate_fields($today,'present','33:00',''),'reject invalid time');
$keys=login_rate_keys('teacher1','192.0.2.1');
same(2,count($keys),'two login throttling scopes');
same(64,strlen($keys[0]),'hashed IP scope');
same($keys[0],login_rate_keys('other','192.0.2.1')[0],'shared IP spray scope');
same(false,$keys[1]===login_rate_keys('other','192.0.2.1')[1],'distinct account scope');
echo "PASS $tests DB-free assertions\n";
