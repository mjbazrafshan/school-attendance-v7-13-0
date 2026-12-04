<?php
/**
 * راهنمای فایل: includes/co_teaching.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: personnel_positions, personnel_profiles, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
/** Single canonical assignment with two equally authorized teachers. */
/**
 * تابع assignment_member_sql: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $alias (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/co_teaching.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function assignment_member_sql(string $alias='ta'): string {
    return '('.$alias.'.teacher_user_id=? OR '.$alias.'.co_teacher_user_id=?)';
}
/**
 * تابع assignment_member: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $primary, $second, $actor (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/co_teaching.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function assignment_member(int $primary,int $second,int $actor): bool {
    return $actor>0 && ($primary===$actor || $second===$actor);
}
/** Call inside a transaction, after locking the primary teacher & class. */
/**
 * تابع check_co_teacher: بررسی پیش‌شرط و اعلام نتیجه یا پرتاب استثنا هنگام نامعتبر بودن ورودی.
 * ورودی‌ها: $pdo, $coId, $primaryId, $classId, $assignmentId, $workshop, $category, $hours (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/co_teaching.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function check_co_teacher(PDO $pdo,int $coId,int $primaryId,int $classId,int $assignmentId,int $workshop,string $category,float $hours): void {
    if($coId===0)return;
    if($workshop!==1)throw new RuntimeException('فقط درس دارای نشان «کارگاهی» می‌تواند دبیر دوم داشته باشد.');
    if($coId===$primaryId)throw new RuntimeException('دو دبیر باید دو شخص متفاوت باشند.');
    $q=$pdo->prepare("SELECT u.id FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id JOIN personnel_positions p ON p.id=pp.position_id WHERE u.id=? AND u.role='teacher' AND u.active=1 AND p.title IN ('دبیر','هنرآموز','هنر آموز','هنر‌آموز') FOR UPDATE");
    $q->execute([$coId]);if(!$q->fetchColumn())throw new RuntimeException('دبیر دوم فعال یا مجاز نیست.');
    ensure_teacher_workload_capacity($pdo,$coId,$category,$hours,$assignmentId>0?$assignmentId:null);
    $q=$pdo->prepare('SELECT weekday,shift,period_no,space_id FROM teaching_schedule WHERE assignment_id=? AND active=1');
    $q->execute([$assignmentId]);
    foreach($q->fetchAll() as $slot){
        assert_schedule_slot_available($pdo,$classId,$coId,(int)$slot['weekday'],(string)$slot['shift'],(int)$slot['period_no'],$assignmentId,(int)$slot['space_id']);
    }
}
