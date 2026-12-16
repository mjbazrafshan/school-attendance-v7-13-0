<?php
declare(strict_types=1);

require_once __DIR__.'/schedule_helpers.php';

final class AttendanceHistoryError extends RuntimeException {}

function attendance_history_date(mixed $value): ?string
{
    return is_string($value) && strlen($value) <= 32 ? ui_date_to_gregorian(trim($value)) : null;
}

function attendance_history_day(string $date): int
{
    return ((int)(new DateTimeImmutable($date))->format('w') + 1) % 7;
}

function attendance_history_year(PDO $pdo): ?array
{
    $rows = $pdo->query('SELECT id,name,starts_on FROM academic_years WHERE is_current=1 LIMIT 2')->fetchAll();
    return count($rows) === 1 ? $rows[0] : null;
}

function attendance_history_year_end(string $start): string
{
    [$y,$m,$d] = array_map('intval',explode('-',$start));
    [$jy] = gregorian_to_jalali($y,$m,$d);
    return sprintf('%04d-%02d-%02d', ...jalali_to_gregorian($jy+1,7,1));
}

function attendance_history_in_year(?array $year, string $date): bool
{
    return $year && $year['starts_on'] && $date >= $year['starts_on'] && $date <= date('Y-m-d')
        && $date < attendance_history_year_end($year['starts_on']);
}

/** All session writers take the same class lock before looking for a physical lesson. */
function attendance_lock_class(PDO $pdo, int $class, int $year, bool $current = true): void
{
    $q = $pdo->prepare('SELECT is_current FROM academic_years WHERE id=? LOCK IN SHARE MODE');
    $q->execute([$year]);
    $active = $q->fetchColumn();
    $q = $pdo->prepare('SELECT id FROM school_classes WHERE id=? AND academic_year_id=? FOR UPDATE');
    $q->execute([$class,$year]);
    if ($active === false || ($current && (int)$active !== 1) || !$q->fetchColumn()) {
        throw new AttendanceHistoryError('سال یا کلاس تغییر کرده است. صفحه را تازه‌سازی کنید.');
    }
}

/** Resolve older unkeyed rows before insertion. An unidentified row blocks the bell until reviewed. */
function attendance_bell_session(PDO $pdo, array $slot, string $date, ?int $explicit = null, bool $lock = false): ?array
{
    $q = $pdo->prepare('SELECT s.id,s.assignment_id,s.session_no,s.schedule_id,s.confirmed_slot_id,s.lesson_class_id,
            s.lesson_shift,COALESCE(s.lesson_shift,ts.shift) known_shift,COALESCE(r.revision,0) revision
        FROM attendance_sessions s JOIN teaching_assignments a ON a.id=s.assignment_id
        LEFT JOIN teaching_schedule ts ON ts.id=s.schedule_id AND ts.assignment_id=s.assignment_id AND ts.period_no=s.session_no
        LEFT JOIN attendance_session_revisions r ON r.session_id=s.id
        WHERE s.session_date=? AND ((a.class_id=? AND s.session_no=?) OR s.schedule_id=? OR s.confirmed_slot_id=?)
        ORDER BY s.id'.($lock ? ' FOR UPDATE' : ''));
    $q->execute([$date,$slot['class_id'],$slot['period_no'],$slot['schedule_id'] ?? null,$slot['confirmed_id'] ?? null]);
    return attendance_match_bell($q,$slot,$explicit);
}

/** Shared identity check for single-session reads and class-window reads. */
function attendance_match_bell(iterable $rows,array $slot,?int $explicit=null): ?array
{
    $match = null;
    foreach ($rows as $row) {
        $sameOrigin = ($row['schedule_id'] !== null && (int)$row['schedule_id'] === (int)($slot['schedule_id'] ?? 0))
            || ($row['confirmed_slot_id'] !== null && (int)$row['confirmed_slot_id'] === (int)($slot['confirmed_id'] ?? 0));
        if (!$sameOrigin && $row['known_shift'] !== null && $row['known_shift'] !== $slot['shift']) continue;
        if ($match || (int)$row['assignment_id'] !== (int)$slot['assignment_id']
            || (int)$row['session_no'] !== (int)$slot['period_no']
            || ($row['lesson_class_id'] !== null && (int)$row['lesson_class_id'] !== (int)$slot['class_id'])
            || ($row['confirmed_slot_id'] !== null && !empty($slot['confirmed_id'])
                && (int)$row['confirmed_slot_id'] !== (int)$slot['confirmed_id'])
            || ($row['known_shift'] !== $slot['shift'] && !($row['known_shift'] === null && (int)$row['id'] === $explicit))) {
            throw new AttendanceHistoryError('برای این تاریخ و زنگ سابقهٔ متعارض یا قدیمی وجود دارد. مدیر باید هویت جلسه را بررسی کند.');
        }
        $match = $row;
    }
    return $match;
}

function attendance_bind_bell(PDO $pdo, array $slot, string $date, int $actor, ?int $explicit = null): int
{
    $match = attendance_bell_session($pdo,$slot,$date,$explicit,true);
    $confirmed = $slot['confirmed_id'] ?? null;
    if ($match) {
        $id = (int)$match['id'];
        $pdo->prepare('UPDATE attendance_sessions SET lesson_class_id=?,lesson_shift=? WHERE id=? AND lesson_class_id IS NULL')
            ->execute([$slot['class_id'],$slot['shift'],$id]);
        if ($confirmed !== null && $match['confirmed_slot_id'] === null) {
            $pdo->prepare('UPDATE attendance_sessions SET confirmed_slot_id=?,confirmed_slot_linked_by=?,
                confirmed_slot_linked_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$confirmed,$actor,$id]);
        }
        return $id;
    }
    if ($explicit !== null) throw new AttendanceHistoryError('جلسهٔ انتخاب‌شده دیگر قابل اتصال نیست.');
    $pdo->prepare('INSERT INTO attendance_sessions(assignment_id,session_date,session_no,schedule_id,created_by,
        lesson_class_id,lesson_shift,confirmed_slot_id,confirmed_slot_linked_by,confirmed_slot_linked_at)
        VALUES(?,?,?,?,?,?,?,?,?,IF(? IS NULL,NULL,CURRENT_TIMESTAMP))')
        ->execute([$slot['assignment_id'],$date,$slot['period_no'],$slot['schedule_id'] ?? null,$actor,
            $slot['class_id'],$slot['shift'],$confirmed,$confirmed === null ? null : $actor,$confirmed]);
    return (int)$pdo->lastInsertId();
}

function attendance_history_known_slot(PDO $pdo, int $slot, int $teacher, string $date): ?array
{
    $year = attendance_history_year($pdo);
    if (!attendance_history_in_year($year,$date)) return null;
    $q = $pdo->prepare("SELECT z.id confirmed_id,z.assignment_id,z.weekday,z.shift,z.period_no,
            r.class_id,r.academic_year_id year_id,r.class_label,z.subject_label subject_title,
            ay.name year_name,can.slot_id IS NOT NULL cancelled
        FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
        JOIN academic_years ay ON ay.id=r.academic_year_id
        JOIN users u ON u.id=? AND u.active=1 AND u.role='teacher'
        LEFT JOIN attendance_timetable_cancellations can ON can.slot_id=z.id AND can.lesson_date=?
        WHERE z.id=? AND r.academic_year_id=? AND r.valid_from<=? AND ?<r.valid_until
            AND z.weekday=? AND (z.teacher_id=u.id OR z.co_teacher_id=u.id)");
    $q->execute([$teacher,$date,$slot,$year['id'],$date,$date,attendance_history_day($date)]);
    return $q->fetch() ?: null;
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

function attendance_confirmation_membership_union(array $rows): array
{
    sort($rows);
    $result = [];
    foreach ($rows as [$student,$begin,$end]) {
        $last = array_key_last($result);
        if ($last!==null && $result[$last][0]===$student) {
            if ($begin<$result[$last][2]) throw new AttendanceHistoryError('عضویت‌های تأییدشدهٔ یک هنرجو هم‌پوشانی دارند.');
            if ($begin===$result[$last][2]) {
                $result[$last][2] = $end;
                continue;
            }
        }
        $result[] = [$student,$begin,$end];
    }
    return $result;
}

function attendance_confirmation_receipt(array $range): ?string
{
    return preg_match('/SHA-256 ([a-f0-9]{64})\z/',$range['change_reason'],$match) ? $match[1] : null;
}

function attendance_confirmation_exclusion_digest(array $excluded): string
{
    sort($excluded);
    return hash('sha256',json_encode($excluded,JSON_THROW_ON_ERROR));
}

/** Current pupils without dated evidence need a decision, not inferred membership. */
function attendance_roster_expectations(array $people, string $from, string $until): array
{
    $expected = $dated = [];
    foreach ($people as $person) {
        if ($person['dated_outside_range'] ?? false) continue;
        $interval = [max($from,$person['valid_from'] ?? $from),min($until,$person['valid_until'] ?? $until)];
        if ($interval[0] >= $interval[1]) continue;
        $expected[$person['id']][] = $interval;
        if ($person['valid_from']!==null) $dated[$person['id']][] = $interval;
    }
    foreach ($expected as &$intervals) sort($intervals);
    unset($intervals);
    foreach ($dated as &$intervals) sort($intervals);
    unset($intervals);
    return [$expected,$dated];
}

/** Reconstruct omitted intervals over the WHOLE original range before comparing its receipt. */
function attendance_roster_issues(array $range, array $people): array
{
    $from = $range['valid_from'];
    $until = $range['valid_until'];
    [$expected,$dated] = attendance_roster_expectations($people,$from,$until);
    $documented = preg_match('/^(مدارک مدرسه|دفتر کلاس) · \S/u',$range['evidence_ref'])===1;
    $receipt = attendance_confirmation_receipt($range);
    $stored = $issues = $missing = [];
    if (!$range['rows'] && (!$documented || !str_contains($range['change_reason'],'فهرست خالی تأیید شد'))) {
        $issues[] = [0,$from,$until,'تأیید مستند فهرست خالی یافت نشد'];
    }
    foreach ($range['rows'] as [$id,$begin,$end]) {
        if ($begin<$from || $end>$until || $begin>=$end) {
            $issues[] = [$id,$from,$until,'عضویت خارج از بازه'];
            continue;
        }
        if (!$documented && !attendance_confirmation_covers($dated[$id] ?? [],$begin,$end)) {
            $issues[] = [$id,$begin,$end,'عضویت بدون مدرک قابل تطبیق'];
        }
        $stored[$id][] = [$begin,$end];
    }
    foreach ($stored as $id=>&$intervals) {
        sort($intervals);
        $last = $from;
        foreach ($intervals as [$begin,$end]) {
            if ($begin<$last) $issues[] = [$id,$begin,min($end,$last),'عضویت تکراری'];
            $last = max($last,$end);
        }
    }
    unset($intervals);
    foreach ($expected as $id=>$intervals) {
        foreach ($intervals as [$cursor,$limit]) {
            foreach ($stored[$id] ?? [] as [$begin,$end]) {
                if ($begin>=$limit) break;
                if ($cursor<$begin) $missing[] = [(int)$id,$cursor,$begin];
                $cursor = max($cursor,$end);
                if ($cursor>=$limit) break;
            }
            if ($cursor<$limit) $missing[] = [(int)$id,$cursor,$limit];
        }
    }
    // A reference alone is not proof of *which* people or dates were excluded.
    if ($missing) {
        try {
            $matches = $receipt===attendance_confirmation_exclusion_digest($missing)
                || $receipt===attendance_confirmation_exclusion_digest(attendance_confirmation_membership_union($missing));
        } catch (AttendanceHistoryError) {
            $matches = false;
        }
        if (!$documented || !$matches) {
            foreach ($missing as [$id,$begin,$end]) {
                $issues[] = [$id,$begin,$end,isset($dated[$id]) ? 'سابقهٔ تاریخ‌دار بدون پوشش' : 'عضویت فعلی بدون سابقهٔ تاریخ‌دار یا تصمیم مستند'];
            }
        }
    } elseif ($receipt!==null) {
        $issues[] = [0,$from,$until,'رسید کنارگذاری قابل تطبیق نیست'];
    }
    return $issues;
}

function attendance_roster_issues_in(array $range, string $from, string $until): array
{
    return array_values(array_filter($range['issues'],static fn(array $issue): bool =>
        $issue[1]<$until && $issue[2]>$from));
}

/** The same assessment serves lifecycle previews, locked writes and report snapshots. */
function attendance_roster_review(PDO $pdo, int $class, string $from, string $until, bool $lock=false): array
{
    $suffix = $lock ? ' FOR UPDATE' : '';
    $q = $pdo->prepare('SELECT r.id,r.valid_from,r.valid_until,r.change_reason,r.evidence_ref,r.academic_year_id
        FROM attendance_roster_ranges r
        WHERE r.class_id=? AND r.valid_from<? AND r.valid_until>? ORDER BY r.valid_from,r.id'.$suffix);
    $q->execute([$class,$until,$from]);
    $ranges = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $range) $ranges[$range['id']] = $range+['rows'=>[],'issues'=>[]];
    if (!$ranges) return [];
    // The class/year FK fixes the year. Do not upgrade the teacher's shared year lock.
    $q = $pdo->prepare('SELECT starts_on FROM academic_years WHERE id=?'.($lock ? ' LOCK IN SHARE MODE' : ''));
    $q->execute([reset($ranges)['academic_year_id']]);
    $start = $q->fetchColumn();
    $people = $start ? attendance_confirmation_people($pdo,$class,$start,min(array_column($ranges,'valid_from')),
        max(array_column($ranges,'valid_until')),$lock) : [];
    $ids = implode(',',array_fill(0,count($ranges),'?'));
    $q = $pdo->prepare("SELECT range_id,student_id,valid_from,valid_until FROM attendance_roster_intervals
        WHERE range_id IN ($ids) ORDER BY range_id,student_id,valid_from".$suffix);
    $q->execute(array_keys($ranges));
    foreach ($q->fetchAll(PDO::FETCH_NUM) as [$rangeId,$pupil,$begin,$end]) {
        $ranges[$rangeId]['rows'][] = [(int)$pupil,$begin,$end];
    }
    foreach ($ranges as &$range) {
        $range['issues'] = attendance_roster_issues($range,$people);
        if (!$start || $range['valid_from']<$start || $range['valid_until']>attendance_history_year_end($start)) {
            $range['issues'][] = [0,$range['valid_from'],$range['valid_until'],'خارج از سال تحصیلی تأییدشده'];
        }
    }
    unset($range);
    $q = $pdo->prepare("SELECT i.range_id,i.student_id,GREATEST(i.valid_from,h.valid_from),
            LEAST(i.valid_until,COALESCE(h.valid_until,i.valid_until))
        FROM attendance_roster_intervals i JOIN student_class_history h ON h.student_id=i.student_id
        AND h.class_id<>? AND h.valid_from<i.valid_until AND (h.valid_until IS NULL OR h.valid_until>i.valid_from)
        WHERE i.range_id IN ($ids)".$suffix);
    $q->execute([$class,...array_keys($ranges)]);
    foreach ($q->fetchAll(PDO::FETCH_NUM) as [$id,$pupil,$begin,$end]) {
        $ranges[$id]['issues'][] = [(int)$pupil,$begin,$end,'تداخل با سابقهٔ کلاس دیگر'];
    }
    return array_values($ranges);
}

/** null = missing/ambiguous evidence. An empty array is a verified date with no members. */
function attendance_roster_ids(array $ranges, string $date): ?array
{
    $ids = null;
    foreach ($ranges as $range) {
        if ($date<$range['valid_from'] || $date>=$range['valid_until']) continue;
        if ($ids!==null) return null;
        foreach ($range['issues'] as [, $begin,$end]) {
            if ($begin<=$date && $date<$end) return null;
        }
        $ids = [];
        foreach ($range['rows'] as [$id,$begin,$end]) {
            if ($begin<=$date && $date<$end) $ids[] = $id;
        }
    }
    return $ids;
}

/** Compare student primary keys, independently of display order, names or codes. */
function attendance_roster_ids_match(array $expected, array $recorded): bool
{
    if (count($expected)!==count($recorded)) return false;
    return count(array_intersect_key(array_fill_keys($expected,true),array_fill_keys($recorded,true)))===count($expected);
}

/** Empty records can mean lost marks. Either independent trace rules out a first submission. */
function attendance_prior_submissions(PDO $pdo, array $sessions, bool $lock=false): array
{
    if (!$sessions) return [];
    $params = implode(',',array_fill(0,count($sessions),'?'));
    $q = $pdo->prepare("SELECT DISTINCT s.id FROM attendance_sessions s
        LEFT JOIN attendance_session_revisions r ON r.session_id=s.id
        LEFT JOIN attendance_change_log l ON l.session_id=s.id
        WHERE s.id IN ($params) AND (r.revision>0 OR l.id IS NOT NULL)".($lock ? ' FOR UPDATE' : ''));
    $q->execute(array_values($sessions));
    return array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN),true);
}

function attendance_roster_mismatch(PDO $pdo, int $session, array $expected, array $recorded, bool $lock=false): bool
{
    if ($recorded) return !attendance_roster_ids_match($expected,$recorded);
    return (bool)attendance_prior_submissions($pdo,[$session],$lock);
}

/** Check whole sessions even when a report is filtered to one pupil or status. */
function attendance_session_roster_states(PDO $pdo, array $expectedBySession): array
{
    $states = [];
    foreach (array_chunk(array_keys($expectedBySession),200) as $sessions) {
        $params = implode(',',array_fill(0,count($sessions),'?'));
        $q = $pdo->prepare("SELECT session_id,student_id FROM attendance_records WHERE session_id IN ($params)");
        $q->execute($sessions);
        $records = $q->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
        $prior = attendance_prior_submissions($pdo,array_diff($sessions,array_keys($records)));
        foreach ($sessions as $session) {
            if (isset($records[$session])) {
                $states[$session] = attendance_roster_ids_match($expectedBySession[$session],$records[$session])
                    ? 'registered' : 'roster_mismatch';
            } else {
                $states[$session] = isset($prior[$session]) ? 'roster_mismatch' : 'unmarked';
            }
        }
    }
    return $states;
}

function attendance_history_roster(PDO $pdo, int $class, string $date, bool $lock=false): ?array
{
    $until = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
    $ids = attendance_roster_ids(attendance_roster_review($pdo,$class,$date,$until,$lock),$date);
    if (!$ids) return $ids;
    $params = implode(',',array_fill(0,count($ids),'?'));
    $q = $pdo->prepare("SELECT id,student_code,first_name,last_name FROM students WHERE id IN ($params)
        ORDER BY last_name,first_name,id".($lock ? ' FOR UPDATE' : ''));
    $q->execute($ids);
    $rows = $q->fetchAll();
    return count($rows)===count($ids) ? $rows : null;
}

function attendance_history_current_slot(PDO $pdo, array $context, string $date): array
{
    $q = $pdo->prepare('SELECT z.id,z.assignment_id,z.teacher_id,z.co_teacher_id,
        can.slot_id IS NOT NULL cancelled
        FROM attendance_timetable_slots z JOIN attendance_timetable_ranges r ON r.id=z.range_id
        LEFT JOIN attendance_timetable_cancellations can ON can.slot_id=z.id AND can.lesson_date=?
        WHERE r.class_id=? AND r.valid_from<=? AND ?<r.valid_until
            AND z.weekday=? AND z.shift=? AND z.period_no=?');
    $q->execute([$date,$context['class_id'],$date,$date,attendance_history_day($date),$context['shift'],$context['period_no']]);
    $rows = $q->fetchAll();
    if (!$rows) return $context;
    $z = $rows[0];
    if (count($rows)!==1 || $z['cancelled'] || (int)$z['assignment_id'] !== (int)$context['assignment_id']
        || (!empty($context['actor']) && !in_array((int)$context['actor'],[(int)$z['teacher_id'],(int)$z['co_teacher_id']],true))) {
        throw new AttendanceHistoryError('این زنگ در برنامهٔ تأییدشده لغو شده یا با تخصیص جاری سازگار نیست.');
    }
    $context['confirmed_id'] = (int)$z['id'];
    return $context;
}
