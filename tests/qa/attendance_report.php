<?php
/** ATT-002 report and export verification using an isolated schema and real HTTP routes. */
declare(strict_types=1);

define('SEC001_HELPERS_ONLY', true);
require __DIR__.'/../sec001_personnel.php';
require __DIR__.'/../../admin/report_lib.php';

function attendance_fixture(PDO $pdo, string $today, string $past, string $verifiedDate): void
{
    $teacher = sec_user($pdo,'report_teacher');
    $co = sec_user($pdo,'report_co');
    sec_user($pdo,'report_admin','admin');
    $delegate = sec_user($pdo,'report_delegate');
    $pdo->prepare("INSERT INTO admin_user_permissions VALUES (?,'reports',1)")->execute([$delegate]);

    $pdo->exec("INSERT INTO academic_years(id,name,is_current) VALUES(1,'Current attendance year',1),(2,'Previous attendance year',0);
        INSERT INTO majors(id,title) VALUES(1,'شبکه و نرم‌افزار');
        INSERT INTO school_classes(id,academic_year_id,grade_id,major_id,name,code) VALUES
          (1,1,1,1,'کلاس نمونه','0001'),(2,2,1,1,'کلاس سال قبل','0002'),(3,1,2,1,'کلاس دیگر','0003');
        INSERT INTO subjects(id,title,weekly_hours) VALUES
          (1,'English QA',2),(2,'Arabic QA',2),(3,'Mathematics QA',2),(4,'Scheduled QA',2),(5,'Legacy QA',2);
        INSERT INTO teaching_assignments(id,class_id,subject_id,teacher_user_id,co_teacher_user_id) VALUES
          (1,1,1,$teacher,$co),(2,1,2,$teacher,$co),(3,1,3,$teacher,NULL),(4,1,4,$teacher,$co),
          (5,1,5,$teacher,NULL),(6,2,1,$teacher,$co),(7,3,1,$teacher,NULL)");
    $weekday = ((int)(new DateTimeImmutable($verifiedDate))->format('w') + 1) % 7;
    $pdo->exec("INSERT INTO teaching_schedule(id,assignment_id,weekday,shift,period_no) VALUES
        (11,1,$weekday,'morning',1),(12,2,$weekday,'morning',2),(13,3,$weekday,'afternoon',3),
        (14,4,$weekday,'morning',4),(15,5,$weekday,'morning',5),
        (16,6,$weekday,'morning',1),(17,7,$weekday,'morning',1),(18,1,$weekday,'afternoon',1)");

    $student = $pdo->prepare('INSERT INTO students(id,student_code,first_name,last_name,national_code,class_id) VALUES(?,?,?,?,?,?)');
    for ($i=1; $i<=26; $i++) {
        $student->execute([$i,str_pad((string)$i,4,'0',STR_PAD_LEFT),$i===1?'نام ویژه':'نام',sprintf('هنرجو %02d',$i),'00'.$i,1]);
    }
    $student->execute([27,'0027','Previous pupil','History','990027',2]);
    $student->execute([28,'0028','Other pupil','Current','0028',3]);

    $session = $pdo->prepare('INSERT INTO attendance_sessions(id,assignment_id,session_date,session_no,schedule_id,created_by) VALUES(?,?,?,?,?,?)');
    foreach ([[101,1,$today,1,11],[102,2,$today,2,12],[103,3,$today,3,13],[104,5,$past,5,null],
        [105,6,$past,1,16],[106,7,$today,1,17],[107,1,$verifiedDate,1,null]] as $row) {
        $session->execute([...$row,$teacher]);
    }
    $record = $pdo->prepare('INSERT INTO attendance_records(session_id,student_id,status,marked_by) VALUES(?,?,?,?)');
    foreach ([101=>[23,2,1],102=>[25,0,1],103=>[25,1,0]] as $id=>$counts) {
        $i = 1;
        foreach (array_combine(['present','absent','late'],$counts) as $status=>$count) {
            for ($n=0; $n<$count; $n++) $record->execute([$id,$i++,$status,$teacher]);
        }
    }
    $record->execute([104,26,'late',$teacher]);
    $record->execute([105,27,'present',$teacher]);
    $record->execute([106,28,'absent',$teacher]);
}

function attendance_fixture_row(string $html, string $attribute, string $value = ''): string
{
    $selector = preg_quote($attribute,'/').($value!==''?'="'.preg_quote($value,'/').'"':'');
    if (!preg_match('/<tr\b[^>]*\b'.$selector.'(?=\s|>)[^>]*>(.*?)<\/tr>/s',$html,$match)) {
        throw new RuntimeException('Expected a rendered attendance row.');
    }
    return $match[1];
}

function attendance_fixture_totals(string $html, string $attribute, string $value = ''): array
{
    preg_match_all('/<td>([0-9,]+)<\/td>/',attendance_fixture_row($html,$attribute,$value),$matches);
    return array_map(static fn(string $n)=>(int)str_replace(',','',$n),$matches[1]);
}

function attendance_fixture_csv(string $bytes): array
{
    stab_check(str_starts_with($bytes,"\xEF\xBB\xBF"),'attendance CSV retains its UTF-8 BOM');
    $file = fopen('php://temp','r+');
    if ($file === false) throw new RuntimeException('Cannot open CSV fixture stream.');
    try {
        fwrite($file,substr($bytes,3));
        rewind($file);
        $rows = [];
        while (($row=fgetcsv($file,0,',','"',''))!==false) $rows[] = $row;
        return $rows;
    } finally { fclose($file); }
}

function attendance_fixture_http(string $address, PDO $pdo, string $today, string $past, string $verifiedDate): void
{
    $admin = new SecHttp($address);
    $teacher = new SecHttp($address);
    $delegate = new SecHttp($address);
    stab_check($admin->login('report_admin','OldSynthetic42!') && $teacher->login('report_teacher','OldSynthetic42!')
        && $delegate->login('report_delegate','OldSynthetic42!'),'all disposable report roles authenticate');

    $report = '/admin/reports.php';
    $export = '/admin/export_report.php?view=daily';
    [$status,$body] = $admin->request($report.'?class_id=1');
    stab_check($status===200 && attendance_fixture_totals($body,'data-attendance-total')===[73,3,2,78]
        && attendance_fixture_totals($body,'data-attendance-class','1')===[73,3,2,78],
        'default day returns exact class and overall totals for the three lessons');
    stab_check(str_contains(attendance_fixture_row($body,'data-attendance-total'),'<td data-attendance-unique>26</td>')
        && str_contains(attendance_fixture_row($body,'data-attendance-class','1'),'<td data-attendance-unique>26</td>'),
        '26 students across 78 attendance records are counted once in class and overall totals');
    foreach ([101=>['English QA',23,2,1,26],102=>['Arabic QA',25,0,1,26],103=>['Mathematics QA',25,1,0,26]] as $id=>$expected) {
        [$subject,$present,$absent,$late,$total] = $expected;
        $row = attendance_fixture_row($body,'data-attendance-session',(string)$id);
        stab_check(str_contains($row,$subject) && str_contains($row,'حاضر، '.$present.' ثبت')
            && ($absent===0 ? str_contains($row,'data-attendance-count="absent"') && !str_contains($row,'غایب،') :
                str_contains($row,'غایب، '.$absent.' ثبت'))
            && ($late===0 ? !str_contains($row,'تأخیر،') : str_contains($row,'تأخیر، '.$late.' ثبت'))
            && str_contains($row,'data-attendance-count="total">'.$total.'<'),
            'independent product fixture counts in session '.$id);
    }
    $english = attendance_fixture_row($body,'data-attendance-session','101');
    stab_check(preg_match('/<details><summary aria-label="حاضر، 23 ثبت">23<\/summary>.*?نام ویژه هنرجو 01.*?<\/details>/s',$english)===1
        && preg_match('/<details><summary aria-label="غایب، 2 ثبت">2<\/summary>.*?هنرجو 24.*?<\/details>/s',$english)===1
        && preg_match('/<details><summary aria-label="تأخیر، 1 ثبت">1<\/summary>.*?هنرجو 26.*?<\/details>/s',$english)===1,
        'each attendance status opens the correct student names in its own session');
    stab_check(str_contains($body,'class="jalali-date"') && str_contains($body,'<html lang="fa" dir="rtl"')
        && str_contains($body,'name="viewport"') && str_contains($body,'class="table-wrap"')
        && !str_contains($body,'<th>سال تحصیلی</th>') && !str_contains($body,'data-attendance-session="104"'),
        'daily page keeps responsive RTL, Persian date input and no year column or unintended history');
    stab_check(str_contains($body,'action="/admin/class_report.php"') && str_contains($body,'Previous attendance year'),
        'old academic years remain reachable through a separate class history control');

    [$status,$body] = $admin->request($report.'?'.http_build_query(['class_id'=>1,'date_from'=>$past,'date_to'=>$today]));
    stab_check($status===200 && attendance_fixture_totals($body,'data-attendance-total')===[73,3,3,79]
        && str_contains($body,'data-attendance-session="104" data-attendance-state="legacy"') && str_contains($body,'شیفت نامعلوم')
        && str_contains($body,'برنامهٔ روزهای گذشته نسخهٔ تاریخ‌دار ندارد') && !str_contains($body,'Previous pupil'),
        'date range preserves legacy counts without leaking the previous academic year');
    [$status,$rangeCsv] = $admin->request($export.'&'.http_build_query(['class_id'=>1,'date_from'=>$past,'date_to'=>$today]));
    $rangeRows = array_slice(attendance_fixture_csv($rangeCsv),1);
    stab_check($status===200 && count($rangeRows)===79 && in_array('قدیمی/نامشخص',array_column($rangeRows,2),true)
        && !in_array('0027',array_column($rangeRows,3),true),'range CSV includes the same legacy record and excludes the prior year');

    $co = (int)$pdo->query("SELECT id FROM users WHERE username='report_co'")->fetchColumn();
    $scope = http_build_query(['class_id'=>1,'date_from'=>$today,'date_to'=>$today,'teacher_id'=>$co,'subject_id'=>1,'period_no'=>1]);
    [$status,$filtered] = $delegate->request($report.'?'.$scope);
    stab_check($status===200 && attendance_fixture_totals($filtered,'data-attendance-total')===[23,2,1,26]
        && !str_contains($filtered,'data-attendance-session="102"') && !str_contains($filtered,'Other pupil'),
        'delegated report applies teacher, co-teacher, subject, period, class and date scope once per session');
    [$status,$csv] = $delegate->request($export.'&'.$scope);
    $rows = attendance_fixture_csv($csv);
    $bodyRows = array_slice($rows,1);
    $group = array_count_values(array_column($bodyRows,15));
    stab_check($status===200 && count($bodyRows)===26 && $group===['حاضر'=>23,'غایب'=>2,'تأخیر'=>1]
        && array_column($bodyRows,12)===array_fill(0,26,'English QA') && in_array('0001',array_column($bodyRows,3),true),
        'CSV records match the visible HTML scope and preserve exact identifiers');
    [$status,$csv] = $admin->request($export.'&class_id=1');
    stab_check($status===200 && count(attendance_fixture_csv($csv))===79,'daily CSV defaults to today and matches all 78 statuses');

    foreach ([$report,$export,'/admin/missing_attendance.php','/admin/class_report.php?id=2'] as $route) {
        stab_check($teacher->request($route)[0]===403 && (new SecHttp($address))->request($route)[0]===302,
            'attendance route preserves direct request authorization: '.$route);
    }
    [$status,$pastClass] = $admin->request('/admin/class_report.php?id=2');
    stab_check($status===200 && str_contains($pastClass,'Previous pupil') && !str_contains($pastClass,'نام ویژه'),
        'explicit historical class retains its own academic-year records');
    [$status,$pastCsv]=$admin->request('/admin/export_report.php?view=class_history&class_id=2');
    $pastRows=attendance_fixture_csv($pastCsv);
    stab_check($status===200 && count($pastRows)===2 && $pastRows[1][3]==='0027','historical class CSV matches the explicit class');
    $header = ['تاریخ','نوبت جلسه','شیفت','کد دانش‌آموزی','نام','نام خانوادگی','کد ملی','کلاس','کد کلاس','پایه','رشته','سال تحصیلی','درس','نام دبیر','نام خانوادگی دبیر','وضعیت حضور','وضعیت فهرست جلسه'];
    foreach (['administrator'=>$admin,'reports delegate'=>$delegate] as $role=>$client) {
        $historyScope = http_build_query(['view'=>'class_history','class_id'=>2,
            'date_from'=>$past,'date_to'=>$past,'teacher_id'=>$co,'subject_id'=>1,'period_no'=>1,'q'=>'990027']);
        [$code,$historyCsv] = $client->request('/admin/export_report.php?'.$historyScope);
        $historyRows = attendance_fixture_csv($historyCsv);
        stab_check($code===200 && count($historyRows)===2 && $historyRows[0]===$header
            && count($historyRows[1])===count($header) && array_slice($historyRows[1],3,4)===['0027','Previous pupil','History','']
            && !str_contains($historyCsv,'990027'),'previous year CSV keeps student identity and omits the national code for '.$role);
        [$code,$outsideScope] = $client->request('/admin/export_report.php?'.$historyScope.'&period_no=2');
        stab_check($code===200 && attendance_fixture_csv($outsideScope)===[$header],
            'historical CSV still applies the lesson period filter for '.$role);
        [$code,$regularCsv] = $client->request('/admin/export_report.php?'.$scope);
        $regularRows = attendance_fixture_csv($regularCsv);
        stab_check($code===200 && $regularRows[0]===$header && count($regularRows)===27
            && array_slice($regularRows[1],3,4)===['0001','نام ویژه','هنرجو 01','001'],
            'current year retains the authorized CSV identifiers for '.$role);
        [$code,$oldHtml] = $client->request('/admin/class_report.php?id=2&q=990027');
        stab_check($code===200 && str_contains($oldHtml,'Previous pupil') && !str_contains($oldHtml,'990027'),
            'class history HTML does not disclose or filter by national code for '.$role);
    }
    stab_check($admin->request('/admin/export_report.php?view=class_history')[0]===422
        && $admin->request($report.'?date_from=2026-02-31')[0]===422,
        'history without an explicit class and invalid dates both fail safely');

    [$status,$missing] = $admin->request('/admin/missing_attendance.php?date='.$past.'&class_id=1');
    stab_check($status===200 && str_contains($missing,'برنامهٔ این روز به‌صورت تاریخی در دسترس نیست')
        && str_contains($missing,'data-attendance-state="legacy"') && !str_contains($missing,'Scheduled QA'),
        'historical missing-attendance view does not project the current timetable');

    $filters=['date_from'=>$verifiedDate,'date_to'=>$verifiedDate,'class_id'=>1,'teacher_id'=>0,'subject_id'=>0,'period_no'=>0,'status'=>'','q'=>''];
    $sessions=attendance_report_sessions($pdo,$filters,$verifiedDate);
    $bySchedule=array_column($sessions,null,'schedule_id');
    stab_check($bySchedule[14]['state']==='missing' && (int)$bySchedule[14]['absent_count']===0
        && (int)$bySchedule[14]['total_count']===0 && !isset($bySchedule[18]),
        'verified unrecorded slot has no absences and a potentially matching legacy session suppresses a duplicate missing slot');
    stab_check((int)$pdo->query('SELECT COUNT(*) FROM attendance_records')->fetchColumn()===81
        && (int)$pdo->query('SELECT COUNT(*) FROM attendance_sessions')->fetchColumn()===7,
        'reports, drill-down, missing and export never create sessions or statuses');
}

$config = getenv('STAB001_TEST_CONFIG');
if (!$config || !is_file($config)) throw new RuntimeException('Disposable test configuration required');
$settings = require $config;
if (($settings['disposable'] ?? false)!==true || ($settings['host'] ?? null)!=='127.0.0.1') {
    throw new RuntimeException('A loopback disposable database is required');
}
date_default_timezone_set('Asia/Tehran');
$today = date('Y-m-d');
$past = (new DateTimeImmutable($today))->modify('-2 days')->format('Y-m-d');
$verifiedDate = ((int)date('w') === 5)
    ? (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d') : $today;
$root = dirname(__DIR__,2);
$pdo = new PDO('mysql:host=127.0.0.1;port='.$settings['port'].';charset=utf8mb4',$settings['user'],$settings['password'],
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$database = stab_database_prefix($settings,'att_report').bin2hex(random_bytes(6));
$temp = sys_get_temp_dir().'/att_report_'.bin2hex(random_bytes(6));
if (!mkdir($temp,0700)) throw new RuntimeException('Cannot create disposable report directory');
$server = null;
$created = false;
try {
    $pdo->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    $pdo->exec("USE `$database`");
    stab_sql($pdo,file_get_contents("$root/database/schema.sql"));
    attendance_fixture($pdo,$today,$past,$verifiedDate);
    sec_copy_webroot($root,"$temp/app");
    foreach (['reports.php','report_lib.php','class_report.php','export_report.php','missing_attendance.php'] as $name) {
        if (!copy(stab_authorized_source($root,'admin/'.$name),"$temp/app/admin/$name")) {
            throw new RuntimeException('Cannot copy the disposable report route');
        }
    }
    stab_webroot_config($settings,$temp,$database,'');
    $router = "$temp/router.php";
    file_put_contents($router,'<?php $_SERVER["HTTPS"]="on"; return false;');
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    if ($socket === false) throw new RuntimeException('Cannot reserve report fixture port');
    $address = stream_socket_get_name($socket,false);
    fclose($socket);
    $server = proc_open([PHP_BINARY,'-d',"session.save_path=$temp/sessions",'-d','display_errors=1','-S',$address,'-t',"$temp/app",$router],
        [0=>['file','/dev/null','r'],1=>['file',"$temp/server.log",'a'],2=>['file',"$temp/server.log",'a']],$pipes);
    if (!is_resource($server)) throw new RuntimeException('Cannot launch report fixture');
    for ($i=0; $i<80; $i++) {
        $probe = @stream_socket_client("tcp://$address",$code,$error,0.1);
        if ($probe !== false) { fclose($probe); break; }
        usleep(30000);
    }
    attendance_fixture_http($address,$pdo,$today,$past,$verifiedDate);
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    if ($created) $pdo->exec("DROP DATABASE `$database`");
    stab_remove_tree($temp);
}
