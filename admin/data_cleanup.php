<?php
/**
 * راهنمای فایل: admin/data_cleanup.php
 * مسئولیت: فهرست وابستگی‌های حذف، پیش‌نمایش و عملیات پاک‌سازی کنترل‌شده.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/cleanup_test_teacher.php, /../includes/data_cleanup.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: administrative_deletions, grades, majors, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$actor=require_real_admin();require_once __DIR__.'/../includes/data_cleanup.php';require_once __DIR__.'/../includes/cleanup_test_teacher.php';
$pageTitle='مرکز پاک‌سازی و حذف اطلاعات';
$entities=cleanup_entities();
$type=(string)($_GET['type']??'student');if(!isset($entities[$type]))$type='student';
$q=trim((string)($_GET['q']??''));if(strlen($q)>100)$q=substr($q,0,100);
$id=(int)($_GET['id']??0);
if(is_post()){
 verify_csrf();
 try {
    $postType=post_string('entity_type',50);
    $postId=(int)($_POST['entity_id']??0);
    $testTeacherPurge=$postType==='teacher' && (string)($_POST['purge_test_teacher']??'')==='1';
    $confirm=post_string('confirm',80);
    $expectedConfirm=$testTeacherPurge?'PURGE TEST TEACHER '.$postId:'DELETE '.$postId;
    if(!isset($entities[$postType]) || $postId<1 || $confirm!==$expectedConfirm)throw new RuntimeException('برای حذف باید عبارت تأیید دقیق را وارد کنید.');
    if($testTeacherPurge && (string)($_POST['demo_acknowledged']??'')!=='1')throw new RuntimeException('تأیید آزمایشی‌بودن تمام اطلاعات مرتبط الزامی است.');
    $password=is_string($_POST['password']??null)?$_POST['password']:'';
    $st=$pdo->prepare("SELECT password_hash FROM users WHERE id=? AND role='admin' AND active=1");$st->execute([(int)$actor['id']]);
    $hash=(string)$st->fetchColumn();
    if($hash==='' || !password_verify($password,$hash))throw new RuntimeException('رمز عبور مدیر صحیح نیست.');
    if($testTeacherPurge){
       cleanup_test_teacher_execute($pdo,(int)$actor['id'],$postId);
    }else{
       $purge=isset($_POST['purge_history']) && (string)$_POST['purge_history']==='1';
       cleanup_execute($pdo,(int)$actor['id'],$postType,$postId,$purge);
    }
    set_flash('success','رکورد انتخابی حذف شد. خلاصه عملیات در گزارش حذف‌های مدیریتی ثبت شد.');
    redirect('admin/data_cleanup.php?type='.rawurlencode($postType));
 }catch(Throwable $e){set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e));}
 $type=isset($entities[$postType??''])?$postType:'student';$id=$postId??0;
 redirect('admin/data_cleanup.php?type='.rawurlencode($type).($id>0?'&id='.$id:''));
}
$def=$entities[$type];
// Show the full educational class identity while keeping the original table-only
// whitelist used by the controlled delete service untouched.
$extraClassColumns=$type==='class'
    ? ',(SELECT g.name FROM grades g WHERE g.id=grade_id) grade_name,(SELECT m.title FROM majors m WHERE m.id=major_id) major_title,name class_name,code class_code'
    : '';
$like='%'.$q.'%';
$sql="SELECT id,{$def['label']} AS entity_name{$extraClassColumns} FROM `{$def['table']}` WHERE {$def['where']}";
$args=[];
if($q!==''){$sql.=" AND ({$def['label']} LIKE ? OR CAST(id AS CHAR) LIKE ?)";$args=[$like,$like];}
$sql.=' ORDER BY id DESC LIMIT 100';
$st=$pdo->prepare($sql);$st->execute($args);$rows=$st->fetchAll();
if ($type==='class') {
    foreach ($rows as &$row) $row['entity_name']=school_class_label($row).' · '.$row['class_code'];
    unset($row);
}
$target=null;$blockers=[];$counts=[];$teacherCounts=[];$teacherShared=0;
if($id>0){
 $st=$pdo->prepare("SELECT id,{$def['label']} AS entity_name{$extraClassColumns} FROM `{$def['table']}` WHERE id=? AND {$def['where']} LIMIT 1");
 $st->execute([$id]);$target=$st->fetch()?:null;
 if($type==='class' && $target)$target['entity_name']=school_class_label($target).' · '.$target['class_code'];
 if($target){
  try {if($type==='student')$counts=cleanup_student_counts($pdo,$id);else $blockers=cleanup_blockers($pdo,$type,$id);if($type==='teacher'){$teacherCounts=cleanup_test_teacher_preview($pdo,$id);$teacherShared=cleanup_test_teacher_shared($pdo,$id);}}
  catch(Throwable $e){set_flash('error','بررسی وابستگی‌ها با خطا مواجه شد. سلامت دیتابیس و کامل‌بودن ارتقاها را بررسی کنید؛ برای ایمنی، حذف متوقف شد.');$target=null;}
 }
}
$recent=$pdo->query('SELECT d.entity_type,d.entity_id,d.operation,d.performed_at,u.first_name,u.last_name FROM administrative_deletions d JOIN users u ON u.id=d.performed_by ORDER BY d.id DESC LIMIT 30')->fetchAll();
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>حذف کنترل‌شده اطلاعات</h2>
<div class="alert alert-warning">این قسمت فقط برای مدیر سامانه است. حذف قطعی قابل بازگشت نیست. پیش از حذف اطلاعات واقعی، از دیتابیس خروجی SQL بگیر. به‌جای حذف سوابق انضباطیِ واقعی از گزینه «ابطال» استفاده کن. حذف کلیه داده‌های یک دانش‌آموز می‌تواند آمار حضور و غیاب گذشته را تغییر دهد.</div>
<p class="help-text">رکورد را انتخاب کن؛ در مرحله بعد وابستگی‌ها و رمز مدیر بررسی می‌شوند. حذف معمولیِ رکوردهای دارای وابستگی ممنوع است. برای دانش‌آموز و همکار کاملاً آزمایشی، مسیر پاک‌سازی ویژه با تأیید چندمرحله‌ای پیش‌بینی شده است؛ داده‌های واقعی را حذف نکن.</p>
<form method="get" class="filters" style="grid-template-columns:1fr 2fr auto"><div class="filter-item"><label>نوع اطلاعات</label><select name="type" onchange="this.form.submit()">
<?php foreach($entities as $key=>$entity):?><option value="<?=e($key)?>" <?=$type===$key?'selected':''?>><?=e($entity['title'])?></option><?php endforeach;?></select></div>
<div class="filter-item"><label>جستجو بر اساس نام / کد / شناسه</label><input name="q" value="<?=e($q)?>" maxlength="100"></div><button class="btn">جستجو</button></form>
<div class="table-wrap" style="margin-top:12px"><table><thead><tr><th>شناسه</th><th>رکورد</th><th>انتخاب</th></tr></thead><tbody>
<?php foreach($rows as $row):?><tr><td><?=(int)$row['id']?></td><td><?=e($row['entity_name'])?></td><td><a class="btn small secondary" href="<?=e(url('admin/data_cleanup.php?type='.rawurlencode($type).'&id='.(int)$row['id']))?>">بررسی حذف</a></td></tr><?php endforeach; ?>
<?php if(!$rows):?><tr><td colspan="3">رکوردی یافت نشد.</td></tr><?php endif;?></tbody></table></div>
</section>
<?php if($target):?>
<section class="card"><h2>پیش‌نمایش حذف #<?=(int)$target['id']?></h2><p><strong><?=e($target['entity_name'])?></strong></p>
<?php if($type==='student'):?>
<p class="help-text">با حذف دانش‌آموز، حساب ورود، اطلاعات تماس، درخواست‌های ثبت‌نام و تاریخچه عضویت کلاس پاک می‌شوند. سوابق حضور و غیاب یا انضباطی تنها با فعال‌کردن تأیید ویژه پاک می‌شوند.</p>
<div class="table-wrap"><table><thead><tr><th>مجموعه مرتبط</th><th>تعداد</th></tr></thead><tbody><?php foreach($counts as $label=>$count):?><tr><td><?=e($label)?></td><td><?=(int)$count?></td></tr><?php endforeach;?></tbody></table></div>
<?php elseif($blockers):?><div class="alert alert-warning"><strong>حذف در این وضعیت مجاز نیست.</strong> اطلاعات مرتبط: <?php foreach($blockers as $key=>$count):?><?=e($key)?> (<?=(int)$count?>)، <?php endforeach;?> ابتدا وابستگی‌ها را از قسمت مربوط اصلاح کن.</div>
<?php else:?><div class="alert alert-info">وابستگیِ مانع حذف پیدا نشد؛ بررسی نهایی هنگام ثبت درخواست و داخل تراکنش تکرار می‌شود.</div><?php endif;?>
<?php if(!$blockers && $type!=='student' && cleanup_generated_children($type)):?>
<div class="note">با حذف این رکورد، فقط ارتباطات وابستهٔ تعریف‌شده (مانند نگاشت درس به پایه/رشته یا برنامه آزمون) نیز در همان تراکنش حذف می‌شوند. سوابق حضور، نمرات، کلاس‌ها و امور مالی دست‌نخورده می‌مانند.</div>
<?php endif;?>
<form method="post" onsubmit="return confirm('حذف قطعی و غیرقابل بازگشت است. مطمئن هستید؟')"><?=csrf_field()?><input type="hidden" name="entity_type" value="<?=e($type)?>"><input type="hidden" name="entity_id" value="<?=(int)$id?>">
<?php if($type==='student'):?><label class="checkbox-row" style="display:flex;gap:10px;align-items:center;margin:14px 0"><input type="checkbox" name="purge_history" value="1"><span><strong>اجازه حذف کامل سوابق حضور و انضباط دانش‌آموز</strong> — فقط برای اطلاعات آزمایشی و با آگاهی از تغییر گزارش‌ها</span></label><?php endif;?>
<div class="form-grid"><div class="field"><label>برای تأیید دقیقاً بنویس: <code><?=e('DELETE '.$id)?></code></label><input name="confirm" required autocomplete="off" dir="ltr" placeholder="<?=e('DELETE '.$id)?>"></div><div class="field"><label>رمز عبور مدیر</label><input name="password" type="password" autocomplete="current-password" required></div></div>
<button class="btn" type="submit" <?=($type!=='student' && $blockers)?'disabled':''?>>حذف قطعی این رکورد</button>
</form>
<?php if($type==='teacher' && $blockers):?>
<div style="margin-top:20px;padding-top:16px;border-top:1px solid #cbd5e1">
<h3>پاک‌سازی کامل همکار آزمایشی و سوابق تدریس اختصاصی</h3>
<div class="alert alert-warning">این عملیات تنها برای داده‌های کاملاً آزمایشی است؛ جلسات حضور، ثبت‌های دانش‌آموزان، آزمون‌ها و نمره‌های مرتبط با درس‌های اختصاصی این دبیر نیز حذف می‌شوند. دانش‌آموزان و درس‌های دیگر حذف نمی‌شوند. عملیات برگشت‌ناپذیر است؛ حتماً ابتدا از دیتابیس بکاپ بگیر.</div>
<div class="table-wrap"><table><thead><tr><th>نوع داده‌ای که پاک خواهد شد</th><th>تعداد</th></tr></thead><tbody>
<?php foreach($teacherCounts as $label=>$count):?><tr><td><?=e($label)?></td><td><?=e(persian_digits((string)$count))?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if($teacherShared):?>
<div class="alert alert-warning">این کاربر در <?=e(persian_digits((string)$teacherShared))?> تخصیص دارای دبیر مشترک حضور دارد. برای محافظت از سوابق دبیر دوم، پاک‌سازی کامل مسدود است.</div>
<?php else:?>
<p class="help-text">اگر این فرد در سوابق غیرمرتبطی نیز عملیات انجام داده باشد، همه تغییرات به‌طور خودکار بازگردانده می‌شوند و جزئیات مانع نمایش داده می‌شود.</p>
<form method="post" onsubmit="return confirm('تمام سوابق آزمایشی اختصاصی این دبیر و حساب او حذف خواهند شد. ادامه می‌دهید؟')">
<?=csrf_field()?>
<input type="hidden" name="entity_type" value="teacher"><input type="hidden" name="entity_id" value="<?=(int)$id?>"><input type="hidden" name="purge_test_teacher" value="1">
<label class="checkbox-row" style="display:flex;gap:10px;align-items:center;margin:14px 0"><input type="checkbox" name="demo_acknowledged" value="1" required><span>تأیید می‌کنم این کاربر و تمام جلسات، آزمون‌ها و نمره‌های نمایش‌داده‌شده آزمایشی هستند و بکاپ معتبر تهیه کرده‌ام.</span></label>
<div class="form-grid">
<div class="field"><label>برای تأیید دقیقاً بنویس: <code><?=e('PURGE TEST TEACHER '.$id)?></code></label><input name="confirm" required autocomplete="off" dir="ltr" placeholder="<?=e('PURGE TEST TEACHER '.$id)?>"></div>
<div class="field"><label>رمز عبور مدیر</label><input name="password" type="password" autocomplete="current-password" required></div>
</div>
<button type="submit" class="btn" style="background:#b91c1c;color:#fff">پاک‌سازی قطعی کاربر کاملاً آزمایشی</button>
</form>
<?php endif;?>
</div>
<?php endif;?>
</section>
<?php endif;?>
<section class="card"><h2>۳۰ حذف اخیر</h2><div class="table-wrap"><table><thead><tr><th>زمان</th><th>نوع</th><th>شناسه</th><th>اجراکننده</th></tr></thead><tbody><?php foreach($recent as $row):?><tr><td><?=e(jalali_date_display(substr((string)$row['performed_at'],0,10)).' · '.substr((string)$row['performed_at'],11,5))?></td><td><?=e($entities[$row['entity_type']]['title']??$row['entity_type'])?></td><td><?=(int)$row['entity_id']?></td><td><?=e($row['first_name'].' '.$row['last_name'])?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
