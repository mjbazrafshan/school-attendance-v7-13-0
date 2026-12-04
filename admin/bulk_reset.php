<?php
/** Primary-admin-only staged reset of disposable academic test records. */
require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
if(PHP_SAPI!=='cli' && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off')){
    http_response_code(403);exit('عملیات حذف فقط از طریق HTTPS مجاز است.');
}
require_once __DIR__.'/../includes/academic_bulk_reset.php';
$pageTitle='پاک‌سازی گروهی اطلاعات آزمایشی';
$modes=academic_reset_modes();
$modeInput=$_POST['mode']??$_GET['mode']??'attendance';
$mode=is_string($modeInput)?$modeInput:'attendance';
if(!isset($modes[$mode]))$mode='attendance';
if(is_post()){
    verify_csrf();
    try {
        $action=post_string('action',20);
        if($action==='preview'){
            $counts=academic_reset_counts($pdo,$mode);
            $blockers=academic_reset_blockers($pdo,$mode);
            $_SESSION['academic_reset_preview']=[
                'mode'=>$mode,'digest'=>academic_reset_digest($mode,$counts,$blockers,academic_reset_fingerprint($pdo,$mode)),'at'=>time(),
            ];
            set_flash($blockers?'error':'success',$blockers?'وابستگی مالی وجود دارد. پاک‌سازی کلاس‌ها مجاز نیست.':'پیش‌نمایش ثبت شد. قبل از حذف، فهرست را بررسی کنید.');
        }elseif($action==='execute'){
            $preview=$_SESSION['academic_reset_preview']??[];
            unset($_SESSION['academic_reset_preview']);
            if(!is_array($preview) || ($preview['mode']??null)!==$mode || time()-(int)($preview['at']??0)>600 || time()<(int)($preview['at']??0))throw new RuntimeException('پیش‌نمایش معتبر نیست یا منقضی شده است.');
            $phrase='DELETE TEST DATA '.$mode;
            if(post_string('confirmation',80)!==$phrase || ($_POST['backup_checked']??'')!=='1')throw new RuntimeException('عبارت تأیید و تأیید وجود بکاپ الزامی است.');
            $q=$pdo->prepare("SELECT password_hash FROM users WHERE id=? AND role='admin' AND active=1");
            $q->execute([(int)$actor['id']]);
            $hash=(string)($q->fetchColumn()?:'');
            if($hash==='' || !password_verify((string)($_POST['password']??''),$hash))throw new RuntimeException('رمز مدیر صحیح نیست.');
            $result=academic_reset_execute($pdo,(int)$actor['id'],$mode,(string)$preview['digest']);
            set_flash('success','عملیات پاک‌سازی تراکنشی انجام شد و تاریخچه مدیریتی ثبت گردید. تعداد مجموعه‌های پردازش‌شده: '.count($result));
            redirect('admin/bulk_reset.php?mode='.$mode);
        }else throw new RuntimeException('عملیات ناشناخته است.');
    }catch(Throwable $e){set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e));}
    redirect('admin/bulk_reset.php?mode='.$mode);
}
$counts=[];$blockers=[];
try {$counts=academic_reset_counts($pdo,$mode);$blockers=academic_reset_blockers($pdo,$mode);}catch(Throwable $e){$loadError='جدول‌های ارتقا ناقص‌اند یا دسترسی دیتابیس کافی نیست؛ ابتدا SQL نسخه جدید و نسخه‌های قبلی را بررسی کنید.';}
$preview=$_SESSION['academic_reset_preview']??[];
$ready=is_array($preview) && ($preview['mode']??null)===$mode && time()-(int)($preview['at']??0)<=600 && !$blockers && !isset($loadError) && hash_equals((string)($preview['digest']??''),academic_reset_digest($mode,$counts,$blockers,academic_reset_fingerprint($pdo,$mode)));
$recent=[];
try {$recent=$pdo->query('SELECT r.reset_mode,r.counts_json,r.occurred_at,CONCAT(u.first_name," ",u.last_name) actor FROM administrative_bulk_resets r JOIN users u ON u.id=r.actor_user_id ORDER BY r.id DESC LIMIT 10')->fetchAll();}catch(Throwable $ignore){}
require __DIR__.'/../includes/header.php';
?>
<section class="card">
<h2>پاک‌سازی اطلاعات آزمایشی آموزش</h2>
<div class="alert alert-warning"><strong>هشدار: حذف دائمی و بدون سطل بازیافت.</strong> فقط وقتی داده‌ها واقعاً آزمایشی‌اند استفاده کنید. پیش از اجرا، از تمام دیتابیس بکاپ رمزگذاری‌شده بگیرید و قابلیت بازیابی آن را در محیط آزمایشی بررسی کنید. این عملیات همه سال‌ها را شامل می‌شود.</div>
<p class="help-text">حساب مدیر، کارکنان، دانش‌آموزان، اطلاعات مالی، تاریخچه ورود، تنظیمات سامانه، سال‌ها، پایه‌ها و رشته‌ها حفظ می‌شوند. «حذف همه اطلاعات آموزشی» به معنای حذف حساب‌های حقیقی و داده‌های مالی نیست.</p>
<form method="get" class="filters"><div class="filter-item"><label>سطح پاک‌سازی</label><select name="mode"><?php foreach($modes as $k=>$label):?><option value="<?=e($k)?>" <?=$mode===$k?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></div><button class="btn secondary">نمایش پیش‌نمایش</button></form>
<?php if(isset($loadError)):?><div class="alert alert-warning"><?=e($loadError)?></div><?php else:?>
<div class="table-wrap" style="margin-top:14px"><table><thead><tr><th>مجموعه داده</th><th>رکورد قبل از حذف</th></tr></thead><tbody><?php foreach($counts as $table=>$n):?><tr><td><code><?=e($table)?></code></td><td><?=e(persian_digits((string)$n))?></td></tr><?php endforeach;?></tbody></table></div>
<?php if($blockers):?><div class="alert alert-warning"><strong>مانع مالی:</strong> کلاس‌های هدف در <?=e(implode('، ',array_map(static fn($k,$n)=>$k.' ('.$n.')',array_keys($blockers),array_values($blockers))))?> سابقه دارند. این سطح پاک‌سازی مسدود است؛ می‌توانید سطح ۱ یا ۲ را انتخاب کنید.</div><?php endif;?>
<form method="post" style="margin-top:14px"><?=csrf_field()?><input type="hidden" name="action" value="preview"><input type="hidden" name="mode" value="<?=e($mode)?>"><button class="btn secondary" type="submit">ثبت پیش‌نمایش و درخواست تأیید</button></form>
<?php if($ready):?><section class="card" style="margin-top:14px;border:1px solid #f59e0b"><h3>تأیید نهایی حذف — فقط مدیر اصلی</h3><p class="help-text">پیش‌نمایش برای همین مجموعه و حداکثر ۱۰ دقیقه اعتبار دارد. اگر رکوردها تغییر کرده باشند، سرور عملیات را متوقف می‌کند.</p>
<form method="post" onsubmit="return confirm('حذف دائمی اطلاعات آزمایشی انجام شود؟')"><?=csrf_field()?><input type="hidden" name="action" value="execute"><input type="hidden" name="mode" value="<?=e($mode)?>">
<label class="checkbox-row" style="display:flex;gap:8px;align-items:center;margin:14px 0"><input type="checkbox" name="backup_checked" value="1" required> از دیتابیس بکاپ کامل گرفته‌ام و امکان بازیابی را بررسی کرده‌ام.</label>
<div class="form-grid"><div class="field"><label>عبارت دقیق تأیید: <code><?=e('DELETE TEST DATA '.$mode)?></code></label><input name="confirmation" dir="ltr" autocomplete="off" required></div><div class="field"><label>رمز عبور مدیر</label><input type="password" name="password" required autocomplete="current-password"></div></div><button class="btn" type="submit">حذف قطعی این مجموعه آزمایشی</button></form></section><?php endif;?><?php endif;?>
</section>
<?php if($recent):?><section class="card"><h2>۱۰ پاک‌سازی اخیر</h2><div class="table-wrap"><table><thead><tr><th>زمان</th><th>سطح</th><th>اجراکننده</th></tr></thead><tbody><?php foreach($recent as $r):?><tr><td><?=e(jalali_date_display(substr($r['occurred_at'],0,10)).' '.substr($r['occurred_at'],11,8))?></td><td><?=e($modes[$r['reset_mode']]??$r['reset_mode'])?></td><td><?=e($r['actor'])?></td></tr><?php endforeach;?></tbody></table></div></section><?php endif;?>
<?php require __DIR__.'/../includes/footer.php';
