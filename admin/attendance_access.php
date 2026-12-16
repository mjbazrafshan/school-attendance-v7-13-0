<?php
declare(strict_types=1);

require __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/attendance_access_admin.php';
$actor=(int)require_real_admin()['id'];
$pageTitle='مجوز حضور و غیاب گذشته';
$route='admin/attendance_access.php';
$tabs=['edit'=>'مدیریت مجوز','status'=>'وضعیت مجوزها','history'=>'تاریخچه تصمیم‌ها'];
$tab=is_string($_GET['view']??null) && isset($tabs[$_GET['view']]) ? $_GET['view'] : 'edit';
$page=max(1,min(100000,(int)($_GET['page']??1)));
$year=attendance_history_year($pdo);
$ready=$year && $year['starts_on'] && $year['starts_on']<date('Y-m-d');
$review=null;
$draft=[];
if (!is_post() && isset($_GET['edit'])) {
    $previous=$_SESSION['attendance_access_preview']??null;
    if ($previous && $previous['actor']===$actor && $previous['expires']>=time()
        && $previous['draft']['year']===(string)($year['id']??'')) $draft=$previous['draft'];
}
$choices=$pairs=$rows=[];
if ($ready) {
    [$choices,$pairs]=history_choices($pdo,(int)$year['id']);
    $lastDefault=min(date('Y-m-d',strtotime('yesterday')),date('Y-m-d',strtotime(attendance_history_year_end($year['starts_on']).' -1 day')));
}
if (is_post()) {
    verify_csrf();
    $tab='edit';
    try {
        if (!$ready) throw new AttendanceHistoryError('آغاز سال تحصیلی را بررسی کنید.');
        if (($_POST['step']??'')==='apply') {
            $saved=$_SESSION['attendance_access_preview']??null;
            if (!$saved || $saved['actor']!==$actor || $saved['expires']<time() || !is_string($_POST['ticket']??null)
                || !hash_equals($saved['ticket'],$_POST['ticket'])) {
                throw new AttendanceHistoryError('این پیش‌نمایش دیگر معتبر نیست. دوباره پیش‌نمایش بگیرید.');
            }
            if ($saved['reissue'] && ($_POST['confirm_reissue']??'')!=='yes') {
                throw new AttendanceHistoryError('اعطای مجدد را صریحاً تأیید کنید.');
            }
            // Only a private server session holds the original plan. Never decode posted decision data.
            $plan=unserialize($saved['plan'],['allowed_classes'=>[AttendanceHistoryAccess::class]]);
            if (!$plan instanceof AttendanceHistoryAccess) throw new AttendanceHistoryError('دوباره پیش‌نمایش بگیرید.');
            $plan->apply($pdo,$actor,($_POST['confirm_loss']??'')==='yes');
            unset($_SESSION['attendance_access_preview']);
            set_flash('success','تصمیم شما ثبت شد. وضعیت مجوزها را بررسی کنید.');
            redirect($route.'?view=status');
        }
        unset($_SESSION['attendance_access_preview']);
        if (($_POST['step']??'')!=='preview' || ($_POST['complete']??'')!=='yes') {
            throw new AttendanceHistoryError('فرم ناقص است. دوباره انتخاب کنید.');
        }
        $review=history_preview_admin($pdo,$actor,$year,$choices,$pairs,$_POST);
        $ticket=bin2hex(random_bytes(24));
        $draft=['year'=>(string)$year['id'],'from'=>$review['start'],'last'=>$review['last'],
            'operation'=>$review['action'],'duration'=>is_string($_POST['duration']??null)?$_POST['duration']:'open',
            'deadline'=>attendance_history_date($_POST['deadline']??null),'selection'=>$review['selected']];
        $_SESSION['attendance_access_preview']=['ticket'=>$ticket,'actor'=>$actor,'expires'=>time()+900,'draft'=>$draft,
            'plan'=>serialize($review['plan']),'reissue'=>$review['counts']['اعطای مجدد']>0];
    } catch (AttendanceHistoryError $error) {
        set_flash('error',$error->getMessage());
    } catch (Throwable $error) {
        error_log('attendance-access-admin failed '.get_class($error));
        set_flash('error','بررسی یا ثبت مجوز ممکن نشد. وضعیت را بررسی و پیش‌نمایش را تکرار کنید.');
    }
}
if ($ready && $tab!=='edit') {
    $filterClass=is_string($_GET['class']??null) && isset($choices['classes'][$_GET['class']]) ? (int)$_GET['class'] : null;
    $filterFrom=attendance_history_date($_GET['from']??null);
    $filterLast=attendance_history_date($_GET['last']??null);
    $filters=$tab==='status'?['class'=>$filterClass,'from'=>$filterFrom,'last'=>$filterLast]:[];
    $rows=$tab==='status'?history_status_page($pdo,(int)$year['id'],($page-1)*20,$filterClass,$filterFrom,$filterLast)
        :history_decisions_page($pdo,(int)$year['id'],($page-1)*20);
}
require __DIR__.'/../includes/header.php';
?>
<link rel="stylesheet" href="<?=e(url('assets/css/attendance-access.css'))?>">
<div class="ha" dir="rtl">
<nav aria-label="مدیریت حضور گذشته" class="ha-tabs">
<?php foreach ($tabs as $key=>$text): ?>
<a href="<?=e(url($route.'?view='.$key))?>" <?=$key===$tab?'aria-current="page"':''?>><?=e($text)?></a>
<?php endforeach; ?>
</nav>
<p class="ha-note">مجوز پس از تأیید برای ثبت و اصلاح همان زنگ در پنل دبیر اعمال می‌شود. لغو یا پایان مهلت، سوابق قبلی را حذف نمی‌کند.</p>
<?php if (!$ready): ?>
<section class="card"><h2>بازهٔ گذشته در دسترس نیست</h2>
<p>آغاز سال جاری باید تأیید شده و پیش از امروز باشد.</p><a class="btn" href="<?=e(url('admin/academic_years.php'))?>">بررسی سال تحصیلی</a></section>
<?php elseif ($tab!=='edit'): ?>
<section class="card">
<h2><?=e($tabs[$tab])?></h2>
<?php if ($tab==='status'): ?>
<form method="get" class="ha-filters">
<input type="hidden" name="view" value="status">
<div><label for="ha-class">کلاس</label><select name="class" id="ha-class"><option value="">همهٔ کلاس‌ها</option>
<?php foreach ($choices['classes'] as $id=>$name): ?><option value="<?=(int)$id?>" <?=$id===$filterClass?'selected':''?>><?=e($name)?></option><?php endforeach; ?>
</select></div>
<?php foreach (['from'=>['از تاریخ',$filterFrom],'last'=>['تا تاریخ',$filterLast]] as $key=>[$title,$date]): ?>
<div><label for="ha-<?=$key?>"><?=e($title)?></label><input class="jalali-date" id="ha-<?=$key?>" name="<?=$key?>" value="<?=e($date?jalali_date_display($date):'')?>"></div>
<?php endforeach; ?>
<button type="submit" class="btn">نمایش بازه</button>
</form>
<?php endif; ?>
<?php if (!$rows): ?><p>در این صفحه موردی برای نمایش نیست.</p><?php endif; ?>
<?php foreach (array_slice($rows,0,20) as $record): ?>
<article class="ha-record">
<?php if ($tab==='status'): $pair=$pairs[$record['slot_id'].':'.$record['teacher_id']]??null; ?>
<div><strong><?=e(jalali_date_display($record['valid_from']))?></strong>
<p><?=e($pair?history_pair_label($pair,$choices['classes']):'زنگ نیازمند بررسی')?></p></div>
<div><b class="ha-badge" data-active="<?=$record['state']==='فعال'?'yes':'no'?>"><?=e($record['state'])?></b>
<?php if ($record['limit']!==null): ?><small><?=e($record['limit'])?></small><?php endif; ?></div>
<?php else:
    $local=(new DateTimeImmutable($record['created'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Tehran'));
?>
<div><strong><?=e($record['origin']==='operator'?$record['reason']:'انتقال مجوزهای قبلی')?></strong>
<p><?=e(persian_digits((string)$record['classes']))?> کلاس · از <?=e(jalali_date_display($record['first_day']))?> تا <?=e(jalali_date_display(date('Y-m-d',strtotime($record['until_day'].' -1 day'))))?></p></div>
<div><?=e($record['actor']??'انتقال اولیه')?><small><?=e(jalali_date_display($local->format('Y-m-d')).' · '.persian_digits($local->format('H:i')))?></small></div>
<?php endif; ?>
</article>
<?php endforeach; ?>
<div class="actions">
<?php foreach ([-1=>'صفحه قبل',1=>'صفحه بعد'] as $delta=>$title): if ($delta<0?$page>1:count($rows)>20): ?>
<a class="btn secondary" href="<?=e(url($route.'?'.http_build_query(['view'=>$tab,'page'=>$page+$delta]+$filters)))?>"><?=e($title)?></a>
<?php endif; endforeach; ?>
</div></section>
<?php elseif ($review): ?>
<section class="card">
<h2>پیش‌نمایش <?=e(HISTORY_ACTIONS[$review['action']])?></h2>
<p>از <?=e(jalali_date_display($review['start']))?> تا <?=e(jalali_date_display($review['last']))?>
<?php if ($review['deadline'] && $review['changes']): ?> · مهلت مجوزهای جدید یا تمدیدشده <?=e($review['deadline'])?><?php endif; ?></p>
<div class="ha-stats">
<?php foreach ($review['counts'] as $title=>$n): ?><div><strong><?=e(persian_digits((string)$n))?></strong><?=e($title)?></div><?php endforeach; ?>
</div>
<p class="ha-hint">هر مجوز برای یک دبیر و یک زنگ در یک روز شمرده می‌شود. مجوزهای محفوظ همان مهلت قبلی را دارند.</p>
<?php foreach ($review['selected'] as $key=>$items): ?>
<details class="ha-details"><summary><?=e(HISTORY_FILTERS[$key])?> · <?=count($items)===count($choices[$key])?'همه · ':''?><?=e(persian_digits((string)count($items)))?></summary>
<p><?=e(implode('، ',$items))?></p></details>
<?php endforeach; ?>
<?php foreach (['changes'=>'تغییرات به تفکیک زنگ','warnings'=>'موارد نیازمند بررسی'] as $key=>$title): if (!$review[$key]) continue; ?>
<details class="ha-details" <?=$key==='warnings' || $review['counts']['اعطای مجدد'] || $review['counts']['لغو']?'open':''?>>
<summary><?=e($title)?></summary><ul class="ha-list"><?php foreach ($review[$key] as $entry): ?><li><?=e($entry)?></li><?php endforeach; ?></ul></details>
<?php endforeach; ?>
<?php if ($review['changes']): ?>
<form method="post" class="ha-confirm" action="<?=e(url($route))?>">
<?=csrf_field()?><input type="hidden" name="step" value="apply"><input type="hidden" name="ticket" value="<?=e($ticket)?>">
<?php if ($review['counts']['لغو']): ?><label class="ha-check ha-danger"><input type="checkbox" name="confirm_loss" value="yes" required>لغو مجوزهای مشخص‌شده را تأیید می‌کنم.</label><?php endif; ?>
<?php if ($review['counts']['اعطای مجدد']): ?><label class="ha-check ha-danger"><input type="checkbox" name="confirm_reissue" value="yes" required>صدور دوبارهٔ مجوزهای قبلی مشخص‌شده را تأیید می‌کنم.</label><?php endif; ?>
<button class="btn" type="submit">تأیید و ثبت تصمیم</button>
</form>
<?php else: ?><p>تغییری برای ثبت وجود ندارد. انتخاب‌ها، مهلت و برنامهٔ کلاس را بررسی کنید.</p><?php endif; ?>
<a href="<?=e(url($route.'?edit=1'))?>" class="btn secondary">بازگشت به انتخاب‌ها</a>
</section>
<?php elseif (!$choices['teachers']): ?>
<section class="card">هنوز برنامهٔ تأییدشده‌ای وجود ندارد. ابتدا برنامه و فهرست کلاس را بررسی کنید.</section>
<?php else: ?>
<form action="<?=e(url($route))?>" method="post" id="ha-form" class="ha-layout">
<?=csrf_field()?><input type="hidden" name="step" value="preview"><input type="hidden" name="year" value="<?=(int)$year['id']?>">
<div class="card">
<h2>چه تغییری می‌خواهید؟</h2>
<div class="ha-actions" role="group" aria-label="نوع عملیات">
<?php foreach (HISTORY_ACTIONS as $op=>$title): ?>
<label><input type="radio" name="operation" value="<?=e($op)?>" <?=$op===($draft['operation']??'add')?'checked':''?>><span><?=e($title)?></span></label>
<?php endforeach; ?>
</div>
<p class="ha-hint" id="ha-help" aria-live="polite">مجوزهای فعلی با همان مهلت حفظ می‌شوند.</p>
<h2>بازهٔ برگزاری کلاس</h2>
<div class="ha-dates">
<?php foreach (['from'=>['از تاریخ',$year['starts_on']],'last'=>['تا تاریخ',$lastDefault]] as $key=>[$title,$date]): ?>
<div><label for="ha-<?=$key?>"><?=e($title)?></label><input id="ha-<?=$key?>" class="jalali-date" name="<?=$key?>" value="<?=e(jalali_date_display($draft[$key]??$date))?>" required></div>
<?php endforeach; ?>
</div>
<h2>انتخاب کلاس، درس و دبیر</h2>
<p class="ha-hint">برای کل هنرستان، انتخاب‌های پیش‌فرض را نگه دارید.</p>
<?php foreach (HISTORY_FILTERS as $key=>$title): ?>
<details class="ha-details" data-group="<?=$key?>">
<summary><span><?=e($title)?></span><b data-total>همه · <?=e(persian_digits((string)count($choices[$key])))?></b></summary>
<div class="ha-pick">
<input type="search" aria-label="جست‌وجو در <?=e($title)?>" placeholder="جست‌وجو در <?=e($title)?>">
<div class="ha-tools"><button type="button" data-set="all">انتخاب همه</button><button type="button" data-set="none">لغو انتخاب همه</button></div>
<div class="ha-list">
<?php foreach ($choices[$key] as $id=>$item): ?>
<label class="ha-check"><input type="checkbox" name="<?=$key?>[]" value="<?=(int)$id?>" <?=!$draft || isset($draft['selection'][$key][$id])?'checked':''?>><span><?=e($item)?></span></label>
<?php endforeach; ?>
</div><small hidden>موردی پیدا نشد. انتخاب قبلی را بررسی کنید.</small>
</div></details>
<?php endforeach; ?>
</div>
<aside class="card">
<h2>خلاصهٔ انتخاب</h2>
<p><?=e($year['name'])?></p>
<div class="ha-stats" aria-live="polite">
<?php foreach (HISTORY_FILTERS as $key=>$title): ?><div><strong data-count="<?=$key?>"><?=e(persian_digits((string)count($choices[$key])))?></strong><?=e($title)?></div><?php endforeach; ?>
</div>
<div id="ha-term">
<label for="ha-duration">مهلت ثبت و اصلاح</label>
<select id="ha-duration" name="duration"><option value="open">تا زمان لغو</option><option value="year" <?=($draft['duration']??'')==='year'?'selected':''?>>تا پایان سال تحصیلی</option><option value="date" <?=($draft['duration']??'')==='date'?'selected':''?>>تا تاریخ مشخص</option></select>
<div id="ha-custom"><label for="ha-deadline">آخرین روز مجاز</label><input class="jalali-date" name="deadline" id="ha-deadline" value="<?=e(!empty($draft['deadline'])?jalali_date_display($draft['deadline']):'')?>"></div>
</div>
<label class="ha-check" id="ha-again"><input type="checkbox" name="regrant" value="yes">مجوزهای لغوشده یا منقضی را هم برای صدور دوباره بررسی کن</label>
<input type="hidden" name="complete" value="yes">
<button type="submit" class="btn">پیش‌نمایش تغییرات</button>
<small id="ha-guide" role="status">تا تأیید نهایی، تغییری ثبت نمی‌شود.</small>
</aside>
</form>
<script type="application/json" id="ha-map"><?=json_encode(array_values(array_map(static fn($r)=>[(int)$r['class_id'],(int)$r['subject_id'],(int)$r['teacher']],$pairs)),JSON_THROW_ON_ERROR)?></script>
<script defer src="<?=e(url('assets/js/attendance-access.js'))?>"></script>
<?php endif; ?>
<p class="ha-foot">برنامه یا اعضای کلاس نیاز به بررسی دارند؟ <a href="<?=e(url('admin/attendance_history.php'))?>">بررسی برنامه و فهرست کلاس‌ها</a></p>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
