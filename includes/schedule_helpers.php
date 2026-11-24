<?php
/**
 * راهنمای فایل: includes/schedule_helpers.php
 * مسئولیت: قوانین زنگ، بلوک‌های زمانی و تداخل دبیر، کلاس و فضا در برنامه هفتگی.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: attendance_policy_settings, being, grades, majors, school_buildings, school_classes, school_spaces, subjects, teaching_assignments, teaching_schedule, the, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);

/** Weekly timetable helpers. Weekday 0=Saturday ... 5=Thursday (school week). */
/**
 * تابع school_week_days: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_week_days(): array
{
    return [0 => 'شنبه', 1 => 'یکشنبه', 2 => 'دوشنبه', 3 => 'سه‌شنبه', 4 => 'چهارشنبه', 5 => 'پنجشنبه'];
}

/**
 * تابع school_shifts: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_shifts(): array
{
    return [
        'morning' => [
            'label' => 'صبح',
            'periods' => [
                1 => ['label' => 'زنگ اول', 'start' => '۰۷:۳۰', 'end' => '۰۸:۵۰'],
                2 => ['label' => 'زنگ دوم', 'start' => '۰۹:۰۰', 'end' => '۱۰:۲۰'],
                3 => ['label' => 'زنگ سوم', 'start' => '۱۰:۳۰', 'end' => '۱۱:۵۰'],
            ],
        ],
        'afternoon' => [
            'label' => 'عصر',
            'periods' => [
                1 => ['label' => 'زنگ اول', 'start' => '۱۳:۰۰', 'end' => '۱۴:۲۰'],
                2 => ['label' => 'زنگ دوم', 'start' => '۱۴:۳۰', 'end' => '۱۵:۵۰'],
                3 => ['label' => 'زنگ سوم', 'start' => '۱۶:۰۰', 'end' => '۱۷:۲۰'],
            ],
        ],
    ];
}

/**
 * تابع school_day_label: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $day (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_day_label(int $day): string
{
    return school_week_days()[$day] ?? 'روز نامشخص';
}

/** Current weekday in the school calendar: 0=Saturday ... 6=Friday. */
/**
 * تابع current_school_weekday_index: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: int؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function current_school_weekday_index(): int
{
    // PHP: Sunday=0 ... Saturday=6. School week starts on Saturday.
    return ((int)date('w') + 1) % 7;
}

/** Read the administrator's attendance policy from the database for each request. */
/**
 * تابع attendance_restrict_to_scheduled_day: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function attendance_restrict_to_scheduled_day(PDO $pdo): bool
{
    $stmt = $pdo->query('SELECT allow_only_scheduled_day FROM attendance_policy_settings WHERE id=1 LIMIT 1');
    $value = $stmt->fetchColumn();
    // Fail closed if the settings row is absent; the admin settings page repairs it.
    return $value === false || (int)$value === 1;
}

/** Is editing permitted for this timetable weekday today? */
/**
 * تابع attendance_slot_editable: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $restrict, $slotWeekday, $todayWeekday (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function attendance_slot_editable(bool $restrict, int $slotWeekday, int $todayWeekday): bool
{
    return !$restrict || ($todayWeekday <= 5 && $slotWeekday === $todayWeekday);
}

/**
 * تابع school_shift_label: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $shift (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_shift_label(string $shift): string
{
    return school_shifts()[$shift]['label'] ?? 'شیفت نامشخص';
}

/**
 * تابع school_period_details: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $shift, $period (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_period_details(string $shift, int $period): ?array
{
    return school_shifts()[$shift]['periods'][$period] ?? null;
}

/**
 * تابع school_slot_label: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $day, $shift, $period (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_slot_label(int $day, string $shift, int $period): string
{
    $details = school_period_details($shift, $period);
    if (!$details) return school_day_label($day) . ' · ' . school_shift_label($shift);
    return school_day_label($day) . ' · ' . school_shift_label($shift) . ' · ' . $details['label'] . ' (' . $details['start'] . ' تا ' . $details['end'] . ')';
}

/**
 * تابع validate_school_slot: بررسی پیش‌شرط و اعلام نتیجه یا پرتاب استثنا هنگام نامعتبر بودن ورودی.
 * ورودی‌ها: $day, $shift, $period (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function validate_school_slot(int $day, string $shift, int $period): void
{
    if (!array_key_exists($day, school_week_days())) throw new RuntimeException('روز هفته را از شنبه تا پنجشنبه انتخاب کنید.');
    if (!in_array($shift, ['morning', 'afternoon'], true)) throw new RuntimeException('شیفت صبح یا عصر را انتخاب کنید.');
    if (!school_period_details($shift, $period)) throw new RuntimeException('زنگ انتخاب‌شده معتبر نیست.');
}

/** Prevent a teacher or a class from being scheduled in two places at the same time. */
/**
 * تابع assert_schedule_slot_available: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $classId, $teacherId, $day, $shift, $period, $excludeAssignmentId, $spaceId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function assert_schedule_slot_available(PDO $pdo, int $classId, int $teacherId, int $day, string $shift, int $period, ?int $excludeAssignmentId = null, ?int $spaceId = null): void
{
    $sql = "SELECT ta.id,ta.class_id,ta.teacher_user_id,ta.co_teacher_user_id,ts.space_id,s.title subject_title,c.name class_name,g.name grade_name,m.title major_title,
                   u.first_name,u.last_name,sp.name space_name,b.name building_name
        FROM teaching_schedule ts
        JOIN teaching_assignments ta ON ta.id=ts.assignment_id
        JOIN subjects s ON s.id=ta.subject_id
        JOIN school_classes c ON c.id=ta.class_id
        JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
        JOIN users u ON u.id=ta.teacher_user_id
        LEFT JOIN school_spaces sp ON sp.id=ts.space_id
        LEFT JOIN school_buildings b ON b.id=sp.building_id
        WHERE ts.weekday=? AND ts.shift=? AND ts.period_no=? AND ts.active=1 AND ta.active=1
          AND c.academic_year_id=(SELECT academic_year_id FROM school_classes WHERE id=?)
          AND (ta.class_id=? OR ta.teacher_user_id=? OR ta.co_teacher_user_id=?";
    $params = [$day, $shift, $period, $classId, $classId, $teacherId, $teacherId];
    if ($spaceId !== null) {
        $sql .= ' OR ts.space_id=?';
        $params[] = $spaceId;
    }
    $sql .= ')';
    if ($excludeAssignmentId !== null) {
        $sql .= ' AND ta.id<>?';
        $params[] = $excludeAssignmentId;
    }
    $sql .= ' LIMIT 1 FOR UPDATE';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $conflict = $stmt->fetch();
    if (!$conflict) return;

    $slot = school_slot_label($day, $shift, $period);
    if ((int)$conflict['class_id'] === $classId) {
        throw new RuntimeException('برای این کلاس در بازه «' . $slot . '» درس دیگری ثبت شده است: ' . $conflict['subject_title'] . '.');
    }
    if ((int)$conflict['teacher_user_id'] === $teacherId || (int)($conflict['co_teacher_user_id'] ?? 0) === $teacherId) {
        throw new RuntimeException('این دبیر در بازه «' . $slot . '» کلاس دیگری دارد: ' . school_class_label($conflict) . ' / ' . $conflict['subject_title'] . '.');
    }
    throw new RuntimeException('مکان «' . trim(($conflict['building_name'] ? $conflict['building_name'] . ' / ' : '') . ($conflict['space_name'] ?? '')) . '» در بازه «' . $slot . '» برای کلاس «' . school_class_label($conflict) . '» و درس «' . $conflict['subject_title'] . '» رزرو شده است.');
}


/**
 * Convert subject weekly-hours into the number of adjacent bells the admin should schedule.
 * School rule: 8 weekly hours occupy a full shift (3 bells); 4 hours occupy 2 adjacent bells.
 * Other values keep the explicitly selected single bell.
 */
/**
 * تابع school_periods_for_subject_hours: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $hours, $startPeriod (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_periods_for_subject_hours(float $hours, int $startPeriod): array
{
    if (abs($hours - 8.0) < 0.00001) {
        return [1, 2, 3];
    }
    if (abs($hours - 4.0) < 0.00001) {
        if (!in_array($startPeriod, [1, 2], true)) {
            throw new RuntimeException('برای درس ۴ ساعته، زنگ شروع باید زنگ اول یا دوم باشد تا دو زنگ متوالی ثبت شود.');
        }
        return [$startPeriod, $startPeriod + 1];
    }
    if ($startPeriod < 1 || $startPeriod > 3) {
        throw new RuntimeException('زنگ انتخاب‌شده معتبر نیست.');
    }
    return [$startPeriod];
}

/**
 * Max scheduled bells when the school can derive the bell count unambiguously.
 * 8 hours = 3 workshop bells, 4 hours = 2 bells, other even hours = hours/2.
 * Odd/fractional courses require manual curriculum review rather than a guessed limit.
 */
/**
 * تابع school_expected_bells: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $hours (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?int؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_expected_bells(float $hours): ?int
{
    if ($hours<=0) return null;
    if (abs($hours-8.0)<0.00001) return 3;
    if (abs($hours-4.0)<0.00001) return 2;
    if (abs($hours/2-round($hours/2))<0.00001) return (int)round($hours/2);
    return null;
}

/** Add all bells implied by the subject's weekly-hours rule as one transaction-sized block. */
/**
 * تابع add_school_schedule_block: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $assignmentId, $classId, $teacherId, $day, $shift, $startPeriod, $hours, $spaceId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function add_school_schedule_block(PDO $pdo, int $assignmentId, int $classId, int $teacherId, int $day, string $shift, int $startPeriod, float $hours, ?int $spaceId = null): array
{
    $periods = school_periods_for_subject_hours($hours, $startPeriod);
    $isBlockCourse = abs($hours - 4.0) < 0.00001 || abs($hours - 8.0) < 0.00001;
    $already = [];
    if ($isBlockCourse) {
        $existingStmt = $pdo->prepare('SELECT weekday,shift,period_no FROM teaching_schedule WHERE assignment_id=? AND active=1 ORDER BY period_no');
        $existingStmt->execute([$assignmentId]);
        $existing = $existingStmt->fetchAll();
        foreach ($existing as $slot) {
            if ((int)$slot['weekday'] !== $day || (string)$slot['shift'] !== $shift) {
                throw new RuntimeException('این درس باید در یک بلوک ثابت زمان‌بندی شود؛ برای تغییر روز یا شیفت، ابتدا بلوک قبلی را از برنامه حذف کنید.');
            }
            $slotPeriod = (int)$slot['period_no'];
            if (!in_array($slotPeriod, $periods, true)) {
                throw new RuntimeException('زنگ‌های ثبت‌شده با بلوک این درس سازگار نیستند؛ ابتدا بلوک قبلی را حذف و دوباره ثبت کنید.');
            }
            $already[] = $slotPeriod;
        }
        if (count($already) === count($periods)) {
            throw new RuntimeException('بلوک زمانی این درس قبلاً کامل ثبت شده است. برای تغییر آن، ابتدا بلوک فعلی را حذف کنید.');
        }
    }
    $maximum=school_expected_bells($hours);
    if ($maximum!==null) {
        $q=$pdo->prepare('SELECT COUNT(*) FROM teaching_schedule WHERE assignment_id=? AND active=1');
        $q->execute([$assignmentId]);
        $currentCount=(int)$q->fetchColumn();
        $newCount=count($periods)-count($already);
        if ($currentCount+$newCount>$maximum) {
            throw new RuntimeException('تعداد زنگ‌های ثبت‌شده این درس از سقف برنامه هفتگی آن بیشتر می‌شود (حداکثر '.$maximum.' زنگ). برای تغییر، زمان قبلی را اصلاح کنید.');
        }
    }
    foreach ($periods as $period) {
        if ($isBlockCourse && in_array((int)$period, $already, true)) continue;
        add_school_schedule_slot($pdo, $assignmentId, $classId, $teacherId, $day, $shift, (int)$period, $spaceId);
    }
    return $periods;
}

/**
 * تابع school_subject_schedule_rule: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $hours (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function school_subject_schedule_rule(float $hours): string
{
    if (abs($hours - 8.0) < 0.00001) return 'یک شیفت کامل؛ هر سه زنگ';
    if (abs($hours - 4.0) < 0.00001) return 'دو زنگ متوالی';
    return 'یک زنگ در هر بار ثبت';
}

/** Add a weekly slot to an existing assignment, or reactivate a previously removed slot. */
/**
 * تابع add_school_schedule_slot: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $assignmentId, $classId, $teacherId, $day, $shift, $period, $spaceId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: void؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/schedule_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function add_school_schedule_slot(PDO $pdo, int $assignmentId, int $classId, int $teacherId, int $day, string $shift, int $period, ?int $spaceId = null): void
{
    validate_school_slot($day, $shift, $period);
    // Serialize schedule edits for the same teacher/class before checking overlaps.
    $teacherLock = $pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' AND active=1 FOR UPDATE");
    $teacherLock->execute([$teacherId]);
    if (!$teacherLock->fetchColumn()) throw new RuntimeException('دبیر فعال انتخاب کنید.');
    $classLock = $pdo->prepare('SELECT id FROM school_classes WHERE id=? AND active=1 FOR UPDATE');
    $classLock->execute([$classId]);
    if (!$classLock->fetchColumn()) throw new RuntimeException('کلاس فعال انتخاب کنید.');
    if ($spaceId === null || $spaceId < 1) {
        throw new RuntimeException('برای هر زنگ برنامه هفتگی باید ساختمان و کلاس/کارگاه انتخاب شود.');
    }
    // Lock the room too, so parallel submissions cannot reserve the same room and bell.
    $spaceLock = $pdo->prepare('SELECT sp.id FROM school_spaces sp JOIN school_buildings b ON b.id=sp.building_id WHERE sp.id=? AND sp.active=1 AND b.active=1 FOR UPDATE');
    $spaceLock->execute([$spaceId]);
    if (!$spaceLock->fetchColumn()) throw new RuntimeException('کلاس یا کارگاه انتخاب‌شده فعال نیست؛ یک مکان فعال انتخاب کنید.');

    $existingStmt = $pdo->prepare('SELECT id,active FROM teaching_schedule WHERE assignment_id=? AND weekday=? AND shift=? AND period_no=? LIMIT 1');
    $existingStmt->execute([$assignmentId, $day, $shift, $period]);
    $existing = $existingStmt->fetch();
    if ($existing && (int)$existing['active'] === 1) {
        throw new RuntimeException('این زمان هفتگی قبلاً برای همین درس ثبت شده است.');
    }

    assert_schedule_slot_available($pdo, $classId, $teacherId, $day, $shift, $period, $assignmentId, $spaceId);
    $q=$pdo->prepare('SELECT co_teacher_user_id FROM teaching_assignments WHERE id=? FOR UPDATE');
    $q->execute([$assignmentId]);$coTeacher=(int)$q->fetchColumn();
    if ($coTeacher>0) {
        $lock=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' AND active=1 FOR UPDATE");
        $lock->execute([$coTeacher]);if(!$lock->fetchColumn())throw new RuntimeException('دبیر دوم فعال نیست.');
        assert_schedule_slot_available($pdo,$classId,$coTeacher,$day,$shift,$period,$assignmentId,$spaceId);
    }
    if ($existing) {
        $stmt = $pdo->prepare('UPDATE teaching_schedule SET active=1,space_id=? WHERE id=?');
        $stmt->execute([$spaceId,(int)$existing['id']]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO teaching_schedule(assignment_id,weekday,shift,period_no,space_id,active) VALUES(?,?,?,?,?,1)');
        $stmt->execute([$assignmentId, $day, $shift, $period, $spaceId]);
    }
}
