<?php
/**
 * راهنمای فایل: admin/personnel_attendance.php
 * مسئولیت: گزارش و فرم حضور کارکنان؛ محدودهٔ مشاهده و ثبت برای معاون، زیرمجموعه‌های امروز است.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/personnel_attendance_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: personnel_attendance, personnel_positions, personnel_profiles, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$actor=require_admin();
$isRealAdmin=($actor['role']==='admin');
require __DIR__.'/../includes/personnel_attendance_helpers.php';
$pageTitle='مدیریت و گزارش حضور پرسنل';
$today=date('Y-m-d');
if (is_post()) {
    verify_csrf();
    try {
        $date=ui_date_to_gregorian(post_string('attendance_date',20));
        if ($date===null) throw new RuntimeException('تاریخ معتبر نیست.');
        save_personnel_attendance($pdo,(int)$actor['id'],$isRealAdmin?'admin':'teacher',(int)($_POST['target_user_id']??0),$date,
            post_string('status',20),post_string('check_in',5),post_string('check_out',5),post_string('note',500),
            post_string('fingerprint',80),post_string('reason',500));
        set_flash('success','وضعیت حضور پرسنل ذخیره و تغییرات ثبت شد.');
    } catch (Throwable $e) { set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e)); }
    $returnDate=ui_date_to_gregorian(post_string('attendance_date',20))?:$today;
    redirect('admin/personnel_attendance.php?date='.rawurlencode($returnDate));
}
$rawDate=trim((string)($_GET['date']??''));
$date=$rawDate===''?$today:ui_date_to_gregorian($rawDate);
if (!$isRealAdmin && $date!==$today) { http_response_code(403);exit('همکار مجاز است فقط حضور امروزِ زیرمجموعه‌های خود را مشاهده کند.'); }
if ($date===null || $date>$today) { http_response_code(422);exit('تاریخ واردشده معتبر نیست یا در آینده قرار دارد.'); }
$status=(string)($_GET['status']??'');
$allowedStatuses=['present','absent','late','leave','unmarked'];
$sql="SELECT u.id user_id,u.first_name,u.last_name,u.username,p.title position_title,pp.custom_position_title,
    pa.id,pa.status,pa.check_in,pa.check_out,pa.note,pa.recorded_by,pa.updated_at,pa.created_at
    FROM users u LEFT JOIN personnel_profiles pp ON pp.user_id=u.id
    LEFT JOIN personnel_positions p ON p.id=pp.position_id
    LEFT JOIN personnel_attendance pa ON pa.user_id=u.id AND pa.attendance_date=?
    WHERE u.role='teacher' AND u.active=1";
$args=[$date];
if (in_array($status,$allowedStatuses,true)) {
    if ($status==='unmarked') $sql.=' AND pa.id IS NULL';
    else { $sql.=' AND pa.status=?'; $args[]=$status; }
}
// دسترسی نمایشی نیز باید دقیقاً با دامنهٔ مجاز ثبت هماهنگ باشد.
// اگر زیرمجموعه‌ای وجود ندارد، به‌جای نمایش همهٔ کارکنان نتیجه تهی است.
if (!$isRealAdmin) {
    $scopeIds=array_map('intval',personnel_descendants($pdo,(int)$actor['id']));
    $scopeIds=array_values(array_filter($scopeIds,static fn($id)=>$id>0));
    if (!$scopeIds) $sql.=' AND 1=0';
    else {
        $sql.=' AND u.id IN ('.implode(',',array_fill(0,count($scopeIds),'?')).')';
        array_push($args,...$scopeIds);
    }
}
$sql.=' ORDER BY u.last_name,u.first_name LIMIT 500';
$q=$pdo->prepare($sql);$q->execute($args);$rows=$q->fetchAll();
$labels=['present'=>'حاضر','absent'=>'غایب','late'=>'تأخیر','leave'=>'مرخصی'];
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>انتخاب تاریخ و وضعیت</h2>
<p class="help-text"><?= $isRealAdmin?'مدیر می‌تواند امروز و گذشته را اصلاح کند؛ برای گذشته توضیح الزامی است.':'شما فقط می‌توانید حضور امروزِ زیرمجموعه‌های خود را ثبت کنید.' ?></p>
<form method="get" class="filters" style="grid-template-columns:1fr 1fr auto">
<div class="filter-item"><label>تاریخ (شمسی یا میلادی)</label><input class="jalali-date" readonly name="date" value="<?=e(jalali_date_display($date))?>" required></div>
<div class="filter-item"><label>وضعیت</label><select name="status"><option value="">همه وضعیت‌ها</option>
<?php foreach ($labels+['unmarked'=>'ثبت‌نشده'] as $key=>$label): ?><option value="<?=e($key)?>" <?=$status===$key?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select></div>
<button class="btn" type="submit">نمایش</button></form></section>
<section class="card"><h2>وضعیت پرسنل در <?=e(jalali_date_display($date))?></h2>
<div class="alert alert-info">ثبت حضور برای روز غیرکاری نیازمند یادداشت است. برای اصلاح روزهای گذشته، دلیل اصلاح حداقل ۱۰ نویسه اجباری است.</div>
<div class="table-wrap"><table><thead><tr><th>پرسنل</th><th>وضعیت فعلی</th><th>ویرایش ثبت</th></tr></thead><tbody>
<?php foreach ($rows as $r):
  $rec=$r['id']===null?null:$r;
  $selected=$rec['status']??'present';
?>
<tr><td><strong><?=e(full_name($r))?></strong><small class="table-subtext"><?=e($r['custom_position_title']?:($r['position_title']??'تعریف‌نشده'))?></small></td>
<td><?=e($labels[$rec['status']??'']??'ثبت‌نشده')?></td>
<td><form method="post" class="filters" style="grid-template-columns:repeat(2,minmax(120px,1fr));gap:8px">
<?=csrf_field()?><input type="hidden" name="target_user_id" value="<?=(int)$r['user_id']?>">
<input type="hidden" name="attendance_date" value="<?=e($date)?>">
<input type="hidden" name="fingerprint" value="<?=e(personnel_record_fingerprint($rec))?>">
<label>وضعیت<select name="status"><?php foreach ($labels as $key=>$label): ?><option value="<?=e($key)?>" <?=$selected===$key?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select></label>
<label>ورود<input type="time" name="check_in" value="<?=e(substr((string)($rec['check_in']??''),0,5))?>"></label>
<label>خروج<input type="time" name="check_out" value="<?=e(substr((string)($rec['check_out']??''),0,5))?>"></label>
<label>یادداشت<input name="note" maxlength="500" value="<?=e($rec['note']??'')?>"></label>
<?php if ($date<$today): ?><label style="grid-column:span 2">دلیل اصلاح گذشته (الزامی)<input name="reason" maxlength="500" required minlength="10" placeholder="شرح علت تغییر"></label><?php else: ?><input type="hidden" name="reason" value=""><?php endif; ?>
<button class="btn small" type="submit">ذخیره / اصلاح</button></form></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="3" class="empty">پرسنلی با این فیلتر پیدا نشد.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
