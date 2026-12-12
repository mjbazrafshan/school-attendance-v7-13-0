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
    $match = null;
    foreach ($q as $row) {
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

function attendance_history_roster(PDO $pdo, int $class, string $date): ?array
{
    $q = $pdo->prepare('SELECT id FROM attendance_roster_ranges WHERE class_id=? AND valid_from<=? AND ?<valid_until LIMIT 2');
    $q->execute([$class,$date,$date]);
    $ranges = $q->fetchAll(PDO::FETCH_COLUMN);
    if (count($ranges) !== 1) return null;
    $q = $pdo->prepare('SELECT s.id,s.student_code,s.first_name,s.last_name FROM attendance_roster_intervals i
        JOIN students s ON s.id=i.student_id WHERE i.range_id=? AND i.valid_from<=? AND ?<i.valid_until
        ORDER BY s.last_name,s.first_name,s.id');
    $q->execute([$ranges[0],$date,$date]);
    $roster = $q->fetchAll();
    return count(array_unique(array_column($roster,'id'))) === count($roster) ? $roster : null;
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
