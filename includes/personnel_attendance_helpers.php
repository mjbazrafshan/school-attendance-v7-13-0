<?php
/**
 * راهنمای فایل: includes/personnel_attendance_helpers.php
 * مسئولیت: محاسبهٔ زیرمجموعه‌ها، اعتبارسنجی زمان و ثبت تراکنشی حضور کارکنان و تاریخچه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, another, personnel_attendance, personnel_attendance_change_log, personnel_attendance_event_log, personnel_positions, personnel_profiles, personnel_workdays, school_classes, status, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);

/**
 * تابع personnel_descendants: پیداکردن شناسهٔ زیرمجموعه‌های مستقیم و غیرمستقیم یک مدیر.
 * ورودی‌ها: $pdo, $root (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/personnel_attendance_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function personnel_descendants(PDO $pdo, int $root): array
{
    $rows=$pdo->query('SELECT user_id,manager_user_id FROM personnel_profiles')->fetchAll();
    $children=[];
    foreach ($rows as $r) if ($r['manager_user_id']!==null) $children[(int)$r['manager_user_id']][]=(int)$r['user_id'];
    $seen=[];$queue=$children[$root]??[];
    while ($queue) {
        $id=array_shift($queue);
        if ($id===$root || isset($seen[$id])) continue;
        $seen[$id]=true;
        foreach ($children[$id]??[] as $child) $queue[]=$child;
    }
    return array_keys($seen);
}

/** Traverse and lock the full reporting chain; prevents a manager-change race during POST. */
/**
 * تابع personnel_is_subordinate_for_update: بررسی زنجیرهٔ مدیران با قفل ردیف‌ها در عملیات ثبت حضور.
 * ورودی‌ها: $pdo, $actorId, $targetId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/personnel_attendance_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function personnel_is_subordinate_for_update(PDO $pdo, int $actorId, int $targetId): bool
{
    if ($actorId===$targetId) return false;
    $seen=[];
    $cursor=$targetId;
    $stmt=$pdo->prepare('SELECT manager_user_id FROM personnel_profiles WHERE user_id=? FOR UPDATE');
    while ($cursor>0 && !isset($seen[$cursor])) {
        $seen[$cursor]=true;
        $stmt->execute([$cursor]);
        $row=$stmt->fetch();
        if (!$row) return false;
        $manager=(int)($row['manager_user_id'] ?? 0);
        if ($manager===$actorId) return true;
        $cursor=$manager;
    }
    return false;
}

/** Stable stale-form detector; includes all editable fields rather than a second-precision timestamp alone. */
/**
 * تابع personnel_record_fingerprint: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $record (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/personnel_attendance_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function personnel_record_fingerprint(?array $record): string
{
    if (!$record) return 'none';
    $keys=['status','check_in','check_out','note','recorded_by','updated_at','created_at'];
    $values=[];
    foreach ($keys as $key) $values[]=$record[$key] ?? null;
    return hash('sha256',json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
}

/**
 * تابع personnel_is_expected_on_date: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $staffId, $date (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/personnel_attendance_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function personnel_is_expected_on_date(PDO $pdo, int $staffId, string $date): bool
{
    $weekday=((int)(new DateTimeImmutable($date))->format('w')+1)%7;
    if ($weekday===6) return false;
    $p=$pdo->prepare('SELECT pp.attendance_shift,pos.title FROM personnel_profiles pp LEFT JOIN personnel_positions pos ON pos.id=pp.position_id WHERE pp.user_id=?');
    $p->execute([$staffId]);$profile=$p->fetch()?:[];
    $title=(string)($profile['title'] ?? '');
    if (in_array($title,['دبیر','هنرآموز'],true)) {
        $s=$pdo->prepare('SELECT 1 FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_year_id WHERE (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) AND ts.weekday=? AND ts.active=1 AND ta.active=1 AND c.active=1 AND ay.is_current=1 LIMIT 1');
        $s->execute([$staffId,$staffId,$weekday]);
        return (bool)$s->fetchColumn();
    }
    $q=$pdo->prepare('SELECT COUNT(*) FROM personnel_workdays WHERE user_id=?');$q->execute([$staffId]);
    if ((int)$q->fetchColumn()===0) return true; // Supervisory staff without configured days: school weekdays.
    $q=$pdo->prepare('SELECT 1 FROM personnel_workdays WHERE user_id=? AND weekday=?');$q->execute([$staffId,$weekday]);
    return (bool)$q->fetchColumn();
}

/**
 * تابع personnel_validate_fields: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $date, $status, $checkIn, $checkOut (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/personnel_attendance_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function personnel_validate_fields(string $date,string $status,string $checkIn,string $checkOut): void
{
    if (!valid_date($date)) throw new RuntimeException('تاریخ حضور معتبر نیست.');
    if ($date>date('Y-m-d')) throw new RuntimeException('ثبت حضور برای آینده مجاز نیست.');
    if (!in_array($status,['present','absent','late','leave'],true)) throw new RuntimeException('وضعیت حضور معتبر نیست.');
    foreach ([$checkIn,$checkOut] as $time) {
        if ($time!=='' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$time)) throw new RuntimeException('ساعت ورود یا خروج معتبر نیست.');
    }
    if ($checkOut!=='' && $checkIn==='') throw new RuntimeException('برای ثبت ساعت خروج باید ساعت ورود مشخص باشد.');
    if ($checkIn!=='' && $checkOut!=='' && $checkOut<$checkIn) throw new RuntimeException('ساعت خروج نمی‌تواند قبل از ساعت ورود باشد.');
    if (in_array($status,['absent','leave'],true) && ($checkIn!=='' || $checkOut!=='')) throw new RuntimeException('برای غیبت و مرخصی، ساعت ورود و خروج نباید ثبت شود.');
}

/**
 * Atomic, permission-checked, auditable save. $actorRole='teacher' cannot edit self or past days.
 * expectedFingerprint is mandatory to prevent overwriting updates from another manager.
 */
/**
 * تابع save_personnel_attendance: ثبت اتمیک حضور یا اصلاح آن و افزودن رخدادهای تغییر؛ با کنترل مالکیت و زمان.
 * ورودی‌ها: $pdo, $actorId, $actorRole, $targetId, $date, $status, $checkIn, $checkOut, $note, $expectedFingerprint, $reason (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/personnel_attendance_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function save_personnel_attendance(PDO $pdo,int $actorId,string $actorRole,int $targetId,string $date,
    string $status,string $checkIn,string $checkOut,string $note,string $expectedFingerprint,string $reason=''): bool
{
    personnel_validate_fields($date,$status,$checkIn,$checkOut);
    if ($targetId<1 || $expectedFingerprint==='' || !preg_match('/^(none|[a-f0-9]{64})$/D',$expectedFingerprint)) {
        throw new RuntimeException('فرم حضور معتبر نیست؛ صفحه را دوباره باز کنید.');
    }
    if ($actorRole==='teacher' && $date!==date('Y-m-d')) throw new RuntimeException('ثبت پرسنل فقط برای امروز مجاز است.');
    if ($actorRole==='admin' && $date<date('Y-m-d') && strlen(trim($reason))<10) {
        throw new RuntimeException('برای اصلاح حضور روزهای گذشته، دلیل اصلاح را حداقل در ۱۰ نویسه ثبت کنید.');
    }
    if (!in_array($actorRole,['admin','teacher'],true)) throw new RuntimeException('مجوز ثبت وجود ندارد.');
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' AND active=1 FOR UPDATE");
        $q->execute([$targetId]);
        if (!$q->fetchColumn()) throw new RuntimeException('پرسنل فعال انتخاب نشده است.');
        if ($actorRole==='teacher' && !personnel_is_subordinate_for_update($pdo,$actorId,$targetId)) {
            throw new RuntimeException('این فرد زیرمجموعه شما نیست یا ساختار سازمانی تغییر کرده است.');
        }
        $q=$pdo->prepare('SELECT * FROM personnel_attendance WHERE user_id=? AND attendance_date=? FOR UPDATE');
        $q->execute([$targetId,$date]);$old=$q->fetch()?:null;
        if (!hash_equals(personnel_record_fingerprint($old),$expectedFingerprint)) {
            throw new RuntimeException('اطلاعات این فرد بعد از بازکردن صفحه تغییر کرده است. لطفاً صفحه را تازه کنید و دوباره ثبت کنید.');
        }
        if (in_array($status,['present','late'],true) && !personnel_is_expected_on_date($pdo,$targetId,$date)
            && strlen(trim($note.' '.$reason))<10) {
            throw new RuntimeException('حضور خارج از برنامه نیاز به یادداشت توضیحی حداقل ۱۰ نویسه‌ای دارد.');
        }
        $in=$checkIn!==''?$checkIn.':00':null;
        $out=$checkOut!==''?$checkOut.':00':null;
        $newNote=$note!==''?$note:null;
        $oldStatus=$old['status']??null;
        $changed=!$old || $oldStatus!==$status || ($old['check_in']??null)!==$in || ($old['check_out']??null)!==$out || ($old['note']??null)!==$newNote;
        if (!$changed) { $pdo->commit(); return false; }
        $q=$pdo->prepare('INSERT INTO personnel_attendance(user_id,attendance_date,status,check_in,check_out,note,recorded_by) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),check_in=VALUES(check_in),check_out=VALUES(check_out),note=VALUES(note),recorded_by=VALUES(recorded_by),updated_at=CURRENT_TIMESTAMP');
        $q->execute([$targetId,$date,$status,$in,$out,$newNote,$actorId]);
        if ($oldStatus!==$status) {
            $q=$pdo->prepare('INSERT INTO personnel_attendance_change_log(user_id,attendance_date,old_status,new_status,changed_by) VALUES(?,?,?,?,?)');
            $q->execute([$targetId,$date,$oldStatus,$status,$actorId]);
        }
        $q=$pdo->prepare('INSERT INTO personnel_attendance_event_log(user_id,attendance_date,old_status,new_status,old_check_in,old_check_out,new_check_in,new_check_out,old_note,new_note,reason,changed_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$targetId,$date,$oldStatus,$status,$old['check_in']??null,$old['check_out']??null,$in,$out,$old['note']??null,$newNote,$reason!==''?$reason:null,$actorId]);
        $pdo->commit();return true;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
