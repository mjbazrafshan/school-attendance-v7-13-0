<?php
/** Admin examination planning: shared course_assessments model, independent timetable metadata. */
require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
require_once __DIR__.'/../includes/admin_assessment_service.php';
$pageTitle='برنامه‌ریزی آزمون‌ها و ارزشیابی‌ها';
if(is_post()){
    verify_csrf();
    try{
        $action=post_string('action',30);
        if($action==='create'){
            $newId=assessment_admin_create($pdo,$actor,(int)($_POST['assignment_id']??0),$_POST);
            set_flash('success','آزمون جدید به صورت پیش‌نویس ثبت شد. برای نمایش به دانش‌آموزان آن را منتشر کنید.');
            redirect('admin/assessments.php?edit='.$newId);
        }elseif($action==='update'){
            $id=(int)($_POST['assessment_id']??0);
            assessment_admin_update($pdo,$actor,$id,(int)($_POST['version']??-1),$_POST);
            set_flash('success','اطلاعات ارزشیابی و زمان‌بندی ذخیره شد.');
            redirect('admin/assessments.php?edit='.$id);
        }elseif($action==='status'){
            $id=(int)($_POST['assessment_id']??0);
            assessment_admin_publish($pdo,$actor,$id,(int)($_POST['version']??0),post_string('target',20));
            set_flash('success','وضعیت آزمون تغییر کرد.');
            redirect('admin/assessments.php?edit='.$id);
        }else throw new RuntimeException('عملیات نامعتبر است.');
    }catch(Throwable $e){set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e));}
    redirect('admin/assessments.php');
}
$available=assessment_admin_assignment_options($pdo);
$allowed=array_column($available,null,'id');
$assessments=$pdo->query("SELECT a.id,a.assignment_id,a.title,a.assessment_type,a.held_on,a.max_score,a.weight,
  p.starts_at,p.duration_minutes,p.venue,p.instructions,p.status,p.version,p.published_at,
  s.title subject_title,c.name class_name,g.name grade_name,m.title major_title,y.name year_name,
  CONCAT_WS(' ',u.first_name,u.last_name) teacher_name,
  (SELECT COUNT(*) FROM course_marks cm WHERE cm.assessment_id=a.id) mark_count
  FROM course_assessments a
  JOIN teaching_assignments ta ON ta.id=a.assignment_id
  JOIN school_classes c ON c.id=ta.class_id
  JOIN academic_years y ON y.id=c.academic_year_id
  JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
  JOIN subjects s ON s.id=ta.subject_id JOIN users u ON u.id=ta.teacher_user_id
  LEFT JOIN course_assessment_plans p ON p.assessment_id=a.id
  ORDER BY y.is_current DESC,a.held_on DESC,a.id DESC LIMIT 200")->fetchAll();
$editId=(int)($_GET['edit']??0);
$edit=null;foreach($assessments as $a){if((int)$a['id']===$editId)$edit=$a;}
$editAllowed=$edit && isset($allowed[(int)$edit['assignment_id']]);
$types=assessment_admin_types();
$statusTitles=['draft'=>'پیش‌نویس','published'=>'منتشرشده','cancelled'=>'لغوشده'];
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>تعریف آزمون، امتحان یا ارزشیابی کلاسی</h2>
<p class="help-text">این بخش زمان‌بندی آزمون حضوری و ثبت رویداد ارزشیابی را انجام می‌دهد؛ آزمون آنلاین و بانک سؤال در این نسخه پیاده نشده است. برای ایجاد آزمون باید ابتدا درس به کلاس و دبیر تخصیص داده شده باشد. نمرات در پنل دبیر ثبت می‌شوند.</p>
<?php if(!$available):?><div class="alert alert-info">در سال جاری تخصیص درس فعال وجود ندارد. ابتدا از بخش «تخصیص تدریس» یک درس و کلاس را مشخص کنید.</div><?php else:?>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="<?=$editAllowed?'update':'create'?>">
<?php if($editAllowed):?><input type="hidden" name="assessment_id" value="<?=(int)$edit['id']?>"><input type="hidden" name="version" value="<?=(int)($edit['version']??0)?>"><?php endif;?>
<div class="form-grid">
<div class="field full"><label>درس و کلاس / دبیر</label><select name="assignment_id" required <?=$editAllowed?'disabled':''?>><?php foreach($available as $a):?><option value="<?=(int)$a['id']?>" <?=$editAllowed && (int)$edit['assignment_id']===(int)$a['id']?'selected':''?>><?=e($a['subject_title'].' — '.school_class_label($a).' — '.$a['teacher_name'])?></option><?php endforeach;?></select></div>
<div class="field"><label>عنوان آزمون</label><input name="title" required maxlength="120" value="<?=e($editAllowed?$edit['title']:'')?>" placeholder="امتحان پایان فصل اول"></div>
<div class="field"><label>نوع</label><select name="assessment_type"><?php foreach($types as $k=>$label):?><option value="<?=e($k)?>" <?=$editAllowed && $edit['assessment_type']===$k?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></div>
<div class="field"><label>تاریخ برگزاری شمسی</label><input class="jalali-date" readonly required name="held_on" value="<?=e(jalali_date_display($editAllowed?$edit['held_on']:date('Y-m-d')))?>"></div>
<div class="field"><label>ساعت شروع (اختیاری)</label><input type="time" name="starts_at" value="<?=e($editAllowed?substr((string)($edit['starts_at']??''),0,5):'')?>"></div>
<div class="field"><label>مدت (دقیقه)</label><input name="duration_minutes" type="number" min="1" max="600" value="<?=e($editAllowed?($edit['duration_minutes']??''):'')?>"></div>
<div class="field"><label>مکان برگزاری</label><input name="venue" maxlength="160" value="<?=e($editAllowed?($edit['venue']??''):'')?>" placeholder="کارگاه شماره ۲"></div>
<div class="field"><label>نمره کامل</label><input name="max_score" required inputmode="decimal" value="<?=e($editAllowed?$edit['max_score']:'20')?>"></div>
<div class="field"><label>ضریب</label><input name="weight" required inputmode="decimal" value="<?=e($editAllowed?$edit['weight']:'1')?>"></div>
<div class="field full"><label>توضیحات و وسایل مورد نیاز</label><textarea rows="3" name="instructions" maxlength="500"><?=e($editAllowed?($edit['instructions']??''):'')?></textarea></div>
</div>
<div class="actions"><button class="btn" type="submit"><?=$editAllowed?'ذخیره تغییرات':'ایجاد آزمون (پیش‌نویس)'?></button><?php if($editAllowed):?><a class="btn secondary" href="<?=e(url('admin/assessments.php'))?>">فرم آزمون جدید</a><?php endif;?></div></form>
<?php endif;?></section>
<?php if($editAllowed && (int)($edit['version']??0)>0):?><section class="card"><h2>کنترل انتشار آزمون</h2><p>وضعیت فعلی: <strong><?=e($statusTitles[$edit['status']]??'نامشخص')?></strong>؛ نمره‌های ثبت‌شده: <?=e(persian_digits((string)$edit['mark_count']))?></p>
<div class="actions"><?php foreach(['draft'=>'بازگرداندن به پیش‌نویس','published'=>'انتشار برای دانش‌آموزان','cancelled'=>'لغو آزمون'] as $s=>$label):if($s===$edit['status'])continue;if($edit['status']==='cancelled' && $s==='published')continue;?><form method="post" class="inline-form" onsubmit="return confirm('وضعیت آزمون تغییر کند؟')"><?=csrf_field()?><input type="hidden" name="action" value="status"><input type="hidden" name="assessment_id" value="<?=(int)$edit['id']?>"><input type="hidden" name="version" value="<?=(int)$edit['version']?>"><input type="hidden" name="target" value="<?=e($s)?>"><button class="btn secondary" type="submit"><?=e($label)?></button></form><?php endforeach;?></div></section><?php endif;?>
<section class="card"><h2>فهرست آزمون‌ها و ارزشیابی‌ها (۲۰۰ مورد آخر)</h2>
<div class="table-wrap"><table><thead><tr><th>عنوان</th><th>درس و کلاس</th><th>تاریخ و ساعت</th><th>وضعیت</th><th>نمره‌ها</th><th>مدیریت</th></tr></thead><tbody>
<?php foreach($assessments as $a):?><tr><td><?=e($a['title'])?><small class="table-subtext"><?=e($types[$a['assessment_type']]??$a['assessment_type'])?></small></td><td><?=e($a['subject_title'].' / '.school_class_label($a))?></td><td><?=e(jalali_date_display($a['held_on']))?><?=($a['starts_at']??null)?' · '.e(substr($a['starts_at'],0,5)):''?></td><td><?=e($statusTitles[$a['status']]??'بدون برنامه انتشار (تعریف دبیر)')?></td><td><?=(int)$a['mark_count']?></td><td><?php if(isset($allowed[(int)$a['assignment_id']])):?><a class="btn small secondary" href="<?=e(url('admin/assessments.php?edit='.(int)$a['id']))?>">ویرایش / انتشار</a><?php else:?>سال یا تخصیص غیرفعال<?php endif;?> <?php if((current_user()['role']??'')==='admin'):?><a class="btn secondary small" href="<?=e(url('admin/data_cleanup.php?type=assessment&id='.(int)$a['id']))?>" title="بررسی وابستگی‌ها و تأیید حذف">حذف</a><?php endif;?></td></tr><?php endforeach;?>
<?php if(!$assessments):?><tr><td colspan="6">آزمونی ثبت نشده است.</td></tr><?php endif;?></tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php';
