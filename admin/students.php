<?php
/**
 * راهنمای فایل: admin/students.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/student_history.php, /../includes/student_registration_helpers.php, /../includes/student_username.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, grades, majors, school_classes, student_accounts, students, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/../includes/app.php'; require_admin(); $pageTitle='مدیریت دانش‌آموزان'; $edit=null;
require __DIR__.'/../includes/student_history.php';
require_once __DIR__.'/../includes/student_registration_helpers.php';
require_once __DIR__.'/../includes/student_username.php';
if (is_post()) {
    verify_csrf();
    $action=post_string('action',30);
    try {
        if ($action==='save') {
            $id=(int)($_POST['id']??0);
            $code=post_string('student_code',80);
            $first=post_string('first_name',100);
            $last=post_string('last_name',100);
            $national=normalize_digits(post_string('national_code',20));
            if ($national!=='' && registration_national_code($national)===null) throw new RuntimeException('کد ملی باید ۱۰ رقم و دارای رقم کنترل معتبر باشد.');
            $class=(int)($_POST['class_id']??0);
            if ($code==='' || $first==='' || $last==='') throw new RuntimeException('کد دانش‌آموزی، نام و نام خانوادگی الزامی است.');
            $pdo->beginTransaction();
            if ($id>0) {
                $s=$pdo->prepare('UPDATE students SET student_code=?,first_name=?,last_name=?,national_code=? WHERE id=?');
                $s->execute([$code,$first,$last,$national!==''?$national:null,$id]);
                if ($s->rowCount()===0) {
                    $check=$pdo->prepare('SELECT id FROM students WHERE id=?');$check->execute([$id]);
                    if (!$check->fetchColumn()) throw new RuntimeException('دانش‌آموز پیدا نشد.');
                }
            } else {
                $s=$pdo->prepare('INSERT INTO students(student_code,first_name,last_name,national_code,class_id) VALUES(?,?,?,?,NULL)');
                $s->execute([$code,$first,$last,$national!==''?$national:null]);
                $id=(int)$pdo->lastInsertId();
            }
            set_student_class($pdo,$id,$class?:null,(int)current_user()['id']);
            synchronize_student_username($pdo,$id,$national!==''?$national:null);
            // Keep the linked student login's display name synchronized with the student record.
            $pdo->prepare("UPDATE users u JOIN student_accounts sa ON sa.user_id=u.id SET u.first_name=?,u.last_name=? WHERE sa.student_id=? AND u.role='student'")
                ->execute([$first,$last,$id]);
            $pdo->commit();
            set_flash('success','اطلاعات دانش‌آموز و تاریخچه عضویت کلاس ذخیره شد.');
            redirect('admin/students.php');
        } elseif ($action==='toggle') {
            $studentToggleId=(int)($_POST['id']??0);
            $pdo->beginTransaction();
            $pdo->prepare('SELECT id FROM students WHERE id=? FOR UPDATE')->execute([$studentToggleId]);
            $pdo->prepare('UPDATE students SET active=1-active WHERE id=?')->execute([$studentToggleId]);
            $pdo->prepare('UPDATE student_accounts SET auth_version=auth_version+1 WHERE student_id=?')->execute([$studentToggleId]);
            $pdo->commit();
            set_flash('success','وضعیت دانش‌آموز تغییر کرد.');
            redirect('admin/students.php');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e));
    }
}
if(isset($_GET['edit'])){$s=$pdo->prepare('SELECT * FROM students WHERE id=?');$s->execute([(int)$_GET['edit']]);$edit=$s->fetch()?:null;}
$q=trim((string)($_GET['q']??''));$classFilter=(int)($_GET['class_id']??0);$where=[];$params=[];if($q!==''){$where[]='(s.student_code LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR s.national_code LIKE ?)';$term='%'.$q.'%';array_push($params,$term,$term,$term,$term);}if($classFilter){$where[]='s.class_id=?';$params[]=$classFilter;}$sql='SELECT s.*,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,ay.name year_name FROM students s LEFT JOIN school_classes c ON c.id=s.class_id LEFT JOIN grades g ON g.id=c.grade_id LEFT JOIN majors m ON m.id=c.major_id LEFT JOIN academic_years ay ON ay.id=c.academic_year_id';if($where)$sql.=' WHERE '.implode(' AND ',$where);$sql.=' ORDER BY s.last_name,s.first_name LIMIT 500';$stmt=$pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();$classes=$pdo->query('SELECT c.id,c.name,c.code,g.name grade_name,m.title major_title,ay.name year_name FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN academic_years ay ON ay.id=c.academic_year_id WHERE c.active=1 ORDER BY ay.is_current DESC,ay.id DESC,g.sort_order,m.title,c.name')->fetchAll();require __DIR__.'/../includes/header.php';?>
<div class="grid"><div class="col-4"><section class="card"><h2><?= $edit?'ویرایش دانش‌آموز':'افزودن دانش‌آموز' ?></h2><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=e($edit['id']??0)?>"><div class="form-grid"><div class="field full"><label>کد دانش‌آموزی</label><input name="student_code" value="<?=e($edit['student_code']??'')?>" required></div><div class="field full"><label>نام</label><input name="first_name" value="<?=e($edit['first_name']??'')?>" required></div><div class="field full"><label>نام خانوادگی</label><input name="last_name" value="<?=e($edit['last_name']??'')?>" required></div><div class="field full"><label>کد ملی (اختیاری)</label><input name="national_code" value="<?=e($edit['national_code']??'')?>"></div><div class="field full"><label>کلاس</label><select name="class_id"><option value="0">بدون کلاس</option><?php foreach($classes as $c):?><option value="<?=$c['id']?>" <?=((int)($edit['class_id']??0)===(int)$c['id'])?'selected':''?>><?=e(school_class_label($c).' · کد: '.$c['code'])?></option><?php endforeach;?></select></div></div><div class="actions"><button class="btn" type="submit">ذخیره</button><?php if($edit):?><a class="btn secondary" href="<?=e(url('admin/students.php'))?>">انصراف</a><?php endif;?></div></form></section><div class="note">برای انتقال دانش‌آموز به کلاس جدید، کلاس مقصد را انتخاب کنید؛ تاریخچه عضویت ذخیره می‌شود. انتقال در روزی که حضور دانش‌آموز ثبت شده است مسدود می‌شود. کد دانش‌آموزی یکتا است.</div></div><div class="col-8"><section class="card"><h2>فهرست دانش‌آموزان</h2><form method="get" class="filters" style="grid-template-columns:2fr 2fr auto"><div class="filter-item"><label>جستجو</label><input name="q" value="<?=e($q)?>" placeholder="نام یا کد دانش‌آموزی"></div><div class="filter-item"><label>کلاس</label><select name="class_id"><option value="0">همه کلاس‌ها</option><?php foreach($classes as $c):?><option value="<?=$c['id']?>" <?= $classFilter===(int)$c['id']?'selected':''?>><?=e(school_class_label($c))?></option><?php endforeach;?></select></div><div><button class="btn" type="submit">جستجو</button></div></form><div class="table-wrap" style="margin-top:14px"><table><thead><tr><th>کد</th><th>نام و نام خانوادگی</th><th>کد ملی</th><th>کلاس</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?=e($r['student_code'])?></td><td><?=e(full_name($r))?></td><td><?=e($r['national_code']??'—')?></td><td><?=e(school_class_label($r))?></td><td><?=$r['active']?'<span class="badge success">فعال</span>':'<span class="badge">غیرفعال</span>'?></td><td><a class="btn secondary small" href="<?=e(url('admin/students.php?edit='.$r['id']))?>">ویرایش</a> <a class="btn secondary small" href="<?=e(url('admin/student_accounts.php?student_id='.$r['id']))?>">حساب ورود</a> <?php if((current_user()['role']??'')==='admin'):?><a class="btn secondary small" href="<?=e(url('admin/data_cleanup.php?type=student&id='.$r['id']))?>">حذف کنترل‌شده</a><?php endif;?> <form class="inline-form" method="post"><?=csrf_field()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn small secondary" type="submit"><?=$r['active']?'غیرفعال‌سازی':'فعال‌سازی'?></button></form></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="6" class="empty">دانش‌آموزی پیدا نشد.</td></tr><?php endif;?></tbody></table></div><div class="pagination-note">حداکثر ۵۰۰ رکورد نخست نمایش داده می‌شود؛ برای ورود گروهی از Excel استفاده کنید.</div></section></div></div>
<?php require __DIR__.'/../includes/footer.php';?>
