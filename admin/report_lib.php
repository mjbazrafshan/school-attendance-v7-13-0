<?php
/** Shared scope and attendance counts for the daily report, class history and CSV. */

function attendance_report_filters(bool $defaultToday = false): array
{
    foreach (['status', 'date_from', 'date_to', 'q', 'class_id', 'teacher_id', 'subject_id', 'period_no'] as $name) {
        if (isset($_GET[$name]) && !is_string($_GET[$name])) {
            http_response_code(422);
            exit('فیلتر گزارش معتبر نیست.');
        }
    }

    $status = (string)($_GET['status'] ?? '');
    if ($status !== '' && !array_key_exists($status, attendance_report_statuses())) $status = '';
    $rawFrom = trim($_GET['date_from'] ?? '');
    $rawTo = trim($_GET['date_to'] ?? '');
    $dateFrom = $rawFrom === '' ? '' : ui_date_to_gregorian($rawFrom);
    $dateTo = $rawTo === '' ? '' : ui_date_to_gregorian($rawTo);
    if ($dateFrom === null || $dateTo === null) {
        http_response_code(422);
        exit('تاریخ فیلتر گزارش معتبر نیست.');
    }
    if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
        http_response_code(422);
        exit('تاریخ شروع نباید بعد از تاریخ پایان باشد.');
    }
    if ($defaultToday && $dateFrom === '' && $dateTo === '') {
        $dateFrom = $dateTo = date('Y-m-d');
    }

    return [
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'class_id' => max(0, (int)($_GET['class_id'] ?? 0)),
        'teacher_id' => max(0, (int)($_GET['teacher_id'] ?? 0)),
        'subject_id' => max(0, (int)($_GET['subject_id'] ?? 0)),
        'period_no' => max(0, (int)($_GET['period_no'] ?? 0)),
        'status' => $status,
        'q' => trim(substr($_GET['q'] ?? '', 0, 120)),
    ];
}

function attendance_report_filters_url(array $filters): array
{
    return array_filter($filters, static fn($value) => $value !== '' && $value !== 0);
}

/** Class history is available only in the scope of one explicitly selected class. */
function attendance_report_scope(array $filters, string $periodColumn, bool $classHistory = false, bool $snapshot = false): array
{
    if ($classHistory && $filters['class_id'] < 1) {
        throw new LogicException('A class is required for attendance history.');
    }
    $where = $classHistory ? [] : ['ay.is_current=1'];
    $params = [];
    foreach (['class_id' => 'c.id', 'subject_id' => $snapshot ? 'COALESCE(hs.subject_id,ta.subject_id)' : 'ta.subject_id', 'period_no' => $periodColumn] as $filter => $column) {
        if ($filters[$filter] > 0) {
            $where[] = "$column = ?";
            $params[] = $filters[$filter];
        }
    }
    if ($filters['teacher_id'] > 0) {
        $where[] = $snapshot
            ? '(COALESCE(hs.teacher_id,ta.teacher_user_id)=? OR CASE WHEN hs.id IS NULL THEN ta.co_teacher_user_id ELSE hs.co_teacher_id END=?)'
            : '(ta.teacher_user_id = ? OR ta.co_teacher_user_id = ?)';
        array_push($params, $filters['teacher_id'], $filters['teacher_id']);
    }
    return [$where, $params];
}

function attendance_report_session_source(array $filters, bool $classHistory = false): array
{
    $source = " FROM attendance_sessions ses
        JOIN teaching_assignments ta ON ta.id=ses.assignment_id
        JOIN school_classes c ON c.id=ta.class_id
        JOIN grades g ON g.id=c.grade_id
        JOIN majors m ON m.id=c.major_id
        JOIN academic_years ay ON ay.id=c.academic_year_id
        JOIN subjects sub ON sub.id=ta.subject_id
        LEFT JOIN attendance_timetable_slots hs ON hs.id=ses.confirmed_slot_id
        LEFT JOIN attendance_timetable_ranges hr ON hr.id=hs.range_id
        JOIN users u ON u.id=COALESCE(hs.teacher_id,ta.teacher_user_id)
        LEFT JOIN teaching_schedule ts ON ts.id=ses.schedule_id AND ts.assignment_id=ta.id AND ts.period_no=ses.session_no";
    [$where, $params] = attendance_report_scope($filters, 'ses.session_no', $classHistory,true);
    if ($filters['date_from'] !== '') {
        $where[] = 'ses.session_date >= ?';
        $params[] = $filters['date_from'];
    }
    if ($filters['date_to'] !== '') {
        $where[] = 'ses.session_date <= ?';
        $params[] = $filters['date_to'];
    }
    return [$source, $where, $params];
}

/** Select the actual attendance rows, preserving the existing CSV filters and contract. */
function attendance_report_query(array $filters, bool $classHistory = false): array
{
    [$source, $where, $params] = attendance_report_session_source($filters, $classHistory);
    $source .= ' JOIN attendance_records ar ON ar.session_id=ses.id JOIN students st ON st.id=ar.student_id';
    if ($filters['status'] !== '') {
        $where[] = 'ar.status = ?';
        $params[] = $filters['status'];
    }
    if ($filters['q'] !== '') {
        $where[] = '(st.student_code LIKE ? OR st.first_name LIKE ? OR st.last_name LIKE ? OR st.national_code LIKE ?)';
        $needle = '%'.$filters['q'].'%';
        array_push($params, $needle, $needle, $needle, $needle);
    }
    return [$source.' WHERE '.implode(' AND ', $where), $params];
}

function attendance_report_statuses(): array
{
    return ['present' => 'حاضر', 'absent' => 'غایب', 'late' => 'تأخیر', 'excused' => 'غیبت موجه'];
}

function attendance_status_label(string $status): string
{
    return attendance_report_statuses()[$status] ?? 'نامشخص';
}

function attendance_report_count_columns(): string
{
    return "COUNT(ar.id) total_count, COUNT(CASE WHEN ar.status='present' THEN 1 END) present_count,
        COUNT(CASE WHEN ar.status='absent' THEN 1 END) absent_count,
        COUNT(CASE WHEN ar.status='late' THEN 1 END) late_count,
        COUNT(CASE WHEN ar.status='excused' THEN 1 END) excused_count";
}

function attendance_report_totals(iterable $rows): array
{
    $totals = ['total_count' => 0, 'present_count' => 0, 'absent_count' => 0, 'late_count' => 0, 'excused_count' => 0];
    foreach ($rows as $row) {
        foreach ($totals as $key => $value) $totals[$key] += (int)$row[$key];
    }
    return $totals;
}

/** Only today's live timetable supplies evidence of a scheduled, unrecorded lesson. */
function attendance_report_today_slots(PDO $pdo, array $filters, string $today): array
{
    if (($filters['date_from'] !== '' && $today < $filters['date_from'])
        || ($filters['date_to'] !== '' && $today > $filters['date_to'])) return [];

    $weekday = ((int)(new DateTimeImmutable($today))->format('w') + 1) % 7;
    if ($weekday === 6) return [];
    [$where, $params] = attendance_report_scope($filters, 'ts.period_no');
    $where[] = "ts.weekday=? AND ts.active=1 AND ta.active=1 AND c.active=1 AND sub.active=1
        AND (u.active=1 OR co.active=1)";
    $params[] = $weekday;
    // A legacy session with the same assignment and period could correspond to this slot.
    $where[] = 'NOT EXISTS (SELECT 1 FROM attendance_sessions old WHERE old.session_date=?
        AND ((old.schedule_id IS NULL AND old.assignment_id=ta.id AND old.session_no=ts.period_no)
             OR (old.schedule_id=ts.id AND (old.assignment_id<>ta.id OR old.session_no<>ts.period_no))))';
    $params[] = $today;
    $stmt = $pdo->prepare("SELECT ts.id schedule_id,c.id class_id,c.name class_name,c.code class_code,g.name grade_name,
        m.title major_title,sub.title subject_title,ts.period_no session_no,ts.shift session_shift,
        TRIM(CONCAT(u.first_name,' ',u.last_name)) teacher_name,
        TRIM(CONCAT(co.first_name,' ',co.last_name)) co_teacher_name,
        sp.name space_name,b.name building_name,
        (SELECT COUNT(*) FROM students st WHERE st.class_id=c.id AND st.active=1) expected_count
        FROM teaching_schedule ts
        JOIN teaching_assignments ta ON ta.id=ts.assignment_id
        JOIN school_classes c ON c.id=ta.class_id
        JOIN academic_years ay ON ay.id=c.academic_year_id
        JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
        JOIN subjects sub ON sub.id=ta.subject_id JOIN users u ON u.id=ta.teacher_user_id
        LEFT JOIN users co ON co.id=ta.co_teacher_user_id
        LEFT JOIN school_spaces sp ON sp.id=ts.space_id LEFT JOIN school_buildings b ON b.id=sp.building_id
        WHERE ".implode(' AND ', $where));
    $stmt->execute($params);
    return array_column($stmt->fetchAll(), null, 'schedule_id');
}

function attendance_report_confirmed_slots(PDO $pdo, array $filters, string $today): array
{
    $from = $filters['date_from'] ?: '1000-01-01';
    $to = min($filters['date_to'] ?: $today,$today);
    if ($to < $from) return [];
    [$where,$params] = attendance_report_scope($filters,'hs.period_no',false,true);
    $where[] = 'hr.valid_from<=? AND hr.valid_until>?';
    array_push($params,$to,$from);
    $q = $pdo->prepare("SELECT hs.id confirmed_id,hr.class_id,hr.class_label confirmed_class_label,
        hr.valid_from,hr.valid_until,hs.weekday,hs.shift session_shift,hs.period_no session_no,hs.subject_label subject_title,
        TRIM(CONCAT(u.first_name,' ',u.last_name)) teacher_name,TRIM(CONCAT(co.first_name,' ',co.last_name)) co_teacher_name
        FROM attendance_timetable_slots hs JOIN attendance_timetable_ranges hr ON hr.id=hs.range_id
        JOIN school_classes c ON c.id=hr.class_id JOIN academic_years ay ON ay.id=hr.academic_year_id
        JOIN teaching_assignments ta ON ta.id=hs.assignment_id
        JOIN users u ON u.id=hs.teacher_id LEFT JOIN users co ON co.id=hs.co_teacher_id WHERE ".implode(' AND ',$where));
    $q->execute($params);
    $cancels = $pdo->prepare('SELECT slot_id,lesson_date FROM attendance_timetable_cancellations WHERE lesson_date>=? AND lesson_date<=?');
    $cancels->execute([$from,$to]);
    $cancelled = [];
    foreach ($cancels as $row) $cancelled[$row['slot_id'].'/'.$row['lesson_date']] = true;
    $rows = [];
    foreach ($q as $slot) {
        $day = new DateTimeImmutable(max($from,$slot['valid_from']));
        $offset = ((int)$slot['weekday']-(((int)$day->format('w')+1)%7)+7)%7;
        for ($day=$day->modify("+$offset days");; $day=$day->modify('+7 days')) {
            $date = $day->format('Y-m-d');
            if ($date>$to || $date>=$slot['valid_until']) break;
            $bell = $slot['class_id'].'/'.$date.'/'.$slot['session_no'].'/'.$slot['session_shift'];
            $state = isset($cancelled[$slot['confirmed_id'].'/'.$date]) ? 'cancelled' : 'confirmed_missing';
            $rows[$bell] = $slot+['session_date'=>$date,'session_id'=>null,'schedule_id'=>null,'state'=>$state]+attendance_report_totals([]);
        }
    }
    return $rows;
}

function attendance_report_sessions(PDO $pdo, array $filters, string $today): array
{
    $expectedSlots = attendance_report_today_slots($pdo,$filters,$today);
    $confirmedSlots = attendance_report_confirmed_slots($pdo,$filters,$today);
    [$source, $where, $params] = attendance_report_session_source($filters);
    $columns = "ses.id session_id,ses.session_date,ses.session_no,ts.id schedule_id,hs.id confirmed_id,
        COALESCE(hs.shift,ses.lesson_shift,ts.shift) session_shift,hr.class_label confirmed_class_label,
        c.id class_id,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,
        COALESCE(hs.subject_label,sub.title) subject_title,
        TRIM(CONCAT(u.first_name,' ',u.last_name)) teacher_name,TRIM(CONCAT(co.first_name,' ',co.last_name)) co_teacher_name";
    $stmt = $pdo->prepare('SELECT '.$columns.','.attendance_report_count_columns().$source.
        ' LEFT JOIN users co ON co.id=CASE WHEN hs.id IS NULL THEN ta.co_teacher_user_id ELSE hs.co_teacher_id END LEFT JOIN attendance_records ar ON ar.session_id=ses.id
          WHERE '.implode(' AND ', $where).
        " GROUP BY ses.id,ses.session_date,ses.session_no,ts.id,ts.shift,hs.id,hs.shift,ses.lesson_shift,
          hr.class_label,c.id,c.name,c.code,g.name,m.title,hs.subject_label,sub.title,
          u.first_name,u.last_name,co.first_name,co.last_name");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $occupied = [];
    foreach ($rows as &$row) {
        $bell = $row['class_id'].'/'.$row['session_date'].'/'.$row['session_no'].'/';
        if ($row['session_shift'] === null) {
            unset($confirmedSlots[$bell.'morning'],$confirmedSlots[$bell.'afternoon']);
            $occupied[$bell.'morning'] = $occupied[$bell.'afternoon'] = true;
        } else {
            unset($confirmedSlots[$bell.$row['session_shift']]);
            $occupied[$bell.$row['session_shift']] = true;
        }
        $slot = $row['session_date'] === $today ? ($expectedSlots[$row['schedule_id']] ?? null) : null;
        if ($slot) {
            unset($expectedSlots[$row['schedule_id']]);
            $row += $slot;
        }
        if ($row['session_shift'] === null) {
            $row['state'] = 'legacy';
        } elseif ((int)$row['total_count'] === 0) {
            $row['state'] = $row['confirmed_id'] ? 'confirmed_missing' : ($slot ? 'missing' : 'unverified');
        } else {
            $row['state'] = $slot && (int)$row['total_count'] < (int)$slot['expected_count'] ? 'partial' : 'registered';
        }
    }
    unset($row);
    foreach ($expectedSlots as $slot) {
        $bell = $slot['class_id'].'/'.$today.'/'.$slot['session_no'].'/'.$slot['session_shift'];
        if (!isset($confirmedSlots[$bell]) && !isset($occupied[$bell])) $rows[] = $slot + ['session_id' => null, 'session_date' => $today, 'state' => 'missing'] + attendance_report_totals([]);
    }
    array_push($rows,...array_values($confirmedSlots));
    attendance_report_roster_states($pdo,$rows,$today);
    $shiftOrder = ['morning'=>0, 'afternoon'=>1];
    usort($rows, static fn(array $a, array $b)=>
        strcmp($b['session_date'],$a['session_date']) ?:
        [$a['class_id'], $shiftOrder[$a['session_shift']] ?? 2, $a['session_no'], $a['session_id'], $a['schedule_id']]
        <=> [$b['class_id'], $shiftOrder[$b['session_shift']] ?? 2, $b['session_no'], $b['session_id'], $b['schedule_id']]);
    return $rows;
}

// A live schedule can also have a confirmed slot. Today's ordinary entry still uses active pupils.
function attendance_report_live_roster(array $row, string $today): bool
{
    return $row['session_date']===$today && (!empty($row['schedule_id']) || empty($row['confirmed_id']));
}

// Preserve all recorded rows, counts and drill-downs. Only change the review designation.
function attendance_report_roster_states(PDO $pdo, array &$rows, string $today): void
{
    require_once __DIR__.'/../includes/attendance_history.php';
    $byClass = $expectedBySession = [];
    foreach ($rows as $i=>$row) {
        if ($row['state']==='cancelled' || attendance_report_live_roster($row,$today)) continue;
        if (!empty($row['confirmed_id']) || $row['session_date']<$today) {
            $byClass[$row['class_id']][$row['session_date']][] = $i;
        }
    }
    foreach ($byClass as $class=>$dates) {
        $days = array_keys($dates);
        $until = (new DateTimeImmutable(max($days)))->modify('+1 day')->format('Y-m-d');
        $ranges = attendance_roster_review($pdo,(int)$class,min($days),$until);
        foreach ($dates as $date=>$indices) {
            $ids = attendance_roster_ids($ranges,$date);
            foreach ($indices as $i) {
                $row = $rows[$i];
                if ($ids===null) {
                    if ($row['state']!=='legacy') $rows[$i]['state'] = 'roster_review';
                    continue;
                }
                if (!$ids && $row['state']!=='legacy') $rows[$i]['state'] = 'roster_empty';
                if ($row['session_id']) $expectedBySession[$row['session_id']] = $ids;
            }
        }
    }
    $states = attendance_session_roster_states($pdo,$expectedBySession);
    foreach ($rows as $i=>$row) {
        if (($states[$row['session_id']] ?? null)==='roster_mismatch') $rows[$i]['state'] = 'roster_mismatch';
    }
}

/** Recorded detail and CSV share the same scope and snapshot as the rows they annotate. */
function attendance_report_recorded_rosters(PDO $pdo, string $baseSql, array $params): array
{
    $today = date('Y-m-d');
    $stmt = $pdo->prepare('SELECT DISTINCT ses.id session_id,c.id class_id,ses.session_date,ts.id schedule_id,hs.id confirmed_id,
        COALESCE(hs.shift,ses.lesson_shift,ts.shift) session_shift'.$baseSql);
    $stmt->execute($params);
    $sessions = [];
    foreach ($stmt as $row) {
        $state = $row['session_shift']===null ? 'legacy' : 'registered';
        if (attendance_report_live_roster($row,$today)) $state = 'current';
        if ($row['session_date']>$today) $state = 'roster_review';
        $sessions[] = $row + ['state'=>$state];
    }
    attendance_report_roster_states($pdo,$sessions,$today);
    $labels = ['current'=>'فهرست امروز','registered'=>'مطابق فهرست تاریخی'] + attendance_report_state_labels();
    $result = [];
    foreach ($sessions as $row) $result[$row['session_id']] = $labels[$row['state']];
    return $result;
}

function attendance_report_state_labels(): array
{
    return [
        'registered' => 'دارای ثبت حضور',
        'roster_review' => 'نیازمند بررسی فهرست',
        'roster_mismatch' => 'مغایرت فهرست هنرجویان',
        'roster_empty' => 'بدون هنرجو در این تاریخ',
        'missing' => 'زنگ تأییدشدهٔ برنامه جاری، بدون ثبت',
        'confirmed_missing' => 'زنگ تأییدشدهٔ تاریخی، بدون ثبت',
        'cancelled' => 'زنگ لغوشده',
        'partial' => 'ثبت ناقص بر اساس فهرست امروز',
        'legacy' => 'سابقهٔ قدیمی، مشخصات زنگ نامعلوم',
        'unverified' => 'جلسهٔ بدون ثبت، برنامهٔ روز نامعلوم',
    ];
}

function attendance_report_names(PDO $pdo, array $filters, array $sessions): array
{
    if (!$sessions) return [];
    [$source, $params] = attendance_report_query($filters);
    $slots = implode(',', array_fill(0, count($sessions), '?'));
    $stmt = $pdo->prepare("SELECT ses.id session_id,ar.status,st.student_code,st.first_name,st.last_name".$source.
        " AND ses.id IN ($slots) ORDER BY st.last_name,st.first_name,st.id");
    $stmt->execute([...$params, ...$sessions]);
    $names = [];
    foreach ($stmt as $row) $names[$row['session_id']][$row['status']][] = $row;
    return $names;
}

/** Count people across the entire filtered snapshot, independent of session pagination. */
function attendance_report_unique_students(PDO $pdo, array $filters): array
{
    [$source, $params] = attendance_report_query($filters);
    $stmt = $pdo->prepare('SELECT c.id class_id, COUNT(DISTINCT ar.student_id) student_count'
        .$source.' GROUP BY c.id WITH ROLLUP');
    $stmt->execute($params);
    $classes = [];
    $total = 0;
    foreach ($stmt as $row) {
        if ($row['class_id'] === null) $total = (int)$row['student_count'];
        else $classes[$row['class_id']] = (int)$row['student_count'];
    }
    return [$classes,$total];
}


/** Keep counts, expected slots and drill-downs on one committed database snapshot. */
function attendance_report_snapshot(PDO $pdo, callable $read): mixed
{
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $pdo->beginTransaction();
    try {
        $result = $read();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
