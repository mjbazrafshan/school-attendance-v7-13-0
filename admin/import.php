<?php
/**
 * راهنمای فایل: admin/import.php
 * مسئولیت: خواندن CSV/XLSX، اعتبارسنجی و ذخیرهٔ ردیف‌ها با تراکنش مجزا.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/import_helpers.php, /../includes/personnel_import.php, /../includes/student_history.php, /../includes/student_registration_helpers.php, /../includes/student_username.php.
 * جدول‌های اشاره‌شده در SQL این فایل: personnel_positions, personnel_profiles, school_classes, student_accounts, students, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php'; $importActor=require_admin(); require __DIR__.'/../includes/import_helpers.php'; require __DIR__.'/../includes/student_history.php'; require_once __DIR__.'/../includes/student_registration_helpers.php';require_once __DIR__.'/../includes/student_username.php';require_once __DIR__.'/../includes/personnel_import.php'; $pageTitle='ورود گروهی از Excel'; $result=null; $errors=[];
if(is_post()){
    verify_csrf();
    $kind=post_string('kind',20);
    try{
        if($importActor['role']!=='admin' && $kind!=='students') throw new RuntimeException('ورود گروهی پرسنل و تغییر رمز کاربران فقط توسط مدیر اصلی مجاز است.');
        if(!in_array($kind,['students','teachers','personnel'],true)) throw new RuntimeException('نوع اطلاعات برای ورود معتبر نیست.');
        $rows=read_spreadsheet_rows($_FILES['spreadsheet']??[]);
        if(count($rows)<2) throw new RuntimeException('فایل باید یک ردیف عنوان ستون‌ها و دست‌کم یک ردیف اطلاعات داشته باشد.');
        $map=import_column_map($rows[0]);
        $required=$kind==='students'?['student_code','first_name','last_name']:['username','first_name','last_name'];
        foreach($required as $field) if(!isset($map[$field])) throw new RuntimeException('ستون الزامی پیدا نشد: '.$field.'. از قالب نمونه همین صفحه استفاده کنید.');
        $created=0;$updated=0;$skipped=0;
        foreach(array_slice($rows,1) as $offset=>$row){
            $lineNo=$offset+2;
            if(!array_filter($row,static fn($v)=>trim((string)$v)!=='')
                && !(isset($map['password']) && str_contains((string)($row[$map['password']]??''),"\0"))){ $skipped++; continue; }
            try{
                $pdo->beginTransaction();
                $rowCreated=false;
                if($kind==='personnel'){
                    $rowCreated=import_personnel_row($pdo,$row,$map,(int)$importActor['id']);
                } elseif($kind==='students'){
                    $code=import_cell($row,$map,'student_code');$first=import_cell($row,$map,'first_name');$last=import_cell($row,$map,'last_name');$national=normalize_digits(import_cell($row,$map,'national_code'));
                    if ($national!=='' && registration_national_code($national)===null) throw new RuntimeException('کد ملی نامعتبر است.');$classCode=import_cell($row,$map,'class_code');
                    if($code===''||$first===''||$last==='') throw new RuntimeException('کد دانش‌آموزی، نام و نام خانوادگی اجباری است.');
                    $classId=null;
                    if($classCode!==''){$c=$pdo->prepare('SELECT id FROM school_classes WHERE code=? AND active=1 LIMIT 1');$c->execute([$classCode]);$found=$c->fetchColumn();if(!$found)throw new RuntimeException('کد کلاس «'.$classCode.'» پیدا نشد یا کلاس غیرفعال است.');$classId=(int)$found;}
                    $q=$pdo->prepare('SELECT id,active FROM students WHERE student_code=? FOR UPDATE');$q->execute([$code]);$existingStudent=$q->fetch();
                    $existing=$existingStudent['id']??null;
                    if($existing){
                        $s=$pdo->prepare('UPDATE students SET first_name=?,last_name=?,national_code=?,active=1 WHERE id=?');
                        $s->execute([$first,$last,$national!==''?$national:null,$existing]);
                        if((int)$existingStudent['active']!==1) {
                            $pdo->prepare('UPDATE student_accounts SET auth_version=auth_version+1 WHERE student_id=?')->execute([$existing]);
                        }
                        $pdo->prepare("UPDATE users u JOIN student_accounts sa ON sa.user_id=u.id SET u.first_name=?,u.last_name=? WHERE sa.student_id=? AND u.role='student'")
                            ->execute([$first,$last,$existing]);
                        if($classCode!=='') set_student_class($pdo,(int)$existing,$classId,(int)current_user()['id'],'import');
                        synchronize_student_username($pdo,(int)$existing,$national!==''?$national:null);
                        $rowCreated=false;
                    } else {
                        $s=$pdo->prepare('INSERT INTO students(student_code,first_name,last_name,national_code,class_id,active) VALUES(?,?,?,?,NULL,1)');
                        $s->execute([$code,$first,$last,$national!==''?$national:null]);
                        $id=(int)$pdo->lastInsertId();
                        if($classCode!=='') set_student_class($pdo,$id,$classId,(int)current_user()['id'],'import');
                        $rowCreated=true;
                    }
                }else{
                    $username=import_cell($row,$map,'username');$password=import_password_cell($row,$map);$first=import_cell($row,$map,'first_name');$last=import_cell($row,$map,'last_name');$phone=import_cell($row,$map,'phone');
                    if($username===''||$first===''||$last==='') throw new RuntimeException('نام کاربری، نام و نام خانوادگی اجباری است.');
                    personnel_password_require_admin($pdo,(int)$importActor['id']);
                    $activeRaw=import_cell($row,$map,'active');$active=preg_match('/\A[\p{Z}\s]*\z/u',$activeRaw)===1?null:import_personnel_active($activeRaw);
                    $existing=personnel_profile_import_target($pdo,$username);
                    if($existing && $existing['role']!=='teacher') throw new RuntimeException('این نام کاربری به نقش دیگری تعلق دارد و قابل استفاده برای دبیر نیست.');
                    if($existing){
                        if($password!=='')personnel_password_admin_reset($pdo,(int)$importActor['id'],(int)$existing['id'],$password);
                        if($active!==null)personnel_password_set_active($pdo,(int)$existing['id'],$active);
                        if(isset($map['phone']))personnel_profile_phone($pdo,(int)$existing['id'],$phone?:null);
                        $pdo->prepare("UPDATE users SET first_name=?,last_name=? WHERE id=? AND role='teacher'")
                            ->execute([$first,$last,$existing['id']]);
                        $rowCreated=false;
                    } else {
                        personnel_password_validate($password,false);
                        $s=$pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,phone,active) VALUES(?,?,'teacher',?,?,?,?)");$s->execute([$username,password_hash($password,PASSWORD_DEFAULT),$first,$last,$phone?:null,$active??1]);$rowCreated=true;
                    }
                    // Imported teaching users also need a personnel profile to appear in assignment forms.
                    $q=$pdo->prepare("SELECT id FROM users WHERE username=? AND role='teacher'");
                    $q->execute([$username]);$importedUserId=(int)$q->fetchColumn();
                    personnel_profile_ensure_teaching($pdo,$importedUserId);
                }
                $pdo->commit();
                if($rowCreated)$created++;else $updated++;
            }catch(Throwable $rowError){if($pdo->inTransaction())$pdo->rollBack();$errors[]='ردیف '.$lineNo.': '.personnel_password_error_message($rowError);}
        }
        $result=['created'=>$created,'updated'=>$updated,'skipped'=>$skipped,'kind'=>$kind,'rows'=>count($rows)-1];
    }catch(Throwable $e){$errors[]=personnel_password_error_message($e);}
}
require __DIR__.'/../includes/header.php';?>
<div class="grid"><div class="col-6"><section class="card"><h2>ورود دانش‌آموزان</h2><p>فایل CSV یا XLSX را با ستون‌های زیر آماده کنید: <code>student_code</code>، <code>first_name</code>، <code>last_name</code>، <code>national_code</code> و <code>class_code</code>. سه ستون اول الزامی‌اند.</p><div class="actions"><a class="btn secondary" href="<?=e(url('templates/students.csv'))?>">دانلود قالب دانش‌آموزان</a></div></section></div><div class="col-6"><section class="card"><h2>ورود دبیران</h2><p>ستون‌ها: <code>username</code>، <code>password</code>، <code>first_name</code>، <code>last_name</code> و <code>phone</code>. برای حساب جدید رمز ۱۰ تا ۷۲ بایت لازم است. رمز حساب موجود باید ۱۲ تا ۷۲ بایت، شامل حرف انگلیسی و عدد باشد؛ ورود با آن مستلزم تغییر رمز است.</p><div class="actions"><a class="btn secondary" href="<?=e(url('templates/teachers.csv'))?>">دانلود قالب دبیران</a></div></section></div></div>
<section class="card"><h2>قالب جامع پرسنل</h2><p>تمام فیلدهای صفحه مدیریت پرسنل شامل نام کاربری، سمت، مسئول مستقیم، کد پرسنلی، شیفت، روزهای کاری، تلفن، توضیحات و وضعیت فعال در این قالب پشتیبانی می‌شوند. ابتدا ردیف مسئولان و سپس زیرمجموعه‌ها را وارد کنید.</p><div class="actions"><a class="btn secondary" href="<?=e(url('templates/personnel_comprehensive_v7_6.xlsx'))?>">دانلود اکسل جامع پرسنل</a></div></section>
<section class="card"><p class="help-text">در ورود پرسنل، برای حساب موجود، ستون اختیاریِ غایب، مقدار قبلی را حفظ می‌کند. برای حساب موجود، ستون active غایب یا مقدار خالی و فقط فاصله، وضعیت را حفظ می‌کند؛ فقط مقدار معتبر صریح وضعیت را تغییر می‌دهد. حساب جدید با مقدار غایب یا خالی به‌طور پیش‌فرض فعال است. رمز خالی، رمز حساب موجود را تغییر نمی‌دهد.</p></section><section class="card"><h2>انتخاب فایل برای ورود</h2><div class="note">قبل از ورود گروهی، کد کلاس‌ها را در بخش «کلاس‌ها» تعریف کنید. در ورود دانش‌آموزان، اگر کد کلاس وارد شده باشد باید دقیقاً با کد یک کلاس فعال مطابقت داشته باشد. ردیف‌هایی که مشکل دارند رد می‌شوند و توضیح خطا نمایش داده می‌شود. حداکثر حجم فایل ۱۰ مگابایت است.</div><form method="post" enctype="multipart/form-data" style="margin-top:16px"><?=csrf_field()?><div class="form-grid"><div class="field span-6"><label>نوع اطلاعات</label><select name="kind" required><option value="students">دانش‌آموزان</option><option value="teachers">دبیران (قالب قدیمی)</option><option value="personnel">تمام پرسنل (قالب جامع)</option></select></div><div class="field span-6"><label>فایل CSV یا XLSX</label><input type="file" name="spreadsheet" accept=".csv,.xlsx" required></div></div><div class="actions"><button class="btn" type="submit">بررسی و ورود اطلاعات</button></div></form></section>
<?php if($result):?><section class="card"><h2>نتیجه ورود فایل</h2><div class="report-summary"><div class="summary-pill">نوع اطلاعات <strong><?= $result['kind']==='students'?'دانش‌آموز':($result['kind']==='personnel'?'پرسنل جامع':'دبیر') ?></strong></div><div class="summary-pill">ردیف‌های داده <strong><?=number_format($result['rows'])?></strong></div><div class="summary-pill">جدید <strong><?=number_format($result['created'])?></strong></div><div class="summary-pill">به‌روزرسانی <strong><?=number_format($result['updated'])?></strong></div><div class="summary-pill">خالی/ردشده <strong><?=number_format($result['skipped'])?></strong></div></div></section><?php endif;?>
<?php if($errors):?><section class="card"><h2>خطاها (حداکثر ۱۰۰ مورد نخست)</h2><div class="alert alert-warning">ردیف‌های دارای خطا وارد یا به‌روزرسانی نشده‌اند. بقیه ردیف‌های معتبر پردازش شده‌اند.</div><ol style="padding-right:22px"><?php foreach(array_slice($errors,0,100) as $err):?><li><?=e($err)?></li><?php endforeach;?></ol></section><?php endif;?>
<?php require __DIR__.'/../includes/footer.php';?>
