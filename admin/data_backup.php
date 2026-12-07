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

function transfer_drop_preview(RecoveryMaintenance $recovery): void
{
    $name = $_SESSION['_transfer_restore']['name'] ?? null;
    unset($_SESSION['_transfer_restore']);
    if (is_string($name)) $recovery->dropPreview($name);
}

function transfer_post_value(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function transfer_pending_preview(): array
{
    $pending = $_SESSION['_transfer_restore'] ?? null;
    if (!is_array($pending) || !is_string($pending['name'] ?? null)
        || !is_string($pending['sha256'] ?? null) || (int)($pending['expires'] ?? 0) <= time()) {
        throw new RuntimeException('اعتبار پیش‌نمایش پایان یافته؛ فایل را دوباره انتخاب کن.');
    }
    return $pending;
}

function transfer_restore_response(string $message, int $status): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}

try {
    $recovery->prunePreviews(time());
    if (isset($_SESSION['_transfer_restore']) && time() >= (int)($_SESSION['_transfer_restore']['expires'] ?? 0)) {
        transfer_drop_preview($recovery);
    }
} catch (Throwable) {
    $error = 'پاک‌سازی پیش‌نمایش به بررسی مسئول سامانه نیاز دارد.';
}
if(is_post()) {
    verify_csrf();
    $action=post_string('action',20);
    try {
        if($action !== 'cancel' && (!extension_loaded('openssl') || !extension_loaded('zlib'))) throw new RuntimeException('برای این بخش، OpenSSL و Zlib باید روی هاست فعال باشند.');
        if($action==='create') {
            if(!transfer_confirm_admin($pdo,(int)$actor['id'],transfer_post_value('admin_password')))throw new RuntimeException('رمز حساب مدیر درست نیست.');
            $pass=transfer_post_value('backup_password');
            if(!hash_equals($pass,transfer_post_value('backup_confirm')))throw new RuntimeException('گذرواژه بکاپ و تکرار آن یکسان نیست.');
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
            transfer_drop_preview($recovery);
            if(!isset($_FILES['backup']) || !is_array($_FILES['backup']))throw new RuntimeException('فایل بکاپ را انتخاب کن.');
            $file=$_FILES['backup'];
            if(($file['error'] ?? null)!==UPLOAD_ERR_OK || !is_int($file['size'] ?? null) || !is_string($file['tmp_name'] ?? null))throw new RuntimeException('آپلود فایل ناموفق بود؛ محدودیت حجم PHP هاست را بررسی کن.');
            if((int)$file['size']<54 || (int)$file['size']>TRANSFER_MAX_UPLOAD_BYTES)throw new RuntimeException('اندازه بکاپ خارج از محدوده مجاز است (حداکثر ۲۴ مگابایت).');
            if(!is_uploaded_file((string)$file['tmp_name']))throw new RuntimeException('فایل آپلودشده معتبر نیست.');
            transfer_require_memory($file['size'] * 3);
            $bytes=@file_get_contents($file['tmp_name'], false, null, 0, TRANSFER_MAX_UPLOAD_BYTES + 1);
            if($bytes===false)throw new RuntimeException('خواندن فایل بارگذاری‌شده ممکن نیست.');
            $pass=transfer_post_value('backup_password');
            $snapshot=transfer_decrypt($bytes,$pass);
            $info=transfer_validate_snapshot($pdo,$snapshot);
            $name = $recovery->storePreview($bytes);
            $_SESSION['_transfer_restore']=[
                'name'=>$name,'sha256'=>hash('sha256',$bytes),'expires'=>time()+RecoveryMaintenance::PREVIEW_TTL,
                'tables'=>$info['table_count'],'rows'=>$info['row_count'],'created_at'=>(string)($snapshot['created_at']??''),
            ];
            $message='فایل معتبر است و ساختار با دیتابیس فعلی مطابقت دارد. پیش‌نمایش بررسی شد؛ برای بازیابی باید دوباره گذرواژه‌ها و عبارت تأیید وارد شوند.';
        } elseif($action==='cancel') {
            transfer_drop_preview($recovery);$message='فایل موقت بازیابی حذف شد.';
        } elseif($action==='restore') {
            if (($config['recovery_single_host'] ?? false) !== true) {
                throw new RuntimeException('مسئول سامانه باید پیش از بازیابی، شرایط هاست تک‌سرور را در تنظیمات خصوصی تأیید کند.');
            }
            $pending = transfer_pending_preview();
            if (transfer_post_value('typed_confirmation') !== 'RESTORE ALL') throw new RuntimeException('عبارت تأیید باید دقیقاً RESTORE ALL باشد.');
            if (transfer_post_value('acknowledge') !== '1') throw new RuntimeException('تأیید جایگزینی همه اطلاعات الزامی است.');
            $adminPassword = transfer_post_value('admin_password');
            if (!transfer_confirm_admin($pdo, (int)$actor['id'], $adminPassword)) throw new RuntimeException('رمز حساب مدیر صحیح نیست.');

            try {
                transfer_require_memory(TRANSFER_MAX_UPLOAD_BYTES);
                $bytes = $recovery->readPreview($pending['name'], TRANSFER_MAX_UPLOAD_BYTES);
                if (!hash_equals($pending['sha256'], hash('sha256', $bytes))) throw new RecoveryUnavailable();
            } catch (RecoveryUnavailable) {
                transfer_drop_preview($recovery);
                throw new RuntimeException('فایل پیش‌نمایش موجود نیست یا تغییر کرده است. فایل را دوباره انتخاب کن.');
            }
            $archiveBytes = strlen($bytes);
            $snapshot = transfer_decrypt($bytes, transfer_post_value('backup_password'));
            transfer_validate_snapshot($pdo, $snapshot);
            unset($bytes);

            ignore_user_abort(true);
            try {
                $recovery->begin(static function (): void {
                    if (!session_write_close()) throw new RecoveryUnavailable();
                });
            } catch (Throwable) {
                recovery_unavailable();
            }

            try {
                if (!@session_start()) throw new RuntimeException('بازخوانی نشست ممکن نشد.');
                $freshActor = current_user(true);
                if (($freshActor['role'] ?? '') !== 'admin' || $freshActor['id'] !== $actor['id']
                    || !hash_equals(csrf_token(), transfer_post_value('_csrf'))
                    || !transfer_confirm_admin($pdo, (int)$actor['id'], $adminPassword)
                    || transfer_pending_preview() !== $pending) {
                    throw new RuntimeException('مجوز مدیر یا اعتبار پیش‌نمایش پس از توقف درخواست‌ها تغییر کرده است.');
                }
                transfer_require_memory($archiveBytes * 2);
                $rechecked = $recovery->readPreview($pending['name'], $archiveBytes);
                if (!hash_equals($pending['sha256'], hash('sha256', $rechecked))) {
                    throw new RuntimeException('محتوای پیش‌نمایش پس از توقف درخواست‌ها تغییر کرده است.');
                }
                unset($rechecked);
                // Consume before mutation. A failed transactional restore always requires a new preview.
                transfer_drop_preview($recovery);
                transfer_restore($pdo, $snapshot, (string)$freshActor['username'], $pending['sha256']);
            } catch (TransferRecoveryState $failure) {
                error_log('Recovery requires verification. Outcome: ' . $failure->outcome);
                $message = $failure->outcome === 'committed'
                    ? 'دیتابیس بازیابی شد، اما پاک‌سازی اتصال کامل نشد. نگهداری برای بررسی مسئول سامانه فعال است.'
                    : 'نتیجه یا پاک‌سازی عملیات نیاز به بررسی مسئول سامانه دارد. نگهداری فعال است.';
                transfer_restore_response($message, 503);
            } catch (Throwable $failure) {
                try {
                    $recovery->complete();
                } catch (Throwable) {
                    recovery_unavailable();
                }
                error_log('Recovery stopped before a confirmed commit: ' . get_class($failure));
                transfer_restore_response('بازیابی ثبت نشد. وضعیت درخواست و پیش‌نمایش را دوباره بررسی کنید.', 409);
            }

            try {
                $_SESSION = [];
                if (!@session_regenerate_id(true)) throw new RecoveryUnavailable();
                $_SESSION['_flash'] = ['type'=>'success','message'=>'بازیابی اطلاعات انجام شد. با حساب داخل پشتیبان وارد شوید.'];
                if (!@session_write_close()) throw new RecoveryUnavailable();
                $recovery->complete();
            } catch (Throwable) {
                error_log('Recovery committed; request cleanup requires operator verification.');
                transfer_restore_response('دیتابیس بازیابی شد، اما پاک‌سازی نهایی کامل نشد. نگهداری برای بررسی مسئول سامانه فعال است.', 503);
            }
            redirect('login.php?restored=1');
        } else throw new RuntimeException('نوع عملیات مشخص نشده است.');
    }catch(Throwable $e){
        error_log('Backup/restore failure: ' . get_class($e));
        $error=get_class($e) === RuntimeException::class ? $e->getMessage() : 'عملیات انجام نشد. وضعیت پشتیبان یا تنظیمات هاست را بررسی کن.';
    }
}
$preview=$_SESSION['_transfer_restore']??null;
try{$events=$pdo->query('SELECT event_type,actor_username,table_count,row_count,created_at FROM data_transfer_events ORDER BY id DESC LIMIT 15')->fetchAll();}
catch(Throwable $e){$events=[];$error=$error?:'خواندن تاریخچه ممکن نشد. ساختار نصب را با مسئول سامانه بررسی کن.';}
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>پشتیبان کامل و رمزگذاری‌شده</h2>
<p class="help-text">این فایل برای <strong>بازیابی کل دیتابیس</strong> است و کاربران، سوابق، نمرات و تنظیمات دیتابیس را شامل می‌شود. برای فایل‌های برنامه، تنظیمات خصوصی، آپلودها و قواعد هاست پشتیبان جداگانه بگیر. فایل به‌صورت AES-256-GCM رمزگذاری می‌شود و بدون گذرواژه مستقل بکاپ باز نمی‌شود.</p>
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
