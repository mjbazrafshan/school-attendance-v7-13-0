<?php
/**
 * راهنمای فایل: admin/legacy_sessions.php
 * مسئولیت: بررسی و اتصال دستی جلسه‌های قدیمی به برنامه، منحصر به مدیر اصلی.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/schedule_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: attendance_records, attendance_sessions, grades, legacy_session_link_log, majors, school_classes, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_real_admin();
require __DIR__.'/../includes/attendance_history.php';
$pageTitle='بررسی جلسات قدیمی بدون زمان‌بندی مشخص';
if (is_post()) {
    verify_csrf();
    try {
        $sessionId=(int)($_POST['session_id']??0);
        $slotId=(int)($_POST['schedule_id']??0);
        if ($sessionId<1 || $slotId<1 || ($_POST['confirm']??'')!=='yes')
            throw new RuntimeException('تأیید و انتخاب زنگ معتبر الزامی است.');
        $pdo->beginTransaction();
        $q=$pdo->prepare('SELECT s.id,s.assignment_id,s.session_no,s.session_date,s.schedule_id,
                a.class_id,c.academic_year_id FROM attendance_sessions s
            JOIN teaching_assignments a ON a.id=s.assignment_id JOIN school_classes c ON c.id=a.class_id WHERE s.id=?');
        $q->execute([$sessionId]);$session=$q->fetch();
        if (!$session || $session['schedule_id']!==null) throw new AttendanceHistoryError('جلسه پیدا نشد یا قبلاً به برنامه متصل شده است.');
        attendance_lock_class($pdo,(int)$session['class_id'],(int)$session['academic_year_id'],false);
        $q=$pdo->prepare('SELECT id schedule_id,assignment_id,weekday,period_no,shift FROM teaching_schedule WHERE id=? FOR UPDATE');
        $q->execute([$slotId]);$slot=$q->fetch();
        if (!$slot || (int)$slot['assignment_id']!==(int)$session['assignment_id'] ||
            (int)$slot['period_no']!==(int)$session['session_no'] || (int)$slot['weekday']!==attendance_history_day($session['session_date'])) {
            throw new AttendanceHistoryError('زنگ انتخاب‌شده با درس، روز هفته و شماره زنگ جلسه قدیمی سازگار نیست.');
        }
        $actor=(int)current_user()['id'];
        $context=attendance_history_current_slot($pdo,$slot + $session,$session['session_date']);
        if (attendance_bind_bell($pdo,$context,$session['session_date'],$actor,$sessionId)!==$sessionId) {
            throw new AttendanceHistoryError('هویت نوبت با جلسهٔ انتخاب‌شده تطبیق ندارد.');
        }
        $linked=$pdo->prepare('UPDATE attendance_sessions SET schedule_id=? WHERE id=? AND schedule_id IS NULL');
        $linked->execute([$slotId,$sessionId]);
        if ($linked->rowCount()!==1) throw new AttendanceHistoryError('این جلسه قبلاً به برنامه متصل شده است.');
        $pdo->prepare('INSERT INTO legacy_session_link_log(session_id,new_schedule_id,linked_by) VALUES(?,?,?)')
            ->execute([$sessionId,$slotId,(int)current_user()['id']]);
        $pdo->commit();
        set_flash('success','جلسه قدیمی با تأیید مدیر به زنگ انتخابی متصل شد.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction())$pdo->rollBack();
        set_flash('error',$e instanceof AttendanceHistoryError?$e->getMessage():db_error_message($e));
    }
    redirect('admin/legacy_sessions.php');
}
$rows=$pdo->query("SELECT ses.id,ses.assignment_id,ses.session_date,ses.session_no,
    c.name class_name,g.name grade_name,m.title major_title,c.code class_code,sub.title subject_title,u.first_name teacher_first,u.last_name teacher_last,
    (SELECT COUNT(*) FROM attendance_records ar WHERE ar.session_id=ses.id) marked
    FROM attendance_sessions ses JOIN teaching_assignments ta ON ta.id=ses.assignment_id
    JOIN school_classes c ON c.id=ta.class_id JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN subjects sub ON sub.id=ta.subject_id
    JOIN users u ON u.id=ta.teacher_user_id
    WHERE ses.schedule_id IS NULL AND ses.confirmed_slot_id IS NULL ORDER BY ses.session_date DESC,ses.id DESC LIMIT 100")->fetchAll();
$total=(int)$pdo->query('SELECT COUNT(*) FROM attendance_sessions WHERE schedule_id IS NULL AND confirmed_slot_id IS NULL')->fetchColumn();
$slotQuery=$pdo->prepare('SELECT ts.id,ts.weekday,ts.shift,ts.period_no,ts.active,
    (SELECT COUNT(*) FROM attendance_sessions s WHERE s.schedule_id=ts.id AND s.session_date=?) used
    FROM teaching_schedule ts WHERE ts.assignment_id=? AND ts.weekday=? AND ts.period_no=? ORDER BY ts.shift,ts.id');
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>بازیابی با تأیید انسانی</h2>
<div class="alert alert-warning">جلسات قبل از نسخه ۵ شناسه زنگ دقیق ندارند. سامانه هیچ انتسابی را حدس نمی‌زند. تنها زمانی اتصال انجام دهید که از شیفت و زمان واقعی جلسه مطمئن هستید؛ این عملیات ثبت ممیزی دارد. جلسه‌هایی که زنگ سازگار ندارند باید بدون تغییر در گزارش تاریخی باقی بمانند.</div>
<p>تعداد جلسه‌های هنوز متصل‌نشده: <strong><?=number_format($total)?></strong> · نمایش ۱۰۰ جلسه جدیدتر</p>
</section>
<section class="card"><div class="table-wrap"><table><thead><tr><th>تاریخ و جلسه</th><th>درس و کلاس</th><th>رکوردها</th><th>اتصال با تأیید مدیر</th></tr></thead><tbody>
<?php foreach ($rows as $r):
  $weekday=((int)(new DateTimeImmutable($r['session_date']))->format('w')+1)%7;
  $slotQuery->execute([$r['session_date'],(int)$r['assignment_id'],$weekday,(int)$r['session_no']]);
  $options=$slotQuery->fetchAll();
?>
<tr><td><?=e(jalali_date_display($r['session_date']))?><small class="table-subtext"><?=e(session_period_label((int)$r['session_no']))?> · شناسه <?=e($r['id'])?></small></td>
<td><?=e(school_class_label($r).' / '.$r['subject_title'])?><small class="table-subtext"><?=e($r['teacher_first'].' '.$r['teacher_last'])?></small></td>
<td><?=number_format((int)$r['marked'])?></td>
<td><?php if (!$options): ?><span class="muted">زنگ منطبق با روز و شماره جلسه پیدا نشد؛ سابقه محفوظ است.</span><?php else: ?>
<form method="post" class="filters" style="grid-template-columns:2fr auto;gap:8px" onsubmit="return confirm('آیا مطمئن هستید این جلسه واقعاً متعلق به زنگ انتخاب‌شده است؟ این تغییر ثبت ممیزی می‌شود.')">
<?=csrf_field()?><input type="hidden" name="session_id" value="<?=(int)$r['id']?>">
<select name="schedule_id" required><option value="">زنگ واقعی را انتخاب کنید</option>
<?php foreach ($options as $slot): ?><option value="<?=(int)$slot['id']?>" <?= (int)$slot['used']>0?'disabled':'' ?>><?=e(school_slot_label((int)$slot['weekday'],$slot['shift'],(int)$slot['period_no']).((int)$slot['active']===0?' (قدیمی/غیرفعال)':'').((int)$slot['used']>0?' (دارای جلسه)':''))?></option><?php endforeach; ?>
</select><label><input type="checkbox" name="confirm" value="yes" required> انتساب را بررسی و تأیید می‌کنم</label>
<button class="btn small" type="submit">اتصال جلسه</button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="4" class="empty">تمام جلسات به زنگ مشخص متصل هستند.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
