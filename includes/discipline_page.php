<?php
/**
 * راهنمای فایل: includes/discipline_page.php
 * مسئولیت: رابط مشترک ثبت انضباط برای مدیر و دبیر بر اساس کلاس‌های مجاز.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: /footer.php, /header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: discipline_categories, discipline_incidents, students, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

/** Shared admin / staff disciplinary case screen. Parent page must load app.php, discipline.php and role check. */
$allowedClasses=discipline_authorized_classes($pdo,$actor);
$classIds=array_map(static fn($c)=>(int)$c['id'],$allowedClasses);
$chosenClass=(int)($_GET['class_id']??0);
if(!$chosenClass && $classIds) $chosenClass=$classIds[0];
if($chosenClass && !in_array($chosenClass,$classIds,true)) { http_response_code(403);exit('به این کلاس دسترسی ندارید.'); }
$redirectBase=$actor['role']==='admin'?'admin/discipline.php':'teacher/discipline.php';
if(is_post()){
    verify_csrf();
    try{
        $action=post_string('action',20);
        if($action==='add'){
            $studentId=(int)($_POST['student_id']??0);
            $categoryId=(int)($_POST['category_id']??0);
            $when=ui_date_to_gregorian(post_string('occurred_on',20));
            if($when===null) throw new RuntimeException('تاریخ معتبر نیست.');
            $newId=discipline_add($pdo,$actor,$studentId,$categoryId,$when,post_string('details',500));
            set_flash('success','مورد انضباطی با شماره '.persian_digits((string)$newId).' ثبت و در پنل دانش‌آموز قابل مشاهده شد.');
        } elseif ($action==='void' && $actor['role']==='admin') {
            discipline_void($pdo,$actor,(int)($_POST['incident_id']??0),post_string('reason',500));
            set_flash('success','مورد انضباطی با علت ثبت‌شده باطل شد؛ سابقه ممیزی باقی می‌ماند.');
        } else throw new RuntimeException('درخواست نامعتبر است.');
    }catch(Throwable $e){set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e));}
    $chosen=(int)($_POST['class_id']??0);
    redirect($redirectBase.($chosen>0?'?class_id='.$chosen:''));
}
$students=[];$cases=[];$categories=$pdo->query('SELECT id,title,point_delta FROM discipline_categories WHERE active=1 ORDER BY title')->fetchAll();
if($chosenClass){
    $q=$pdo->prepare('SELECT s.id,s.first_name,s.last_name,s.student_code,COALESCE(SUM(IF(di.voided_at IS NULL,di.point_delta_snapshot,0)),0) score_delta,COUNT(IF(di.voided_at IS NULL,di.id,NULL)) case_count FROM students s LEFT JOIN discipline_incidents di ON di.student_id=s.id AND di.academic_year_id=? WHERE s.class_id=? AND s.active=1 GROUP BY s.id,s.first_name,s.last_name,s.student_code ORDER BY s.last_name,s.first_name');
    $year=discipline_current_year($pdo);$q->execute([$year,$chosenClass]);$students=$q->fetchAll();
    $q=$pdo->prepare('SELECT di.*,s.first_name,s.last_name,u.first_name author_first,u.last_name author_last FROM discipline_incidents di JOIN students s ON s.id=di.student_id JOIN users u ON u.id=di.created_by WHERE di.class_id=? ORDER BY di.occurred_on DESC,di.id DESC LIMIT 150');
    $q->execute([$chosenClass]);$cases=$q->fetchAll();
}
require __DIR__.'/header.php';
?>
<?php if($actor['role']==='admin'): ?>
<div class="actions"><a class="btn secondary small" href="<?=e(url('admin/discipline_categories.php'))?>">تعریف و ویرایش موارد انضباطی</a><a class="btn secondary small" href="<?=e(url('admin/discipline_scopes.php'))?>">دسترسی معاونین و سرپرستان</a></div>
<?php endif; ?>
<section class="card"><h2>انتخاب کلاس</h2>
<?php if(!$allowedClasses): ?><div class="alert alert-warning">هیچ کلاس فعالی برای شما مجاز نشده است. در صورت داشتن سمت معاون یا سرپرست، مدیر باید کلاس‌های مرتبط را تخصیص دهد.</div><?php else: ?>
<form method="get" class="filters" style="grid-template-columns:1fr auto"><div class="filter-item"><label>کلاس مجاز</label><select name="class_id" required>
<?php foreach($allowedClasses as $c): ?><option value="<?=(int)$c['id']?>" <?=$chosenClass===(int)$c['id']?'selected':''?>><?=e(school_class_label($c))?></option><?php endforeach; ?>
</select></div><button class="btn">نمایش</button></form>
<?php endif; ?></section>
<?php if($chosenClass): ?>
<section class="card"><h2>ثبت مورد انضباطی</h2>
<?php if(!$categories): ?><div class="alert alert-warning">ابتدا مدیر باید انواع موارد انضباطی و امتیازشان را تعریف کند.</div><?php else: ?>
<p class="help-text">نمره پایه ۲۰ است. امتیاز هر مورد هنگام ثبت ثابت می‌ماند. شرحی که ثبت می‌کنید در پنل دانش‌آموز نمایش داده می‌شود. مورد ثبت‌شده ویرایش مستقیم ندارد؛ اصلاح اشتباه از طریق ابطال توسط مدیر و ثبت مجدد انجام می‌شود.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="add"><input type="hidden" name="class_id" value="<?=$chosenClass?>">
<div class="form-grid">
<div class="field"><label>دانش‌آموز</label><select name="student_id" required><option value="">انتخاب دانش‌آموز</option><?php foreach($students as $s):?><option value="<?=(int)$s['id']?>"><?=e($s['first_name'].' '.$s['last_name'].' — '.$s['student_code'])?></option><?php endforeach;?></select></div>
<div class="field"><label>نوع مورد انضباطی</label><select name="category_id" required><option value="">انتخاب مورد</option><?php foreach($categories as $cat):?><option value="<?=(int)$cat['id']?>"><?=e($cat['title'].' ('.((float)$cat['point_delta']>0?'+':'').discipline_score_label((float)$cat['point_delta']).' نمره)')?></option><?php endforeach;?></select></div>
<div class="field"><label>تاریخ وقوع (شمسی یا میلادی)</label><input class="jalali-date" readonly name="occurred_on" required value="<?=e(jalali_date_display(date('Y-m-d')))?>" placeholder="۱۴۰۵/۰۸/۲۲"></div>
<div class="field full"><label>شرح اختیاری قابل مشاهده برای دانش‌آموز</label><textarea name="details" maxlength="500" rows="2" placeholder="فقط شرح کوتاه و مرتبط، بدون اطلاعات حساس اضافی"></textarea></div>
</div><button class="btn" type="submit">ثبت مورد</button></form>
<?php endif; ?></section>
<section class="card"><h2>نمره انضباط دانش‌آموزان کلاس — سال جاری</h2>
<div class="table-wrap"><table><thead><tr><th>دانش‌آموز</th><th>نمره از ۲۰</th><th>تعداد موارد</th></tr></thead><tbody>
<?php foreach($students as $s):?><tr><td><?=e($s['first_name'].' '.$s['last_name'])?></td><td><strong><?=e(discipline_score_label(discipline_score((float)$s['score_delta'])))?></strong></td><td><?=(int)$s['case_count']?></td></tr><?php endforeach; ?>
<?php if(!$students):?><tr><td colspan="3">دانش‌آموز فعالی در این کلاس یافت نشد.</td></tr><?php endif;?></tbody></table></div>
</section>
<section class="card"><h2>آخرین موارد ثبت‌شده کلاس</h2><div class="table-wrap"><table><thead><tr><th>تاریخ</th><th>دانش‌آموز</th><th>مورد / امتیاز</th><th>ثبت‌کننده</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
<?php foreach($cases as $case):?><tr><td><?=e(jalali_date_display($case['occurred_on']))?></td><td><?=e($case['first_name'].' '.$case['last_name'])?></td><td><strong><?=e($case['category_title_snapshot'])?></strong><small class="table-subtext"><?=e(discipline_score_label((float)$case['point_delta_snapshot']))?> نمره — <?=e($case['details']??'بدون شرح')?></small></td><td><?=e($case['author_first'].' '.$case['author_last'])?></td><td><?= $case['voided_at']===null?'معتبر':'باطل‌شده' ?><?php if($case['voided_at']!==null):?><small class="table-subtext">علت: <?=e($case['void_reason']??'—')?></small><?php endif;?></td><td>
<?php if($actor['role']==='admin' && $case['voided_at']===null):?><form method="post" class="inline-form" onsubmit="return confirm('این مورد با علت ثبت‌شده باطل شود؟')"><?=csrf_field()?><input type="hidden" name="action" value="void"><input type="hidden" name="class_id" value="<?=$chosenClass?>"><input type="hidden" name="incident_id" value="<?=(int)$case['id']?>"><input name="reason" placeholder="علت ابطال" maxlength="500" required><button class="btn small secondary">ابطال</button></form><?php else:?>—<?php endif;?></td></tr><?php endforeach;?>
<?php if(!$cases):?><tr><td colspan="6">موردی ثبت نشده است.</td></tr><?php endif;?></tbody></table></div></section>
<?php endif; ?>
<?php require __DIR__.'/footer.php'; ?>
