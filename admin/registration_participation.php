<?php
/**
 * گزارش مدیریتی میزان مشارکت کلاس‌ها در فعال‌سازی پنل دانش‌آموزان.
 *
 * مدیریت/گزارش‌ها -> این صفحه -> includes/registration_participation.php.
 * این مسیر صرفاً GET دارد و از همان سامانهٔ ACL مدیریت استفاده می‌کند.
 * لینک CSV نیز همین صفحه است؛ بنابراین «دانلود» کنترل مجوز را دور نمی‌زند.
 * داده‌ها فقط مربوط به سال تحصیلی جاری و کلاس‌ها/دانش‌آموزان فعال‌اند.
 */
require_once __DIR__.'/../includes/csv_export.php';
$csv=($_GET['format']??'')==='csv';
if ($csv) export_request_begin();
require __DIR__.'/../includes/app.php';
require_admin();
require_once __DIR__.'/../includes/registration_participation.php';
$pageTitle='گزارش مشارکت فعال‌سازی پنل دانش‌آموزان';

$gradeId=participation_filter_id($_GET['grade_id']??null);
$majorId=participation_filter_id($_GET['major_id']??null);
$group=is_string($_GET['group']??null)?trim($_GET['group']):'';
// ستون گروه حداکثر ۱۲۰ نویسهٔ UTF-8 است (تا ۴۸۰ بایت در utf8mb4).
if (strlen($group)>480) $group='';

try {
    // گزینه‌های هر فیلتر فقط از کلاس‌های فعال سال جاری استخراج می‌شوند.
    // هیچ پارامتر ارسالی بدون آماده‌سازی وارد SQL نمی‌شود.
    $classChoices=$pdo->query("SELECT DISTINCT c.grade_id,c.major_id,c.name AS group_name,
        g.name AS grade_name,g.sort_order,m.title AS major_title
        FROM school_classes c
        JOIN academic_years ay ON ay.id=c.academic_year_id AND ay.is_current=1
        JOIN grades g ON g.id=c.grade_id
        JOIN majors m ON m.id=c.major_id
        WHERE c.active=1 ORDER BY g.sort_order,m.title,c.name")->fetchAll(PDO::FETCH_ASSOC);
    $grades=[];$majors=[];$groups=[];
    foreach($classChoices as $option) {
        $grades[(int)$option['grade_id']]=(string)$option['grade_name'];
        $majors[(int)$option['major_id']]=(string)$option['major_title'];
        $groups[(string)$option['group_name']]=(string)$option['group_name'];
    }
    if ($gradeId>0 && !isset($grades[$gradeId])) $gradeId=0;
    if ($majorId>0 && !isset($majors[$majorId])) $majorId=0;
    if ($group!=='' && !isset($groups[$group])) $group='';

    [$sql,$params]=participation_class_query($gradeId,$majorId,$group);
    $q=$pdo->prepare($sql);
    $q->execute($params);
    $rows=participation_prepare_rows($q->fetchAll(PDO::FETCH_ASSOC));
    $summary=participation_summary($rows);

    // Keep computed counts numeric and apply text protection to class labels.
    if ($csv) {
        $csvRows=(static function () use ($rows): Generator {
            yield ['رتبه','پایه / رشته / گروه','دانش‌آموز فعال','پنل فعال','فعال‌سازی توسط دانش‌آموز','بدون پنل فعال','درصد فعال‌سازی'];
            foreach ($rows as $rank=>$row) {
                yield [
                    $rank+1, participation_csv_text(school_class_label($row)), $row['total_students'],
                    $row['active_panels'], $row['self_activated'], $row['waiting_students'], $row['participation_percent']??'',
                ];
            }
        })();
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        csv_export_send('student-panel-participation-'.date('Y-m-d').'.csv',$csvRows);
        exit;
    }
} catch (Throwable $e) {
    if (!$csv) throw $e;
    export_failure_response();
    exit;
}

$query=[];
if($gradeId>0)$query['grade_id']=$gradeId;
if($majorId>0)$query['major_id']=$majorId;
if($group!=='')$query['group']=$group;
$csvHref=url('admin/registration_participation.php?'.http_build_query($query+['format'=>'csv']));
require __DIR__.'/../includes/header.php';
?>
<section class="card">
    <h2>مشارکت کلاس‌ها در فعال‌سازی پنل</h2>
    <p class="help-text">گزارش بر اساس <strong>پایه، رشته و گروه</strong> در سال تحصیلی جاری است و از بیشترین درصد فعال‌سازی مرتب شده است. دانش‌آموزان غیرفعال در تعداد کل کلاس محاسبه نمی‌شوند.</p>
    <form method="get" class="filters participation-filters">
        <div class="filter-item"><label for="grade_id">پایه</label><select id="grade_id" name="grade_id"><option value="0">تمام پایه‌ها</option><?php foreach($grades as $id=>$name): ?><option value="<?=(int)$id?>" <?=$gradeId===(int)$id?'selected':''?>><?=e($name)?></option><?php endforeach;?></select></div>
        <div class="filter-item"><label for="major_id">رشته</label><select id="major_id" name="major_id"><option value="0">تمام رشته‌ها</option><?php foreach($majors as $id=>$name): ?><option value="<?=(int)$id?>" <?=$majorId===(int)$id?'selected':''?>><?=e($name)?></option><?php endforeach;?></select></div>
        <div class="filter-item"><label for="group">گروه</label><select id="group" name="group"><option value="">تمام گروه‌ها</option><?php foreach($groups as $name): ?><option value="<?=e($name)?>" <?=$group===$name?'selected':''?>><?=e($name)?></option><?php endforeach;?></select></div>
        <div class="filter-item participation-filter-actions"><button class="btn" type="submit">نمایش گزارش</button><a class="btn secondary" href="<?=e(url('admin/registration_participation.php'))?>">همه کلاس‌ها</a></div>
    </form>
</section>
<section class="card">
    <h2>خلاصه مشارکت <?= $summary['students']>0 ? 'دانش‌آموزان' : 'کلاس‌ها' ?></h2>
    <div class="report-summary">
        <div class="summary-pill">تعداد کلاس‌ها <strong><?=e(persian_digits((string)$summary['classes']))?></strong></div>
        <div class="summary-pill">کل دانش‌آموزان <strong><?=e(persian_digits((string)$summary['students']))?></strong></div>
        <div class="summary-pill">پنل فعال <strong><?=e(persian_digits((string)$summary['active']))?></strong></div>
        <div class="summary-pill">بدون پنل فعال <strong><?=e(persian_digits((string)$summary['waiting']))?></strong></div>
        <div class="summary-pill">کلاس‌های با مشارکت کامل <strong><?=e(persian_digits((string)$summary['full_classes']))?></strong></div>
        <div class="summary-pill">کلاس‌های بدون فعال‌سازی <strong><?=e(persian_digits((string)$summary['zero_classes']))?></strong></div>
        <div class="summary-pill">میانگین وزنی مشارکت <strong><?= $summary['percent']===null?'—':e(persian_digits(number_format($summary['percent'],1))).'٪' ?></strong></div>
    </div>
    <p class="help-text">«پنل فعال» یعنی حساب دانش‌آموزی متصل به پرونده که وضعیت کاربر آن فعال است؛ حساب ساخته‌شده توسط مدیر نیز شمرده می‌شود. تعداد «خودفعال‌سازی» به‌صورت جداگانه درج شده است. درخواست‌های نیمه‌تمام یا حساب‌های غیرفعال به‌عنوان پنل فعال شمارش نمی‌شوند.</p>
    <div class="actions"><a class="btn secondary" href="<?=e($csvHref)?>">دریافت گزارش Excel / CSV</a><a class="btn secondary" href="<?=e(url('admin/student_registrations.php'))?>">گزارش جزئیات ثبت‌نام</a></div>
</section>
<section class="card">
    <h2>رتبه‌بندی کلاس‌ها بر اساس بیشترین فعال‌سازی</h2>
    <p class="help-text">کلاس بدون دانش‌آموز با «—» نمایش داده می‌شود و انتهای فهرست قرار می‌گیرد. درصد هر کلاس مستقل از تعداد دانش‌آموزان کلاس محاسبه می‌شود.</p>
    <div class="table-wrap participation-desktop"><table><thead><tr><th>رتبه</th><th>کلاس (پایه، رشته، گروه)</th><th>کل دانش‌آموز</th><th>پنل فعال</th><th>خودفعال‌سازی</th><th>باقی‌مانده</th><th>مشارکت</th></tr></thead><tbody>
    <?php foreach($rows as $index=>$r): $pct=$r['participation_percent']; ?>
    <tr>
      <td><?=e(persian_digits((string)($index+1)))?></td>
      <td><strong><?=e(school_class_label($r))?></strong></td>
      <td><?=e(persian_digits((string)$r['total_students']))?></td>
      <td><strong><?=e(persian_digits((string)$r['active_panels']))?></strong></td>
      <td><?=e(persian_digits((string)$r['self_activated']))?></td>
      <td><?=e(persian_digits((string)$r['waiting_students']))?></td>
      <td><div class="participation-value"><?= $pct===null?'—':e(persian_digits(number_format($pct,1))).'٪' ?></div><div class="participation-track" role="img" aria-label="درصد فعال‌سازی <?= $pct===null?'نامشخص':e(persian_digits(number_format($pct,1))).' درصد' ?>"><div class="participation-fill" style="width:<?= $pct===null?'0':number_format($pct,1,'.','') ?>%"></div></div></td>
    </tr>
    <?php endforeach; ?>
    <?php if(!$rows):?><tr><td colspan="7" class="empty">برای فیلتر انتخاب‌شده کلاس فعالی در سال جاری یافت نشد.</td></tr><?php endif; ?>
    </tbody></table></div>
    <div class="participation-mobile" aria-label="رتبه‌بندی کلاس‌ها">
    <?php foreach($rows as $index=>$r): $pct=$r['participation_percent']; ?>
      <article class="participation-class-card">
        <div class="participation-class-top"><span class="participation-rank">رتبه <?=e(persian_digits((string)($index+1)))?></span><strong><?=e(school_class_label($r))?></strong><b><?= $pct===null?'—':e(persian_digits(number_format($pct,1))).'٪' ?></b></div>
        <div class="participation-track" role="img" aria-label="میزان مشارکت"><div class="participation-fill" style="width:<?= $pct===null?'0':number_format($pct,1,'.','') ?>%"></div></div>
        <div class="participation-class-counts"><span>کل: <?=e(persian_digits((string)$r['total_students']))?></span><span>فعال: <?=e(persian_digits((string)$r['active_panels']))?></span><span>خودفعال‌سازی: <?=e(persian_digits((string)$r['self_activated']))?></span><span>باقی‌مانده: <?=e(persian_digits((string)$r['waiting_students']))?></span></div>
      </article>
    <?php endforeach; ?>
    <?php if(!$rows):?><p class="empty">برای فیلتر انتخاب‌شده کلاس فعالی یافت نشد.</p><?php endif; ?>
    </div>
</section>
<?php require __DIR__.'/../includes/footer.php'; ?>
