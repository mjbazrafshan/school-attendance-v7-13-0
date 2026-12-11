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
function attendance_report_scope(array $filters, string $periodColumn, bool $classHistory = false): array
{
    if ($classHistory && $filters['class_id'] < 1) {
        throw new LogicException('A class is required for attendance history.');
    }
    $where = $classHistory ? [] : ['ay.is_current=1'];
    $params = [];
    foreach (['class_id' => 'c.id', 'subject_id' => 'ta.subject_id', 'period_no' => $periodColumn] as $filter => $column) {
        if ($filters[$filter] > 0) {
            $where[] = "$column = ?";
            $params[] = $filters[$filter];
        }
    }
    if ($filters['teacher_id'] > 0) {
        $where[] = '(ta.teacher_user_id = ? OR ta.co_teacher_user_id = ?)';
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
        JOIN users u ON u.id=ta.teacher_user_id
        LEFT JOIN teaching_schedule ts ON ts.id=ses.schedule_id AND ts.assignment_id=ta.id AND ts.period_no=ses.session_no";
    [$where, $params] = attendance_report_scope($filters, 'ses.session_no', $classHistory);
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

function attendance_report_sessions(PDO $pdo, array $filters, string $today): array
{
    $expectedSlots = attendance_report_today_slots($pdo,$filters,$today);
    [$source, $where, $params] = attendance_report_session_source($filters);
    $columns = "ses.id session_id,ses.session_date,ses.session_no,ts.id schedule_id,ts.shift session_shift,
        c.id class_id,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,sub.title subject_title,
        TRIM(CONCAT(u.first_name,' ',u.last_name)) teacher_name,TRIM(CONCAT(co.first_name,' ',co.last_name)) co_teacher_name";
    $stmt = $pdo->prepare('SELECT '.$columns.','.attendance_report_count_columns().$source.
        ' LEFT JOIN users co ON co.id=ta.co_teacher_user_id LEFT JOIN attendance_records ar ON ar.session_id=ses.id
          WHERE '.implode(' AND ', $where).
        " GROUP BY ses.id,ses.session_date,ses.session_no,ts.id,ts.shift,c.id,c.name,c.code,g.name,m.title,sub.title,
          u.first_name,u.last_name,co.first_name,co.last_name");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $slot = $row['session_date'] === $today ? ($expectedSlots[$row['schedule_id']] ?? null) : null;
        if ($slot) {
            unset($expectedSlots[$row['schedule_id']]);
            $row += $slot;
        }
        if ($row['schedule_id'] === null) {
            $row['state'] = 'legacy';
        } elseif ((int)$row['total_count'] === 0) {
            $row['state'] = $slot ? 'missing' : 'unverified';
        } else {
            $row['state'] = $slot && (int)$row['total_count'] < (int)$slot['expected_count'] ? 'partial' : 'registered';
        }
    }
    unset($row);
    foreach ($expectedSlots as $slot) {
        $rows[] = $slot + ['session_id' => null, 'session_date' => $today, 'state' => 'missing'] + attendance_report_totals([]);
    }
    $shiftOrder = ['morning'=>0, 'afternoon'=>1];
    usort($rows, static fn(array $a, array $b)=>
        strcmp($b['session_date'],$a['session_date']) ?:
        [$a['class_id'], $shiftOrder[$a['session_shift']] ?? 2, $a['session_no'], $a['session_id'], $a['schedule_id']]
        <=> [$b['class_id'], $shiftOrder[$b['session_shift']] ?? 2, $b['session_no'], $b['session_id'], $b['schedule_id']]);
    return $rows;
}

function attendance_report_state_labels(): array
{
    return [
        'registered' => 'دارای ثبت حضور',
        'missing' => 'زنگ تأییدشدهٔ برنامه جاری، بدون ثبت',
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
