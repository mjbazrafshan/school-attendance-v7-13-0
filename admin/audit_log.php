<?php
/**
 * راهنمای فایل: admin/audit_log.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, attendance_change_log, attendance_sessions, grades, legacy_session_link_log, majors, personnel_attendance_event_log, school_classes, student_class_change_log, student_class_history, students, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_admin();
$pageTitle='تاریخچه تغییرات و ممیزی';
$type=(string)($_GET['type']??'students');
if (!in_array($type,['students','staff','classes','transfers','legacy'],true)) $type='students';
$types=['students'=>'تغییر حضور دانش‌آموز','staff'=>'تغییر حضور پرسنل','classes'=>'سوابق عضویت کلاس','transfers'=>'تغییرات کلاس دانش‌آموز','legacy'=>'اتصال جلسات قدیمی'];
if ($type==='students') {
    $rows=$pdo->query("SELECT al.*,actor.first_name actor_first,actor.last_name actor_last,st.student_code,st.first_name student_first,st.last_name student_last,ses.session_date,ses.session_no,sub.title subject_title,c.name class_name,g.name grade_name,m.title major_title
        FROM attendance_change_log al JOIN users actor ON actor.id=al.changed_by
        JOIN students st ON st.id=al.student_id JOIN attendance_sessions ses ON ses.id=al.session_id
        JOIN teaching_assignments ta ON ta.id=ses.assignment_id JOIN school_classes c ON c.id=ta.class_id JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
        JOIN subjects sub ON sub.id=ta.subject_id ORDER BY al.id DESC LIMIT 300")->fetchAll();
} elseif ($type==='staff') {
    $rows=$pdo->query("SELECT al.*,p.first_name person_first,p.last_name person_last,actor.first_name actor_first,actor.last_name actor_last
        FROM personnel_attendance_event_log al JOIN users p ON p.id=al.user_id JOIN users actor ON actor.id=al.changed_by
        ORDER BY al.id DESC LIMIT 300")->fetchAll();
} elseif ($type==='classes') {
    $rows=$pdo->query("SELECT h.*,st.student_code,st.first_name student_first,st.last_name student_last,
        c.name class_name,g.name grade_name,m.title major_title,ay.name year_name,actor.first_name actor_first,actor.last_name actor_last
        FROM student_class_history h JOIN students st ON st.id=h.student_id
        JOIN school_classes c ON c.id=h.class_id JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN academic_years ay ON ay.id=c.academic_year_id
        LEFT JOIN users actor ON actor.id=h.changed_by ORDER BY h.id DESC LIMIT 300")->fetchAll();
} elseif ($type==='transfers') {
    $rows=$pdo->query("SELECT ev.*,st.student_code,st.first_name student_first,st.last_name student_last,
        oldc.name old_class_name,og.name old_grade_name,om.title old_major_title,newc.name new_class_name,ng.name new_grade_name,nm.title new_major_title,actor.first_name actor_first,actor.last_name actor_last
        FROM student_class_change_log ev JOIN students st ON st.id=ev.student_id
        LEFT JOIN school_classes oldc ON oldc.id=ev.old_class_id LEFT JOIN grades og ON og.id=oldc.grade_id LEFT JOIN majors om ON om.id=oldc.major_id LEFT JOIN school_classes newc ON newc.id=ev.new_class_id LEFT JOIN grades ng ON ng.id=newc.grade_id LEFT JOIN majors nm ON nm.id=newc.major_id
        JOIN users actor ON actor.id=ev.changed_by ORDER BY ev.id DESC LIMIT 300")->fetchAll();
} else {
    $rows=$pdo->query("SELECT al.*,ses.session_date,ses.session_no,c.name class_name,g.name grade_name,m.title major_title,sub.title subject_title,
        ts.shift,ts.weekday,actor.first_name actor_first,actor.last_name actor_last
        FROM legacy_session_link_log al JOIN attendance_sessions ses ON ses.id=al.session_id
        JOIN teaching_assignments ta ON ta.id=ses.assignment_id JOIN school_classes c ON c.id=ta.class_id JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
        JOIN subjects sub ON sub.id=ta.subject_id JOIN teaching_schedule ts ON ts.id=al.new_schedule_id
        JOIN users actor ON actor.id=al.linked_by ORDER BY al.id DESC LIMIT 300")->fetchAll();
}
$studentStatus=['present'=>'حاضر','absent'=>'غایب','late'=>'تأخیر'];
$staffStatus=$studentStatus+['leave'=>'مرخصی'];
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>گزارش حسابرسی</h2><p class="help-text">ثبت‌های جدید تغییرات در این بخش قابل بررسی است. ثبت ممیزی برای اطلاعاتی که قبل از فعال‌سازی این قابلیت ایجاد شده‌اند، به‌صورت عطف‌به‌ماسبق ساخته نمی‌شود. حداکثر ۳۰۰ رخداد جدید هر دسته نمایش داده می‌شود.</p>
<div class="actions"><?php foreach ($types as $key=>$label): ?><a class="btn <?=$key===$type?'':'secondary'?>" href="<?=e(url('admin/audit_log.php?type='.$key))?>"><?=e($label)?></a><?php endforeach; ?></div>
</section>
<section class="card"><h2><?=e($types[$type])?></h2><div class="table-wrap"><table><thead><tr>
<?php if ($type==='students'): ?><th>زمان تغییر</th><th>دانش‌آموز / کلاس</th><th>درس / جلسه</th><th>قدیم</th><th>جدید</th><th>ویرایشگر</th>
<?php elseif ($type==='staff'): ?><th>زمان تغییر</th><th>پرسنل / روز</th><th>قبل / بعد</th><th>ورود / خروج</th><th>یادداشت و علت</th><th>ویرایشگر</th>
<?php elseif ($type==='classes'): ?><th>دانش‌آموز</th><th>کلاس / سال</th><th>شروع عضویت</th><th>پایان عضویت (انحصاری)</th><th>منبع</th><th>ثبت‌کننده</th>
<?php elseif ($type==='transfers'): ?><th>زمان تغییر</th><th>دانش‌آموز</th><th>کلاس قبلی</th><th>کلاس جدید</th><th>روز اجرا</th><th>تغییردهنده</th>
<?php else: ?><th>تاریخ اتصال</th><th>کلاس / درس</th><th>تاریخ جلسه</th><th>شیفت / زنگ</th><th>تأییدکننده</th><?php endif; ?>
</tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<?php if ($type==='students'): ?>
<td><?=e($r['changed_at'])?></td><td><?=e($r['student_first'].' '.$r['student_last'].' / '.school_class_label($r))?></td><td><?=e($r['subject_title'].' · '.jalali_date_display($r['session_date']).' · '.session_period_label((int)$r['session_no']))?></td>
<td><?=e($studentStatus[$r['old_status']??'']??'ثبت‌نشده')?></td><td><?=e($studentStatus[$r['new_status']]??'نامشخص')?></td><td><?=e($r['actor_first'].' '.$r['actor_last'])?></td>
<?php elseif ($type==='staff'): ?>
<td><?=e($r['changed_at'])?></td><td><?=e($r['person_first'].' '.$r['person_last'].' / '.jalali_date_display($r['attendance_date']))?></td>
<td><?=e(($staffStatus[$r['old_status']??'']??'ثبت‌نشده').' → '.($staffStatus[$r['new_status']]??'نامشخص'))?></td>
<td><?=e(substr((string)($r['old_check_in']??''),0,5).' / '.substr((string)($r['old_check_out']??''),0,5).' → '.substr((string)($r['new_check_in']??''),0,5).' / '.substr((string)($r['new_check_out']??''),0,5))?></td>
<td><?=e(($r['old_note']??'').' → '.($r['new_note']??'').($r['reason']?' · دلیل: '.$r['reason']:''))?></td><td><?=e($r['actor_first'].' '.$r['actor_last'])?></td>
<?php elseif ($type==='classes'): ?>
<td><?=e($r['student_first'].' '.$r['student_last'].' · '.$r['student_code'])?></td><td><?=e(school_class_label($r).' / '.$r['year_name'])?></td>
<td><?=e(jalali_date_display($r['valid_from']))?></td><td><?= $r['valid_until']===null?'جاری':e(jalali_date_display($r['valid_until'])) ?></td>
<td><?=e(['initial'=>'شروع پایش','manual'=>'مدیر','import'=>'ورود گروهی'][$r['source']]??'نامشخص')?></td>
<td><?=e(trim(($r['actor_first']??'').' '.($r['actor_last']??''))?:'مهاجرت')?></td>
<?php elseif ($type==='transfers'): ?>
<td><?=e($r['changed_at'])?></td><td><?=e($r['student_first'].' '.$r['student_last'].' · '.$r['student_code'])?></td>
<td><?=e(school_class_label($r,'بدون کلاس','old_'))?></td><td><?=e(school_class_label($r,'بدون کلاس','new_'))?></td>
<td><?=e(jalali_date_display($r['effective_date']))?></td><td><?=e($r['actor_first'].' '.$r['actor_last'])?></td>
<?php else: ?>
<td><?=e($r['linked_at'])?></td><td><?=e(school_class_label($r).' / '.$r['subject_title'])?></td><td><?=e(jalali_date_display($r['session_date']))?></td>
<td><?=e(($r['shift']==='morning'?'صبح':'عصر').' / '.session_period_label((int)$r['session_no']))?></td>
<td><?=e($r['actor_first'].' '.$r['actor_last'])?></td>
<?php endif; ?></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="6" class="empty">رخداد ثبت‌شده‌ای پیدا نشد.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
