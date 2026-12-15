<?php
/**
 * راهنمای فایل: admin/export_report.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /report_lib.php.
 * جدول‌های اشاره‌شده در SQL این فایل: teaching_schedule.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require_once __DIR__.'/../includes/csv_export.php';
export_request_begin();
require __DIR__.'/../includes/app.php';
require_admin();
require __DIR__.'/report_lib.php';

$daily = ($_GET['view'] ?? '') === 'daily';
$classHistory = ($_GET['view'] ?? '') === 'class_history';
$filters = attendance_report_filters($daily);
if ($daily || $classHistory) {
    $filters['status'] = '';
    $filters['q'] = '';
}
if ($classHistory && $filters['class_id'] < 1) {
    http_response_code(422);
    exit('برای خروجی تاریخی، کلاس معتبر انتخاب کنید.');
}
[$baseSql,$params] = attendance_report_query($filters,$classHistory);
$sql = "SELECT ses.id session_id,ses.session_date,ses.session_no,COALESCE(hs.shift,ses.lesson_shift,ts.shift) session_shift,
    st.student_code,st.first_name,st.last_name,
    CASE WHEN ay.is_current=1 THEN st.national_code ELSE NULL END national_code,
    c.name class_name,c.code class_code,hr.class_label confirmed_class_label,
    g.name grade_name,m.title major_title,ay.name year_name,COALESCE(hs.subject_label,sub.title) subject_title,
    u.first_name teacher_first,u.last_name teacher_last,ar.status".$baseSql.
    ' ORDER BY ses.session_date DESC,c.id,ts.shift,ses.session_no,ses.id,st.last_name,st.first_name,st.id';

try {
    [$stmt,$rosters] = attendance_report_snapshot($pdo,static function() use ($pdo,$baseSql,$sql,$params) {
        $rosters = attendance_report_recorded_rosters($pdo,$baseSql,$params);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return [$stmt,$rosters];
    });
    $rows=(static function () use ($stmt,$rosters): Generator {
        yield ['تاریخ','نوبت جلسه','شیفت','کد دانش‌آموزی','نام','نام خانوادگی','کد ملی','کلاس','کد کلاس','پایه','رشته','سال تحصیلی','درس','نام دبیر','نام خانوادگی دبیر','وضعیت حضور','وضعیت فهرست جلسه'];
        while ($row=$stmt->fetch()) {
            yield [
                csv_export_text(jalali_date_display($row['session_date'])),
                csv_export_text(session_period_label((int)$row['session_no'])),
                csv_export_text($row['session_shift']===null?'قدیمی/نامشخص':($row['session_shift']==='morning'?'صبح':'عصر')),
                csv_export_identifier($row['student_code']), csv_export_text($row['first_name']),
                csv_export_text($row['last_name']), csv_export_identifier($row['national_code']),
                csv_export_text($row['confirmed_class_label'] ?? school_class_label($row)), csv_export_identifier($row['class_code']),
                csv_export_text($row['grade_name']), csv_export_text($row['major_title']),
                csv_export_text($row['year_name']), csv_export_text($row['subject_title']),
                csv_export_text($row['teacher_first']), csv_export_text($row['teacher_last']),
                csv_export_text(attendance_status_label($row['status'])),
                csv_export_text($rosters[$row['session_id']]),
            ];
        }
    })();
    header('X-Content-Type-Options: nosniff');
    csv_export_send('attendance-report-'.date('Y-m-d').'.csv',$rows);
} catch (Throwable $e) {
    export_failure_response();
}
