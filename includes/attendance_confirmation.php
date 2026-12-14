<?php
declare(strict_types=1);

require_once __DIR__.'/attendance_history.php';

function attendance_confirmation_dates(PDO $pdo, string $from, string $last): array
{
    $year = attendance_history_year($pdo);
    if (!attendance_history_in_year($year,$from) || !attendance_history_in_year($year,$last) || $last < $from) {
        throw new AttendanceHistoryError('بازه باید از آغاز تأییدشدهٔ سال جاری تا امروز باشد.');
    }
    return [(int)$year['id'],(new DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d')];
}

function attendance_confirmation_lines(string $text, callable $parse): array
{
    $rows = [];
    foreach (preg_split('/\R/u',trim($text)) ?: [] as $line) {
        if (trim($line) !== '') $rows[] = $parse(array_map('trim',explode('|',$line)));
    }
    return $rows;
}

/** Only an administrator-reviewed, complete roster can fill gaps in dated activity evidence. */
function attendance_confirm_ranges(PDO $pdo, array $classes, string $from, string $last, string $kind, string $evidence, string $reason, int $actor): void
{
    if (!$classes || !in_array($kind,['both','timetable','roster'],true) || $evidence === '' || $reason === '') {
        throw new AttendanceHistoryError('کلاس، نوع تأیید، مرجع شواهد و دلیل لازم‌اند.');
    }
    [$year,$until] = attendance_confirmation_dates($pdo,$from,$last);
    ksort($classes,SORT_NUMERIC);
    // Bulk approval serializes across classes in the same year, including shared teachers and pupils.
    $q = $pdo->prepare('SELECT id FROM academic_years WHERE id=? AND is_current=1 FOR UPDATE');
    $q->execute([$year]);
    if (!$q->fetchColumn() || attendance_confirmation_dates($pdo,$from,$last)!==[$year,$until]) {
        throw new AttendanceHistoryError('سال جاری تغییر کرده است.');
    }
    foreach ($classes as $class=>$input) {
        attendance_lock_class($pdo,(int)$class,$year);
        $q = $pdo->prepare('SELECT c.name class_name,c.code class_code,g.name grade_name,m.title major_title
            FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id WHERE c.id=?');
        $q->execute([$class]);
        $label = school_class_label($q->fetch());
        if ($kind !== 'roster') attendance_confirm_timetable($pdo,(int)$class,$year,$label,$from,$until,$evidence,$reason,$actor,$input['plan']);
        if ($kind !== 'timetable') attendance_confirm_roster($pdo,(int)$class,$year,$from,$until,$evidence,$reason,$actor,$input['members']);
    }
}

function attendance_confirm_timetable(PDO $pdo, int $class, int $year, string $label, string $from, string $until, string $evidence, string $reason, int $actor, string $plan): void
{
    $q = $pdo->prepare('SELECT id FROM attendance_timetable_ranges WHERE class_id=? AND valid_from<? AND valid_until>? LIMIT 1 FOR UPDATE');
    $q->execute([$class,$until,$from]);
    if ($q->fetchColumn()) throw new AttendanceHistoryError('بازهٔ برنامه با تأیید قبلی هم‌پوشانی دارد.');
    $rows = attendance_confirmation_lines($plan,static function(array $parts): array {
        if (count($parts)!==5 || !ctype_digit($parts[0]) || !ctype_digit($parts[1]) || !ctype_digit($parts[3])
            || ($parts[4]!=='' && !ctype_digit($parts[4]))) {
            throw new AttendanceHistoryError('ساختار ردیف برنامه معتبر نیست.');
        }
        try {
            validate_school_slot((int)$parts[1],$parts[2],(int)$parts[3]);
        } catch (RuntimeException) {
            throw new AttendanceHistoryError('روز، شیفت یا شماره زنگ معتبر نیست.');
        }
        return [(int)$parts[0],(int)$parts[1],$parts[2],(int)$parts[3],$parts[4]!=='' ? (int)$parts[4] : null];
    });
    if (!$rows) throw new AttendanceHistoryError('حداقل یک زنگ بررسی‌شده لازم است.');
    $q = $pdo->prepare('INSERT INTO attendance_timetable_ranges(class_id,academic_year_id,class_label,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES(?,?,?,?,?,?,?,?)');
    $q->execute([$class,$year,$label,$from,$until,$evidence,$reason,$actor]);
    $range = (int)$pdo->lastInsertId();
    $assignment = $pdo->prepare("SELECT a.subject_id,s.title,a.teacher_user_id
        FROM teaching_assignments a JOIN subjects s ON s.id=a.subject_id JOIN users u ON u.id=a.teacher_user_id AND u.role='teacher'
        WHERE a.id=? AND a.class_id=? FOR UPDATE");
    $teacher = $pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' FOR UPDATE");
    $source = $pdo->prepare('SELECT id FROM teaching_schedule WHERE assignment_id=? AND weekday=? AND shift=? AND period_no=?');
    $conflict = $pdo->prepare('SELECT z.id FROM attendance_timetable_slots z
        JOIN attendance_timetable_ranges r ON r.id=z.range_id
        WHERE r.valid_from<? AND r.valid_until>? AND z.weekday=? AND z.shift=? AND z.period_no=?
            AND DATE_ADD(GREATEST(r.valid_from,?),INTERVAL
                MOD(z.weekday-MOD(WEEKDAY(GREATEST(r.valid_from,?))+2,7)+7,7) DAY)
                < LEAST(r.valid_until,?)
            AND (z.teacher_id IN (?,?) OR z.co_teacher_id IN (?,?)) LIMIT 1 FOR UPDATE');
    $insert = $pdo->prepare('INSERT INTO attendance_timetable_slots(range_id,assignment_id,source_schedule_id,
        subject_id,subject_label,teacher_id,co_teacher_id,weekday,shift,period_no) VALUES(?,?,?,?,?,?,?,?,?,?)');
    $bells = [];
    foreach ($rows as [$id,$weekday,$shift,$period,$co]) {
        $key = "$weekday/$shift/$period";
        if (isset($bells[$key])) throw new AttendanceHistoryError('در برنامه برای یک نوبت بیش از یک درس وارد شده است.');
        $bells[$key] = true;
        $assignment->execute([$id,$class]);
        $data = $assignment->fetch();
        if (!$data || ($co !== null && $co === (int)$data['teacher_user_id'])) {
            throw new AttendanceHistoryError('تخصیص درس یا هم‌دبیر برای کلاس معتبر نیست.');
        }
        if ($co !== null) {
            $teacher->execute([$co]);
            if (!$teacher->fetchColumn()) throw new AttendanceHistoryError('هم‌دبیر معتبر نیست.');
        }
        $main = (int)$data['teacher_user_id'];
        // A short intersection without this weekday has no conflicting lesson.
        $conflict->execute([$until,$from,$weekday,$shift,$period,$from,$from,$until,$main,$co,$main,$co]);
        if ($conflict->fetchColumn()) throw new AttendanceHistoryError('برنامه با زنگ تأییدشدهٔ دبیر یا هم‌دبیر تداخل دارد.');
        $source->execute([$id,$weekday,$shift,$period]);
        $insert->execute([$range,$id,$source->fetchColumn() ?: null,$data['subject_id'],$data['title'],
            $main,$co,$weekday,$shift,$period]);
    }
}

function attendance_confirm_roster(PDO $pdo, int $class, int $year, string $from, string $until, string $evidence, string $reason, int $actor, string $members): void
{
    $q = $pdo->prepare('SELECT id FROM attendance_roster_ranges WHERE class_id=? AND valid_from<? AND valid_until>? LIMIT 1 FOR UPDATE');
    $q->execute([$class,$until,$from]);
    if ($q->fetchColumn()) throw new AttendanceHistoryError('بازهٔ فهرست با تأیید قبلی هم‌پوشانی دارد.');
    $rows = attendance_confirmation_lines($members,static function(array $parts) use($from,$until): array {
        $begin = attendance_history_date($parts[1] ?? null);
        $end = attendance_history_date($parts[2] ?? null);
        if (count($parts)!==4 || !ctype_digit($parts[0]) || !$begin || !$end || $begin<$from || $end>$until || $begin>=$end
            || mb_strlen($parts[3])>250) throw new AttendanceHistoryError('ردیف عضویت یا تاریخ‌های آن معتبر نیست.');
        return [(int)$parts[0],$begin,$end,$parts[3] ?: null];
    });
    $q = $pdo->prepare('INSERT INTO attendance_roster_ranges(class_id,academic_year_id,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES(?,?,?,?,?,?,?)');
    $q->execute([$class,$year,$from,$until,$evidence,$reason,$actor]);
    $range = (int)$pdo->lastInsertId();
    $pupil = $pdo->prepare('SELECT id FROM students WHERE id=? FOR UPDATE');
    $known = $pdo->prepare('SELECT 1 FROM student_class_history WHERE student_id=? AND class_id<>?
        AND valid_from<? AND (valid_until IS NULL OR valid_until>?) LIMIT 1 FOR UPDATE');
    $existing = $pdo->prepare('SELECT 1 FROM attendance_roster_intervals WHERE student_id=? AND valid_from<? AND valid_until>? LIMIT 1 FOR UPDATE');
    $insert = $pdo->prepare('INSERT INTO attendance_roster_intervals(range_id,student_id,valid_from,valid_until,reason) VALUES(?,?,?,?,?)');
    usort($rows,static fn(array $a,array $b)=>[$a[0],$a[1]] <=> [$b[0],$b[1]]);
    foreach ($rows as [$student,$begin,$end,$note]) {
        $pupil->execute([$student]);
        if (!$pupil->fetchColumn()) throw new AttendanceHistoryError('دانش‌آموز شناسایی نشد.');
        $known->execute([$student,$class,$end,$begin]);
        $existing->execute([$student,$end,$begin]);
        if ($known->fetchColumn() || $existing->fetchColumn()) {
            throw new AttendanceHistoryError('بازهٔ عضویت با سابقه یا تأیید قبلی تعارض دارد.');
        }
        $insert->execute([$range,$student,$begin,$end,$note]);
    }
}

function attendance_confirm_cancel(PDO $pdo, int $slot, string $date, string $reason, string $evidence, int $actor): void
{
    [$year] = attendance_confirmation_dates($pdo,$date,$date);
    if ($reason === '' || $evidence === '') throw new AttendanceHistoryError('مرجع و دلیل لغو لازم است.');
    $q = $pdo->prepare('SELECT z.id confirmed_id,z.assignment_id,z.shift,z.period_no,r.class_id
        FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
        WHERE z.id=? AND r.academic_year_id=? AND r.valid_from<=? AND ?<r.valid_until AND z.weekday=?');
    $params = [$slot,$year,$date,$date,attendance_history_day($date)];
    $q->execute($params);
    $context = $q->fetch();
    if (!$context) throw new AttendanceHistoryError('تاریخ لغو با زنگ تأییدشده منطبق نیست.');
    attendance_lock_class($pdo,(int)$context['class_id'],$year);
    if (attendance_bell_session($pdo,$context,$date,null,true)) {
        throw new AttendanceHistoryError('برای این نوبت جلسه وجود دارد. سوابق ثبت‌شده حفظ می‌شوند.');
    }
    $pdo->prepare('INSERT INTO attendance_timetable_cancellations(slot_id,lesson_date,reason,evidence_ref,confirmed_by) VALUES(?,?,?,?,?)')
        ->execute([$slot,$date,$reason,$evidence,$actor]);
}

/** Adapt the reviewed table rows to the existing audited range writer. */
function attendance_confirmation_form(PDO $pdo, array $selected, mixed $raw, string $kind, string $source, string $ref, string $reason): array
{
    $sources = ['review'=>'بازبینی مدیر بر پایهٔ سوابق سامانه','school'=>'مدارک مدرسه','register'=>'دفتر کلاس'];
    $reasons = ['activation'=>'فعال‌سازی ثبت گذشته','change'=>'تغییر برنامه یا فهرست','missing'=>'تکمیل سوابق بررسی‌شده'];
    if (!is_string($raw) || strlen($raw)>500000 || !isset($sources[$source],$reasons[$reason])
        || ($source!=='review' && $ref==='') || !in_array($kind,['both','timetable','roster'],true)) {
        throw new AttendanceHistoryError('منبع، دلیل و ردیف‌های بررسی‌شده را کامل کنید.');
    }
    $draft = json_decode($raw,true,32);
    if (!is_array($draft) || array_diff_key($selected,$draft) || array_diff_key($draft,$selected)) {
        throw new AttendanceHistoryError('کلاس‌های فرم با پیش‌نمایش یکسان نیستند. دوباره پیش‌نمایش بگیرید.');
    }
    $knownSlot = $pdo->prepare('SELECT 1 FROM teaching_schedule t JOIN teaching_assignments a ON a.id=t.assignment_id
        WHERE a.class_id=? AND a.active=1 AND t.active=1 AND a.id=? AND t.weekday=? AND t.shift=? AND t.period_no=?
            AND (a.co_teacher_user_id <=> ?)');
    $knownMember = $pdo->prepare('SELECT 1 FROM student_class_history WHERE class_id=? AND student_id=?
        AND valid_from<=? AND (valid_until IS NULL OR valid_until>=?) LIMIT 1');
    $id = static fn($value): bool => is_string($value) && strlen($value)<=19 && ctype_digit($value) && (int)$value>0;
    $inputs = [];
    foreach ($selected as $class=>$unused) {
        $data = $draft[$class];
        $plan = $data['plan'] ?? null;
        $members = $data['members'] ?? null;
        if (!is_array($plan) || !is_array($members) || count($plan)>36 || count($members)>2500) {
            throw new AttendanceHistoryError('ردیف‌های برنامه یا فهرست کامل نیستند.');
        }
        $planLines = $memberLines = [];
        if ($kind!=='roster') foreach ($plan as $row) {
            $assignment = $row['assignment'] ?? null;
            $day = $row['day'] ?? null;
            $shift = $row['shift'] ?? null;
            $period = $row['period'] ?? null;
            $co = $row['co'] ?? null;
            if (!$id($assignment) || !is_string($day) || !isset(school_week_days()[$day])
                || !is_string($shift) || !is_string($period) || !isset(school_shifts()[$shift]['periods'][$period])
                || ($co!=='' && !$id($co))) throw new AttendanceHistoryError('درس، روز، شیفت و زنگ هر ردیف برنامه را کامل کنید.');
            if ($source==='review') {
                $knownSlot->execute([$class,$assignment,$day,$shift,$period,$co==='' ? null : $co]);
                if (!$knownSlot->fetchColumn()) throw new AttendanceHistoryError('برای زنگی که با برنامهٔ موجود فرق دارد، مدرک مدرسه یا دفتر کلاس را به‌عنوان منبع وارد کنید.');
            }
            $planLines[] = implode('|',[$assignment,$day,$shift,$period,$co]);
        }
        if ($kind!=='timetable') {
            if (!$members && (($data['empty'] ?? false)!==true || $source==='review')) {
                throw new AttendanceHistoryError('فهرست بررسی‌شده را انتخاب کنید. فهرست خالی به تأیید صریح و مدرک نیاز دارد.');
            }
            foreach ($members as $row) {
                $student = $row['student'] ?? null;
                $begin = attendance_history_date($row['start'] ?? null);
                $last = attendance_history_date($row['end'] ?? null);
                if (!$id($student) || !$begin || !$last || $last<$begin) {
                    throw new AttendanceHistoryError('نام هنرجو و ابتدا و انتهای هر بازهٔ عضویت را کامل کنید.');
                }
                $end = (new DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d');
                if ($source==='review') {
                    $knownMember->execute([$class,$student,$begin,$end]);
                    if (!$knownMember->fetchColumn()) throw new AttendanceHistoryError('برای عضویت بدون سابقهٔ تاریخ‌دار یا با تاریخ متفاوت، مرجع مدرک را وارد کنید.');
                }
                $memberLines[] = implode('|',[$student,$begin,$end,$reasons[$reason]]);
            }
        }
        $inputs[$class] = ['plan'=>implode("\n",$planLines),'members'=>implode("\n",$memberLines)];
    }
    $evidence = $sources[$source].($ref!=='' ? ' · '.$ref : '');
    if (mb_strlen($evidence)>250) throw new AttendanceHistoryError('عنوان مدرک کوتاه‌تر وارد کنید.');
    return [$inputs,$evidence,$reasons[$reason]];
}
