<?php
/**
 * راهنمای فایل: admin/discipline_scopes.php
 * مسئولیت: اعطای دسترسی انضباطی کلاس توسط مدیر اصلی؛ محدودیت دامنه هنگام ویرایش مجوز.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/course_grades.php, /../includes/discipline.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, discipline_staff_classes, grades, granted_by, majors, personnel_positions, personnel_profiles, school_classes, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$actor=require_real_admin();require_once __DIR__.'/../includes/discipline.php';require_once __DIR__.'/../includes/course_grades.php';
$pageTitle='مجوزهای ثبت انضباط توسط معاونان و سرپرستان';
if(is_post()){
 verify_csrf();try{
    $staffId=(int)($_POST['staff_id']??0);$classId=(int)($_POST['class_id']??0);$action=post_string('action',20);
    $pdo->beginTransaction();
    $q=$pdo->prepare("SELECT u.id FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id LEFT JOIN personnel_positions pos ON pos.id=pp.position_id WHERE u.id=? AND u.role='teacher' AND u.active=1 AND (pos.title REGEXP 'معاون|سرپرست|مشاور' OR pp.custom_position_title REGEXP 'معاون|سرپرست|مشاور') FOR UPDATE");
    $q->execute([$staffId]);if(!$q->fetchColumn())throw new RuntimeException('پرسنل باید فعال و دارای سمت معاون، سرپرست یا مشاور باشد.');
    $q=$pdo->prepare('SELECT c.id FROM school_classes c JOIN academic_years y ON y.id=c.academic_year_id WHERE c.id=? AND c.active=1 AND y.is_current=1 FOR UPDATE');$q->execute([$classId]);if(!$q->fetchColumn())throw new RuntimeException('فقط کلاس فعال سال جاری قابل انتخاب است.');
    if($action==='grant') $pdo->prepare('INSERT INTO discipline_staff_classes(user_id,class_id,granted_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE granted_by=VALUES(granted_by)')->execute([$staffId,$classId,(int)$actor['id']]);
    elseif($action==='revoke') $pdo->prepare('DELETE FROM discipline_staff_classes WHERE user_id=? AND class_id=?')->execute([$staffId,$classId]);
    else throw new RuntimeException('عملیات نامعتبر است.');
    $pdo->commit();set_flash('success',$action==='grant'?'مجوز کلاس ثبت شد.':'مجوز کلاس لغو شد.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e));}
 redirect('admin/discipline_scopes.php');
}
$staff=$pdo->query("SELECT u.id,u.first_name,u.last_name,COALESCE(NULLIF(pp.custom_position_title,''),pos.title,'بدون سمت') position_title FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id LEFT JOIN personnel_positions pos ON pos.id=pp.position_id WHERE u.role='teacher' AND u.active=1 AND (pos.title REGEXP 'معاون|سرپرست|مشاور' OR pp.custom_position_title REGEXP 'معاون|سرپرست|مشاور') ORDER BY u.last_name,u.first_name")->fetchAll();
$classes=discipline_authorized_classes($pdo,$actor);
$scopes=$pdo->query('SELECT sc.user_id,sc.class_id,CONCAT_WS(CHAR(32),u.first_name,u.last_name) staff_name,c.name class_name,g.name grade_name,m.title major_title FROM discipline_staff_classes sc JOIN users u ON u.id=sc.user_id JOIN school_classes c ON c.id=sc.class_id JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN academic_years y ON y.id=c.academic_year_id WHERE y.is_current=1 ORDER BY staff_name,g.sort_order,m.title,class_name')->fetchAll();
require __DIR__.'/../includes/header.php';?>
<section class="card"><h2>تخصیص دسترسی انضباطی</h2><p class="help-text">معاون و سرپرست فقط کلاس‌های مجازشده را مشاهده می‌کنند. دبیرِ دارای تخصیص تدریس فعال، بدون نیاز به این صفحه به دانش‌آموزان همان کلاس دسترسی دارد.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="grant"><div class="form-grid"><div class="field"><label>معاون / سرپرست مرتبط</label><select name="staff_id" required><option value="">انتخاب پرسنل</option><?php foreach($staff as $p):?><option value="<?=(int)$p['id']?>"><?=e(full_name($p).' — '.$p['position_title'])?></option><?php endforeach;?></select></div><div class="field"><label>کلاس</label><select name="class_id" required><option value="">انتخاب کلاس</option><?php foreach($classes as $c):?><option value="<?=(int)$c['id']?>"><?=e(course_grade_label($c))?></option><?php endforeach;?></select></div></div><button class="btn">اعطای دسترسی</button></form></section>
<section class="card"><h2>مجوزهای فعال</h2><div class="table-wrap"><table><thead><tr><th>پرسنل</th><th>کلاس</th><th>عملیات</th></tr></thead><tbody><?php foreach($scopes as $row):?><tr><td><?=e($row['staff_name'])?></td><td><?=e(course_grade_label($row))?></td><td><form method="post" onsubmit="return confirm('مجوز این کلاس لغو شود؟')"><?=csrf_field()?><input type="hidden" name="action" value="revoke"><input type="hidden" name="staff_id" value="<?=(int)$row['user_id']?>"><input type="hidden" name="class_id" value="<?=(int)$row['class_id']?>"><button class="btn small secondary">لغو دسترسی</button></form></td></tr><?php endforeach;?></tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
