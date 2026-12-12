<?php
/**
 * راهنمای فایل: includes/data_cleanup.php
 * مسئولیت: فهرست وابستگی‌های حذف، پیش‌نمایش و عملیات پاک‌سازی کنترل‌شده.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, administrative_deletions, attendance_change_log, attendance_records, course_grade_adjustments, course_grade_audit, course_marks, discipline_incident_events, discipline_incidents, is, or, student_account_events, student_accounts, student_class_change_log, student_class_history, student_contact_profiles, student_discipline_views, student_guardian_verifications, student_login_otp_requests, student_registration_events, student_registration_requests, students, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
/** A whitelist: never interpolate user-supplied table or column identifiers in SQL. */
/**
 * تابع cleanup_entities: بررسی/حذف کنترل‌شدهٔ داده‌های وابسته مطابق قواعد تعریف‌شده.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/data_cleanup.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function cleanup_entities(): array
{
 return [
  'student'=>['table'=>'students','title'=>'دانش‌آموز','label'=>"CONCAT(first_name,' ',last_name,' | ',student_code)",'where'=>'1=1'],
  'teacher'=>['table'=>'users','title'=>'پرسنل','label'=>"CONCAT(first_name,' ',last_name,' | ',username)",'where'=>"role='teacher'"],
  'assignment'=>['table'=>'teaching_assignments','title'=>'تخصیص تدریس','label'=>"CONCAT('تخصیص #',id,' | کلاس ',class_id,' درس ',subject_id)",'where'=>'1=1'],
  'schedule'=>['table'=>'teaching_schedule','title'=>'زنگ برنامه هفتگی','label'=>"CONCAT('زنگ #',id,' | تخصیص ',assignment_id,' | روز ',weekday,' | ',shift)",'where'=>'1=1'],
  'class'=>['table'=>'school_classes','title'=>'کلاس','label'=>"CONCAT(name,' | ',code)",'where'=>'1=1'],
  'subject'=>['table'=>'subjects','title'=>'درس','label'=>"CONCAT(title,' | ',COALESCE(code,''))",'where'=>'1=1'],
  'major'=>['table'=>'majors','title'=>'رشته','label'=>'title','where'=>'1=1'],
  'year'=>['table'=>'academic_years','title'=>'سال تحصیلی','label'=>'name','where'=>'1=1'],
  'building'=>['table'=>'school_buildings','title'=>'ساختمان','label'=>'name','where'=>'1=1'],
  'space'=>['table'=>'school_spaces','title'=>'کلاس/کارگاه فیزیکی','label'=>'name','where'=>'1=1'],
  'discipline_category'=>['table'=>'discipline_categories','title'=>'نوع مورد انضباطی','label'=>'title','where'=>'1=1'],
  'assessment'=>['table'=>'course_assessments','title'=>'آزمون و ارزشیابی','label'=>'title','where'=>'1=1'],
  'attendance_session'=>['table'=>'attendance_sessions','title'=>'جلسه حضور و غیاب خالی','label'=>"CONCAT('جلسه #',id,' | ',session_date)",'where'=>'1=1'],
 ];
}

/**
 * Pure catalog relationships which can be removed with an UNUSED parent record.
 * These are never attendance, grades, student or financial records.
 */
function cleanup_generated_children(string $type): array
{
    return match ($type) {
        'subject' => [['program_subjects','subject_id']],
        'major' => [['program_subjects','major_id']],
        'assessment' => [['course_assessment_plans','assessment_id']],
        'assignment' => [['teaching_schedule','assignment_id']],
        default => [],
    };
}

/**
 * Inspect the ACTUAL database FK graph, including financial/newer module references.
 * Do not assume the static dependency list exhaustively covers future schema changes.
 * If the metadata cannot be read, abort instead of allowing an unsafe delete.
 */
function cleanup_fk_blockers(PDO $pdo,string $type,int $id): array
{
    if (!isset(cleanup_entities()[$type])) throw new InvalidArgumentException('نوع اطلاعات نامعتبر است.');
    $parent=cleanup_entities()[$type]['table'];
    $allowed=[];
    foreach(cleanup_generated_children($type) as [$table,$column]) $allowed[$table.'.'.$column]=true;
    $q=$pdo->prepare("SELECT TABLE_NAME,COLUMN_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
        WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?
          AND REFERENCED_COLUMN_NAME='id' ORDER BY TABLE_NAME,COLUMN_NAME");
    $q->execute([$parent]);
    $result=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $fk){
        $table=(string)$fk['TABLE_NAME']; $column=(string)$fk['COLUMN_NAME'];
        if(!preg_match('/^[a-zA-Z0-9_]+$/D',$table) || !preg_match('/^[a-zA-Z0-9_]+$/D',$column)){
            throw new RuntimeException('مشخصات وابستگی دیتابیس غیرمنتظره است؛ حذف متوقف شد.');
        }
        if(isset($allowed[$table.'.'.$column]))continue;
        $count=cleanup_count($pdo,$table,$column,$id);
        if($count>0)$result[$table.'.'.$column]=$count;
    }
    return $result;
}

/** Children removed inside the same transaction, AFTER all blockers are rechecked. */
function cleanup_delete_generated_children(PDO $pdo,string $type,int $id): array
{
    $removed=[];
    foreach(cleanup_generated_children($type) as [$table,$column]) {
        $stmt=$pdo->prepare("DELETE FROM `$table` WHERE `$column`=?");
        $stmt->execute([$id]);
        $removed[$table]=(int)$stmt->rowCount();
    }
    return $removed;
}

/**
 * تابع cleanup_count: بررسی/حذف کنترل‌شدهٔ داده‌های وابسته مطابق قواعد تعریف‌شده.
 * ورودی‌ها: $pdo, $table, $column, $id (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: int؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/data_cleanup.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function cleanup_count(PDO $pdo,string $table,string $column,int $id): int
{
 // Only pass hard-coded identifiers defined in cleanup_blockers() below.
 $st=$pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE `$column`=?");$st->execute([$id]);return (int)$st->fetchColumn();
}

/**
 * تابع cleanup_student_counts: بررسی/حذف کنترل‌شدهٔ داده‌های وابسته مطابق قواعد تعریف‌شده.
 * ورودی‌ها: $pdo, $id (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/data_cleanup.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function cleanup_student_counts(PDO $pdo,int $id): array
{
 $config=[
   'حضور و غیاب'=>['attendance_records','student_id'],
   'نمره‌های درسی'=>['course_marks','student_id'],
   'امتیازهای کلاسی'=>['course_grade_adjustments','student_id'],
   'تاریخچه تغییر نمرات'=>['course_grade_audit','student_id'],
   'تاریخچه تغییر حضور'=>['attendance_change_log','student_id'],
   'موارد انضباطی'=>['discipline_incidents','student_id'],
   'تغییر کلاس'=>['student_class_change_log','student_id'],
   'تاریخچه عضویت کلاس'=>['student_class_history','student_id'],
   'سوابق ثبت‌نام'=>['student_registration_requests','student_id'],
   'حساب کاربری'=>['student_accounts','student_id'],
   'اطلاعات تماس'=>['student_contact_profiles','student_id'],
   'اعلان انضباط'=>['student_discipline_views','student_id'],
 ];
 $counts=[];foreach($config as $label=>$def)$counts[$label]=cleanup_count($pdo,$def[0],$def[1],$id);
 return $counts;
}

/**
 * تابع cleanup_blockers: بررسی/حذف کنترل‌شدهٔ داده‌های وابسته مطابق قواعد تعریف‌شده.
 * ورودی‌ها: $pdo, $type, $id (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/data_cleanup.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function cleanup_blockers(PDO $pdo,string $type,int $id): array
{
 $dependencies=match($type){
  'teacher'=>[['teaching_assignments','teacher_user_id'],['teaching_assignments','co_teacher_user_id'],['assignment_co_teacher_events','actor_user_id'],['assignment_co_teacher_events','old_teacher_id'],['assignment_co_teacher_events','new_teacher_id'],['attendance_sessions','created_by'],['attendance_records','marked_by'],['attendance_change_log','changed_by'],['personnel_attendance','user_id'],['personnel_attendance','recorded_by'],['personnel_attendance_change_log','user_id'],['personnel_attendance_change_log','changed_by'],['personnel_attendance_event_log','user_id'],['personnel_attendance_event_log','changed_by'],['personnel_profiles','manager_user_id'],['student_class_history','changed_by'],['student_class_change_log','changed_by'],['legacy_session_link_log','linked_by'],['student_accounts','provisioned_by'],['student_account_events','actor_user_id'],['discipline_incidents','created_by'],['discipline_incidents','voided_by'],['discipline_incident_events','actor_user_id'],['administrative_deletions','performed_by'],['course_assessments','created_by'],['course_marks','created_by'],['course_marks','updated_by'],['course_grade_adjustments','created_by'],['course_grade_adjustments','voided_by'],['course_grade_audit','actor_user_id']],
  'assignment'=>[['attendance_sessions','assignment_id'],['course_assessments','assignment_id'],['course_grade_adjustments','assignment_id'],['course_grade_audit','assignment_id']],
  'schedule'=>[['attendance_sessions','schedule_id'],['legacy_session_link_log','new_schedule_id']],
  'class'=>[['students','class_id'],['teaching_assignments','class_id'],['student_class_history','class_id'],['student_class_change_log','old_class_id'],['student_class_change_log','new_class_id'],['discipline_incidents','class_id'],['discipline_staff_classes','class_id']],
  'subject'=>[['teaching_assignments','subject_id']],
  'major'=>[['school_classes','major_id'],['subjects','major_id']],
  'year'=>[['school_classes','academic_year_id'],['discipline_incidents','academic_year_id']],
  'building'=>[['school_spaces','building_id']],
  'space'=>[['teaching_schedule','space_id']],
  'discipline_category'=>[['discipline_incidents','category_id']],
  'attendance_session'=>[['attendance_records','session_id'],['attendance_change_log','session_id'],['attendance_session_revisions','session_id'],['legacy_session_link_log','session_id']],
  'assessment'=>[['course_marks','assessment_id'],['course_grade_audit','assessment_id']],
  default=>[]
 };
 $result=[];
 if($type==='year'){
     $q=$pdo->prepare('SELECT is_current FROM academic_years WHERE id=?');
     $q->execute([$id]);
     if((int)$q->fetchColumn()===1)$result['سال تحصیلی جاری']=1;
 }
 foreach($dependencies as [$table,$column]){
  $n=cleanup_count($pdo,$table,$column,$id);
  if($n>0)$result[$table.'.'.$column]=$n;
 }
 // FK inspection protects future tables (including finance), even with CASCADE/SET NULL.
 // Student-purge remains governed by its separate explicit workflow.
 if($type!=='student')$result=array_merge($result,cleanup_fk_blockers($pdo,$type,$id));
 return $result;
}

/**
 * تابع cleanup_execute: بررسی/حذف کنترل‌شدهٔ داده‌های وابسته مطابق قواعد تعریف‌شده.
 * ورودی‌ها: $pdo, $adminId, $type, $id, $purgeHistory (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/data_cleanup.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function cleanup_execute(PDO $pdo,int $adminId,string $type,int $id,bool $purgeHistory): array
{
 $allowed=cleanup_entities();if(!isset($allowed[$type]) || $id<1)throw new RuntimeException('نوع و شناسه حذف نامعتبر است.');
 $def=$allowed[$type];
 $pdo->beginTransaction();
 try {
  $q=$pdo->prepare("SELECT id FROM `{$def['table']}` WHERE id=? AND {$def['where']} FOR UPDATE");$q->execute([$id]);
  if(!$q->fetchColumn())throw new RuntimeException('رکورد پیدا نشد یا قابل حذف نیست.');
  $summary=[];
  if($type==='student'){
    if (cleanup_count($pdo,'attendance_roster_intervals','student_id',$id)>0) {
      throw new RuntimeException('عضویت تأییدشدهٔ حضور گذشته باید حفظ شود. به جای حذف، حساب را غیرفعال کنید.');
    }
    $summary=cleanup_student_counts($pdo,$id);
    $hasHistory=($summary['حضور و غیاب']>0 || $summary['تاریخچه تغییر حضور']>0 || $summary['موارد انضباطی']>0 || $summary['نمره‌های درسی']>0 || $summary['امتیازهای کلاسی']>0 || $summary['تاریخچه تغییر نمرات']>0);
    if($hasHistory && !$purgeHistory)throw new RuntimeException('این دانش‌آموز دارای حضور و غیاب، نمره درسی یا سابقه انضباطی است. برای حذف کامل، گزینه مخصوص پاک‌سازی سوابق را آگاهانه تأیید کنید.');
    // Delete children in FK-safe order; never disable FOREIGN_KEY_CHECKS.
    $st=$pdo->prepare('SELECT user_id FROM student_accounts WHERE student_id=? FOR UPDATE');$st->execute([$id]);$studentUser=(int)($st->fetchColumn()?:0);
    $steps=[
      'DELETE de FROM discipline_incident_events de JOIN discipline_incidents di ON di.id=de.incident_id WHERE di.student_id=?',
      'DELETE FROM discipline_incidents WHERE student_id=?',
      'DELETE FROM student_discipline_views WHERE student_id=?',
      'DELETE FROM course_grade_audit WHERE student_id=?',
      'DELETE FROM course_marks WHERE student_id=?',
      'DELETE FROM course_grade_adjustments WHERE student_id=?',
      'DELETE FROM attendance_change_log WHERE student_id=?',
      'DELETE FROM attendance_records WHERE student_id=?',
      'DELETE FROM student_class_change_log WHERE student_id=?',
      'DELETE FROM student_class_history WHERE student_id=?',
      'DELETE FROM student_registration_events WHERE student_id=?',
      'DELETE FROM student_registration_requests WHERE student_id=?',
      'DELETE FROM student_contact_profiles WHERE student_id=?',
      'DELETE FROM student_guardian_verifications WHERE student_id=?',
      'DELETE FROM student_account_events WHERE student_id=?',
      'DELETE FROM student_accounts WHERE student_id=?',
    ];
    foreach($steps as $sql){$pdo->prepare($sql)->execute([$id]);}
    if($studentUser){
       $role=$pdo->prepare('SELECT role FROM users WHERE id=? FOR UPDATE');$role->execute([$studentUser]);
       if($role->fetchColumn()!=='student')throw new RuntimeException('حساب مرتبط، نقش دانش‌آموز ندارد؛ حذف متوقف شد.');
       // The OTP login table is ON DELETE CASCADE; remove explicitly for clarity.
       $pdo->prepare('DELETE FROM student_login_otp_requests WHERE user_id=?')->execute([$studentUser]);
       $pdo->prepare('DELETE FROM users WHERE id=? AND role=\'student\'')->execute([$studentUser]);
    }
    $pdo->prepare('DELETE FROM students WHERE id=?')->execute([$id]);
  }else{
    if($type==='year'){
       $currentQ=$pdo->prepare('SELECT is_current FROM academic_years WHERE id=? FOR UPDATE');
       $currentQ->execute([$id]);
       if((int)$currentQ->fetchColumn()===1)throw new RuntimeException('سال تحصیلی جاری را حذف نکنید؛ ابتدا یک سال دیگر را جاری کنید.');
    }
    $blocked=cleanup_blockers($pdo,$type,$id);
    if($blocked)throw new RuntimeException('این مورد به اطلاعات دیگری وابسته است و حذف امن ندارد: '.implode('، ',array_keys($blocked)).'. ابتدا وابستگی‌ها را از بخش مربوط اصلاح کنید.');
    $generated=cleanup_delete_generated_children($pdo,$type,$id);
    if($generated)$summary['deleted_generated_links']=$generated;
    $st=$pdo->prepare("DELETE FROM `{$def['table']}` WHERE id=? AND {$def['where']}");$st->execute([$id]);
    if($st->rowCount()!==1)throw new RuntimeException('حذف انجام نشد.');
  }
  $op=$type==='student'?'student_purge':'safe_delete';
  $pdo->prepare('INSERT INTO administrative_deletions(entity_type,entity_id,operation,counts_summary,performed_by) VALUES(?,?,?,?,?)')
   ->execute([$type,$id,$op,json_encode($summary,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$adminId]);
  $pdo->commit();return $summary;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
