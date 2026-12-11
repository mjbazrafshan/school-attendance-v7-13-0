<?php
/**
 * راهنمای فایل: includes/discipline.php
 * مسئولیت: کنترل دامنهٔ کلاس، ثبت/ابطال موارد انضباطی و محاسبهٔ امتیاز.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, discipline_categories, discipline_incident_events, discipline_incidents, discipline_staff_classes, grades, majors, personnel_positions, personnel_profiles, school_classes, student_class_history, students, teaching_assignments.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
/** Business rules for disciplinary entries. No rule trusts an arbitrary student_id without rechecking scope. */

/**
 * تابع discipline_current_year: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: int؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/discipline.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function discipline_current_year(PDO $pdo): int
{
    $rows=$pdo->query('SELECT id FROM academic_years WHERE is_current=1 LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    if(count($rows)!==1) throw new RuntimeException('ابتدا دقیقاً یک سال تحصیلی را به‌عنوان سال جاری تعیین کنید.');
    return (int)$rows[0];
}

/**
 * تابع discipline_score: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $delta (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: float؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/discipline.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function discipline_score(float $delta): float
{
    return round(max(0.0,min(20.0,20.0+$delta)),2);
}

/**
 * تابع discipline_score_label: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $value (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/discipline.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function discipline_score_label(float $value): string
{
    return number_format($value,(abs($value-round($value))<0.001)?0:2,'.','');
}

/**
 * تابع discipline_is_authorized: کنترل اینکه دبیر یا مسئول، حق ثبت انضباط برای کلاس داده‌شده را دارد.
 * ورودی‌ها: $pdo, $actor, $classId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/discipline.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function discipline_is_authorized(PDO $pdo, array $actor, int $classId): bool
{
    if ($classId<1) return false;
    if (($actor['role']??'')==='admin') return true;
    if (($actor['role']??'')!=='teacher') return false;
    $userId=(int)($actor['id']??0);
    if($userId<1 || (int)($actor['active']??0)!==1) return false;
    // A teacher may record only for an assigned, active current-year class.
    $st=$pdo->prepare("SELECT 1 FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id
      JOIN academic_years ay ON ay.id=c.academic_year_id
      WHERE ta.class_id=? AND (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) AND ta.active=1 AND c.active=1 AND ay.is_current=1 LIMIT 1");
    $st->execute([$classId,$userId,$userId]);
    if($st->fetchColumn()) return true;
    // Non-teaching deputies/supervisors must have an explicitly granted class scope.
    $st=$pdo->prepare("SELECT 1 FROM discipline_staff_classes ds
      JOIN school_classes c ON c.id=ds.class_id JOIN academic_years ay ON ay.id=c.academic_year_id
      JOIN personnel_profiles pp ON pp.user_id=ds.user_id
      LEFT JOIN personnel_positions pos ON pos.id=pp.position_id
      WHERE ds.class_id=? AND ds.user_id=? AND c.active=1 AND ay.is_current=1
      AND ((pos.active=1 AND pos.title REGEXP 'معاون|سرپرست|مشاور') OR pp.custom_position_title REGEXP 'معاون|سرپرست|مشاور') LIMIT 1");
    $st->execute([$classId,$userId]);
    return (bool)$st->fetchColumn();
}

/**
 * تابع discipline_authorized_classes: برگرداندن کلاس‌های مجاز برای نقش و تخصیص تدریس یا دامنهٔ انضباطی.
 * ورودی‌ها: $pdo, $actor (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/discipline.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function discipline_authorized_classes(PDO $pdo, array $actor): array
{
    if(($actor['role']??'')==='admin'){
        return $pdo->query("SELECT c.id,c.name, g.name grade_name,m.title major_title
          FROM school_classes c JOIN academic_years y ON y.id=c.academic_year_id
          JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
          WHERE y.is_current=1 AND c.active=1 ORDER BY g.sort_order,m.title,c.name,c.id")->fetchAll();
    }
    if(($actor['role']??'')!=='teacher' || (int)($actor['active']??0)!==1) return [];
    $st=$pdo->prepare("SELECT c.id,c.name,g.name grade_name,m.title major_title
        FROM school_classes c JOIN academic_years y ON y.id=c.academic_year_id
        JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
        WHERE y.is_current=1 AND c.active=1 AND (
           EXISTS(SELECT 1 FROM teaching_assignments ta WHERE ta.class_id=c.id AND (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) AND ta.active=1)
           OR EXISTS(SELECT 1 FROM discipline_staff_classes ds
              JOIN personnel_profiles pp ON pp.user_id=ds.user_id
              LEFT JOIN personnel_positions pos ON pos.id=pp.position_id
              WHERE ds.class_id=c.id AND ds.user_id=?
              AND ((pos.active=1 AND pos.title REGEXP 'معاون|سرپرست|مشاور') OR pp.custom_position_title REGEXP 'معاون|سرپرست|مشاور')))
        ORDER BY g.sort_order,m.title,c.name,c.id");
    $st->execute([(int)$actor['id'],(int)$actor['id'],(int)$actor['id']]);
    return $st->fetchAll();
}

/**
 * تابع discipline_student_score: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $studentId, $yearId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/discipline.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function discipline_student_score(PDO $pdo, int $studentId, int $yearId): array
{
    $st=$pdo->prepare('SELECT COALESCE(SUM(point_delta_snapshot),0) delta,COUNT(*) cases FROM discipline_incidents WHERE student_id=? AND academic_year_id=? AND voided_at IS NULL');
    $st->execute([$studentId,$yearId]);$res=$st->fetch()?:['delta'=>0,'cases'=>0];
    return ['score'=>discipline_score((float)$res['delta']),'delta'=>(float)$res['delta'],'count'=>(int)$res['cases']];
}

/**
 * تابع discipline_add: ایجاد رویداد انضباطی و ثبت امتیاز ثابت آن در تاریخچه.
 * ورودی‌ها: $pdo, $actor, $studentId, $categoryId, $date, $details (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: int؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/discipline.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function discipline_add(PDO $pdo,array $actor,int $studentId,int $categoryId,string $date,string $details): int
{
    if($studentId<1 || $categoryId<1 || !valid_date($date) || $date>date('Y-m-d')) throw new RuntimeException('دانش‌آموز، مورد و تاریخ معتبر نیست.');
    if(($actor['role']??'')!=='admin' && $date<date('Y-m-d',strtotime('-30 days'))) throw new RuntimeException('ثبت بیش از ۳۰ روز گذشته فقط برای مدیر مجاز است.');
    if(strlen($details)>1800 || preg_match_all('/./us',$details,$unused)>500) throw new RuntimeException('شرح مورد حداکثر ۵۰۰ نویسه باشد.');
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT s.id,s.class_id,s.active,c.academic_year_id,c.active class_active,y.is_current FROM students s JOIN school_classes c ON c.id=s.class_id JOIN academic_years y ON y.id=c.academic_year_id WHERE s.id=? FOR UPDATE');
        $q->execute([$studentId]);$student=$q->fetch();
        if(!$student || (int)$student['active']!==1 || (int)$student['class_active']!==1 || (int)$student['is_current']!==1) throw new RuntimeException('دانش‌آموز باید فعال و عضو کلاس سال جاری باشد.');
        $classId=(int)$student['class_id'];
        // Do not attribute a backdated event to a class the student did not belong to then.
        if($date<date('Y-m-d')){
            $membership=$pdo->prepare('SELECT class_id FROM student_class_history WHERE student_id=? AND valid_from<=? AND (valid_until IS NULL OR valid_until>?) ORDER BY valid_from DESC,id DESC LIMIT 1');
            $membership->execute([$studentId,$date,$date]);
            $historicalClass=(int)($membership->fetchColumn()?:0);
            if($historicalClass!==$classId)throw new RuntimeException('برای تاریخ انتخابی، عضویت دانش‌آموز در کلاس فعلی تأیید نمی‌شود؛ ابتدا تاریخچه کلاس را بررسی کنید.');
        }
        if(!discipline_is_authorized($pdo,$actor,$classId)) throw new RuntimeException('برای کلاس این دانش‌آموز مجوز ثبت مورد انضباطی ندارید.');
        $q=$pdo->prepare('SELECT id,title,point_delta FROM discipline_categories WHERE id=? AND active=1 FOR UPDATE');$q->execute([$categoryId]);$category=$q->fetch();
        if(!$category) throw new RuntimeException('مورد انضباطی انتخاب‌شده غیرفعال یا نامعتبر است.');
        $q=$pdo->prepare('INSERT INTO discipline_incidents(student_id,class_id,academic_year_id,category_id,category_title_snapshot,point_delta_snapshot,occurred_on,details,created_by) VALUES(?,?,?,?,?,?,?,?,?)');
        $q->execute([$studentId,$classId,(int)$student['academic_year_id'],$categoryId,$category['title'],$category['point_delta'],$date,$details!==''?$details:null,(int)$actor['id']]);
        $id=(int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO discipline_incident_events(incident_id,action,actor_user_id) VALUES(?,'created',?)")->execute([$id,(int)$actor['id']]);
        $pdo->commit();return $id;
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/**
 * تابع discipline_void: ابطال مورد انضباطی با ثبت دلیل و تاریخچه به‌جای حذف بی‌ردپا.
 * ورودی‌ها: $pdo, $actor, $incidentId, $reason (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/discipline.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function discipline_void(PDO $pdo,array $actor,int $incidentId,string $reason): void
{
    if(($actor['role']??'')!=='admin') throw new RuntimeException('ابطال مورد ثبت‌شده فقط توسط مدیر مجاز است.');
    if($incidentId<1 || trim($reason)==='' || preg_match_all('/./us',$reason,$unused)>500) throw new RuntimeException('علت ابطال باید بین ۱ تا ۵۰۰ نویسه باشد.');
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT id,voided_at FROM discipline_incidents WHERE id=? FOR UPDATE');$q->execute([$incidentId]);$row=$q->fetch();
        if(!$row || $row['voided_at']!==null) throw new RuntimeException('این مورد وجود ندارد یا قبلاً باطل شده است.');
        $pdo->prepare('UPDATE discipline_incidents SET voided_at=NOW(),voided_by=?,void_reason=? WHERE id=?')->execute([(int)$actor['id'],$reason,$incidentId]);
        $pdo->prepare("INSERT INTO discipline_incident_events(incident_id,action,actor_user_id,explanation) VALUES(?,'voided',?,?)")->execute([$incidentId,(int)$actor['id'],$reason]);
        $pdo->commit();
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
