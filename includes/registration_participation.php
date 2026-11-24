<?php
/**
 * گزارش مشارکت فعال‌سازی پنل دانش‌آموزان (نسخه ۷.۱۰.۱).
 *
 * مسیر استفاده: admin/registration_participation.php -> این کتابخانه ->
 * tables: academic_years, school_classes, grades, majors, students,
 * student_accounts, users.
 *
 * تعریف شاخص:
 * مخرج = دانش‌آموزان فعالِ متصل به کلاس فعال در سال جاری.
 * صورت = زیرمجموعهٔ مخرج که حساب متصلِ نقش student با users.active=1 دارند.
 * حساب صادرشده توسط مدیر نیز در صورت شمارش می‌شود؛ «خودثبت‌نام» جداست.
 * جدول درخواست‌های نیمه‌تمام در هیچ‌کدام از این دو عدد شمرده نمی‌شود.
 *
 * این گزارش خواندنی است و ساختار/سوابق دیتابیس را تغییر نمی‌دهد.
 */
declare(strict_types=1);

/** فقط شناسهٔ عددی مثبت برای فیلترهای انتخابی قبول می‌شود. */
function participation_filter_id(mixed $value): int
{
    if (!is_scalar($value) || !preg_match('/^[1-9][0-9]*$/D', (string)$value)) return 0;
    $id=filter_var((string)$value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    return $id===false?0:$id;
}

/** ساخت کوئری تجمعی با پارامترهای امن برای فیلتر پایه/رشته/گروه. */
function participation_class_query(int $gradeId=0, int $majorId=0, string $group=''): array
{
    $sql="SELECT c.id AS class_id,c.name AS class_name,c.code AS class_code,
        g.name AS grade_name,g.sort_order AS grade_order,m.title AS major_title,
        COUNT(s.id) AS total_students,
        COALESCE(SUM(CASE WHEN sa.student_id IS NOT NULL
                   AND u.role='student' AND u.active=1 THEN 1 ELSE 0 END),0) AS active_panels,
        COALESCE(SUM(CASE WHEN sa.student_id IS NOT NULL
                   AND u.role='student' AND u.active=1
                   AND sa.provisioning_source='self_registration' THEN 1 ELSE 0 END),0) AS self_activated
    FROM school_classes c
    JOIN academic_years ay ON ay.id=c.academic_year_id AND ay.is_current=1
    JOIN grades g ON g.id=c.grade_id
    JOIN majors m ON m.id=c.major_id
    LEFT JOIN students s ON s.class_id=c.id AND s.active=1
    LEFT JOIN student_accounts sa ON sa.student_id=s.id
    LEFT JOIN users u ON u.id=sa.user_id
    WHERE c.active=1";
    $params=[];
    if ($gradeId>0) { $sql.=' AND c.grade_id=?';$params[]=$gradeId; }
    if ($majorId>0) { $sql.=' AND c.major_id=?';$params[]=$majorId; }
    if ($group!=='') { $sql.=' AND c.name=?';$params[]=$group; }
    $sql.=' GROUP BY c.id,c.name,c.code,g.name,g.sort_order,m.title';
    return [$sql,$params];
}

/** درصد دقیق برای نمایش؛ کلاس بدون دانش‌آموز درصد ندارد، نه صفر درصد. */
function participation_percent(int $active, int $total): ?float
{
    return $total>0?round(100*$active/$total,1):null;
}

/**
 * یکنواخت‌سازی رکوردها و مرتب‌سازی بر اساس درصد نزولی.
 * کلاس بدون دانش‌آموز در انتها می‌ماند. در تساوی، تعداد پنل فعال بیشتر اول است.
 * دادهٔ تعداد دانش‌آموزان «active=1» و حساب‌ها از SQL خوانده می‌شود.
 */
function participation_prepare_rows(array $rows): array
{
    foreach ($rows as &$r) {
        $r['total_students']=(int)$r['total_students'];
        $r['active_panels']=(int)$r['active_panels'];
        $r['self_activated']=(int)$r['self_activated'];
        $r['waiting_students']=max(0,$r['total_students']-$r['active_panels']);
        $r['participation_percent']=participation_percent($r['active_panels'],$r['total_students']);
    }
    unset($r);
    usort($rows,static function (array $a,array $b): int {
        if ($a['participation_percent']===null) return $b['participation_percent']===null?0:1;
        if ($b['participation_percent']===null) return -1;
        // مقایسهٔ کسر دقیق‌تر از درصد گرد‌شده است؛ تساوی کاذب نمی‌سازد.
        $ratioComparison=($b['active_panels']*$a['total_students'])<=>($a['active_panels']*$b['total_students']);
        if ($ratioComparison!==0) return $ratioComparison;
        $countComparison=$b['active_panels']<=>$a['active_panels'];
        if ($countComparison!==0) return $countComparison;
        $countComparison=$b['total_students']<=>$a['total_students'];
        if ($countComparison!==0) return $countComparison;
        $gradeComparison=((int)$a['grade_order'])<=>((int)$b['grade_order']);
        if ($gradeComparison!==0) return $gradeComparison;
        return strcmp((string)$a['major_title'].' '.(string)$a['class_name'],(string)$b['major_title'].' '.(string)$b['class_name']);
    });
    return $rows;
}

/** آمار کلی روی همان کلاس‌های فیلترشده؛ هیچ دانش‌آموزی دوبار شمرده نمی‌شود. */
function participation_summary(array $rows): array
{
    $s=['classes'=>count($rows),'students'=>0,'active'=>0,'waiting'=>0,'self_activated'=>0,'full_classes'=>0,'zero_classes'=>0,'empty_classes'=>0];
    foreach ($rows as $row) {
        $s['students']+=(int)$row['total_students'];
        $s['active']+=(int)$row['active_panels'];
        $s['waiting']+=(int)$row['waiting_students'];
        $s['self_activated']+=(int)$row['self_activated'];
        if ((int)$row['total_students']===0) $s['empty_classes']++;
        elseif ((int)$row['active_panels']===(int)$row['total_students']) $s['full_classes']++;
        elseif ((int)$row['active_panels']===0) $s['zero_classes']++;
    }
    $s['percent']=participation_percent($s['active'],$s['students']);
    return $s;
}

/** جلوگیری از اجرای فرمول مخرب در Excel هنگام بازکردن خروجی CSV. */
function participation_csv_text(string $value): string
{
    return preg_match('/^[\x00-\x20]*[=+\-@]/u',$value)===1 ? "'".$value : $value;
}
