<?php
/** Administrative successful-login history: student, personnel and admin. */
require_once __DIR__.'/../includes/csv_export.php';
$csv=($_GET['export']??'')==='csv';
if ($csv) export_request_begin();
require __DIR__.'/../includes/app.php';
require_real_admin(); // Sensitive IP/device metadata: never delegated to staff by ACL.
require_once __DIR__.'/../includes/login_history.php';
$pageTitle='تاریخچه ورود کاربران';
$error='';
try { $filters=login_history_filters($_GET); }
catch (InvalidArgumentException $ex) { $error=$ex->getMessage();$filters=login_history_filters([]); }
$base=" FROM user_login_history h JOIN users u ON u.id=h.user_id
 LEFT JOIN student_accounts sa ON sa.user_id=h.user_id AND h.role_snapshot='student'
 LEFT JOIN students s ON s.id=sa.student_id";
$base.=$filters['where'];
$total=0;$rows=[];$size=50;
$csv=$csv && $error==='';
try {
    $count=$pdo->prepare('SELECT COUNT(*)'.$base);
    $count->execute($filters['args']);$total=(int)$count->fetchColumn();
    // Export uses exactly the same validated filters, with an explicit cap.
    if ($csv) {
        $sql='SELECT h.id,h.logged_at,h.role_snapshot,h.login_method,h.ip_address,h.user_agent,u.username,u.first_name,u.last_name,s.student_code'.$base.' ORDER BY h.logged_at DESC,h.id DESC LIMIT 10000';
        $stmt=$pdo->prepare($sql);$stmt->execute($filters['args']);
        $csvRows=(static function () use ($stmt): Generator {
            yield ['تاریخ و ساعت شمسی','نقش','نام','نام کاربری','کد دانش‌آموزی','روش ورود','IP','مرورگر / دستگاه'];
            $labels=['student'=>'دانش‌آموز','teacher'=>'پرسنل','admin'=>'مدیر'];
            $method=['password'=>'رمز عبور','student_otp'=>'پیامک'];
            while ($row=$stmt->fetch(PDO::FETCH_ASSOC)) {
                yield [
                    login_history_csv_safe(login_history_datetime_fa((string)$row['logged_at'])),
                    login_history_csv_safe($labels[$row['role_snapshot']]??'—'),
                    login_history_csv_safe(trim($row['first_name'].' '.$row['last_name'])),
                    csv_export_identifier($row['username']), csv_export_identifier($row['student_code']),
                    login_history_csv_safe($method[$row['login_method']]??'—'),
                    csv_export_identifier($row['ip_address']), login_history_csv_safe($row['user_agent']),
                ];
            }
        })();
        header('Cache-Control: no-store, private');
        csv_export_send('login-history-'.date('Ymd-His').'.csv',$csvRows);
        exit;
    }
    $pages=max(1,(int)ceil($total/$size));
    $page=min($pages,max(1,(int)($_GET['page']??1)));
    $offset=($page-1)*$size;
    $sql='SELECT h.id,h.logged_at,h.role_snapshot,h.login_method,h.ip_address,h.user_agent,u.username,u.first_name,u.last_name,s.student_code'.$base.' ORDER BY h.logged_at DESC,h.id DESC LIMIT '.$size.' OFFSET '.$offset;
    $stmt=$pdo->prepare($sql);$stmt->execute($filters['args']);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ex) {
    if ($csv) {
        export_failure_response();
        exit;
    }
    if (!$ex instanceof PDOException) throw $ex;
    error_log('Login history report failed: '.get_class($ex));
    $error='امکان خواندن تاریخچه ورود وجود ندارد. اجرای SQL نسخه 7.11.4.2 را بررسی کنید.';
    $page=1;$pages=1;
}
function login_history_qs(array $data): string {return http_build_query($data,'','&',PHP_QUERY_RFC3986);}
$qs=['role'=>$filters['role'],'method'=>$filters['method'],'from'=>$filters['from']?jalali_date_display($filters['from']):'','to'=>$filters['to']?jalali_date_display($filters['to']):'','q'=>$filters['q']];
require __DIR__.'/../includes/header.php';
?>
<section class="card">
 <h2>فیلتر تاریخچه ورود</h2>
 <p class="help-text">فقط ورودهای موفق پس از نصب این نسخه ثبت می‌شوند. زمان‌ها به وقت ایران و با تاریخ شمسی نمایش داده می‌شوند. تاریخچه قبلی قابل بازیابی نیست.</p>
 <?php if($error):?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif;?>
 <form method="get"><div class="filters">
  <div class="filter-item"><label for="role">نوع کاربر</label><select id="role" name="role">
    <?php foreach(['all'=>'همه','student'=>'دانش‌آموزان','staff'=>'تمام پرسنل و مدیر','teacher'=>'پرسنل','admin'=>'مدیر'] as $k=>$v):?><option value="<?=e($k)?>" <?=$filters['role']===$k?'selected':''?>><?=e($v)?></option><?php endforeach;?>
  </select></div>
  <div class="filter-item"><label for="method">نوع ورود</label><select id="method" name="method">
    <?php foreach(['all'=>'همه','password'=>'رمز عبور','student_otp'=>'پیامکی'] as $k=>$v):?><option value="<?=e($k)?>" <?=$filters['method']===$k?'selected':''?>><?=e($v)?></option><?php endforeach;?>
  </select></div>
  <div class="filter-item"><label for="from">از تاریخ شمسی</label><input id="from" class="jalali-date" name="from" autocomplete="off" placeholder="۱۴۰۵/۰۹/۰۱" value="<?=e($qs['from'])?>"></div>
  <div class="filter-item"><label for="to">تا تاریخ شمسی</label><input id="to" class="jalali-date" name="to" autocomplete="off" placeholder="۱۴۰۵/۰۹/۳۰" value="<?=e($qs['to'])?>"></div>
  <div class="filter-item"><label for="q">نام یا نام کاربری یا کد دانش‌آموزی</label><input id="q" name="q" maxlength="160" value="<?=e($filters['q'])?>" placeholder="جستجو"></div>
 </div><div class="actions"><button class="btn" type="submit">جستجو</button><a class="btn secondary" href="<?=e(url('admin/login_history.php'))?>">پاک‌کردن فیلترها</a>
 <?php if($error===''):?><a class="btn secondary" href="<?=e(url('admin/login_history.php?'.login_history_qs($qs+['export'=>'csv'])))?>">خروجی CSV (حداکثر ۱۰٬۰۰۰ ردیف)</a><?php endif;?>
 </div></form>
</section>
<section class="card"><h2>ورودهای ثبت‌شده: <?=e(persian_digits(number_format($total)))?></h2>
<div class="table-wrap"><table><thead><tr><th>تاریخ و ساعت شمسی</th><th>نوع کاربر</th><th>نام و نام خانوادگی</th><th>نام کاربری / کد</th><th>روش ورود</th><th>آی‌پی</th><th>مرورگر / دستگاه</th></tr></thead><tbody>
<?php foreach($rows as $r):?>
<tr><td dir="ltr"><?=e(login_history_datetime_fa((string)$r['logged_at']))?></td>
<td><?=e(['student'=>'دانش‌آموز','teacher'=>'پرسنل','admin'=>'مدیر'][$r['role_snapshot']]??'—')?></td>
<td><?=e(trim($r['first_name'].' '.$r['last_name']))?></td>
<td><?=e($r['username'])?><?php if($r['student_code']):?><small class="table-subtext"><?=e($r['student_code'])?></small><?php endif;?></td>
<td><?=e($r['login_method']==='student_otp'?'پیامک':'رمز عبور')?></td>
<td dir="ltr"><?=e($r['ip_address']??'—')?></td>
<td><small><?=e($r['user_agent']?:'—')?></small></td></tr>
<?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="7" class="empty">هنوز سابقه‌ای با این فیلترها ثبت نشده است.</td></tr><?php endif;?>
</tbody></table></div>
<?php if($pages>1):?><div class="actions" style="margin-top:16px">
<?php if($page>1):?><a class="btn secondary" href="<?=e(url('admin/login_history.php?'.login_history_qs($qs+['page'=>$page-1])))?>">صفحه قبل</a><?php endif;?>
<span>صفحه <?=e(persian_digits((string)$page))?> از <?=e(persian_digits((string)$pages))?></span>
<?php if($page<$pages):?><a class="btn secondary" href="<?=e(url('admin/login_history.php?'.login_history_qs($qs+['page'=>$page+1])))?>">صفحه بعد</a><?php endif;?>
</div><?php endif;?>
</section>
<?php require __DIR__.'/../includes/footer.php';
