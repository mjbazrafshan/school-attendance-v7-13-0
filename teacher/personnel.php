<?php
/**
 * راهنمای فایل: teacher/personnel.php
 * مسئولیت: نمایش و ثبت حضور کارکنان زیرمجموعه با کنترل رابطهٔ گزارش‌دهی.
 * مسیر اجرا: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/personnel_attendance_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: attendance_records, attendance_sessions, grades, majors, personnel_attendance, personnel_positions, personnel_profiles, school_classes, students, subjects, teaching_assignments, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require __DIR__.'/../includes/personnel_attendance_helpers.php';
$user=require_teacher();
$pageTitle='حضور پرسنل و زیرمجموعه‌ها';
$today=date('Y-m-d');
if (is_post()) {
    verify_csrf();
    try {
        $date=ui_date_to_gregorian(post_string('attendance_date',20));
        if ($date===null) throw new RuntimeException('تاریخ نامعتبر است.');
        save_personnel_attendance($pdo,(int)$user['id'],'teacher',(int)($_POST['target_user_id']??0),$date,
            post_string('status',20),post_string('check_in',5),post_string('check_out',5),
            post_string('note',500),post_string('fingerprint',80));
        set_flash('success','حضور پرسنل ثبت شد.');
    } catch (Throwable $e) {
        set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e));
    }
    redirect('teacher/personnel.php');
}
$ids=personnel_descendants($pdo,(int)$user['id']);
$subordinates=[];$attendanceMap=[];$studentSummary=[];$studentRecords=[];
if ($ids) {
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $q=$pdo->prepare("SELECT u.id,u.first_name,u.last_name,u.username,p.title position_title,pp.custom_position_title,pp.attendance_shift
        FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id
        LEFT JOIN personnel_positions p ON p.id=pp.position_id
        WHERE u.id IN ($marks) AND u.active=1 ORDER BY u.last_name,u.first_name");
    $q->execute($ids);$subordinates=$q->fetchAll();
    $q=$pdo->prepare("SELECT pa.* FROM personnel_attendance pa WHERE pa.user_id IN ($marks) AND pa.attendance_date=?");
    $q->execute([...$ids,$today]);
    foreach ($q->fetchAll() as $row) $attendanceMap[(int)$row['user_id']]=$row;
    $q=$pdo->prepare("SELECT COUNT(DISTINCT ses.id) sessions, COUNT(ar.id) marked,
        SUM(ar.status='absent') absent, SUM(ar.status='late') late,SUM(ar.status='present') present
        FROM teaching_assignments ta JOIN attendance_sessions ses ON ses.assignment_id=ta.id
        LEFT JOIN attendance_records ar ON ar.session_id=ses.id WHERE (ta.teacher_user_id IN ($marks) OR ta.co_teacher_user_id IN ($marks)) AND ses.session_date=?");
    $q->execute([...$ids,...$ids,$today]);$studentSummary=$q->fetch()?:[];
    $q=$pdo->prepare("SELECT u.first_name teacher_first,u.last_name teacher_last,u2.first_name co_teacher_first,u2.last_name co_teacher_last,su.first_name student_first,
        su.last_name student_last,su.student_code,c.name class_name,g.name grade_name,m.title major_title,sub.title subject_title,ar.status,ar.note
        FROM teaching_assignments ta JOIN attendance_sessions ses ON ses.assignment_id=ta.id
        JOIN users u ON u.id=ta.teacher_user_id LEFT JOIN users u2 ON u2.id=ta.co_teacher_user_id JOIN attendance_records ar ON ar.session_id=ses.id
        JOIN students su ON su.id=ar.student_id JOIN school_classes c ON c.id=ta.class_id JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
        JOIN subjects sub ON sub.id=ta.subject_id
        WHERE (ta.teacher_user_id IN ($marks) OR ta.co_teacher_user_id IN ($marks)) AND ses.session_date=?
        ORDER BY u.last_name,c.name,sub.title,su.last_name,su.first_name LIMIT 1000");
    $q->execute([...$ids,...$ids,$today]);$studentRecords=$q->fetchAll();
}
$q=$pdo->prepare('SELECT * FROM personnel_attendance WHERE user_id=? AND attendance_date=?');
$q->execute([$user['id'],$today]);$myAttendance=$q->fetch()?:null;
$q=$pdo->prepare('SELECT pp.attendance_shift,p.title FROM personnel_profiles pp LEFT JOIN personnel_positions p ON p.id=pp.position_id WHERE pp.user_id=?');
$q->execute([$user['id']]);$myProfile=$q->fetch()?:[];
$shiftLabels=['morning'=>'صبح','afternoon'=>'عصر','both'=>'صبح و عصر'];
$myShift=in_array($myProfile['title']??'',['دبیر','هنرآموز'],true)
    ? 'بر اساس برنامه درسی' : ($shiftLabels[$myProfile['attendance_shift']??'morning']??'صبح');
$statusLabels=['present'=>'حاضر','absent'=>'غایب','late'=>'تأخیر','leave'=>'مرخصی'];
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>وضعیت حضور من</h2>
  <p class="help-text">شیفت حضور: <?=e($myShift)?> · تاریخ امروز: <?=e(jalali_date_display($today))?></p>
  <p>وضعیت امروز: <strong><?=e($statusLabels[$myAttendance['status']??'']??'ثبت‌نشده')?></strong></p>
  <p class="help-text">حضور خودتان قابل ویرایش نیست. تنها مسئولان بالادستی شما یا مدیر می‌توانند آن را ثبت کنند.</p>
</section>
<section class="card"><h2>خلاصه حضور دانش‌آموزان زیرمجموعه امروز</h2>
  <?php if (!$ids): ?><p class="help-text">زیرمجموعه‌ای برای شما تعریف نشده است.</p><?php else: ?>
  <div class="report-summary">
  <?php foreach (['sessions'=>'جلسه‌های ثبت‌شده','marked'=>'ثبت‌های دانش‌آموز','present'=>'حاضر','absent'=>'غایب','late'=>'تأخیر'] as $key=>$label): ?>
    <div class="summary-pill"><?=e($label)?> <strong><?=number_format((int)($studentSummary[$key]??0))?></strong></div>
  <?php endforeach; ?>
  </div><?php endif; ?>
</section>
<section class="card"><h2>زیرمجموعه‌ها و وضعیت حضور امروز</h2>
<?php if (!$subordinates): ?><p class="help-text">پرسنل فعالی برای ثبت حضور شما تعریف نشده است.</p><?php else: ?>
  <p class="help-text">فرم‌ها با اطلاعات ثبت‌شده قبلی پر شده‌اند. اگر فرد دیگری وضعیت را تغییر داده باشد، از بازنویسی ناخواسته جلوگیری می‌شود.</p>
  <div class="table-wrap"><table><thead><tr><th>پرسنل / سمت</th><th>برنامه امروز</th><th>حضور</th><th>ثبت و اصلاح</th></tr></thead><tbody>
  <?php foreach ($subordinates as $person):
    $personId=(int)$person['id'];$rec=$attendanceMap[$personId]??null;
    $expected=personnel_is_expected_on_date($pdo,$personId,$today);
    $selected=$rec['status']??'present';
  ?>
  <tr><td><strong><?=e(full_name($person))?></strong><small class="table-subtext"><?=e($person['custom_position_title']?:($person['position_title']??'بدون سمت'))?></small></td>
  <td><span class="badge <?= $expected?'success':'' ?>"><?= $expected?'روز کاری':'خارج از برنامه' ?></span></td>
  <td><?=e($statusLabels[$rec['status']??'']??'ثبت‌نشده')?></td>
  <td><form method="post" class="filters" style="grid-template-columns:repeat(2,minmax(110px,1fr));gap:8px">
  <?=csrf_field()?>
  <input type="hidden" name="target_user_id" value="<?=$personId?>">
  <input type="hidden" name="attendance_date" value="<?=e($today)?>">
  <input type="hidden" name="fingerprint" value="<?=e(personnel_record_fingerprint($rec))?>">
  <label>وضعیت<select name="status"><?php foreach ($statusLabels as $key=>$label): ?><option value="<?=e($key)?>" <?=$selected===$key?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select></label>
  <label>ورود<input type="time" name="check_in" value="<?=e(substr((string)($rec['check_in']??''),0,5))?>"></label>
  <label>خروج<input type="time" name="check_out" value="<?=e(substr((string)($rec['check_out']??''),0,5))?>"></label>
  <label>یادداشت<input name="note" maxlength="500" value="<?=e($rec['note']??'')?>" placeholder="در حضور خارج از برنامه، توضیح لازم است"></label>
  <button class="btn small" type="submit">ذخیره وضعیت</button>
  </form></td></tr>
  <?php endforeach; ?></tbody></table></div>
<?php endif; ?></section>
<section class="card"><h2>آخرین ثبت‌های حضور دانش‌آموزان زیرمجموعه امروز</h2>
<?php if (!$studentRecords): ?><p class="help-text">ثبت حضور دانش‌آموزی برای امروز پیدا نشد.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>دانش‌آموز</th><th>کلاس / درس</th><th>دبیر</th><th>وضعیت</th></tr></thead><tbody>
<?php foreach ($studentRecords as $r): ?><tr>
<td><?=e($r['student_first'].' '.$r['student_last'])?> <small class="table-subtext"><?=e($r['student_code'])?></small></td>
<td><?=e(school_class_label($r).' / '.$r['subject_title'])?></td>
<td><?=e($r['teacher_first'].' '.$r['teacher_last'].(!empty($r['co_teacher_first'])?' / '.$r['co_teacher_first'].' '.$r['co_teacher_last']:''))?></td>
<td><?=e(['present'=>'حاضر','absent'=>'غایب','late'=>'تأخیر'][$r['status']]??'نامشخص')?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
