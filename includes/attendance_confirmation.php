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

function attendance_confirm_ranges(PDO $pdo, array $classes, string $from, string $last, string $kind, string $evidence, string $reason, int $actor, bool $documented): void
{
    if (!$classes || !in_array($kind,['both','timetable','roster'],true) || $evidence === '' || $reason === '') {
        throw new AttendanceHistoryError('کلاس، نوع تأیید، مرجع شواهد و دلیل لازم‌اند.');
    }
    [$year,$until] = attendance_confirmation_dates($pdo,$from,$last);
    ksort($classes,SORT_NUMERIC);
    // Bulk approval serializes across classes in the same year, including shared teachers and pupils.
    $q = $pdo->prepare('SELECT id,starts_on FROM academic_years WHERE id=? AND is_current=1 FOR UPDATE');
    $q->execute([$year]);
    $lockedYear = $q->fetch() ?: null;
    if (!attendance_history_in_year($lockedYear,$from) || !attendance_history_in_year($lockedYear,$last)) {
        throw new AttendanceHistoryError('سال جاری تغییر کرده است.');
    }
    foreach ($classes as $class=>$input) {
        attendance_lock_class($pdo,(int)$class,$year);
        $q = $pdo->prepare('SELECT c.name class_name,c.code class_code,g.name grade_name,m.title major_title
            FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id WHERE c.id=?');
        $q->execute([$class]);
        $label = school_class_label($q->fetch());
        if ($kind !== 'roster') {
            [$rows,$excluded] = attendance_confirmation_timetable_rows($input,
                attendance_confirmation_plan($pdo,(int)$class,$from,$until,true),$from,$until,$documented);
            attendance_confirm_timetable($pdo,(int)$class,$year,$label,$from,$until,$evidence,
                attendance_confirmation_audit_reason($reason,$excluded),$actor,$rows);
        }
        if ($kind !== 'timetable') {
            [$rows,$excluded] = attendance_confirmation_roster_rows($input,
                attendance_confirmation_people($pdo,(int)$class,$lockedYear['starts_on'],$from,$until,true),$from,$until,$documented,$reason);
            attendance_confirm_roster($pdo,(int)$class,$year,$from,$until,$evidence,
                attendance_confirmation_audit_reason($reason,$excluded,$input['empty'] ?? false),$actor,$rows);
        }
    }
}

function attendance_confirm_timetable(PDO $pdo, int $class, int $year, string $label, string $from, string $until, string $evidence, string $reason, int $actor, array $rows): void
{
    $q = $pdo->prepare('SELECT id FROM attendance_timetable_ranges WHERE class_id=? AND valid_from<? AND valid_until>? LIMIT 1 FOR UPDATE');
    $q->execute([$class,$until,$from]);
    if ($q->fetchColumn()) throw new AttendanceHistoryError('بازهٔ برنامه با تأیید قبلی هم‌پوشانی دارد.');
    $q = $pdo->prepare('INSERT INTO attendance_timetable_ranges(class_id,academic_year_id,class_label,valid_from,valid_until,evidence_ref,change_reason,confirmed_by)
        VALUES(?,?,?,?,?,?,?,?)');
    $q->execute([$class,$year,$label,$from,$until,$evidence,$reason,$actor]);
    $range = (int)$pdo->lastInsertId();
    $assignment = $pdo->prepare("SELECT a.subject_id,s.title,a.teacher_user_id
        FROM teaching_assignments a JOIN subjects s ON s.id=a.subject_id JOIN users u ON u.id=a.teacher_user_id AND u.role='teacher'
        WHERE a.id=? AND a.class_id=? FOR UPDATE");
    $teacher = $pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' FOR UPDATE");
    $source = $pdo->prepare('SELECT id FROM teaching_schedule WHERE assignment_id=? AND weekday=? AND shift=? AND period_no=? FOR UPDATE');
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

function attendance_confirm_roster(PDO $pdo, int $class, int $year, string $from, string $until, string $evidence, string $reason, int $actor, array $rows): void
{
    $q = $pdo->prepare('SELECT id FROM attendance_roster_ranges WHERE class_id=? AND valid_from<? AND valid_until>? LIMIT 1 FOR UPDATE');
    $q->execute([$class,$until,$from]);
    if ($q->fetchColumn()) throw new AttendanceHistoryError('بازهٔ فهرست با تأیید قبلی هم‌پوشانی دارد.');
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

/** The preview and the locked write use the same set of proposed lessons and pupils. */
function attendance_confirmation_plan(PDO $pdo, int $class, string $from, string $until, bool $lock = false): array
{
    $q = $pdo->prepare("SELECT t.weekday,t.shift,t.period_no,a.id,a.co_teacher_user_id,s.title,
            CONCAT_WS(' ',u.first_name,u.last_name) teacher,CONCAT_WS(' ',co.first_name,co.last_name) co_teacher
        FROM teaching_schedule t JOIN teaching_assignments a ON a.id=t.assignment_id
        JOIN subjects s ON s.id=a.subject_id JOIN users u ON u.id=a.teacher_user_id
        LEFT JOIN users co ON co.id=a.co_teacher_user_id
        WHERE a.class_id=? AND a.active=1 AND t.active=1 ORDER BY t.weekday,t.shift,t.period_no,a.id"
        .($lock ? ' FOR UPDATE' : ''));
    $q->execute([$class]);
    return array_values(array_filter($q->fetchAll(),static fn(array $slot): bool =>
        attendance_confirmation_has_day((int)$slot['weekday'],$from,$until)));
}

function attendance_confirmation_has_day(int $day, string $from, string $until): bool
{
    $offset = ($day-attendance_history_day($from)+7)%7;
    return (new DateTimeImmutable($from))->modify("+$offset days")->format('Y-m-d') < $until;
}

function attendance_confirmation_people(PDO $pdo, int $class, string $yearStart, string $from, string $until, bool $lock = false): array
{
    // Lock the class/date range in the evidence index and current pupil rows separately.
    $suffix = $lock ? ' FOR UPDATE' : '';
    $q = $pdo->prepare('SELECT s.id,s.first_name,s.last_name,s.student_code,h.valid_from,h.valid_until
        FROM student_class_history h FORCE INDEX (idx_class_history_dates) JOIN students s ON s.id=h.student_id
        WHERE h.class_id=? AND h.valid_from<? AND (h.valid_until IS NULL OR h.valid_until>?)'.$suffix);
    $q->execute([$class,attendance_history_year_end($yearStart),$yearStart]);
    $history = $q->fetchAll();
    $known = array_column($history,null,'id');
    $dated = array_filter($history,static fn(array $p): bool =>
        $p['valid_from']<$until && ($p['valid_until']===null || $p['valid_until']>$from));
    $datedInRange = array_column($dated,null,'id');
    $q = $pdo->prepare('SELECT id,first_name,last_name,student_code,NULL valid_from,NULL valid_until
        FROM students WHERE class_id=?'.$suffix);
    $q->execute([$class]);
    $current = array_diff_key(array_column($q->fetchAll(),null,'id'),$datedInRange);
    foreach ($current as $id=>&$person) $person['dated_outside_range'] = isset($known[$id]);
    unset($person);
    $people = array_merge($dated,array_values($current));
    usort($people,static fn(array $a,array $b) =>
        [$a['last_name'],$a['first_name'],$a['id'],$a['valid_from']] <=> [$b['last_name'],$b['first_name'],$b['id'],$b['valid_from']]);
    return $people;
}

function attendance_confirmation_id(mixed $value): bool
{
    return is_string($value) && ctype_digit($value) && (int)$value>0 && (string)(int)$value===$value;
}

function attendance_confirmation_form(array $selected, mixed $raw, string $kind, string $source, string $ref, string $reason): array
{
    $sources = ['review'=>'بازبینی مدیر بر پایهٔ سوابق سامانه','school'=>'مدارک مدرسه','register'=>'دفتر کلاس'];
    $reasons = ['activation'=>'فعال‌سازی ثبت گذشته','change'=>'تغییر برنامه یا فهرست','missing'=>'تکمیل سوابق بررسی‌شده'];
    if (!$selected || !is_string($raw) || strlen($raw)>500000 || !isset($sources[$source],$reasons[$reason])
        || ($source!=='review' && $ref==='') || !in_array($kind,['both','timetable','roster'],true)) {
        throw new AttendanceHistoryError('منبع، دلیل و ردیف‌های بررسی‌شده را کامل کنید. از فرم پیش‌نمایش استفاده کنید.');
    }
    $draft = json_decode($raw,true,32);
    if (!is_array($draft) || array_diff_key($selected,$draft) || array_diff_key($draft,$selected)) {
        throw new AttendanceHistoryError('کلاس‌های فرم با پیش‌نمایش یکسان نیستند. دوباره پیش‌نمایش بگیرید.');
    }
    foreach ($draft as $data) {
        if (!is_array($data) || !is_bool($data['empty'] ?? false)) {
            throw new AttendanceHistoryError('ردیف‌های برنامه یا فهرست معتبر نیستند.');
        }
        foreach (['plan'=>36,'members'=>2500,'excluded_plan'=>36,'excluded_members'=>2500] as $key=>$limit) {
            $rows = $data[$key] ?? [];
            if (!is_array($rows) || !array_is_list($rows) || count($rows)>$limit) {
                throw new AttendanceHistoryError('تعداد یا ساختار ردیف‌های برنامه یا فهرست معتبر نیست.');
            }
        }
        if (!empty($data['empty']) && !empty($data['members'])) {
            throw new AttendanceHistoryError('فهرست خالی و عضویت در همان فرم با هم سازگار نیستند.');
        }
        if (($kind==='roster' && (!empty($data['plan']) || !empty($data['excluded_plan'])))
            || ($kind==='timetable' && (!empty($data['members']) || !empty($data['excluded_members']) || !empty($data['empty'])))) {
            throw new AttendanceHistoryError('ردیف‌ها با دامنهٔ تأیید انتخاب‌شده سازگار نیستند.');
        }
    }
    $evidence = $sources[$source].($ref!=='' ? ' · '.$ref : '');
    if (mb_strlen($evidence)>250) throw new AttendanceHistoryError('عنوان مدرک کوتاه‌تر وارد کنید.');
    return [$draft,$evidence,$reasons[$reason]];
}

function attendance_confirmation_bell(array $row): string
{
    $day = $row['day'] ?? null;
    $shift = $row['shift'] ?? null;
    $period = $row['period'] ?? null;
    if (!is_string($day) || !isset(school_week_days()[$day]) || !is_string($shift)
        || !is_string($period) || !isset(school_shifts()[$shift]['periods'][$period])) {
        throw new AttendanceHistoryError('روز، شیفت و زنگ هر ردیف برنامه را کامل کنید.');
    }
    return "$day/$shift/$period";
}

function attendance_confirmation_timetable_rows(array $input, array $proposed, string $from, string $until, bool $documented): array
{
    $expected = [];
    foreach ($proposed as $slot) {
        $key = $slot['weekday'].'/'.$slot['shift'].'/'.$slot['period_no'];
        $expected[$key][] = [(int)$slot['id'],$slot['co_teacher_user_id']===null ? null : (int)$slot['co_teacher_user_id']];
    }
    $confirmed = $excluded = [];
    foreach ($input['plan'] ?? [] as $row) {
        if (!is_array($row)) throw new AttendanceHistoryError('ردیف برنامه معتبر نیست.');
        $key = attendance_confirmation_bell($row);
        $id = $row['assignment'] ?? null;
        $co = $row['co'] ?? null;
        if (!attendance_confirmation_id($id) || ($co!=='' && !attendance_confirmation_id($co))
            || isset($confirmed[$key]) || !attendance_confirmation_has_day((int)$row['day'],$from,$until)) {
            throw new AttendanceHistoryError('درس، هم‌دبیر یا زنگ تکراری یا خارج از بازه است.');
        }
        $co = $co==='' ? null : (int)$co;
        if (!$documented && ($expected[$key] ?? [])!==[[(int)$id,$co]]) {
            throw new AttendanceHistoryError('برای تغییر زنگ، مرجع مدرک مدرسه یا دفتر کلاس لازم است.');
        }
        $confirmed[$key] = [(int)$id,(int)$row['day'],$row['shift'],(int)$row['period'],$co];
    }
    foreach ($input['excluded_plan'] ?? [] as $row) {
        if (!is_array($row)) throw new AttendanceHistoryError('ردیف برنامه معتبر نیست.');
        $key = attendance_confirmation_bell($row);
        $id = $row['assignment'] ?? null;
        $co = $row['co'] ?? null;
        if (!$documented || !attendance_confirmation_id($id) || ($co!=='' && !attendance_confirmation_id($co))
            || ($expected[$key] ?? [])!==[[(int)$id,$co==='' ? null : (int)$co]]
            || isset($excluded[$key]) || isset($confirmed[$key])) {
            throw new AttendanceHistoryError('کنارگذاری زنگ به مرجع مدرک و زنگ پیشنهادی بدون تداخل نیاز دارد.');
        }
        $excluded[$key] = true;
    }
    if (array_diff_key($expected,$confirmed,$excluded)) {
        throw new AttendanceHistoryError('برنامه کامل نیست. هر زنگ پیشنهادی را تأیید، جایگزین یا با مدرک کنارگذاری کنید.');
    }
    if (!$confirmed && !$excluded) throw new AttendanceHistoryError('حداقل یک زنگ بررسی‌شده لازم است.');
    return [array_values($confirmed),array_keys($excluded)];
}

/** Check coverage of a half-open interval using sorted, possibly adjacent intervals. */
function attendance_confirmation_covers(array $intervals, string $from, string $until): bool
{
    foreach ($intervals as [$begin,$end]) {
        if ($begin>$from) break;
        $from = max($from,$end);
        if ($from >= $until) return true;
    }
    return false;
}

function attendance_confirmation_roster_rows(array $input, array $people, string $from, string $until, bool $documented, string $reason): array
{
    $expected = $dated = [];
    foreach ($people as $person) {
        if ($person['dated_outside_range'] ?? false) continue;
        $interval = [max($from,$person['valid_from'] ?? $from),min($until,$person['valid_until'] ?? $until)];
        $expected[$person['id']][] = $interval;
        if ($person['valid_from']!==null) $dated[$person['id']][] = $interval;
    }
    foreach ($expected as &$intervals) sort($intervals);
    unset($intervals);
    foreach ($dated as &$intervals) sort($intervals);
    unset($intervals);
    $confirmed = $excluded = $resolved = [];
    $empty = $input['empty'] ?? false;
    if (empty($input['members']) && (!$empty || !$documented)) {
        throw new AttendanceHistoryError('فهرست خالی به تأیید صریح و مرجع مدرک نیاز دارد.');
    }
    foreach (['members','excluded_members'] as $type) {
        foreach ($input[$type] ?? [] as $row) {
            if (!is_array($row)) throw new AttendanceHistoryError('ردیف فهرست معتبر نیست.');
            $id = $row['student'] ?? null;
            $begin = attendance_history_date($row['start'] ?? null);
            $last = attendance_history_date($row['end'] ?? null);
            if (!attendance_confirmation_id($id) || !$begin || !$last || $begin<$from || $last>=$until || $last<$begin) {
                throw new AttendanceHistoryError('هنرجو و ابتدا و انتهای هر بازهٔ عضویت را در محدودهٔ انتخابی وارد کنید.');
            }
            $end = (new DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d');
            if ($type==='excluded_members') {
                if (!$documented || !attendance_confirmation_covers($expected[$id] ?? [],$begin,$end)) {
                    throw new AttendanceHistoryError('کنارگذاری هنرجو به مرجع مدرک و بازهٔ پیشنهادی مرتبط نیاز دارد.');
                }
                $excluded[] = [(int)$id,$begin,$end];
            } else {
                if (!$documented && !attendance_confirmation_covers($dated[$id] ?? [],$begin,$end)) {
                    throw new AttendanceHistoryError('برای عضویت بدون سابقهٔ تاریخ‌دار یا با تاریخ متفاوت، مرجع مدرک را وارد کنید.');
                }
                $confirmed[] = [(int)$id,$begin,$end,$reason];
            }
            $resolved[$id][] = [$begin,$end];
        }
    }
    foreach ($resolved as &$intervals) {
        sort($intervals);
        $previousEnd = $from;
        foreach ($intervals as [$begin,$end]) {
            if ($begin<$previousEnd) throw new AttendanceHistoryError('بازه‌های عضویت یا کنارگذاری یک هنرجو هم‌پوشانی دارند.');
            $previousEnd = $end;
        }
    }
    unset($intervals);
    foreach ($expected as $id=>$intervals) {
        foreach ($intervals as [$begin,$end]) {
            if (!attendance_confirmation_covers($resolved[$id] ?? [],$begin,$end)) {
                throw new AttendanceHistoryError('فهرست کامل نیست. عضویت یا کنارگذاری مستند همهٔ هنرجویان و بازه‌های پیشنهادی را مشخص کنید.');
            }
        }
    }
    return [$confirmed,$excluded];
}

function attendance_confirmation_audit_reason(string $reason, array $excluded, bool $empty = false): string
{
    if ($empty) $reason .= ' · فهرست خالی تأیید شد';
    if (!$excluded) return $reason;
    sort($excluded);
    // Keep an immutable receipt; the referenced school record holds the individual decisions.
    return $reason.' · کنارگذاری مستند: '.count($excluded).' · SHA-256 '.hash('sha256',json_encode($excluded,JSON_THROW_ON_ERROR));
}
