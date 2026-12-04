<?php
/**
 * راهنمای فایل: includes/course_grades.php
 * مسئولیت: امتیازهای آزمون و فعالیت کلاسی، محاسبات آموزشی و کنترل مجوز دبیر.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: /class_labels.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, course_assessments, course_grade_adjustments, course_grade_audit, course_marks, grades, majors, school_classes, score, student_class_history, students, subjects, teaching_assignments, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
require_once __DIR__ . '/class_labels.php';
/** Teaching assessment and classwork-score service. SQL writes are always authorized server-side. */

/**
 * تابع course_grade_types: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_types(): array
{
    return ['exam'=>'امتحان', 'quiz'=>'آزمون کوتاه', 'classwork'=>'ارزشیابی کلاسی'];
}

/**
 * تابع course_grade_label: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $class (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_label(array $class): string
{
    return school_class_label($class);
}

/**
 * تابع course_grade_decimal: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $input, $min, $max, $label (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: float؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_decimal(string $input, float $min, float $max, string $label): float
{
    $raw = str_replace('٫','.',normalize_digits(trim($input)));
    if (!preg_match('/^(?:\d{1,3})(?:\.\d{1,2})?$/D', $raw)) {
        throw new RuntimeException($label.' باید عدد مثبت با حداکثر دو رقم اعشار باشد.');
    }
    $number=(float)$raw;
    if($number<$min || $number>$max) throw new RuntimeException($label.' خارج از بازه مجاز است.');
    return round($number,2);
}

/**
 * تابع course_grade_score_string: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $score (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_score_string(?float $score): string
{
    return $score===null ? 'ثبت‌نشده' : number_format($score,2,'.','');
}

/** Only grade-marked assessments contribute to the weighted mean; missing scores never become zero. */
/**
 * تابع course_grade_calculate: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $assessments, $marks, $adjustments (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_calculate(array $assessments, array $marks, array $adjustments): array
{
    $weighted=0.0;$weights=0.0;$marked=0;
    foreach($assessments as $a){
        $id=(int)$a['id'];
        if(!array_key_exists($id,$marks) || $marks[$id]===null)continue;
        $maximum=(float)$a['max_score'];$weight=(float)$a['weight'];$score=(float)$marks[$id];
        if($maximum<=0 || $weight<=0)continue;
        $weighted+=($score/$maximum*20)*$weight;
        $weights+=$weight;$marked++;
    }
    $change=0.0;
    foreach($adjustments as $item){if(empty($item['voided_at']))$change+=(float)$item['delta'];}
    $average=$weights>0?round($weighted/$weights,2):null;
    return ['average'=>$average,'adjustment'=>round($change,2),
        'total'=>$average===null?null:round(min(20,max(0,$average+$change)),2),'marked'=>$marked];
}

/**
 * تابع course_grade_allowed_assignments: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $actor (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_allowed_assignments(PDO $pdo, array $actor): array
{
    if(($actor['role']??'')==='admin'){
        return $pdo->query("SELECT ta.id,ta.class_id,sub.title subject_title,c.name class_name,g.name grade_name,m.title major_title,y.name year_name,
          CONCAT_WS(' ',u.first_name,u.last_name) teacher_name
          FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id
          JOIN academic_years y ON y.id=c.academic_year_id JOIN grades g ON g.id=c.grade_id
          JOIN majors m ON m.id=c.major_id JOIN subjects sub ON sub.id=ta.subject_id
          JOIN users u ON u.id=ta.teacher_user_id
          WHERE (y.is_current=1 AND ta.active=1 AND c.active=1 AND sub.active=1)
            OR EXISTS (SELECT 1 FROM course_assessments a WHERE a.assignment_id=ta.id)
            OR EXISTS (SELECT 1 FROM course_grade_adjustments ga WHERE ga.assignment_id=ta.id)
          ORDER BY y.is_current DESC,y.name DESC,g.sort_order,m.title,c.name,sub.title,u.last_name")->fetchAll();
    }
    if(($actor['role']??'')!=='teacher' || (int)($actor['active']??0)!==1) return [];
    $st=$pdo->prepare("SELECT ta.id,ta.class_id,sub.title subject_title,c.name class_name,g.name grade_name,m.title major_title,y.name year_name
       FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id
       JOIN academic_years y ON y.id=c.academic_year_id JOIN grades g ON g.id=c.grade_id
       JOIN majors m ON m.id=c.major_id JOIN subjects sub ON sub.id=ta.subject_id
       WHERE (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) AND y.is_current=1 AND ta.active=1 AND c.active=1 AND sub.active=1
       ORDER BY g.sort_order,m.title,c.name,sub.title");
    $st->execute([(int)$actor['id'],(int)$actor['id']]);return $st->fetchAll();
}

/** Recheck privileges under transaction row locks, never trust submitted assignment IDs. */
/**
 * تابع course_grade_lock_assignment: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $actor, $assignmentId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_lock_assignment(PDO $pdo, array $actor, int $assignmentId): array
{
    $st=$pdo->prepare("SELECT ta.id,ta.class_id,ta.teacher_user_id,ta.co_teacher_user_id,ta.active,c.active class_active,
        y.is_current, sub.active subject_active
        FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id
        JOIN academic_years y ON y.id=c.academic_year_id JOIN subjects sub ON sub.id=ta.subject_id
        WHERE ta.id=? FOR UPDATE");
    $st->execute([$assignmentId]);$a=$st->fetch();
    if(!$a || (int)$a['active']!==1 || (int)$a['class_active']!==1 || (int)$a['subject_active']!==1 || (int)$a['is_current']!==1) {
        throw new RuntimeException('این تخصیص برای ثبت نمره در سال جاری فعال نیست.');
    }
    if(($actor['role']??'')!=='teacher' || (int)($actor['active']??0)!==1 || !in_array((int)$actor['id'],[(int)$a['teacher_user_id'],(int)($a['co_teacher_user_id']??0)],true)) {
        throw new RuntimeException('فقط دبیر فعال این درس مجاز به ثبت نمره است.');
    }
    return $a;
}

/**
 * تابع course_grade_audit: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $assignmentId, $studentId, $assessmentId, $action, $previous, $new, $explanation, $actorId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_audit(PDO $pdo, int $assignmentId, ?int $studentId, ?int $assessmentId, string $action,
    ?float $previous, ?float $new, string $explanation, int $actorId): void
{
    $st=$pdo->prepare('INSERT INTO course_grade_audit(assignment_id,student_id,assessment_id,action,old_value,new_value,explanation,actor_user_id) VALUES(?,?,?,?,?,?,?,?)');
    $st->execute([$assignmentId,$studentId,$assessmentId,$action,$previous,$new,$explanation!==''?$explanation:null,$actorId]);
}

/**
 * تابع course_grade_create_assessment: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $actor, $assignmentId, $title, $type, $date, $maximum, $weight (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_create_assessment(PDO $pdo,array $actor,int $assignmentId,string $title,string $type,string $date,string $maximum,string $weight): void
{
    if($assignmentId<1 || $title==='' || preg_match_all('/./us',$title,$dummy)>120 || !isset(course_grade_types()[$type]) || !valid_date($date))
        throw new RuntimeException('عنوان، نوع و تاریخ ارزشیابی را بررسی کنید.');
    $max=course_grade_decimal($maximum,1,100,'نمره کامل');
    $w=course_grade_decimal($weight,0.25,10,'ضریب');
    $pdo->beginTransaction();
    try{
        course_grade_lock_assignment($pdo,$actor,$assignmentId);
        $q=$pdo->prepare('INSERT INTO course_assessments(assignment_id,title,assessment_type,held_on,max_score,weight,created_by) VALUES(?,?,?,?,?,?,?)');
        $q->execute([$assignmentId,$title,$type,$date,$max,$w,(int)$actor['id']]);
        course_grade_audit($pdo,$assignmentId,null,(int)$pdo->lastInsertId(),'assessment_create',null,null,$title,(int)$actor['id']);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/**
 * تابع course_grade_update_assessment: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $actor, $assessmentId, $title, $type, $date, $maximum, $weight (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_update_assessment(PDO $pdo,array $actor,int $assessmentId,string $title,string $type,string $date,string $maximum,string $weight): void
{
    if($assessmentId<1 || $title==='' || preg_match_all('/./us',$title,$dummy)>120 || !isset(course_grade_types()[$type]) || !valid_date($date))
        throw new RuntimeException('مشخصات ارزشیابی معتبر نیست.');
    $max=course_grade_decimal($maximum,1,100,'نمره کامل');$w=course_grade_decimal($weight,0.25,10,'ضریب');
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT * FROM course_assessments WHERE id=? FOR UPDATE');$q->execute([$assessmentId]);$a=$q->fetch();
        if(!$a)throw new RuntimeException('ارزشیابی یافت نشد.');
        course_grade_lock_assignment($pdo,$actor,(int)$a['assignment_id']);
        // A manager-published or cancelled assessment cannot be silently edited by staff.
        $plan=$pdo->prepare('SELECT status FROM course_assessment_plans WHERE assessment_id=?');
        $plan->execute([$assessmentId]);
        $planState=$plan->fetchColumn();
        if($planState==='published' || $planState==='cancelled')throw new RuntimeException('آزمون منتشر یا لغوشده فقط از بخش مدیریت آزمون‌ها قابل ویرایش است.');
        $q=$pdo->prepare("SELECT COUNT(*) FROM course_grade_audit WHERE assessment_id=? AND action IN ('mark_set','mark_clear')");$q->execute([$assessmentId]);
        if((int)$q->fetchColumn()>0)throw new RuntimeException('این ارزشیابی سابقه ثبت نمره دارد؛ مشخصات آن برای حفظ صحت تاریخچه ثابت می‌ماند.');
        $pdo->prepare('UPDATE course_assessments SET title=?,assessment_type=?,held_on=?,max_score=?,weight=? WHERE id=?')->execute([$title,$type,$date,$max,$w,$assessmentId]);
        course_grade_audit($pdo,(int)$a['assignment_id'],null,$assessmentId,'assessment_update',null,null,$title,(int)$actor['id']);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/** Bulk save is all-or-nothing; missing students, extra IDs or invalid scores reject the whole form. */
/**
 * تابع course_grade_save_marks: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $actor, $assessmentId, $posted (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: int؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_save_marks(PDO $pdo,array $actor,int $assessmentId,array $posted): int
{
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT * FROM course_assessments WHERE id=? FOR UPDATE');$q->execute([$assessmentId]);$assessment=$q->fetch();
        if(!$assessment)throw new RuntimeException('ارزشیابی پیدا نشد.');
        $assignment=course_grade_lock_assignment($pdo,$actor,(int)$assessment['assignment_id']);
        $plan=$pdo->prepare('SELECT status FROM course_assessment_plans WHERE assessment_id=?');
        $plan->execute([$assessmentId]);
        if($plan->fetchColumn()==='cancelled')throw new RuntimeException('ثبت نمره برای آزمون لغوشده مجاز نیست.');
        if((string)$assessment['held_on']>date('Y-m-d'))throw new RuntimeException('ثبت نمره برای آزمونی که هنوز برگزار نشده مجاز نیست.');
        $q=$pdo->prepare('SELECT id FROM students WHERE class_id=? AND active=1 ORDER BY id FOR UPDATE');
        $q->execute([(int)$assignment['class_id']]);$studentIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
        if(!$studentIds)throw new RuntimeException('دانش‌آموز فعالی در کلاس وجود ندارد.');
        $expected=array_fill_keys($studentIds,true);
        if(count($posted)!==count($studentIds))throw new RuntimeException('فهرست نمرات ناقص است؛ صفحه را تازه‌سازی کنید.');
        $normalized=[];
        foreach($posted as $id=>$value){
            if(!ctype_digit((string)$id) || !isset($expected[(int)$id]) || !is_string($value))throw new RuntimeException('فهرست دانش‌آموزان تغییر کرده است؛ دوباره بارگذاری کنید.');
            $raw=trim(normalize_digits(str_replace('٫','.',(string)$value)));
            $normalized[(int)$id]=$raw===''?null:course_grade_decimal($raw,0,(float)$assessment['max_score'],'نمره دانش‌آموز');
        }
        $q=$pdo->prepare('SELECT student_id,score FROM course_marks WHERE assessment_id=? FOR UPDATE');$q->execute([$assessmentId]);
        $old=[];foreach($q->fetchAll() as $m)$old[(int)$m['student_id']]=(float)$m['score'];
        $updates=0;
        foreach($normalized as $studentId=>$score){
            $previous=$old[$studentId]??null;
            if($score===null && $previous===null)continue;
            if($score!==null && $previous!==null && abs($score-$previous)<0.001)continue;
            if($score===null){
                $pdo->prepare('DELETE FROM course_marks WHERE assessment_id=? AND student_id=?')->execute([$assessmentId,$studentId]);
            }else{
                $pdo->prepare('INSERT INTO course_marks(assessment_id,student_id,score,created_by,updated_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE score=VALUES(score),updated_by=VALUES(updated_by)')->execute([$assessmentId,$studentId,$score,(int)$actor['id'],(int)$actor['id']]);
            }
            course_grade_audit($pdo,(int)$assignment['id'],$studentId,$assessmentId,$score===null?'mark_clear':'mark_set',$previous,$score,'',(int)$actor['id']);
            $updates++;
        }
        $pdo->commit();return $updates;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/**
 * تابع course_grade_add_adjustment: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $actor, $assignmentId, $studentId, $deltaRaw, $reason, $date (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_add_adjustment(PDO $pdo,array $actor,int $assignmentId,int $studentId,string $deltaRaw,string $reason,string $date): void
{
    $deltaRaw=normalize_digits(str_replace('٫','.',trim($deltaRaw)));
    if(!preg_match('/^[+-]?\d{1,2}(?:\.\d{1,2})?$/D',$deltaRaw))throw new RuntimeException('امتیاز کلاسی معتبر نیست.');
    $delta=round((float)$deltaRaw,2);
    if(abs($delta)<0.001 || abs($delta)>5)throw new RuntimeException('امتیاز هر فعالیت باید غیرصفر و بین ۵- تا ۵+ باشد.');
    if($studentId<1 || trim($reason)==='' || preg_match_all('/./us',$reason,$unused)>250 || !valid_date($date) || $date>date('Y-m-d'))throw new RuntimeException('دانش‌آموز، توضیح و تاریخ معتبر لازم است.');
    $pdo->beginTransaction();
    try{
        $assignment=course_grade_lock_assignment($pdo,$actor,$assignmentId);
        $q=$pdo->prepare('SELECT id FROM students WHERE id=? AND class_id=? AND active=1 FOR UPDATE');$q->execute([$studentId,(int)$assignment['class_id']]);
        if(!$q->fetchColumn())throw new RuntimeException('دانش‌آموز دیگر عضو کلاس فعال این درس نیست.');
        if($date<date('Y-m-d')){
            $membership=$pdo->prepare('SELECT class_id FROM student_class_history WHERE student_id=? AND valid_from<=? AND (valid_until IS NULL OR valid_until>?) ORDER BY valid_from DESC,id DESC LIMIT 1');
            $membership->execute([$studentId,$date,$date]);
            if((int)($membership->fetchColumn()?:0)!==(int)$assignment['class_id'])throw new RuntimeException('عضویت دانش‌آموز در این کلاس در تاریخ انتخابی تأیید نشد.');
        }
        $pdo->prepare('INSERT INTO course_grade_adjustments(assignment_id,student_id,delta,reason,occurred_on,created_by) VALUES(?,?,?,?,?,?)')->execute([$assignmentId,$studentId,$delta,trim($reason),$date,(int)$actor['id']]);
        course_grade_audit($pdo,$assignmentId,$studentId,null,'adjustment_add',null,$delta,trim($reason),(int)$actor['id']);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/**
 * تابع course_grade_void_adjustment: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $actor, $adjustmentId, $reason (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_void_adjustment(PDO $pdo,array $actor,int $adjustmentId,string $reason): void
{
    if($adjustmentId<1 || trim($reason)==='' || preg_match_all('/./us',$reason,$unused)>250) throw new RuntimeException('علت ابطال (حداکثر ۲۵۰ نویسه) ضروری است.');
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT * FROM course_grade_adjustments WHERE id=? FOR UPDATE');$q->execute([$adjustmentId]);$a=$q->fetch();
        if(!$a || $a['voided_at']!==null)throw new RuntimeException('امتیاز یافت نشد یا قبلاً باطل شده است.');
        course_grade_lock_assignment($pdo,$actor,(int)$a['assignment_id']);
        if((int)$a['created_by']!==(int)$actor['id'])throw new RuntimeException('فقط ثبت‌کننده این امتیاز می‌تواند آن را باطل کند.');
        $pdo->prepare('UPDATE course_grade_adjustments SET voided_at=NOW(),voided_by=?,void_reason=? WHERE id=?')->execute([(int)$actor['id'],trim($reason),$adjustmentId]);
        course_grade_audit($pdo,(int)$a['assignment_id'],(int)$a['student_id'],null,'adjustment_void',(float)$a['delta'],null,trim($reason),(int)$actor['id']);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/**
 * تابع course_grade_data: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $assignmentId, $studentIds (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/course_grades.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function course_grade_data(PDO $pdo,int $assignmentId,array $studentIds): array
{
    $q=$pdo->prepare('SELECT * FROM course_assessments WHERE assignment_id=? ORDER BY held_on,id');
    $q->execute([$assignmentId]);$assessments=$q->fetchAll();
    $marks=[];$adjustments=[];
    $ids=array_values(array_unique(array_filter(array_map('intval',$studentIds),static fn($id)=>$id>0)));
    if(!$ids)return [$assessments,$marks,$adjustments];
    $placeholders=implode(',',array_fill(0,count($ids),'?'));
    $q=$pdo->prepare("SELECT m.student_id,m.assessment_id,m.score FROM course_marks m
        JOIN course_assessments a ON a.id=m.assessment_id
        WHERE a.assignment_id=? AND m.student_id IN ($placeholders)");
    $q->execute(array_merge([$assignmentId],$ids));
    foreach($q->fetchAll() as $row)$marks[(int)$row['student_id']][(int)$row['assessment_id']]=(float)$row['score'];
    $q=$pdo->prepare("SELECT ga.*,u.first_name author_first,u.last_name author_last
        FROM course_grade_adjustments ga JOIN users u ON u.id=ga.created_by
        WHERE ga.assignment_id=? AND ga.student_id IN ($placeholders)
        ORDER BY ga.occurred_on DESC,ga.id DESC");
    $q->execute(array_merge([$assignmentId],$ids));
    foreach($q->fetchAll() as $row)$adjustments[(int)$row['student_id']][]=$row;
    return [$assessments,$marks,$adjustments];
}
