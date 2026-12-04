<?php
/**
 * راهنمای فایل: admin/teachers.php
 * مسئولیت: فرم ثبت و ویرایش پرسنل و رابطهٔ مدیریتی؛ واگذاری تغییردهندهٔ دامنه فقط برای مدیر اصلی.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/student_registration_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: personnel_positions, personnel_profiles, personnel_workdays, position_id, teaching_assignments, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/student_registration_helpers.php';
$adminActor=require_admin();
$realAdmin=($adminActor['role']==='admin');
$pageTitle = 'مدیریت پرسنل';
$edit = null;
$workdaySelection=[0,1,2,3,4,5];
$workdayNames=['شنبه','یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه'];
$positions = $pdo->query("SELECT id,title FROM personnel_positions WHERE active=1 ORDER BY id")->fetchAll();
$staff = $pdo->query("SELECT u.id,u.first_name,u.last_name,u.username,p.title position_title FROM users u LEFT JOIN personnel_profiles pp ON pp.user_id=u.id LEFT JOIN personnel_positions p ON p.id=pp.position_id WHERE u.role='teacher' AND u.active=1 ORDER BY u.last_name,u.first_name")->fetchAll();
if (is_post()) {
 verify_csrf(); $action=post_string('action',30);
 try {
  if ($action==='reset_password') {
   if(!$realAdmin) { http_response_code(403); exit('فقط مدیر اصلی اجازه بازنشانی رمز را دارد.'); }
   $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: 0;
   $new=(string)($_POST['new_password']??'');
   $confirm=(string)($_POST['confirm_password']??'');
   if($id<1 || strlen($new)<12 || strlen($new)>128 || !hash_equals($new,$confirm)) throw new RuntimeException('رمز جدید باید ۱۲ تا ۱۲۸ نویسه باشد و با تکرار آن مطابقت داشته باشد.');
   if(!preg_match('/[A-Za-z]/',$new) || !preg_match('/[0-9]/',$new)) throw new RuntimeException('رمز جدید باید حاوی حرف انگلیسی و عدد باشد.');
   $pdo->beginTransaction();
   $q=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' FOR UPDATE");$q->execute([$id]);
   if(!$q->fetchColumn()) throw new RuntimeException('حساب پرسنل یافت نشد.');
   $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$id]);
   $pdo->prepare('INSERT INTO personnel_password_state(user_id,auth_version,must_change_password) VALUES(?,2,1) ON DUPLICATE KEY UPDATE auth_version=auth_version+1,must_change_password=1')->execute([$id]);
   $pdo->prepare("INSERT INTO personnel_password_events(user_id,actor_user_id,action) VALUES(?,?,'admin_reset')")->execute([$id,(int)$adminActor['id']]);
   $pdo->commit();
   set_flash('success','رمز جدید ثبت شد؛ نشست‌های قبلی این همکار باطل شده و در ورود بعدی باید رمز را تغییر دهد.');
   redirect('admin/teachers.php');
  } elseif ($action==='save') {
   $id=(int)($_POST['id']??0); $username=post_string('username',80); $first=post_string('first_name',100); $last=post_string('last_name',100); $phone=post_string('phone',40); $password=(string)($_POST['password']??'');
   $positionId=(int)($_POST['position_id']??0); $custom=post_string('custom_position_title',120); $managerId=(int)($_POST['manager_user_id']??0); $code=post_string('personnel_code',60); $nationalRaw=post_string('national_code',20); $nationalCode=$nationalRaw!==''?registration_national_code($nationalRaw):null; $emergencyRaw=post_string('emergency_mobile',24); $emergencyPhone=$emergencyRaw!==''?registration_mobile($emergencyRaw):null; $note=post_string('notes',500); $attendanceShift=post_string('attendance_shift',20); if(!in_array($attendanceShift,['morning','afternoon','both'],true)) $attendanceShift='morning';
   if(!$username||!$first||!$last) throw new RuntimeException('نام کاربری، نام و نام خانوادگی الزامی است.');
   if(($nationalRaw!=='' && $nationalCode===null) || ($emergencyRaw!=='' && $emergencyPhone===null)) throw new RuntimeException('کد ملی یا موبایل اضطراری معتبر نیست.');
   if(!$positionId && !$custom) throw new RuntimeException('سمت را انتخاب کنید یا عنوان سمت جدید را وارد کنید.');
   if(!$id && strlen($password)<10) throw new RuntimeException('رمز عبور حساب جدید باید حداقل ۱۰ نویسه باشد.');
   if($id>0 && $password!=='') throw new RuntimeException('برای تغییر رمز همکار موجود از دکمه بازنشانی رمز استفاده کنید.');
   if($managerId===$id && $id>0) throw new RuntimeException('هر فرد نمی‌تواند مسئول مستقیم خودش باشد.');
   if($managerId>0) { $chk=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' AND active=1");$chk->execute([$managerId]);if(!$chk->fetchColumn()) throw new RuntimeException('مسئول مستقیم انتخاب‌شده معتبر نیست.'); }
   $rawWorkdays=$_POST['workdays']??[];
   if(!is_array($rawWorkdays)) throw new RuntimeException('روزهای کاری معتبر نیست.');
   $workdays=[];
   foreach($rawWorkdays as $dayValue) {
    if(!is_string($dayValue) || !preg_match('/^[0-5]$/D',$dayValue)) throw new RuntimeException('روز کاری نامعتبر است.');
    $workdays[(int)$dayValue]=(int)$dayValue;
   }
   $pdo->beginTransaction();
   if(!$realAdmin){
     // مجوز ویرایش مشخصات پرسنل اجازه تغییر سلسله‌مراتب سازمانی را نمی‌دهد.
     // رابطهٔ manager_user_id در مسیر teacher/personnel.php خودْ دسترسی می‌سازد.
     if ($custom!=='') throw new RuntimeException('تعریف سمت سفارشی فقط توسط مدیر اصلی انجام می‌شود.');
     if ($id===0 && $managerId>0) throw new RuntimeException('انتخاب مسئول مستقیم برای همکار جدید فقط توسط مدیر اصلی مجاز است.');
     if ($id>0) {
         $oldManagerStmt=$pdo->prepare('SELECT manager_user_id FROM personnel_profiles WHERE user_id=? FOR UPDATE');
         $oldManagerStmt->execute([$id]);
         $oldManager=(int)($oldManagerStmt->fetchColumn()?:0);
         if ($managerId!==$oldManager) throw new RuntimeException('تغییر مسئول مستقیم فقط توسط مدیر اصلی مجاز است.');
     }
     // معاون کمک‌مدیر فقط همکاران آموزشی عادی را مدیریت می‌کند.
     $safePositionStmt=$pdo->prepare('SELECT title FROM personnel_positions WHERE id=? AND active=1');
     $safePositionStmt->execute([$positionId]);
     if (!in_array((string)$safePositionStmt->fetchColumn(),['دبیر','هنرآموز'],true))
         throw new RuntimeException('اعطا یا تغییر سمت‌های سرپرستی/مدیریتی فقط برای مدیر اصلی مجاز است.');
     if($id===(int)$adminActor['id']) throw new RuntimeException('برای اصلاح حساب خود با مدیر اصلی هماهنگ کنید.');
     if($id>0){
       $target=$pdo->prepare("SELECT pp.position_id,pos.title FROM users u LEFT JOIN personnel_profiles pp ON pp.user_id=u.id LEFT JOIN personnel_positions pos ON pos.id=pp.position_id WHERE u.id=? AND u.role='teacher' FOR UPDATE");
       $target->execute([$id]);$oldProfile=$target->fetch();$oldPosition=$oldProfile['position_id']??false;
       if(!$oldProfile) throw new RuntimeException('حساب پرسنل یافت نشد.');
       if (!in_array((string)($oldProfile['title']??''),['دبیر','هنرآموز'],true)) throw new RuntimeException('ویرایش همکار با سمت مدیریتی فقط توسط مدیر اصلی مجاز است.');
       if(personnel_has_delegated_rights($pdo,$id,(int)$oldPosition)) throw new RuntimeException('ویرایش حساب دارای دسترسی مدیریتی فقط برای مدیر اصلی مجاز است.');
     }
     if($password!=='' && $id>0) throw new RuntimeException('بازنشانی رمز پرسنل موجود فقط برای مدیر اصلی مجاز است.');
   }
   if($id>0 && $managerId>0) {
    $cursor=$managerId;$visited=[];
    while($cursor>0) {
     if($cursor===$id || isset($visited[$cursor])) throw new RuntimeException('ساختار مسئول مستقیم دارای چرخه است.');
     $visited[$cursor]=true;
     $q=$pdo->prepare('SELECT manager_user_id FROM personnel_profiles WHERE user_id=? FOR UPDATE');$q->execute([$cursor]);
     $cursor=(int)$q->fetchColumn();
    }
   }
   if($custom!=='') { $st=$pdo->prepare('SELECT id FROM personnel_positions WHERE title=?');$st->execute([$custom]);$found=(int)$st->fetchColumn(); if(!$found){$st=$pdo->prepare('INSERT INTO personnel_positions(title,is_system) VALUES(?,0)');$st->execute([$custom]);$found=(int)$pdo->lastInsertId();} $positionId=$found; }
   if(!$realAdmin && personnel_has_delegated_rights($pdo,0,$positionId)) throw new RuntimeException('تخصیص سمت دارای مجوز مدیریتی فقط توسط مدیر اصلی امکان‌پذیر است.');
   $previousPhone=null; if($id>0){$oldPhoneQuery=$pdo->prepare('SELECT phone FROM users WHERE id=? FOR UPDATE');$oldPhoneQuery->execute([$id]);$previousPhone=$oldPhoneQuery->fetchColumn();}
   if($id) {
    $st=$pdo->prepare("UPDATE users SET username=?,first_name=?,last_name=?,phone=? WHERE id=? AND role='teacher'");$st->execute([$username,$first,$last,$phone?:null,$id]);
   } else { $st=$pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,phone) VALUES(?,?,'teacher',?,?,?)");$st->execute([$username,password_hash($password,PASSWORD_DEFAULT),$first,$last,$phone?:null]);$id=(int)$pdo->lastInsertId(); }
   $st=$pdo->prepare('INSERT INTO personnel_profiles(user_id,position_id,manager_user_id,personnel_code,notes,attendance_shift) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE position_id=VALUES(position_id),manager_user_id=VALUES(manager_user_id),personnel_code=VALUES(personnel_code),notes=VALUES(notes),attendance_shift=VALUES(attendance_shift)');$st->execute([$id,$positionId?:null,$managerId?:null,$code?:null,$note?:null,$attendanceShift]);
   $pdo->prepare('UPDATE personnel_profiles SET national_code=?,emergency_mobile=? WHERE user_id=?')->execute([$nationalCode,$emergencyPhone,$id]);
   
   if($previousPhone!==null && (string)$previousPhone!==$phone) $pdo->prepare('UPDATE personnel_profiles SET mobile_verified_at=NULL WHERE user_id=?')->execute([$id]);
   $positionQuery=$pdo->prepare('SELECT title FROM personnel_positions WHERE id=? AND active=1 FOR UPDATE');
   $positionQuery->execute([$positionId]);$actualTitle=(string)$positionQuery->fetchColumn();
   if($actualTitle==='') throw new RuntimeException('سمت انتخاب‌شده فعال نیست.');
   if(!in_array($actualTitle,['دبیر','هنرآموز'],true)){
    if(!$workdays) throw new RuntimeException('برای پرسنل غیرتدریسی حداقل یک روز کاری انتخاب کنید.');
    $pdo->prepare('DELETE FROM personnel_workdays WHERE user_id=?')->execute([$id]);
    $ins=$pdo->prepare('INSERT INTO personnel_workdays(user_id,weekday) VALUES(?,?)');
    foreach($workdays as $weekday) $ins->execute([$id,$weekday]);
   }
   $pdo->commit();set_flash('success','اطلاعات پرسنل، سمت، مسئول مستقیم، شیفت و روزهای کاری ذخیره شد.');redirect('admin/teachers.php');
  } elseif($action==='toggle') {
    $toggleId=(int)($_POST['id']??0);
    if(!$realAdmin){
      $q=$pdo->prepare("SELECT pp.position_id,pos.title FROM users u LEFT JOIN personnel_profiles pp ON pp.user_id=u.id LEFT JOIN personnel_positions pos ON pos.id=pp.position_id WHERE u.id=? AND u.role='teacher'");$q->execute([$toggleId]);$row=$q->fetch();
      if($toggleId===(int)$adminActor['id'] || !$row || !in_array((string)($row['title']??''),['دبیر','هنرآموز'],true) || personnel_has_delegated_rights($pdo,$toggleId,(int)($row['position_id']??0))) throw new RuntimeException('تغییر وضعیت این حساب فقط برای مدیر اصلی مجاز است.');
    }
    $pdo->prepare("UPDATE users SET active=1-active WHERE id=? AND role='teacher'")->execute([(int)($_POST['id']??0)]);set_flash('success','وضعیت پرسنل تغییر کرد.');redirect('admin/teachers.php'); }
 } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack();set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e)); }
}
if(isset($_GET['edit'])) { $st=$pdo->prepare("SELECT u.*,pp.position_id,pp.manager_user_id,pp.personnel_code,pp.national_code,pp.emergency_mobile,pp.mobile_verified_at,pp.notes,pp.custom_position_title,pp.attendance_shift FROM users u LEFT JOIN personnel_profiles pp ON pp.user_id=u.id WHERE u.id=? AND u.role='teacher'");$st->execute([(int)$_GET['edit']]);$edit=$st->fetch()?:null; if($edit){$daysQ=$pdo->prepare('SELECT weekday FROM personnel_workdays WHERE user_id=?');$daysQ->execute([(int)$edit['id']]);$savedDays=array_map('intval',$daysQ->fetchAll(PDO::FETCH_COLUMN));if($savedDays)$workdaySelection=$savedDays;} }
$q=trim((string)($_GET['q']??''));$sql="SELECT u.*,pp.position_id,pp.manager_user_id,pp.personnel_code,pp.national_code,pp.emergency_mobile,pp.mobile_verified_at,pp.attendance_shift,p.title position_title,m.first_name manager_first,m.last_name manager_last,(SELECT COUNT(*) FROM teaching_assignments ta WHERE (ta.teacher_user_id=u.id OR ta.co_teacher_user_id=u.id) AND ta.active=1) assignment_count FROM users u LEFT JOIN personnel_profiles pp ON pp.user_id=u.id LEFT JOIN personnel_positions p ON p.id=pp.position_id LEFT JOIN users m ON m.id=pp.manager_user_id WHERE u.role='teacher'";$params=[];if($q!==''){$sql.=' AND (u.username LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR p.title LIKE ?)';$t='%'.$q.'%';array_push($params,$t,$t,$t,$t);}$sql.=' ORDER BY u.last_name,u.first_name LIMIT 500';$st=$pdo->prepare($sql);$st->execute($params);$rows=$st->fetchAll();
$resetTarget=null;
if($realAdmin && isset($_GET['reset'])){
 $resetId=filter_var($_GET['reset'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: 0;
 if($resetId>0){$st=$pdo->prepare("SELECT id,first_name,last_name,username FROM users WHERE id=? AND role='teacher'");$st->execute([$resetId]);$resetTarget=$st->fetch()?:null;}
}
require __DIR__.'/../includes/header.php';
?>
<?php if($resetTarget):?>
<section class="card" id="personnel-password-reset"><h2>بازنشانی رمز عبور — <?=e(full_name($resetTarget))?></h2>
<p class="help-text">این عملیات فقط برای مدیر اصلی است. رمز قبلی قابل مشاهده نیست. پس از ثبت، همه نشست‌های فعلی این همکار باطل و تغییر رمز در ورود بعدی الزامی می‌شود.</p>
<form method="post" autocomplete="off" onsubmit="return confirm('رمز این همکار بازنشانی شود و نشست‌های قبلی او باطل شوند؟')">
<?=csrf_field()?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?=(int)$resetTarget['id']?>">
<div class="form-grid"><div class="field"><label>رمز موقت جدید (۱۲ نویسه یا بیشتر، حرف انگلیسی و عدد)</label><input type="password" name="new_password" minlength="12" maxlength="128" autocomplete="new-password" required></div>
<div class="field"><label>تکرار رمز موقت</label><input type="password" name="confirm_password" minlength="12" maxlength="128" autocomplete="new-password" required></div></div>
<div class="actions"><button type="submit" class="btn">تأیید بازنشانی رمز</button><a class="btn secondary" href="<?=e(url('admin/teachers.php'))?>">انصراف</a></div></form></section>
<?php endif;?>
<div class="grid"><div class="col-4"><section class="card"><h2><?= $edit?'ویرایش پرسنل':'افزودن پرسنل' ?></h2>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=e($edit['id']??0)?>"><div class="form-grid">
<div class="field full"><label>نام</label><input name="first_name" value="<?=e($edit['first_name']??'')?>" required></div><div class="field full"><label>نام خانوادگی</label><input name="last_name" value="<?=e($edit['last_name']??'')?>" required></div><div class="field full"><label>نام کاربری</label><input name="username" value="<?=e($edit['username']??'')?>" autocomplete="off" required></div><div class="field full"><label>شماره تماس</label><input name="phone" value="<?=e($edit['phone']??'')?>"></div>
<div class="field full"><label>سمت</label><select name="position_id"><option value="0">انتخاب سمت پیش‌فرض</option><?php foreach($positions as $pos):?><option value="<?=$pos['id']?>" <?=((int)($edit['position_id']??0)===(int)$pos['id'])?'selected':''?>><?=e($pos['title'])?></option><?php endforeach;?></select></div><div class="field full"><label>یا عنوان سمت جدید</label><input name="custom_position_title" value="<?=e($edit['custom_position_title']??'')?>" placeholder="مثلاً مسئول فناوری"></div>
<div class="field full"><label>مسئول مستقیم</label><select name="manager_user_id"><option value="0">بدون مسئول مستقیم</option><?php foreach($staff as $person):if((int)$person['id']===(int)($edit['id']??0))continue;?><option value="<?=$person['id']?>" <?=((int)($edit['manager_user_id']??0)===(int)$person['id'])?'selected':''?>><?=e(trim($person['first_name'].' '.$person['last_name'].' — '.($person['position_title']??'بدون سمت')))?></option><?php endforeach;?></select><small>ساختار گزارش‌گیری براساس این ارتباط تعیین می‌شود.</small></div>
<div class="field full"><label>کد پرسنلی (اختیاری)</label><input name="personnel_code" value="<?=e($edit['personnel_code']??'')?>"></div><div class="field full"><label>کد ملی</label><input name="national_code" maxlength="10" inputmode="numeric" value="<?=e($edit['national_code']??'')?>"></div><div class="field full"><label>موبایل اضطراری</label><input name="emergency_mobile" maxlength="16" inputmode="tel" value="<?=e($edit['emergency_mobile']??'')?>"></div><div class="field full" id="attendance-shift-field"><label>شیفت حضور مسئول</label><select name="attendance_shift"><option value="morning" <?=($edit['attendance_shift']??'morning')==='morning'?'selected':''?>>صبح</option><option value="afternoon" <?=($edit['attendance_shift']??'morning')==='afternoon'?'selected':''?>>عصر</option><option value="both" <?=($edit['attendance_shift']??'morning')==='both'?'selected':''?>>هر دو شیفت</option></select><small>برای معاونین، سرپرست کارگاه و مشاور تنظیم می‌شود؛ حضور دبیر و هنرآموز از برنامه درسی اختصاص‌یافته مشخص می‌شود.</small></div><div class="field full" id="workdays-field"><label>روزهای کاری پرسنل غیرتدریسی</label><div class="actions" style="flex-wrap:wrap;gap:10px">
<?php foreach($workdayNames as $weekday=>$dayName):?><label style="display:inline-flex;align-items:center;gap:5px;font-weight:normal"><input type="checkbox" name="workdays[]" value="<?=$weekday?>" <?=in_array($weekday,$workdaySelection,true)?'checked':''?>> <?=e($dayName)?></label><?php endforeach;?></div><small>برای مدیر، معاون و سایر پرسنل غیرتدریسی حداقل یک روز را انتخاب کنید. برای دبیر و هنرآموز روز کاری از برنامه هفتگی درس استخراج می‌شود.</small></div><div class="field full"><label>یادداشت</label><textarea name="notes" rows="2"><?=e($edit['notes']??'')?></textarea></div><?php if(!$edit):?><div class="field full"><label>رمز عبور (حداقل ۱۰ نویسه)</label><input type="password" name="password" autocomplete="new-password" required minlength="10"></div><?php endif;?></div><div class="actions"><button class="btn">ذخیره پرسنل</button><?php if($edit):?><a class="btn secondary" href="<?=e(url('admin/teachers.php'))?>">انصراف</a><?php endif;?></div></form></section></div>
<div class="col-8"><section class="card"><h2>فهرست پرسنل</h2><?php if($realAdmin):?><p class="help-text"><a href="<?=e(url('admin/staff_registrations.php'))?>">بررسی درخواست‌های فعال‌سازی همکاران</a></p><?php endif;?><form method="get" class="filters" style="grid-template-columns:1fr auto"><div class="filter-item"><label>جستجو</label><input name="q" value="<?=e($q)?>" placeholder="نام، نام کاربری یا سمت"></div><div><button class="btn">جستجو</button></div></form><div class="table-wrap" style="margin-top:14px"><table><thead><tr><th>نام و نام خانوادگی</th><th>سمت</th><th>مسئول مستقیم</th><th>شیفت حضور</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td><?=e(full_name($r))?><small class="table-subtext"><?=e($r['username'])?></small><?php if(!empty($r['national_code'])):?><small class="table-subtext">کد ملی: <?=e(persian_digits($r['national_code']))?></small><?php endif;?><?php if(!empty($r['mobile_verified_at'])):?><small class="table-subtext" style="color:#047857">موبایل تأییدشده</small><?php endif;?></td><td><?=e($r['position_title']??'سمت تعریف نشده')?></td><td><?=e(trim(($r['manager_first']??'').' '.($r['manager_last']??''))?:'—')?></td><td><?=preg_match('/معاون|سرپرست|مشاور/',(string)($r['position_title']??''))?e(['morning'=>'صبح','afternoon'=>'عصر','both'=>'صبح و عصر'][$r['attendance_shift']??'morning']??'صبح'):'—'?></td><td><?=$r['active']?'<span class="badge success">فعال</span>':'<span class="badge">غیرفعال</span>'?></td><td><div class="actions compact-actions"><a class="btn small secondary" href="<?=e(url('admin/teachers.php?edit='.$r['id']))?>">ویرایش</a><?php if($realAdmin):?><a class="btn small secondary" href="<?=e(url('admin/teachers.php?reset='.$r['id']))?>">ریست رمز</a><a class="btn small secondary" href="<?=e(url('admin/data_cleanup.php?type=teacher&id='.$r['id']))?>">بررسی حذف</a><?php endif; ?><a class="btn small" href="<?=e(url('admin/teacher_profile.php?id='.$r['id']))?>">تخصیص درس</a><form class="inline-form" method="post"><?=csrf_field()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn small secondary"><?=$r['active']?'غیرفعال‌سازی':'فعال‌سازی'?></button></form></div></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="6" class="empty">پرسنلی ثبت نشده است.</td></tr><?php endif;?></tbody></table></div></section></div></div>
<script>
(()=>{const pos=document.querySelector('[name=position_id]'),custom=document.querySelector('[name=custom_position_title]'),box=document.getElementById('attendance-shift-field'),workdays=document.getElementById('workdays-field');if(!box)return;const titles=<?=json_encode(array_column($positions,'title'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;function update(){const title=(custom?.value.trim()||titles[(pos?.selectedIndex||0)-1]||'');const needed=/معاون|سرپرست|مشاور/.test(title);box.hidden=!needed;if(workdays)workdays.hidden=(title==='دبیر'||title==='هنرآموز');}pos?.addEventListener('change',()=>{if(custom)custom.value='';update()});custom?.addEventListener('input',update);update();})();
</script>
<?php require __DIR__.'/../includes/footer.php'; ?>
