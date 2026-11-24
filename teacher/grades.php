<?php
/**
 * راهنمای فایل: teacher/grades.php
 * مسئولیت: ثبت آزمون، نمره و امتیاز کلاسی با کنترل دبیر و کلاس.
 * مسیر اجرا: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/course_grades.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: class, students.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$actor=require_teacher();
require_once __DIR__.'/../includes/course_grades.php';
$pageTitle='ثبت نمرات و فعالیت‌های کلاسی';
$allowed=course_grade_allowed_assignments($pdo,$actor);
$available=array_column($allowed,null,'id');
$selected=(int)($_GET['assignment_id']??$_POST['assignment_id']??($allowed[0]['id']??0));
if($selected && !isset($available[$selected])){http_response_code(403);exit('این درس برای ثبت نمره به شما تخصیص نیافته است.');}
if(is_post()){
 verify_csrf();
 try{
    $action=post_string('action',30);
    if($action==='assessment_create'){
      course_grade_create_assessment($pdo,$actor,$selected,post_string('title',120),post_string('assessment_type',25),ui_date_to_gregorian(post_string('held_on',20))??'',post_string('max_score',10),post_string('weight',10));
      set_flash('success','ارزشیابی جدید ساخته شد. اکنون می‌توانید نمرات آن را ثبت کنید.');
    }elseif($action==='assessment_update'){
      course_grade_update_assessment($pdo,$actor,(int)($_POST['assessment_id']??0),post_string('title',120),post_string('assessment_type',25),ui_date_to_gregorian(post_string('held_on',20))??'',post_string('max_score',10),post_string('weight',10));
      set_flash('success','مشخصات ارزشیابی بدون نمره ویرایش شد.');
    }elseif($action==='marks_save'){
      if(!is_array($_POST['scores']??null))throw new RuntimeException('فهرست نمرات معتبر نیست.');
      $count=course_grade_save_marks($pdo,$actor,(int)($_POST['assessment_id']??0),$_POST['scores']);
      set_flash('success',persian_digits((string)$count).' تغییر نمره ثبت شد. تغییرات در تاریخچه محفوظ هستند.');
    }elseif($action==='adjustment_add'){
      course_grade_add_adjustment($pdo,$actor,$selected,(int)($_POST['student_id']??0),post_string('delta',12),post_string('reason',250),ui_date_to_gregorian(post_string('occurred_on',20))??'');
      set_flash('success','امتیاز مثبت یا منفی کلاسی ثبت شد.');
    }elseif($action==='adjustment_void'){
      course_grade_void_adjustment($pdo,$actor,(int)($_POST['adjustment_id']??0),post_string('void_reason',250));
      set_flash('success','امتیاز کلاسی با ثبت علت، باطل شد.');
    }else throw new RuntimeException('عملیات نامعتبر است.');
 }catch(Throwable $e){set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e));}
 redirect('teacher/grades.php'.($selected?'?assignment_id='.$selected:''));
}
$students=[];$assessments=[];$marks=[];$adjustments=[];$summary=[];$editAssessment=null;
if($selected){
 $st=$pdo->prepare('SELECT id,first_name,last_name,student_code FROM students WHERE class_id=? AND active=1 ORDER BY last_name,first_name,id');
 $st->execute([(int)$available[$selected]['class_id']]);$students=$st->fetchAll();
 [$assessments,$marks,$adjustments]=course_grade_data($pdo,$selected,array_column($students,'id'));
 foreach($students as $student){$sid=(int)$student['id'];$summary[$sid]=course_grade_calculate($assessments,$marks[$sid]??[],$adjustments[$sid]??[]);}
 $editId=(int)($_GET['edit_assessment']??0);
 foreach($assessments as $assessment){if((int)$assessment['id']===$editId)$editAssessment=$assessment;}
}
$types=course_grade_types();
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>انتخاب درس و کلاس</h2>
<p class="help-text">فقط کلاس‌ها و درس‌هایی که در سال جاری به شما تخصیص داده شده‌اند قابل ویرایش هستند. هر ارزشیابی مستقل است و نمره‌های ثبت‌نشده صفر محسوب نمی‌شوند.</p>
<?php if(!$allowed):?><div class="alert alert-info">تخصیص تدریس فعالی برای سال جاری ندارید.</div><?php else:?>
<form method="get" class="filters"><div class="filter-item"><label for="grade_assignment">درس / پایه / رشته / گروه</label><select id="grade_assignment" name="assignment_id" required><?php foreach($allowed as $item):?><option value="<?=(int)$item['id']?>" <?=$selected===(int)$item['id']?'selected':''?>><?=e($item['subject_title'].' — '.course_grade_label($item))?></option><?php endforeach;?></select></div><button class="btn">نمایش</button></form>
<?php endif;?></section>
<?php if($selected):?>
<section class="card"><h2><?=e($editAssessment?'ویرایش ارزشیابیِ بدون نمره':'تعریف آزمون یا ارزشیابی جدید')?></h2>
<p class="help-text">می‌توانی چند امتحان، آزمون کوتاه یا ارزشیابی کلاسی تعریف کنی. نمره کامل مثلاً ۱۰ یا ۲۰ و ضریب مثلاً ۱ یا ۲ است. تغییر نوع، ضریب و نمره کامل بعد از ثبت اولین نمره مجاز نیست.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="assignment_id" value="<?=$selected?>"><input type="hidden" name="action" value="<?=$editAssessment?'assessment_update':'assessment_create'?>"><input type="hidden" name="assessment_id" value="<?=(int)($editAssessment['id']??0)?>">
<div class="form-grid">
 <div class="field"><label>عنوان آزمون یا فعالیت</label><input name="title" maxlength="120" required placeholder="مثلاً امتحان فصل اول" value="<?=e($editAssessment['title']??'')?>"></div>
 <div class="field"><label>نوع</label><select name="assessment_type"><?php foreach($types as $key=>$title):?><option value="<?=e($key)?>" <?=($editAssessment['assessment_type']??'exam')===$key?'selected':''?>><?=e($title)?></option><?php endforeach;?></select></div>
 <div class="field"><label>تاریخ (شمسی یا میلادی)</label><input class="jalali-date" readonly name="held_on" required value="<?=e(jalali_date_display($editAssessment['held_on']??date('Y-m-d')))?>"></div>
 <div class="field"><label>نمره کامل</label><input name="max_score" inputmode="decimal" required value="<?=e($editAssessment['max_score']??'20')?>"></div>
 <div class="field"><label>ضریب در میانگین</label><input name="weight" inputmode="decimal" required value="<?=e($editAssessment['weight']??'1')?>"></div>
</div><div class="actions"><button class="btn"><?=$editAssessment?'ذخیره اصلاحات':'ایجاد ارزشیابی'?></button><?php if($editAssessment):?><a class="btn secondary" href="<?=e(url('teacher/grades.php?assignment_id='.$selected))?>">لغو ویرایش</a><?php endif;?></div></form>
</section>
<section class="card"><h2>ثبت نمرات امتحان‌ها</h2>
<?php if(!$assessments):?><p class="help-text">هنوز آزمونی تعریف نشده است.</p><?php else:?>
<div class="grade-assessment-grid">
<?php foreach($assessments as $a):$aid=(int)$a['id'];$hasMarks=false;foreach($marks as $m){if(isset($m[$aid])){$hasMarks=true;break;}}?>
<details class="grade-assessment" <?=count($assessments)===1?'open':''?>><summary><strong><?=e($a['title'])?></strong><span><?=e($types[$a['assessment_type']]??$a['assessment_type'])?> · <?=e(jalali_date_display($a['held_on']))?> · از <?=e((string)$a['max_score'])?> · ضریب <?=e((string)$a['weight'])?></span></summary>
<div class="grade-assessment-body">
<?php if(!$hasMarks):?><a class="btn secondary small" href="<?=e(url('teacher/grades.php?assignment_id='.$selected.'&edit_assessment='.$aid))?>">ویرایش مشخصات</a><?php endif;?>
<?php if(!$students):?><p>دانش‌آموز فعالی در این کلاس موجود نیست.</p><?php else:?>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="marks_save"><input type="hidden" name="assignment_id" value="<?=$selected?>"><input type="hidden" name="assessment_id" value="<?=$aid?>">
<p class="help-text">برای ثبت‌نشده، فیلد را خالی بگذار. نمره صفر را صریحاً «۰» وارد کن. پاک‌کردن مقدارِ قبلی باعث حذف آن نمره و ثبت رویداد ممیزی می‌شود.</p>
<div class="table-wrap"><table class="grade-entry-table"><thead><tr><th>دانش‌آموز</th><th>نمره از <?=e((string)$a['max_score'])?></th></tr></thead><tbody>
<?php foreach($students as $s):$sid=(int)$s['id'];?><tr><td><?=e($s['first_name'].' '.$s['last_name'])?><small class="table-subtext"><?=e($s['student_code'])?></small></td><td><input class="grade-mark-input" name="scores[<?=$sid?>]" type="text" inputmode="decimal" autocomplete="off" placeholder="ثبت‌نشده" value="<?=isset($marks[$sid][$aid])?e((string)$marks[$sid][$aid]):''?>" aria-label="<?=e('نمره '.$s['first_name'].' '.$s['last_name'])?>"></td></tr><?php endforeach;?>
</tbody></table></div><button class="btn" type="submit">ذخیره نمرات این آزمون</button></form>
<?php endif;?></div></details>
<?php endforeach;?></div>
<?php endif;?></section>
<section class="card"><h2>امتیاز مثبت یا منفی فعالیت کلاسی</h2>
<p class="help-text">امتیاز فعالیت کلاسی جداگانه به میانگین آزمون‌ها اضافه یا از آن کم می‌شود؛ حداکثر قدرمطلق هر مورد ۵ نمره است. این امتیاز انضباطی نیست.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="adjustment_add"><input type="hidden" name="assignment_id" value="<?=$selected?>">
<div class="form-grid"><div class="field"><label>دانش‌آموز</label><select name="student_id" required><option value="">انتخاب دانش‌آموز</option><?php foreach($students as $s):?><option value="<?=(int)$s['id']?>"><?=e($s['first_name'].' '.$s['last_name'])?></option><?php endforeach;?></select></div>
<div class="field"><label>امتیاز مثبت / منفی</label><input name="delta" required inputmode="decimal" placeholder="مثلاً +0.5 یا -0.25"></div>
<div class="field"><label>تاریخ</label><input class="jalali-date" readonly name="occurred_on" required value="<?=e(jalali_date_display(date('Y-m-d')))?>"></div>
<div class="field full"><label>علت / فعالیت (الزامی)</label><input name="reason" maxlength="250" required placeholder="مثلاً مشارکت در بحث کلاسی"></div></div>
<button class="btn">ثبت امتیاز</button></form>
<?php if($adjustments):?><h3>آخرین امتیازهای ثبت‌شده</h3><div class="table-wrap"><table><thead><tr><th>دانش‌آموز</th><th>تاریخ</th><th>امتیاز و علت</th><th>وضعیت / اصلاح</th></tr></thead><tbody>
<?php $count=0;foreach($adjustments as $sid=>$entries):foreach($entries as $entry):if(++$count>100)break 2;$display='';foreach($students as $s){if((int)$s['id']===$sid){$display=$s['first_name'].' '.$s['last_name'];break;}}?><tr><td><?=e($display?:'شناسه '.$sid)?></td><td><?=e(jalali_date_display($entry['occurred_on']))?></td><td><strong><?=e((string)$entry['delta'])?></strong> — <?=e($entry['reason'])?></td><td><?php if($entry['voided_at']):?>باطل‌شده<?php elseif((int)$entry['created_by']===(int)$actor['id']):?><form method="post" class="inline-form"><?=csrf_field()?><input type="hidden" name="action" value="adjustment_void"><input type="hidden" name="assignment_id" value="<?=$selected?>"><input type="hidden" name="adjustment_id" value="<?=(int)$entry['id']?>"><input name="void_reason" required maxlength="250" placeholder="دلیل اصلاح"><button class="btn small secondary">ابطال</button></form><?php else:?>معتبر<?php endif;?></td></tr><?php endforeach;endforeach;?></tbody></table></div><?php endif;?></section>
<section class="card"><h2>خلاصه نمرات کلاس</h2><p class="help-text">میانگین وزنی فقط بر اساس آزمون‌های نمره‌دار محاسبه می‌شود؛ امتیازهای کلاسی پس از محاسبه اضافه می‌شوند و نتیجه بین صفر و ۲۰ محدود می‌شود. این عدد «نمره آموزشی محاسبه‌شده» است، نه نمره قطعی کارنامه.</p>
<div class="table-wrap"><table><thead><tr><th>دانش‌آموز</th><th>آزمون نمره‌دار</th><th>میانگین از ۲۰</th><th>امتیاز فعالیت</th><th>نتیجه آموزشی</th></tr></thead><tbody><?php foreach($students as $s):$x=$summary[(int)$s['id']];?><tr><td><?=e($s['first_name'].' '.$s['last_name'])?></td><td><?=(int)$x['marked']?></td><td><?=e(course_grade_score_string($x['average']))?></td><td><?=e(course_grade_score_string((float)$x['adjustment']))?></td><td><strong><?=e(course_grade_score_string($x['total']))?></strong></td></tr><?php endforeach;?></tbody></table></div>
</section>
<?php endif; ?>
<?php require __DIR__.'/../includes/footer.php'; ?>
