<?php
/**
 * مدیریت بکاپ و بازیابی کامل /admin/data_backup.php
 *
 * دسترسی: فقط مدیر اصلی. تولید بکاپ مستلزم رمز حساب + گذرواژه مستقل فایل است.
 * پیش‌نمایش بازیابی: پرونده رمزگذاری‌شده در temp خارج از DocumentRoot با permission=0600
 * نگهداری می‌شود. هیچ داده یا گذرواژه‌ای در session یا مسیر عمومی ذخیره نمی‌شود.
 * بازیابی: بررسی سازگاری schema، تأیید دوباره مدیر، قفل انحصاری، Maintenance،
 * تراکنش InnoDB، کنترل FK و باطل‌کردن همه نشست‌های قدیمی.
 */
require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
// دانلود داده‌های حساس فقط از طریق HTTPS مجاز است.
if(PHP_SAPI!=='cli' && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off')) {
    http_response_code(403);
    exit('خروجی و بازیابی اطلاعات فقط از طریق اتصال امن HTTPS مجاز است.');
}
require_once __DIR__.'/../includes/data_transfer.php';
$pageTitle='مرکز پشتیبان‌گیری و بازیابی';
$error='';$message='';

/** رمز فعلی مدیر از خود دیتابیس اعتبارسنجی می‌شود، نه از نشست یا فایل بکاپ. */
function transfer_confirm_admin(PDO $pdo,int $id,string $password): bool
{
    $q=$pdo->prepare("SELECT password_hash FROM users WHERE id=? AND role='admin' AND active=1 LIMIT 1");
    $q->execute([$id]);$hash=(string)$q->fetchColumn();
    return $hash!=='' && password_verify($password,$hash);
}

/** پاک‌کردن فایل موقت پیش‌نمایش بعد از پایان مهلت یا عملیات. */
function transfer_drop_preview(): void
{
    $existing=$_SESSION['_transfer_restore']??null;
    if(is_array($existing) && isset($existing['path']) && is_string($existing['path']) && str_starts_with($existing['path'],sys_get_temp_dir().'/forsat_preview_') && is_file($existing['path'])) @unlink($existing['path']);
    unset($_SESSION['_transfer_restore']);
}

if(isset($_SESSION['_transfer_restore']) && time()>(int)($_SESSION['_transfer_restore']['expires']??0)) transfer_drop_preview();
if(is_post()) {
    verify_csrf();
    $action=post_string('action',20);
    try {
        if(!extension_loaded('openssl') || !extension_loaded('zlib')) throw new RuntimeException('برای این بخش، OpenSSL و Zlib باید روی هاست فعال باشند.');
        if($action==='create') {
            if(!transfer_confirm_admin($pdo,(int)$actor['id'],(string)($_POST['admin_password']??'')))throw new RuntimeException('رمز حساب مدیر درست نیست.');
            $pass=(string)($_POST['backup_password']??'');
            if(!hash_equals($pass,(string)($_POST['backup_confirm']??'')))throw new RuntimeException('گذرواژه بکاپ و تکرار آن یکسان نیست.');
            $snapshot=transfer_snapshot($pdo);
            $bytes=transfer_encrypt($snapshot,$pass);
            $hash=hash('sha256',$bytes);
            transfer_log($pdo,'backup',(string)$actor['username'],$hash,count($snapshot['tables']),(int)$snapshot['total_rows'],'Encrypted full backup');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="school-full-backup-'.date('Ymd-His').'.fbackup"');
            header('Content-Length: '.strlen($bytes));
            header('Cache-Control: no-store, private');
            header('X-Content-Type-Options: nosniff');
            echo $bytes;exit;
        }
        if($action==='preview') {
            transfer_drop_preview();
            if(!isset($_FILES['backup']) || !is_array($_FILES['backup']))throw new RuntimeException('فایل بکاپ را انتخاب کن.');
            $file=$_FILES['backup'];
            if((int)$file['error']!==UPLOAD_ERR_OK)throw new RuntimeException('آپلود فایل ناموفق بود؛ محدودیت حجم PHP هاست را بررسی کن.');
            if((int)$file['size']<54 || (int)$file['size']>TRANSFER_MAX_UPLOAD_BYTES)throw new RuntimeException('اندازه بکاپ خارج از محدوده مجاز است (حداکثر ۲۴ مگابایت).');
            if(!is_uploaded_file((string)$file['tmp_name']))throw new RuntimeException('فایل آپلودشده معتبر نیست.');
            $bytes=file_get_contents((string)$file['tmp_name']);
            if($bytes===false)throw new RuntimeException('خواندن فایل بارگذاری‌شده ممکن نیست.');
            $pass=(string)($_POST['backup_password']??'');
            $snapshot=transfer_decrypt($bytes,$pass);
            $info=transfer_validate_snapshot($pdo,$snapshot);
            $path=sys_get_temp_dir().'/forsat_preview_'.bin2hex(random_bytes(16)).'.bin';
            if(file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes))throw new RuntimeException('ذخیره امن فایل موقت ممکن نیست.');
            @chmod($path,0600);
            $_SESSION['_transfer_restore']=[
                'path'=>$path,'sha256'=>hash('sha256',$bytes),'expires'=>time()+900,
                'tables'=>$info['table_count'],'rows'=>$info['row_count'],'created_at'=>(string)($snapshot['created_at']??''),
            ];
            $message='فایل معتبر است و ساختار با دیتابیس فعلی مطابقت دارد. پیش‌نمایش بررسی شد؛ برای بازیابی باید دوباره گذرواژه‌ها و عبارت تأیید وارد شوند.';
        } elseif($action==='cancel') {
            transfer_drop_preview();$message='فایل موقت بازیابی حذف شد.';
        } elseif($action==='restore') {
            $pending=$_SESSION['_transfer_restore']??null;
            if(!is_array($pending) || time()>(int)($pending['expires']??0) || !is_file((string)($pending['path']??'')))throw new RuntimeException('اعتبار پیش‌نمایش پایان یافته؛ فایل را دوباره انتخاب کن.');
            if((string)($_POST['typed_confirmation']??'')!=='RESTORE ALL')throw new RuntimeException('عبارت تأیید باید دقیقاً RESTORE ALL باشد.');
            if((string)($_POST['acknowledge']??'')!=='1')throw new RuntimeException('تأیید جایگزینی همه اطلاعات الزامی است.');
            if(!transfer_confirm_admin($pdo,(int)$actor['id'],(string)($_POST['admin_password']??'')))throw new RuntimeException('رمز حساب مدیر صحیح نیست.');
            $bytes=file_get_contents((string)$pending['path']);
            if($bytes===false || !hash_equals((string)$pending['sha256'],hash('sha256',$bytes)))throw new RuntimeException('فایل پیش‌نمایش تغییر کرده است.');
            $snapshot=transfer_decrypt($bytes,(string)($_POST['backup_password']??''));
            transfer_validate_snapshot($pdo,$snapshot);
            // قفل فایل محلی، مانع دو restore همزمان حتی پیش از اتصال به MySQL می‌شود.
            $lockFile=sys_get_temp_dir().'/forsat_lock_'.substr(hash('sha256',__DIR__.'/..'),0,20);
            $lock=fopen($lockFile,'c+');if(!$lock || !flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('عملیات بازیابی دیگری در حال انجام است.');
            $marker=sys_get_temp_dir().'/forsat_maintenance_'.substr(hash('sha256',realpath(__DIR__.'/..') ?: __DIR__.'/..'),0,20);
            $maintenance=false;
            try {
                if(file_put_contents($marker,(string)time(),LOCK_EX)===false)throw new RuntimeException('فعال‌کردن حالت نگهداری ناموفق بود.');
                @chmod($marker,0600);$maintenance=true;
                // درخواست‌های آغازشده پیش از فعال‌شدن Maintenance باید فرصت پایان داشته باشند.
                usleep(1000000);
                transfer_restore($pdo,$snapshot,(string)$actor['username'],hash('sha256',$bytes));
            }finally {
                if($maintenance)@unlink($marker);
                flock($lock,LOCK_UN);fclose($lock);
            }
            transfer_drop_preview();
            // تمام نشست‌های قبلی با توکن نسل جدید نامعتبرند؛ نشست فعلی هم پاک می‌شود.
            $_SESSION=[];session_regenerate_id(true);
            $_SESSION['_flash']=['type'=>'success','message'=>'بازیابی اطلاعات با موفقیت انجام شد. همه نشست‌های قبلی باطل شدند؛ با حساب موجود در فایل پشتیبان وارد شوید.'];
            redirect('login.php?restored=1');
        } else throw new RuntimeException('نوع عملیات مشخص نشده است.');
    }catch(Throwable $e){
        error_log('Backup/restore failure: '.get_class($e).' '.substr($e->getMessage(),0,150));
        $error=$e instanceof RuntimeException?$e->getMessage():'عملیات انجام نشد. گزارش خطای سرور را بررسی کن.';
    }
}
$preview=$_SESSION['_transfer_restore']??null;
try{$events=$pdo->query('SELECT event_type,actor_username,table_count,row_count,created_at FROM data_transfer_events ORDER BY id DESC LIMIT 15')->fetchAll();}
catch(Throwable $e){$events=[];$error=$error?:'ابتدا اسکریپت ارتقای نسخه ۷.۱۰ را اجرا کن.';}
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>پشتیبان کامل و رمزگذاری‌شده</h2>
<p class="help-text">این فایل برای <strong>بازیابی کل دیتابیس</strong> است و تمام بخش‌های سامانه، کاربران، سوابق، نمرات و تنظیمات دیتابیس را شامل می‌شود. فایل به‌صورت AES-256-GCM رمزگذاری می‌شود و بدون گذرواژه مستقل بکاپ باز نمی‌شود.</p>
<?php if($error):?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif;?>
<?php if($message):?><div class="alert alert-success" role="status"><?=e($message)?></div><?php endif;?>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="create">
<div class="form-grid"><div class="field"><label>رمز ورود مدیر اصلی (تأیید مجدد)</label><input name="admin_password" type="password" required autocomplete="current-password"></div>
<div class="field"><label>گذرواژه مستقل بکاپ (حداقل ۱۲ نویسه)</label><input name="backup_password" type="password" minlength="12" required autocomplete="new-password"></div>
<div class="field"><label>تکرار گذرواژه بکاپ</label><input name="backup_confirm" type="password" minlength="12" required autocomplete="new-password"></div></div>
<button class="btn" type="submit">ساخت و دانلود بکاپ رمزگذاری‌شده</button>
</form>
<p class="help-text">گذرواژه فایل را در محل امن نگهداری کن؛ سامانه آن را ذخیره نمی‌کند و در صورت فراموشی امکان بازیابی فایل وجود ندارد. محدودیت این ابزار تحت وب برای دیتابیس‌های کوچک تا متوسط است؛ برای دیتابیس‌های حجیم از بکاپ خود هاست نیز استفاده کن.</p></section>
<section class="card"><h2>بازیابی کامل اطلاعات از بکاپ</h2>
<div class="alert alert-warning"><strong>هشدار:</strong> بازیابی، تمام داده‌های فعلی جدول‌های سامانه را با نسخه داخل فایل جایگزین می‌کند. خروجی CSV قابل بازیابی نیست. ابتدا از وضعیت فعلی بکاپ مستقل بگیر و روی نسخه آزمایشی تمرین کن. هنگام بازیابی، کاربران دیگر نباید در حال کار باشند.</div>
<?php if(!$preview):?>
<form method="post" enctype="multipart/form-data" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="preview">
<div class="form-grid"><div class="field"><label>فایل رمزگذاری‌شده با پسوند fbackup</label><input type="file" name="backup" accept=".fbackup,application/octet-stream" required></div>
<div class="field"><label>گذرواژه فایل بکاپ</label><input type="password" name="backup_password" required autocomplete="off"></div></div>
<button type="submit" class="btn secondary">بررسی فایل و مشاهده پیش‌نمایش</button>
</form>
<?php else:?>
<div class="alert alert-info">فایل بررسی شد. تاریخ تهیه: <?=e(persian_digits((string)$preview['created_at']))?> · تعداد جدول‌ها: <?=e(persian_digits((string)$preview['tables']))?> · تعداد ردیف‌ها: <?=e(persian_digits((string)$preview['rows']))?>. مهلت تأیید: ۱۵ دقیقه.</div>
<form method="post" onsubmit="return confirm('تمام اطلاعات موجود جایگزین می‌شود. ادامه می‌دهید؟')" autocomplete="off">
<?=csrf_field()?><input type="hidden" name="action" value="restore">
<div class="form-grid"><div class="field"><label>رمز مدیر اصلی</label><input type="password" name="admin_password" required></div>
<div class="field"><label>گذرواژه همان فایل بکاپ</label><input type="password" name="backup_password" required></div>
<div class="field"><label>عبارت تأیید دقیق: <code>RESTORE ALL</code></label><input name="typed_confirmation" required autocomplete="off" dir="ltr" placeholder="RESTORE ALL"></div></div>
<label style="display:flex;gap:10px;align-items:center;margin:12px 0"><input type="checkbox" name="acknowledge" value="1" required> تأیید می‌کنم جایگزینی همه اطلاعات را درک کرده‌ام و بکاپ جداگانه از وضعیت فعلی دارم.</label>
<button type="submit" class="btn" style="background:#b91c1c;color:#fff">اجرای بازیابی کامل و خروج همه کاربران</button>
</form>
<form method="post" style="margin-top:10px"><?=csrf_field()?><input type="hidden" name="action" value="cancel"><button class="btn secondary" type="submit">لغو بازیابی و حذف فایل موقت</button></form>
<?php endif;?></section>
<section class="card"><h2>تاریخچه ۱۵ عملیات اخیر</h2><div class="table-wrap"><table><thead><tr><th>تاریخ</th><th>نوع</th><th>مدیر</th><th>جدول</th><th>ردیف</th></tr></thead><tbody>
<?php foreach($events as $event):?><tr><td><?=e(persian_digits($event['created_at']))?></td><td><?=e(['backup'=>'بکاپ','restore'=>'بازیابی','export'=>'خروجی انتخابی'][$event['event_type']]??$event['event_type'])?></td><td><?=e($event['actor_username'])?></td><td><?=e(persian_digits((string)$event['table_count']))?></td><td><?=e(persian_digits((string)$event['row_count']))?></td></tr><?php endforeach;?>
<?php if(!$events):?><tr><td colspan="5">هنوز عملیاتی ثبت نشده است.</td></tr><?php endif;?></tbody></table></div></section>
<section class="card"><a class="btn secondary" href="<?=e(url('admin/data_export.php'))?>">رفتن به خروجی انتخابی بخش‌ها</a></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
