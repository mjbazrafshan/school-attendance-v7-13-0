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

function attendance_confirm_ranges(PDO $pdo, array $classes, string $from, string $last, string $kind, string $evidence,
    string $reason, int $actor, bool $documented, string $secret, array $extensionKeys, bool $extensionReviewed): int
{
    [$year,$until] = attendance_confirmation_dates($pdo,$from,$last);
    ksort($classes,SORT_NUMERIC);
    // Bulk approval serializes across classes in the same year, including shared teachers and pupils.
    $q = $pdo->prepare('SELECT id,starts_on FROM academic_years WHERE id=? AND is_current=1 FOR UPDATE');
    $q->execute([$year]);
    $lockedYear = $q->fetch() ?: null;
    if (!attendance_history_in_year($lockedYear,$from) || !attendance_history_in_year($lockedYear,$last)) {
        throw new AttendanceHistoryError('سال جاری تغییر کرده است.');
    }
    $classLabel = $pdo->prepare('SELECT c.name class_name,c.code class_code,g.name grade_name,m.title major_title
        FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id WHERE c.id=?');
    $written = 0;
    $kinds = $kind==='both' ? ['timetable','roster'] : [$kind];
    foreach ($classes as $class=>$input) {
        attendance_lock_class($pdo,$class,$year);
        $classLabel->execute([$class]);
        $label = school_class_label($classLabel->fetch());
        foreach ($kinds as $part) {
            $coverage = null;
            try {
                $coverage = attendance_confirmation_coverage($pdo,$class,$part,$from,$until,true);
                if ($coverage['overlap']) throw new AttendanceHistoryError('بازه‌های تأییدشدهٔ این بخش با یکدیگر هم‌پوشانی دارند.');
                if ($part==='timetable') {
                    [$rows,$excluded] = attendance_confirmation_timetable_rows($input,
                        attendance_confirmation_plan($pdo,$class,$from,$until,true),$from,$until,$documented);
                    $identity = attendance_confirmation_timetable_identity($pdo,$class,$rows);
                } else {
                    [$rows,$excluded] = attendance_confirmation_roster_rows($input,
                        attendance_confirmation_people($pdo,$class,$lockedYear['starts_on'],$from,$until,true),$from,$until,$documented,$reason);
                    $identity = $rows;
                }
                attendance_confirmation_assert_equivalent($part,$coverage,$from,$until,$identity,$excluded);
                if ($coverage['ranges'] && $coverage['gaps']) {
                    $key = $extensionKeys[$class][$part] ?? null;
                    if (!$extensionReviewed || !is_string($key)
                        || !hash_equals(attendance_confirmation_extension_key($class,$part,$from,$until,$coverage,$secret),$key)) {
                        throw new AttendanceHistoryError('برای تمدید، بازه‌های جدید را دوباره پیش‌نمایش بگیرید و بررسی آن‌ها را تأیید کنید.');
                    }
                }
                $emptyGaps = [];
                if ($part==='roster') {
                    foreach ($input['empty_gaps'] ?? [] as $span) {
                        if (!is_string($span) || isset($emptyGaps[$span]) || !$documented) {
                            throw new AttendanceHistoryError('هر فهرست خالی به تأیید جداگانه و مرجع مدرک نیاز دارد.');
                        }
                        $emptyGaps[$span] = true;
                    }
                    // An exact replay of a previously acknowledged extension is a no-op.
                    foreach ($coverage['ranges'] as $range) {
                        if (!$range['rows'] && $range['valid_from']>=$from && $range['valid_until']<=$until) {
                            unset($emptyGaps[$range['valid_from'].'/'.$range['valid_until']]);
                        }
                    }
                }
                foreach ($coverage['gaps'] as [$begin,$end]) {
                    $sliced = attendance_confirmation_slice($part,$rows,$begin,$end);
                    $decisions = attendance_confirmation_exclusions($part,$excluded,$begin,$end);
                    $emptyConfirmed = false;
                    if ($part==='roster') {
                        $span = $begin.'/'.$end;
                        $emptyConfirmed = !$coverage['ranges'] ? !empty($input['empty']) : isset($emptyGaps[$span]);
                        if ((!$sliced && (!$emptyConfirmed || !$documented)) || ($sliced && $emptyConfirmed)) {
                            throw new AttendanceHistoryError(attendance_confirmation_span($begin,$end).
                                ' · فهرست خالی به تأیید صریح همان بازه، مرجع مدرک و نبود عضویت نیاز دارد.');
                        }
                        if ($coverage['ranges']) unset($emptyGaps[$span]);
                        $decisions = attendance_confirmation_membership_union($decisions);
                    }
                    $audit = attendance_confirmation_audit_reason($reason,$decisions,$emptyConfirmed);
                    if ($part==='timetable') attendance_confirm_timetable($pdo,$class,$year,$label,$begin,$end,$evidence,$audit,$actor,$sliced);
                    else attendance_confirm_roster($pdo,$class,$year,$begin,$end,$evidence,$audit,$actor,$sliced);
                    $written++;
                }
                if ($emptyGaps) throw new AttendanceHistoryError('بازهٔ فهرست خالی با پیش‌نمایش یکسان نیست.');
            } catch (AttendanceHistoryError $error) {
                if (isset($coverage) && $coverage['ranges']) {
                    throw new AttendanceHistoryError($label.'، '.($part==='timetable' ? 'برنامه' : 'فهرست').' · '.$error->getMessage());
                }
                throw $error;
            }
        }
        // Independent timetable approval cannot make a suspect previous roster writable.
        $previousEnd = $from;
        foreach (attendance_roster_review($pdo,$class,$from,$until,true) as $range) {
            if (max($from,$range['valid_from'])<$previousEnd || attendance_roster_issues_in($range,$from,$until)) {
                throw new AttendanceHistoryError($label.' · نیازمند بررسی فهرست. پیش از فعال‌سازی، شواهد عضویت و کنارگذاری را در بازه‌های فعال بررسی کنید.');
            }
            $previousEnd = $range['valid_until'];
        }
    }
    return $written;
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
                MOD(z.weekday+7-MOD(WEEKDAY(GREATEST(r.valid_from,?))+2,7),7) DAY)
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
    $q = $pdo->prepare("SELECT t.weekday,t.shift,t.period_no,a.id,a.co_teacher_user_id,a.teacher_user_id,a.subject_id,s.title,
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
        foreach (['plan'=>36,'members'=>2500,'excluded_plan'=>36,'excluded_members'=>2500,'empty_gaps'=>366] as $key=>$limit) {
            $rows = $data[$key] ?? [];
            if (!is_array($rows) || !array_is_list($rows) || count($rows)>$limit) {
                throw new AttendanceHistoryError('تعداد یا ساختار ردیف‌های برنامه یا فهرست معتبر نیست.');
            }
        }
        if (!empty($data['empty']) && (!empty($data['members']) || !empty($data['empty_gaps']))) {
            throw new AttendanceHistoryError('فهرست خالی و عضویت در همان فرم با هم سازگار نیستند.');
        }
        if (($kind==='roster' && (!empty($data['plan']) || !empty($data['excluded_plan'])))
            || ($kind==='timetable' && (!empty($data['members']) || !empty($data['excluded_members']) || !empty($data['empty_gaps']) || !empty($data['empty'])))) {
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
        throw new AttendanceHistoryError('برنامه کامل نیست. هر زنگ پیشنهادی را تأیید، جایگزین یا با مدرک کنارگذاری کنید. انتخاب یک درس، مجوز ثبت جداگانه ایجاد نمی‌کند.');
    }
    if (!$confirmed && !$excluded) throw new AttendanceHistoryError('حداقل یک زنگ بررسی‌شده لازم است.');
    return [array_values($confirmed),array_keys($excluded)];
}

function attendance_confirmation_roster_rows(array $input, array $people, string $from, string $until, bool $documented, string $reason): array
{
    [$expected,$dated] = attendance_roster_expectations($people,$from,$until);
    $confirmed = $excluded = $resolved = [];
    $empty = !empty($input['empty']) || !empty($input['empty_gaps']);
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
    // Keep an immutable receipt; the referenced school record holds the individual decisions.
    return $reason.' · کنارگذاری مستند: '.count($excluded).' · SHA-256 '.attendance_confirmation_exclusion_digest($excluded);
}

/** Stored date-effective evidence, with separate timetable and roster coverage. */
function attendance_confirmation_coverage(PDO $pdo, int $class, string $kind, string $from, string $until, bool $lock = false): array
{
    $timetable = $kind==='timetable';
    if ($timetable) {
        $suffix = $lock ? ' FOR UPDATE' : '';
        $q = $pdo->prepare('SELECT id,valid_from,valid_until,change_reason FROM attendance_timetable_ranges
            WHERE class_id=? AND valid_from<? AND valid_until>? ORDER BY valid_from,id'.$suffix);
        $q->execute([$class,$until,$from]);
        $ranges = $q->fetchAll();
        $children = $pdo->prepare('SELECT assignment_id,weekday,shift,period_no,co_teacher_id,subject_id,teacher_id
            FROM attendance_timetable_slots WHERE range_id=?'.$suffix);
    } else {
        $ranges = attendance_roster_review($pdo,$class,$from,$until,$lock);
    }
    $sessions = $lock ? null : $pdo->prepare($timetable
        ? 'SELECT COUNT(*) FROM attendance_sessions s JOIN attendance_timetable_slots z ON z.id=s.confirmed_slot_id WHERE z.range_id=?'
        : 'SELECT COUNT(*) FROM attendance_sessions WHERE lesson_class_id=? AND session_date>=? AND session_date<?');
    $cursor = $from;
    $previous = null;
    $gaps = [];
    $overlap = false;
    foreach ($ranges as &$range) {
        if ($timetable) {
            $children->execute([$range['id']]);
            $range['rows'] = array_map(static fn(array $r): array => [(int)$r[0],(int)$r[1],$r[2],(int)$r[3],
                $r[4]===null ? null : (int)$r[4],(int)$r[5],(int)$r[6]],$children->fetchAll(PDO::FETCH_NUM));
        }
        if ($sessions) {
            $sessions->execute($timetable ? [$range['id']] : [$class,$range['valid_from'],$range['valid_until']]);
            $range['sessions'] = (int)$sessions->fetchColumn();
        }
        $begin = max($from,$range['valid_from']);
        $end = min($until,$range['valid_until']);
        if ($previous!==null && $begin<$previous) $overlap = true;
        if ($begin>$cursor) $gaps[] = [$cursor,$begin];
        $cursor = max($cursor,$end);
        $previous = $cursor;
    }
    unset($range);
    if ($cursor<$until) $gaps[] = [$cursor,$until];
    return ['ranges'=>$ranges,'gaps'=>$gaps,'overlap'=>$overlap];
}

function attendance_confirmation_span(string $begin, string $end): string
{
    $last = (new DateTimeImmutable($end))->modify('-1 day')->format('Y-m-d');
    return jalali_date_display($begin).' تا '.jalali_date_display($last);
}

function attendance_confirmation_extension_key(int $class, string $kind, string $from, string $until, array $coverage, string $secret): string
{
    $bounds = array_map(static fn(array $r): array=>[(int)$r['id'],$r['valid_from'],$r['valid_until']],$coverage['ranges']);
    return hash_hmac('sha256',json_encode([$class,$kind,$from,$until,$bounds,$coverage['gaps']],JSON_THROW_ON_ERROR),$secret);
}

/** Clip child evidence to a half-open date interval, merging adjacent membership rows. */
function attendance_confirmation_slice(string $kind, array $rows, string $from, string $until): array
{
    $result = [];
    foreach ($rows as $row) {
        if ($kind==='timetable') {
            if (attendance_confirmation_has_day($row[1],$from,$until)) $result[] = $row;
        } elseif ($row[1]<$until && $row[2]>$from) {
            $row[1] = max($from,$row[1]);
            $row[2] = min($until,$row[2]);
            $result[] = $row;
        }
    }
    return $result;
}

function attendance_confirmation_exclusions(string $kind, array $excluded, string $from, string $until): array
{
    if ($kind==='roster') return attendance_confirmation_slice($kind,$excluded,$from,$until);
    return array_values(array_filter($excluded,static fn(string $bell): bool =>
        attendance_confirmation_has_day((int)explode('/',$bell,2)[0],$from,$until)));
}

function attendance_confirmation_timetable_identity(PDO $pdo, int $class, array $rows): array
{
    $q = $pdo->prepare('SELECT subject_id,teacher_user_id FROM teaching_assignments WHERE id=? AND class_id=? FOR UPDATE');
    foreach ($rows as &$row) {
        $q->execute([$row[0],$class]);
        $assignment = $q->fetch(PDO::FETCH_NUM);
        if (!$assignment) throw new AttendanceHistoryError('تخصیص درس برای این کلاس معتبر نیست.');
        $row[] = (int)$assignment[0];
        $row[] = (int)$assignment[1];
    }
    return $rows;
}

function attendance_confirmation_assert_equivalent(string $kind, array $coverage, string $from, string $until, array $rows, array $excluded): void
{
    foreach ($coverage['ranges'] as $range) {
        $begin = max($from,$range['valid_from']);
        $end = min($until,$range['valid_until']);
        $recorded = attendance_confirmation_slice($kind,$range['rows'],$begin,$end);
        $submitted = attendance_confirmation_slice($kind,$rows,$begin,$end);
        if ($kind==='roster') {
            $recorded = attendance_confirmation_membership_union($recorded);
            $submitted = attendance_confirmation_membership_union($submitted);
        }
        sort($recorded);
        sort($submitted);
        $label = $kind==='timetable' ? 'برنامه' : 'فهرست';
        $span = attendance_confirmation_span($begin,$end);
        if ($recorded!==$submitted) {
            $left = array_map('serialize',$recorded);
            $right = array_map('serialize',$submitted);
            $changed = array_merge(array_intersect_key($recorded,array_diff($left,$right)),
                array_intersect_key($submitted,array_diff($right,$left)));
            if ($kind==='timetable') {
                $bells = array_unique(array_map(static fn(array $r): string=>school_slot_label($r[1],$r[2],$r[3]),$changed));
                $details = implode('، ',array_slice($bells,0,3));
            } else {
                $details = count(array_unique(array_column($changed,0))).' هنرجو با عضویت متفاوت';
            }
            throw new AttendanceHistoryError("$label ثبت‌شده در $span با ردیف‌های درخواست تفاوت دارد ($details). بازهٔ قبلی برای بررسی تعارض حفظ شد.");
        }
        $decisions = attendance_confirmation_exclusions($kind,$excluded,$begin,$end);
        $receipt = attendance_confirmation_receipt($range);
        $entireRange = $begin===$range['valid_from'] && $end===$range['valid_until'];
        $matches = $receipt===attendance_confirmation_exclusion_digest($decisions)
            || ($kind==='roster' && $receipt===attendance_confirmation_exclusion_digest(attendance_confirmation_membership_union($decisions)));
        if (($decisions && (!$entireRange || !$matches))
            || ($entireRange && !$decisions && $receipt!==null)) {
            throw new AttendanceHistoryError("رسید کنارگذاریِ $label ثبت‌شده در $span با تصمیم‌های این درخواست قابل تطبیق نیست.");
        }
    }
}

/** Current evidence can signal a prior omission but cannot prove a historical correction. */
function attendance_confirmation_review_flags(string $kind, array $range, array $proposed, string $from, string $until): int
{
    $from = max($from,$range['valid_from']);
    $until = min($until,$range['valid_until']);
    $stored = attendance_confirmation_slice($kind,$range['rows'],$from,$until);
    if ($kind==='timetable') {
        $bells = [];
        foreach ($stored as [$assignment,$day,$shift,$period,$co,$subject,$teacher]) {
            $bells["$day/$shift/$period"] = [$assignment,$co,$subject,$teacher];
        }
        $flags = [];
        foreach ($proposed as $slot) {
            $key = $slot['weekday'].'/'.$slot['shift'].'/'.$slot['period_no'];
            $co = $slot['co_teacher_user_id']===null ? null : (int)$slot['co_teacher_user_id'];
            if (attendance_confirmation_has_day((int)$slot['weekday'],$from,$until) && ($bells[$key] ?? null)!==[(int)$slot['id'],$co,(int)$slot['subject_id'],(int)$slot['teacher_user_id']]) {
                $flags[$key] = true;
            }
        }
        return count($flags);
    }
    return count(array_unique(array_column(attendance_roster_issues_in($range,$from,$until),0)));
}

function attendance_confirmation_status(array $parts, string $from, string $until): string
{
    $plan = $parts['timetable'];
    $roster = $parts['roster'];
    $ranges = array_merge($plan['ranges'],$roster['ranges']);
    if ($plan['overlap'] || $roster['overlap']) return 'نیازمند بررسی تعارض';
    if (array_sum(array_column($roster['ranges'],'flags'))>0) return 'نیازمند بررسی فهرست';
    if (array_sum(array_column($plan['ranges'],'flags'))>0) return 'نیازمند بررسی تعارض';
    if (!$ranges) return 'فعال نشده';
    if (!$plan['gaps'] && !$roster['gaps']) return 'فعال شده';
    $gaps = array_merge($plan['gaps'],$roster['gaps']);
    foreach ($gaps as [$begin,$end]) {
        if ($begin!==$from && $end!==$until) return 'بخشی از بازه فعال شده';
    }
    return $plan['ranges'] && $roster['ranges'] ? 'نیازمند تمدید' : 'بخشی از بازه فعال شده';
}
