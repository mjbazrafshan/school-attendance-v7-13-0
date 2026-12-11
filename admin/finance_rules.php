<?php
/** Financial tariffs, explicit eligible scopes, preview and irreversible posting. Admin-only in 7.11.1. */
declare(strict_types=1);
require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
require_once __DIR__.'/../includes/finance_rules_service.php';
$pageTitle='تعرفه‌ها و انتشار بدهی';

if(is_post()){
 verify_csrf();
 try{
  $action=(string)($_POST['action']??'');
  if($action==='save'){
   $id=(int)($_POST['id']??0);$version=(int)($_POST['version']??0);
   $year=(int)($_POST['academic_year_id']??0);
   $code=trim((string)($_POST['code']??''));$title=trim((string)($_POST['title']??''));
   $raw=normalize_digits(trim((string)($_POST['amount_toman']??'')));
   $amount=FinanceLedger::money($raw);
   $count=(int)($_POST['installment_count']??0);
   $dueText=trim((string)($_POST['due_dates']??''));
   $dates=FinanceRulesService::validateDueDates($count,preg_split('/\s*,\s*/',$dueText)?:[]);
   if($year<1 || !preg_match('/^[A-Za-z0-9_-]{2,60}$/D',$code) || mb_strlen($title)>160 || $title==='' || $amount<$count || $amount<1)throw new RuntimeException('شناسه سال، کد، عنوان یا مبلغ تعرفه نامعتبر است.');
   $pdo->beginTransaction();
   $q=$pdo->prepare('SELECT id FROM academic_years WHERE id=? AND is_current=1 FOR UPDATE');$q->execute([$year]);if(!$q->fetchColumn())throw new RuntimeException('سال تحصیلی باید جاری باشد.');
   if($id>0){
    $q=$pdo->prepare('SELECT * FROM finance_rules WHERE id=? FOR UPDATE');$q->execute([$id]);$rule=$q->fetch();
    if(!$rule)throw new RuntimeException('تعرفه یافت نشد.');FinanceRulesService::requireDraft($rule);
    if((int)$rule['version']!==$version)throw new RuntimeException('نسخه تعرفه تغییر کرده است؛ دوباره باز کنید.');
    if ((int)$rule['academic_year_id']!==$year) {
     $q=$pdo->prepare('SELECT COUNT(*) FROM finance_rule_scopes WHERE rule_id=?');$q->execute([$id]);
     if((int)$q->fetchColumn()>0)throw new RuntimeException('ابتدا دامنه‌های ثبت‌شده را حذف کنید تا سال تعرفه قابل تغییر باشد.');
    }
    $q=$pdo->prepare("UPDATE finance_rules SET academic_year_id=?,code=?,title=?,amount_toman=?,installment_count=?,version=version+1 WHERE id=? AND state='draft'");
    $q->execute([$year,$code,$title,$amount,$count,$id]);
    $pdo->prepare('DELETE FROM finance_rule_due_dates WHERE rule_id=?')->execute([$id]);
   }else{
    $pdo->prepare('INSERT INTO finance_rules(academic_year_id,code,title,amount_toman,installment_count,created_by) VALUES(?,?,?,?,?,?)')->execute([$year,$code,$title,$amount,$count,(int)$actor['id']]);
    $id=(int)$pdo->lastInsertId();
   }
   $insert=$pdo->prepare('INSERT INTO finance_rule_due_dates(rule_id,installment_no,due_date) VALUES(?,?,?)');
   foreach($dates as $i=>$date)$insert->execute([$id,$i+1,$date]);
   $pdo->prepare('INSERT INTO finance_audit_events(actor_id,action_key,entity_type,entity_id) VALUES(?,?,?,?)')->execute([(int)$actor['id'],'rule.saved','finance_rule',$id]);
   $pdo->commit();set_flash('success','پیش‌نویس تعرفه ذخیره شد. اکنون دامنه مشمولان را تعیین کنید.');
  }elseif($action==='scope_add'){
   $id=(int)($_POST['id']??0);$grade=(int)($_POST['grade_id']??0);$major=(int)($_POST['major_id']??0);$class=(int)($_POST['class_id']??0);
   $grade=$grade>0?$grade:null;$major=$major>0?$major:null;$class=$class>0?$class:null;
   $pdo->beginTransaction();
   $q=$pdo->prepare('SELECT * FROM finance_rules WHERE id=? FOR UPDATE');$q->execute([$id]);$rule=$q->fetch();
   if(!$rule)throw new RuntimeException('تعرفه پیدا نشد.');FinanceRulesService::requireDraft($rule);
   if($class!==null){$q=$pdo->prepare('SELECT grade_id,major_id FROM school_classes WHERE id=? AND academic_year_id=?');$q->execute([$class,(int)$rule['academic_year_id']]);$c=$q->fetch();if(!$c || ($grade!==null && $grade!==(int)$c['grade_id']) || ($major!==null && $major!==(int)$c['major_id']))throw new RuntimeException('کلاس با سال/پایه/رشته انتخابی مطابقت ندارد.');}
   $key=FinanceRulesService::scopeKey($grade,$major,$class);
   $pdo->prepare('INSERT INTO finance_rule_scopes(rule_id,grade_id,major_id,class_id,scope_key) VALUES(?,?,?,?,?)')->execute([$id,$grade,$major,$class,$key]);
   $pdo->prepare('UPDATE finance_rules SET version=version+1 WHERE id=?')->execute([$id]);
   $pdo->commit();set_flash('success','دامنه جدید اضافه شد.');
  }elseif($action==='scope_delete'){
   $id=(int)($_POST['id']??0);$scope=(int)($_POST['scope_id']??0);
   $pdo->beginTransaction();
   $q=$pdo->prepare('SELECT state FROM finance_rules WHERE id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();if(!$r)throw new RuntimeException('تعرفه پیدا نشد.');FinanceRulesService::requireDraft($r);
   $q=$pdo->prepare('DELETE FROM finance_rule_scopes WHERE id=? AND rule_id=?');$q->execute([$scope,$id]);
   if($q->rowCount()!==1)throw new RuntimeException('دامنه پیدا نشد.');
   $pdo->prepare('UPDATE finance_rules SET version=version+1 WHERE id=?')->execute([$id]);
   $pdo->commit();set_flash('success','دامنه حذف شد.');
  }elseif($action==='publish'){
   $id=(int)($_POST['id']??0);$version=(int)($_POST['version']??0);
   if((string)($_POST['confirm']??'')!=='yes')throw new RuntimeException('تأیید انتشار ضروری است.');
   $n=FinanceRulesService::publish($pdo,$id,(int)$actor['id'],$version);
   set_flash('success',"تعرفه منتشر شد و $n بدهی جدید ثبت شد.");
  }else throw new RuntimeException('درخواست ناشناخته است.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();set_flash('error',$e instanceof PDOException?'خطای پایگاه داده (از جمله کد تکراری یا دامنه تکراری).':$e->getMessage());}
 redirect('admin/finance_rules.php'.(!empty($id)?'?id='.$id:''));
}
$years=$pdo->query('SELECT id,name FROM academic_years WHERE is_current=1 ORDER BY id DESC')->fetchAll();
$grades=$pdo->query('SELECT id,name FROM grades ORDER BY sort_order')->fetchAll();
$majors=$pdo->query('SELECT id,title FROM majors WHERE active=1 ORDER BY title')->fetchAll();
$classes=$pdo->query('SELECT c.id,c.name FROM school_classes c JOIN academic_years y ON y.id=c.academic_year_id AND y.is_current=1 WHERE c.active=1 ORDER BY c.name')->fetchAll();
$rules=$pdo->query('SELECT r.*,y.name AS year_name,(SELECT COUNT(*) FROM finance_student_charges c WHERE c.rule_id=r.id) AS posted_count FROM finance_rules r JOIN academic_years y ON y.id=r.academic_year_id ORDER BY r.id DESC LIMIT 150')->fetchAll();
$selected=null;$scopes=[];$dates=[];$preview=null;
if(isset($_GET['id'])){
 $id=(int)$_GET['id'];$q=$pdo->prepare('SELECT * FROM finance_rules WHERE id=?');$q->execute([$id]);$selected=$q->fetch()?:null;
 if($selected){$q=$pdo->prepare('SELECT * FROM finance_rule_scopes WHERE rule_id=? ORDER BY id');$q->execute([$id]);$scopes=$q->fetchAll();
 $q=$pdo->prepare('SELECT due_date FROM finance_rule_due_dates WHERE rule_id=? ORDER BY installment_no');$q->execute([$id]);$dates=$q->fetchAll(PDO::FETCH_COLUMN);
 $preview=FinanceRulesService::preview($pdo,$id);}
}
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2><?= $selected?'تعرفه شماره '.(int)$selected['id']:'تعریف تعرفه جدید' ?></h2>
<p class="help-text">تمام مبلغ‌ها به تومان؛ تاریخ سررسیدها به صورت میلادی YYYY-MM-DD و با ویرگول جدا شوند. انتشار نهایی قابل بازگشت از این صفحه نیست.</p>
<?php if(!$selected || $selected['state']==='draft'): ?>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)($selected['id']??0)?>"><input type="hidden" name="version" value="<?=(int)($selected['version']??0)?>">
<div class="form-grid">
<div class="field"><label for="rule-academic-year-id">سال جاری</label><select id="rule-academic-year-id" name="academic_year_id" required><?php foreach($years as $y):?><option value="<?=(int)$y['id']?>" <?= (int)($selected['academic_year_id']??0)===(int)$y['id']?'selected':''?>><?=e($y['name'])?></option><?php endforeach;?></select></div>
<div class="field"><label for="rule-code">کد یکتا (لاتین)</label><input id="rule-code" name="code" maxlength="60" pattern="[A-Za-z0-9_-]{2,60}" value="<?=e($selected['code']??'')?>" required></div>
<div class="field"><label for="rule-title">عنوان هزینه</label><input id="rule-title" name="title" maxlength="160" value="<?=e($selected['title']??'')?>" required></div>
<div class="field"><label for="rule-amount-toman">مبلغ (تومان)</label><input id="rule-amount-toman" name="amount_toman" type="number" min="1" step="1" value="<?=e($selected['amount_toman']??'')?>" required></div>
<div class="field"><label for="rule-installment-count">تعداد اقساط (۱ تا ۲۴)</label><input id="rule-installment-count" name="installment_count" type="number" min="1" max="24" value="<?=(int)($selected['installment_count']??1)?>" required></div>
<div class="field full"><label for="rule-due-dates">سررسیدها به ترتیب، با ویرگول</label><textarea dir="ltr" id="rule-due-dates" name="due_dates" required rows="2" placeholder="2026-12-01, 2027-01-01"><?=e(implode(', ', $dates))?></textarea></div>
</div><div class="actions"><button class="btn">ذخیره پیش‌نویس</button></div></form>
<?php else:?><p>این تعرفه منتشر شده و دیگر قابل ویرایش نیست.</p><?php endif;?></section>
<?php if($selected):?>
<section class="card"><h2>دامنه‌های مشمول</h2>
<div class="table-wrap"><table><thead><tr><th>شناسه دامنه</th><th>مدیریت</th></tr></thead><tbody><?php foreach($scopes as $sc):?><tr><td><?=e($sc['scope_key'])?></td><td><?php if($selected['state']==='draft'):?><form method="post" class="inline-form"><?=csrf_field()?><input type="hidden" name="action" value="scope_delete"><input type="hidden" name="id" value="<?=(int)$selected['id']?>"><input type="hidden" name="scope_id" value="<?=(int)$sc['id']?>"><button class="btn secondary small" type="submit">حذف</button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div>
<?php if($selected['state']==='draft'):?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="scope_add"><input type="hidden" name="id" value="<?=(int)$selected['id']?>"><div class="form-grid">
<div class="field"><label for="rule-grade-id">پایه (اختیاری)</label><select id="rule-grade-id" name="grade_id"><option value="0">همه پایه‌ها</option><?php foreach($grades as $g):?><option value="<?=(int)$g['id']?>"><?=e($g['name'])?></option><?php endforeach;?></select></div>
<div class="field"><label for="rule-major-id">رشته (اختیاری)</label><select id="rule-major-id" name="major_id"><option value="0">همه رشته‌ها</option><?php foreach($majors as $m):?><option value="<?=(int)$m['id']?>"><?=e($m['title'])?></option><?php endforeach;?></select></div>
<div class="field"><label for="rule-class-id">کلاس (اختیاری)</label><select id="rule-class-id" name="class_id"><option value="0">همه کلاس‌های منطبق</option><?php foreach($classes as $c):?><option value="<?=(int)$c['id']?>"><?=e($c['name'])?></option><?php endforeach;?></select></div>
</div><div class="actions"><button class="btn secondary">افزودن دامنه</button></div></form>
<?php endif;?></section>
<section class="card"><h2>پیش‌نمایش انتشار</h2><p>تعداد دانش‌آموز واجد شرایط بر اساس کلاس فعلی: <strong><?=number_format($preview['count'])?></strong></p>
<?php if($selected['state']==='draft'):?><p class="help-text">فقط سال تحصیلی جاری. لطفاً پیش از انتشار، کلاس‌بندی دانش‌آموزان را کنترل کنید. با انتشار، مبلغ و کلاس هر دانش‌آموز ثبت تاریخی می‌شود.</p>
<form method="post" onsubmit="return confirm('انتشار بدهی برای تمام دانش‌آموزان مشمول قطعی است. ادامه می‌دهید؟')"><?=csrf_field()?><input type="hidden" name="action" value="publish"><input type="hidden" name="id" value="<?=(int)$selected['id']?>"><input type="hidden" name="version" value="<?=(int)$selected['version']?>"><input type="hidden" name="confirm" value="yes"><button class="btn" <?=$preview['count']<1?'disabled':''?>>انتشار قطعی بدهی برای <?=number_format($preview['count'])?> نفر</button></form>
<?php endif;?></section>
<?php endif;?>
<section class="card"><h2>فهرست تعرفه‌ها</h2><div class="table-wrap"><table><thead><tr><th>کد</th><th>عنوان</th><th>سال</th><th>مبلغ تومان</th><th>وضعیت</th><th>تعداد بدهی</th><th>جزئیات</th></tr></thead><tbody><?php foreach($rules as $r):?><tr><td><?=e($r['code'])?></td><td><?=e($r['title'])?></td><td><?=e($r['year_name'])?></td><td><?=FinanceLedger::format($r['amount_toman'])?></td><td><?=e($r['state'])?></td><td><?=(int)$r['posted_count']?></td><td><a href="<?=e(url('admin/finance_rules.php?id='.$r['id']))?>">نمایش</a></td></tr><?php endforeach;?></tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php';?>
