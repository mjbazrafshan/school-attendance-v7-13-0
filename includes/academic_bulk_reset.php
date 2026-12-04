<?php
/**
 * Destructive educational test-data reset. Main users, students, finance, personnel,
 * security history and configuration are never deleted. No FOREIGN_KEY_CHECKS bypass.
 * All operations are server-side, transactional and restricted to primary admin.
 */
declare(strict_types=1);

function academic_reset_modes(): array {
    return [
        'attendance' => '۱. فقط حضور و غیاب دانش‌آموزان (تمام سال‌ها)',
        'teaching' => '۲. حضور، نمره‌ها، آزمون‌ها، تخصیص دبیر و برنامه هفتگی',
        'classes' => '۳. مورد قبل + کلاس‌ها، عضویت و انضباط ثبت‌شده',
        'catalog' => '۴. مورد قبل + تعریف درس‌ها و ارتباط درس با پایه/رشته',
    ];
}

/** Fixed dependency order. Never accept a table name from request data. */
function academic_reset_tables(string $mode): array {
    if (!isset(academic_reset_modes()[$mode])) throw new InvalidArgumentException('سطح پاک‌سازی معتبر نیست.');
    $tables=[
        'attendance_change_log','attendance_records','attendance_session_revisions',
        'legacy_session_link_log','attendance_sessions',
    ];
    if ($mode==='attendance') return $tables;
    array_push($tables,
        'course_grade_audit','course_marks','course_grade_adjustments',
        'course_assessment_plans','course_assessments',
        'assignment_co_teacher_events','teaching_schedule','teaching_assignments'
    );
    if ($mode==='teaching')return $tables;
    array_push($tables,
        'discipline_incident_events','discipline_incidents','student_discipline_views',
        'discipline_staff_classes','student_class_change_log','student_class_history',
        'school_classes'
    );
    if ($mode==='classes')return $tables;
    array_push($tables,'program_subjects','subjects');
    return $tables;
}

/** All relevant tables must exist. Abort on incomplete schema rather than silently skip. */
function academic_reset_counts(PDO $pdo,string $mode): array {
    $tables=academic_reset_tables($mode);
    $counts=[];
    foreach($tables as $table){
        $counts[$table]=(int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn();
    }
    if (in_array($mode,['classes','catalog'],true)) {
        $counts['students_class_links']=(int)$pdo->query('SELECT COUNT(*) FROM students WHERE class_id IS NOT NULL')->fetchColumn();
    }
    return $counts;
}

/** Class FK snapshots held by finance cannot be destroyed. Preserve ledger integrity. */
function academic_reset_blockers(PDO $pdo,string $mode): array {
    if (!in_array($mode,['classes','catalog'],true))return [];
    $checks=[
        'finance_rule_scopes' => 'class_id',
        'finance_student_charges' => 'class_id_snapshot',
    ];
    $blocked=[];
    foreach($checks as $table=>$field){
        $n=(int)$pdo->query("SELECT COUNT(*) FROM `$table` WHERE `$field` IS NOT NULL")->fetchColumn();
        if($n>0)$blocked[$table]=$n;
    }
    return $blocked;
}

/** Fingerprint exact primary keys, not only counts (same count can conceal replacement rows). */
function academic_reset_fingerprint(PDO $pdo,string $mode): string {
    $hash=hash_init('sha256');
    $special=[
        'attendance_session_revisions'=>['session_id'],
        'course_assessment_plans'=>['assessment_id'],
        'student_discipline_views'=>['student_id'],
        'discipline_staff_classes'=>['user_id','class_id'],
    ];
    foreach(academic_reset_tables($mode) as $table){
        $columns=$special[$table]??['id'];
        $fields=implode(',',array_map(static fn($v)=>'`'.$v.'`',$columns));
        hash_update($hash,$table."\n");
        $q=$pdo->query('SELECT '.$fields.' FROM `'.$table.'` ORDER BY '.$fields);
        while(($row=$q->fetch(PDO::FETCH_NUM))!==false){
            hash_update($hash,json_encode($row,JSON_THROW_ON_ERROR)."\n");
        }
        $q->closeCursor();
    }
    if(in_array($mode,['classes','catalog'],true)){
        hash_update($hash,"students_class_links\n");
        $q=$pdo->query('SELECT id,class_id FROM students WHERE class_id IS NOT NULL ORDER BY id');
        while(($row=$q->fetch(PDO::FETCH_NUM))!==false){hash_update($hash,json_encode($row,JSON_THROW_ON_ERROR)."\n");}
        $q->closeCursor();
    }
    return hash_final($hash);
}

/** Deterministic hash binds the confirmation to previewed IDs and relationships. */
function academic_reset_digest(string $mode,array $counts,array $blocked,string $fingerprint=''): string {
    return hash('sha256',json_encode([$mode,$counts,$blocked,$fingerprint],JSON_THROW_ON_ERROR));
}

function academic_reset_lock_name(PDO $pdo): string {
    $db=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    return 'school_reset_'.substr(hash('sha256',$db),0,40);
}

/**
 * Requires a matching recent preview, admin confirmation and separately validated password.
 * Returns deleted/updated row totals. All changes and audit insert share one transaction.
 */
function academic_reset_execute(PDO $pdo,int $actorId,string $mode,string $previewDigest): array {
    $tables=academic_reset_tables($mode);
    if($actorId<1 || !preg_match('/^[a-f0-9]{64}$/D',$previewDigest))throw new RuntimeException('درخواست پاک‌سازی نامعتبر است.');
    $lock=academic_reset_lock_name($pdo);
    $get=$pdo->prepare('SELECT GET_LOCK(?, 5)');$get->execute([$lock]);
    if((int)$get->fetchColumn()!==1)throw new RuntimeException('عملیات پاک‌سازی دیگری در حال اجرا است.');
    try {
        $pdo->beginTransaction();
        try {
            // Parent rows are locked before checking dependencies and removing children.
            // Concurrent inserts referencing them cannot create untracked child rows.
            $pdo->query('SELECT id FROM teaching_assignments ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
            $pdo->query('SELECT id FROM attendance_sessions ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
            $pdo->query('SELECT id FROM teaching_schedule ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
            if($mode!=='attendance'){
                $pdo->query('SELECT id FROM course_assessments ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
            }
            if(in_array($mode,['classes','catalog'],true)) {
                $pdo->query('SELECT id FROM school_classes ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
                $pdo->query('SELECT id FROM discipline_incidents ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
                $pdo->query('SELECT id FROM students ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
            }
            $counts=academic_reset_counts($pdo,$mode);
            $blockers=academic_reset_blockers($pdo,$mode);
            if($blockers)throw new RuntimeException('پاک‌سازی کلاس‌ها به سوابق مالی وابسته است و مسدود شد. ابتدا گزارش مالی را بررسی کنید؛ سوابق مالی را پاک نکنید.');
            if(!hash_equals($previewDigest,academic_reset_digest($mode,$counts,$blockers,academic_reset_fingerprint($pdo,$mode)))) {
                throw new RuntimeException('آمار اطلاعات از زمان پیش‌نمایش تغییر کرده است. پیش‌نمایش جدید بگیرید.');
            }
            $affected=[];
            if(in_array($mode,['classes','catalog'],true)) {
                $st=$pdo->exec('UPDATE students SET class_id=NULL WHERE class_id IS NOT NULL');
                $affected['students_class_links']=$st;
            }
            foreach($tables as $table){
                // No TRUNCATE (implicit commit), no disabling of FK constraints.
                $affected[$table]=$pdo->exec('DELETE FROM `'.$table.'`');
            }
            $st=$pdo->prepare('INSERT INTO administrative_bulk_resets(reset_mode,counts_json,actor_user_id) VALUES(?,?,?)');
            $st->execute([$mode,json_encode(['before'=>$counts,'affected'=>$affected],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$actorId]);
            $pdo->commit();
            return $affected;
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }finally{
        try{$free=$pdo->prepare('SELECT RELEASE_LOCK(?)');$free->execute([$lock]);}catch(Throwable $unused){}
    }
}
