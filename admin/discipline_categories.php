<?php
/**
 * راهنمای فایل: admin/discipline_categories.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/discipline.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: discipline_categories, discipline_incidents.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$actor=require_admin();require_once __DIR__.'/../includes/discipline.php';
$pageTitle='تعریف موارد و امتیازهای انضباطی';
if(is_post()){
 verify_csrf();
 try{
  $action=post_string('action',30);$id=(int)($_POST['id']??0);
  if($action==='save'){
    $title=post_string('title',140);$description=post_string('description',500);
    $valueRaw=normalize_digits(post_string('point_delta',16));
    if($title==='' || !preg_match('/^[+-]?\d{1,2}(?:\.\d{1,2})?$/D',$valueRaw)) throw new RuntimeException('عنوان و امتیاز باید معتبر باشند؛ مانند -0.5 یا 1.');
    $value=(float)$valueRaw;
    if($value===0.0 || abs($value)>20) throw new RuntimeException('امتیاز باید غیرصفر و بین ۲۰- تا ۲۰+ باشد.');
    if($id){
        $q=$pdo->prepare('UPDATE discipline_categories SET title=?,point_delta=?,description=? WHERE id=?');
        $q->execute([$title,$value,$description!==''?$description:null,$id]);
        if(!$q->rowCount()){$q=$pdo->prepare('SELECT id FROM discipline_categories WHERE id=?');$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('مورد پیدا نشد.');}
    }else{
        $pdo->prepare('INSERT INTO discipline_categories(title,point_delta,description,created_by) VALUES(?,?,?,?)')->execute([$title,$value,$description!==''?$description:null,(int)$actor['id']]);
    }
    set_flash('success','تعریف مورد انضباطی ذخیره شد. تغییر امتیاز بر سوابق ثبت‌شده قبلی اثر نمی‌گذارد.');
  }elseif($action==='toggle'){
    $q=$pdo->prepare('UPDATE discipline_categories SET active=1-active WHERE id=?');$q->execute([$id]);if(!$q->rowCount())throw new RuntimeException('مورد انضباطی پیدا نشد.');
    set_flash('success','وضعیت مورد تغییر کرد.');
  }elseif($action==='delete'){
    $pdo->beginTransaction();
    $q=$pdo->prepare('SELECT id FROM discipline_categories WHERE id=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('مورد یافت نشد.');
    $q=$pdo->prepare('SELECT COUNT(*) FROM discipline_incidents WHERE category_id=?');$q->execute([$id]);if((int)$q->fetchColumn()>0)throw new RuntimeException('این مورد سابقه ثبت‌شده دارد و فقط می‌توان آن را غیرفعال کرد.');
    $pdo->prepare('DELETE FROM discipline_categories WHERE id=?')->execute([$id]);$pdo->commit();set_flash('success','مورد فاقد سابقه حذف شد.');
  }else throw new RuntimeException('عملیات نامعتبر است.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e));}
 redirect('admin/discipline_categories.php');
}
$edit=null;if(isset($_GET['edit'])){$q=$pdo->prepare('SELECT * FROM discipline_categories WHERE id=?');$q->execute([(int)$_GET['edit']]);$edit=$q->fetch()?:null;}
$rows=$pdo->query('SELECT dc.*, (SELECT COUNT(*) FROM discipline_incidents i WHERE i.category_id=dc.id) usage_count FROM discipline_categories dc ORDER BY dc.active DESC,dc.title')->fetchAll();
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2><?= $edit?'ویرایش مورد':'تعریف مورد جدید' ?></h2>
<p class="help-text">مقدار منفی باعث کسر نمره و مقدار مثبت باعث جبران می‌شود؛ سقف نمره ۲۰ است. برای نمونه: «پوشش نامناسب مدرسه»، «بی‌نظمی در کلاس»، «رفتار مسئولانه». عنوان‌ها را مطابق آیین‌نامه مدرسه تنظیم کنید.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)($edit['id']??0)?>"><div class="form-grid"><div class="field"><label>عنوان مورد</label><input name="title" maxlength="140" value="<?=e($edit['title']??'')?>" required></div><div class="field"><label>امتیاز (منفی یا مثبت)</label><input name="point_delta" inputmode="decimal" dir="ltr" value="<?=e($edit['point_delta']??'-0.50')?>" required></div><div class="field full"><label>توضیح داخلی (اختیاری)</label><textarea name="description" maxlength="500" rows="2"><?=e($edit['description']??'')?></textarea></div></div><div class="actions"><button class="btn">ذخیره</button><?php if($edit):?><a class="btn secondary" href="<?=e(url('admin/discipline_categories.php'))?>">انصراف</a><?php endif;?></div></form>
</section>
<section class="card"><h2>فهرست موارد انضباطی</h2><div class="table-wrap"><table><thead><tr><th>عنوان</th><th>امتیاز</th><th>وضعیت</th><th>استفاده</th><th>مدیریت</th></tr></thead><tbody><?php foreach($rows as $row):?><tr><td><?=e($row['title'])?></td><td><?=e(discipline_score_label((float)$row['point_delta']))?></td><td><?=$row['active']?'فعال':'غیرفعال'?></td><td><?=(int)$row['usage_count']?></td><td><div class="actions compact-actions"><a class="btn secondary small" href="<?=e(url('admin/discipline_categories.php?edit='.$row['id']))?>">ویرایش</a><form class="inline-form" method="post"><?=csrf_field()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=(int)$row['id']?>"><button class="btn small secondary"><?=$row['active']?'غیرفعال‌سازی':'فعال‌سازی'?></button></form><?php if((int)$row['usage_count']===0):?><form class="inline-form" method="post" onsubmit="return confirm('این مورد بدون سابقه حذف شود؟')"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$row['id']?>"><button class="btn small secondary">حذف</button></form><?php endif;?></div></td></tr><?php endforeach;?></tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
