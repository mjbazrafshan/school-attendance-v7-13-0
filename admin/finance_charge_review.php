<?php
declare(strict_types=1);
require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
require_once __DIR__.'/../includes/finance_charge_review.php';
$pageTitle='بررسی بدهی‌های احتمالی';
$base='admin/finance_charge_review.php';
$years=$pdo->query('SELECT id,name FROM academic_years ORDER BY is_current DESC,id DESC')->fetchAll();
$year=(int)($_GET['year_id']??($years[0]['id']??0));
$student=(int)($_GET['student_id']??0);
$after=max(0,(int)($_GET['after']??0));
$selectedYear=null;
foreach ($years as $item) if ((int)$item['id']===$year) $selectedYear=$item;
if ($year>0 && $selectedYear===null) {http_response_code(404);exit('سال تحصیلی پیدا نشد.');}
$target=$base.'?year_id='.$year;
$detail=$target.'&student_id='.$student;
$_SESSION['finance_charge_review_key']??=bin2hex(random_bytes(32));
$previewKey=$_SESSION['finance_charge_review_key'];
if (is_post()) {
    verify_csrf();
    try {
        $parts=explode('.',post_string('proposal',129));
        if (!$student || post_string('confirm_issue',3)!=='yes' || count($parts)!==2
            || !preg_match('/\A[a-f0-9]{64}\z/',$parts[0]) || !hash_equals(hash_hmac('sha256',$parts[0],$previewKey),$parts[1])) {
            throw new RuntimeException('ابتدا پیش‌نمایش و تأیید صریح همین بدهی لازم است.');
        }
        $id=FinanceChargeReview::issue($pdo,$student,$year,(int)($_POST['rule_id']??0),(int)$actor['id'],$parts[0],post_string('reason',500));
        set_flash('success','بدهی و اقساط ثبت شدند. شمارهٔ سند '.$id);
    } catch (Throwable $e) {
        set_flash('error',$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():db_error_message($e));
    }
    redirect($detail);
}
$labels=['eligible'=>'آمادهٔ بررسی و صدور','charged'=>'تعرفه قبلاً اعمال شده','ambiguous'=>'سابقهٔ عضویت یا فعالیت مبهم است',
    'conflict'=>'تعارض یا هم‌پوشانی تعرفه‌ها','manual'=>'نیازمند بررسی دستی','inactive'=>'دانش‌آموز غیرفعال است'];
$rows=[];$review=null;$more=false;
try {
    if ($year>0 && $student>0) $review=FinanceChargeReview::inspect($pdo,$student,$year);
    if ($year>0 && !$student) {
        [$rows,$more]=FinanceLedger::readSnapshot($pdo,static function()use($pdo,$year,$after){
            $rows=FinanceChargeReview::students($pdo,$year,$after);
            $more=count($rows)>25;
            if ($more) array_pop($rows);
            foreach ($rows as &$row) {
                $detail=FinanceChargeReview::inspect($pdo,(int)$row['id'],$year);
                $row['statuses']=array_unique(array_column($detail['candidates'],'status'));
                if ($detail['charges'] && !in_array('charged',$row['statuses'],true)) $row['statuses'][]='charged';
            }
            return [$rows,$more];
        });
    }
} catch (Throwable $e) {http_response_code(500);exit('بررسی بدهی‌های احتمالی در دسترس نیست.');}
require __DIR__.'/../includes/header.php';
?>
<section class="card">
<h2>بررسی بدهی‌های احتمالی</h2>
<form method="get"><label>سال تحصیلی <select name="year_id"><?php foreach($years as $item): ?>
<option value="<?=(int)$item['id']?>" <?=(int)$item['id']===$year?'selected':''?>><?=e($item['name'])?></option>
<?php endforeach; ?></select></label> <button class="btn">بررسی سال</button></form>
<p>پیش‌نمایش بر اساس تعرفهٔ منتشرشده، سابقهٔ عضویت و اسناد موجود تهیه می‌شود. برای ثبت هر بدهی، همان سند را جداگانه بررسی و تأیید کنید.</p>
</section>
<?php if (!$review): ?>
<section class="card"><h2>دانش‌آموزان سال منتخب</h2>
<?php if (!$rows): ?><p>پرونده‌ای در این بخش پیدا نشد.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>دانش‌آموز</th><th>نتیجهٔ بررسی</th><th>جزئیات</th></tr></thead><tbody>
<?php foreach($rows as $row): ?>
<tr><td><?=e($row['student_code'].' · '.$row['first_name'].' '.$row['last_name'])?></td>
<td><?=e($row['statuses']?implode('، ',array_map(static fn($status)=>$labels[$status],$row['statuses'])):'تعرفهٔ مشمول پیدا نشد')?></td>
<td><a href="<?=e(url($target.'&student_id='.(int)$row['id']))?>">بررسی پرونده</a></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<div class="actions">
<?php if ($after): ?><a href="<?=e(url($target))?>">ابتدای فهرست</a><?php endif; ?>
<?php if ($more): ?><a href="<?=e(url($target.'&after='.(int)end($rows)['id']))?>">صفحهٔ بعد</a><?php endif; ?>
</div>
<?php endif; ?></section>
<?php else: $person=$review['person']; $ledger=$review['ledger']; ?>
<section class="card"><h2><?=e($person['first_name'].' '.$person['last_name'].' · '.$person['student_code'])?></h2>
<p>سال بررسی <?=e($selectedYear['name'])?> · کلاس فعلی <?=e(school_class_label($person))?></p>
<p>دریافت مؤثر <?=e(FinanceLedger::format($review['payments']))?> · تعدیلات <?=e(FinanceLedger::format($ledger['adjustments']))?> · بدهی <?=e(FinanceLedger::format($ledger['debt']))?> · اعتبار <?=e(FinanceLedger::format($ledger['credit']))?> تومان</p>
<a class="btn secondary" href="<?=e(url($target))?>">فهرست سال</a>
<h3>اسناد بدهی موجود</h3>
<?php if (!$review['charges']): ?><p>در این سال سند بدهی ثبت نشده است.</p><?php else: ?><ul>
<?php foreach ($review['charges'] as $charge): ?>
<li><?=e($charge['title_snapshot'])?> · تعرفه <?=(int)$charge['rule_id']?> · <?=e(FinanceLedger::format($charge['amount_toman']))?> تومان · <?=$charge['state']==='active'?'فعال':'باطل‌شده'?></li>
<?php endforeach; ?></ul><?php endif; ?></section>
<?php if (!$review['candidates']): ?><section class="card"><p>تعرفهٔ مشمولی برای بررسی پیدا نشد.</p></section><?php endif; ?>
<?php foreach ($review['candidates'] as $id=>$item): ?>
<section class="card"><h2><?=e($item['rule']['title'])?> · تعرفه <?=$id?></h2>
<p><?=e($labels[$item['status']])?> · مبلغ تعرفه <?=e(FinanceLedger::format($item['rule']['amount_toman']))?> تومان · انتشار <?=e($item['rule']['published_at'])?></p>
<?php if ($item['evidence']): ?><p>کلاس در سابقه <?=e($item['evidence']['class_name'])?> · عضویت از <?=e($item['evidence']['valid_from'])?>
<?php if ($item['evidence']['valid_until']!==null): ?> تا قبل از <?=e($item['evidence']['valid_until'])?><?php endif; ?>
<?php if (isset($item['evidence']['event_id'])): ?> · رویداد ثبت‌شده <?=(int)$item['evidence']['event_id']?><?php endif; ?></p><?php endif; ?>
<?php if (isset($item['evidence']['activity'])): ?><p>شاهد فعالیت در همان کلاس · ثبت حضور یا تأخیر در <?=e($item['evidence']['activity']['session_date'])?></p><?php endif; ?>
<?php if ($item['status']==='manual'): ?><p>مدارک عضویت یا فعالیت برای صدور قطعی کافی نیست. پرونده برای بررسی دستی در دسترس است.</p><?php endif; ?>
<?php if ($item['status']==='conflict'): ?><p>رابطهٔ تعرفه‌های این سال و بدهی موجود نیازمند تصمیم مالی جداگانه است. صدور این پیشنهاد متوقف است.</p><?php endif; ?>
<?php if ($item['status']==='eligible'): $fingerprint=$item['fingerprint']; ?>
<?php if ($item['expired']): ?><p class="alert alert-warning">یک یا چند سررسید منتشرشده گذشته است. صدور، همین تاریخ‌ها را ثبت می‌کند.</p><?php endif; ?>
<h3>اقساط پیشنهادی</h3><ul><?php foreach ($item['schedule'] as $installment): ?>
<li><?=e($installment['date'])?> · <?=e(FinanceLedger::format($installment['amount']))?> تومان</li>
<?php endforeach; ?></ul>
<form method="post" action="<?=e(url($detail))?>" class="form-grid">
<?=csrf_field()?>
<input type="hidden" name="rule_id" value="<?=$id?>">
<input type="hidden" name="proposal" value="<?=e($fingerprint.'.'.hash_hmac('sha256',$fingerprint,$previewKey))?>">
<label>دلیل صدور <textarea name="reason" maxlength="500" required></textarea></label>
<label><input type="checkbox" name="confirm_issue" value="yes" required> صدور همین بدهی و اقساط را تأیید می‌کنم.</label>
<div><button class="btn">صدور قطعی همین سند</button></div>
</form>
<?php endif; ?></section>
<?php endforeach; endif; require __DIR__.'/../includes/footer.php'; ?>
