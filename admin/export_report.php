<?php
/**
 * راهنمای فایل: admin/export_report.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /report_lib.php.
 * جدول‌های اشاره‌شده در SQL این فایل: teaching_schedule.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php'; require_admin(); require __DIR__.'/report_lib.php';
$filters=attendance_report_filters();[$baseSql,$params]=attendance_report_query($filters);
$sql="SELECT ses.session_date,ses.session_no,(SELECT ts.shift FROM teaching_schedule ts WHERE ts.id=ses.schedule_id) session_shift,st.student_code,st.first_name,st.last_name,st.national_code,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,ay.name year_name,sub.title subject_title,u.first_name teacher_first,u.last_name teacher_last,ar.status".$baseSql.' ORDER BY ses.session_date DESC,ses.session_no,c.name,st.last_name,st.first_name';
$stmt=$pdo->prepare($sql);$stmt->execute($params);
$filename='attendance-report-'.date('Y-m-d').'.csv';header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$filename.'"');header('X-Content-Type-Options: nosniff');
/**
 * تابع csv_safe_cell: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $value (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: admin/export_report.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function csv_safe_cell(mixed $value): string
{
    $text = (string)($value ?? '');
    if ($text !== '' && preg_match('/^[\s\p{Z}]*[=+@\-]/u', $text) || preg_match('/^[\t\r]/u',$text)) return "'" . $text;
    return $text;
}
$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");
fputcsv($out,['تاریخ','نوبت جلسه','شیفت','کد دانش‌آموزی','نام','نام خانوادگی','کد ملی','کلاس','کد کلاس','پایه','رشته','سال تحصیلی','درس','نام دبیر','نام خانوادگی دبیر','وضعیت حضور']);
while($r=$stmt->fetch()) fputcsv($out,array_map('csv_safe_cell',[jalali_date_display($r['session_date']),session_period_label((int)$r['session_no']),$r['session_shift']===null?'قدیمی/نامشخص':($r['session_shift']==='morning'?'صبح':'عصر'),$r['student_code'],$r['first_name'],$r['last_name'],$r['national_code'],school_class_label($r),$r['class_code'],$r['grade_name'],$r['major_title'],$r['year_name'],$r['subject_title'],$r['teacher_first'],$r['teacher_last'],attendance_status_label($r['status'])]));
fclose($out);exit;
