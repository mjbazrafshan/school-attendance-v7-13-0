<?php
/**
 * راهنمای فایل: admin/student_accounts.php
 * مسئولیت: مدیریت حساب دانش‌آموز، ساخت، بازنشانی رمز و فعال‌سازی به همراه ثبت رخداد.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/student_portal_helpers.php, /../includes/student_registration_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, grades, majors, school_classes, student_account_events, student_accounts, students, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$admin = require_admin();
require __DIR__.'/../includes/student_portal_helpers.php';
require_once __DIR__.'/../includes/student_registration_helpers.php';
$pageTitle = 'حساب‌های ورود دانش‌آموزان';

if (is_post()) {
    verify_csrf();
    $action = post_string('action', 30);
    $studentId = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($studentId === false || $studentId === null) {
        set_flash('error','شناسه دانش‌آموز معتبر نیست.');
        redirect('admin/student_accounts.php');
    }
    try {
        $pdo->beginTransaction();
        // Student lock serializes provisioning and protects against races with edits.
        $q=$pdo->prepare('SELECT id,student_code,national_code,first_name,last_name,active FROM students WHERE id=? FOR UPDATE');
        $q->execute([$studentId]);
        $student=$q->fetch();
        if (!$student) throw new RuntimeException('دانش‌آموز پیدا نشد.');
        $q=$pdo->prepare('SELECT sa.user_id,sa.student_id,u.active,u.role,u.username FROM student_accounts sa JOIN users u ON u.id=sa.user_id WHERE sa.student_id=? FOR UPDATE');
        $q->execute([$studentId]);
        $account=$q->fetch() ?: null;
        $tempPassword = null;
        if ($action==='create') {
            if ($account) throw new RuntimeException('برای این دانش‌آموز قبلاً حساب ساخته شده است.');
            if ((int)$student['active']!==1) throw new RuntimeException('ابتدا وضعیت دانش‌آموز را فعال کنید.');
            $username=registration_national_code((string)($student['national_code']??''));
            if ($username===null) throw new RuntimeException('برای ساخت حساب، ابتدا کد ملی معتبر دانش‌آموز را در پرونده ثبت کنید.');
            $q=$pdo->prepare('SELECT id FROM users WHERE username=? FOR UPDATE');$q->execute([$username]);
            if($q->fetchColumn()) throw new RuntimeException('این کد ملی قبلاً به‌عنوان نام کاربری استفاده شده است.');
            $tempPassword=student_random_password();
            $pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,active) VALUES (?,?,'student',?,?,1)")
                ->execute([$username,password_hash($tempPassword,PASSWORD_DEFAULT),$student['first_name'],$student['last_name']]);
            $userId=(int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO student_accounts(student_id,user_id,provisioned_by) VALUES(?,?,?)')
                ->execute([$studentId,$userId,(int)$admin['id']]);
            $event='created';
        } elseif ($action==='reset' || $action==='toggle') {
            if (!$account || $account['role']!=='student') throw new RuntimeException('حساب دانش‌آموز وجود ندارد یا نوع آن نادرست است.');
            $userId=(int)$account['user_id'];
            $username=(string)$account['username'];
            if ($action==='reset') {
                $tempPassword=student_random_password();
                $pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND role='student'")
                    ->execute([password_hash($tempPassword,PASSWORD_DEFAULT),$userId]);
                $pdo->prepare('UPDATE student_accounts SET must_change_password=1,auth_version=auth_version+1,last_password_reset_at=NOW() WHERE student_id=?')
                    ->execute([$studentId]);
                $event='password_reset';
            } else {
                $newActive=((int)$account['active']===1)?0:1;
                $pdo->prepare("UPDATE users SET active=? WHERE id=? AND role='student'")->execute([$newActive,$userId]);
                $pdo->prepare('UPDATE student_accounts SET auth_version=auth_version+1 WHERE student_id=?')->execute([$studentId]);
                $event=$newActive?'activated':'deactivated';
            }
        } else {
            throw new RuntimeException('عملیات نامعتبر است.');
        }
        $pdo->prepare('INSERT INTO student_account_events(student_id,user_id,event_type,actor_user_id) VALUES(?,?,?,?)')
            ->execute([$studentId,$userId,$event,(int)$admin['id']]);
        $pdo->commit();
        if ($tempPassword !== null) {
            // Display exactly once. Never put credentials in a URL, log, or flash message.
            $_SESSION['_student_credential_once']=[
                'student_id'=>(int)$studentId,
                'name'=>full_name($student),
                'username'=>$username,
                'password'=>$tempPassword,
            ];
        } else {
            set_flash('success', $event==='activated'?'حساب دانش‌آموز فعال شد.':'حساب دانش‌آموز غیرفعال شد.');
        }
        redirect('admin/student_accounts.php?student_id='.(int)$studentId);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('error',$e instanceof RuntimeException?$e->getMessage():db_error_message($e));
        redirect('admin/student_accounts.php?student_id='.(int)$studentId);
    }
}

$oneTimeCredential=$_SESSION['_student_credential_once']??null;
unset($_SESSION['_student_credential_once']);
$filterStudent=filter_var($_GET['student_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$filterStudent=$filterStudent===false||$filterStudent===null?0:(int)$filterStudent;
$q=is_string($_GET['q']??null)?trim((string)$_GET['q']):'';
$q=substr($q,0,100);
$filterClass=filter_var($_GET['class_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$filterClass=$filterClass===false||$filterClass===null?0:(int)$filterClass;
$where=[]; $params=[];
if ($filterStudent>0) { $where[]='s.id=?'; $params[]=$filterStudent; }
if ($filterClass>0) { $where[]='s.class_id=?'; $params[]=$filterClass; }
if ($q!=='') {
    $where[]='(s.student_code LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR u.username LIKE ?)';
    for($i=0;$i<4;$i++) $params[]='%'.$q.'%';
}
$sql="SELECT s.id,s.student_code,s.national_code,s.first_name,s.last_name,s.active student_active,
        c.name class_name,g.name grade_name,m.title major_title,ay.name year_name,
        sa.user_id,sa.must_change_password,u.username,u.active account_active
        FROM students s LEFT JOIN school_classes c ON c.id=s.class_id
        LEFT JOIN grades g ON g.id=c.grade_id LEFT JOIN majors m ON m.id=c.major_id
        LEFT JOIN academic_years ay ON ay.id=c.academic_year_id
        LEFT JOIN student_accounts sa ON sa.student_id=s.id
        LEFT JOIN users u ON u.id=sa.user_id";
if ($where) $sql.=' WHERE '.implode(' AND ',$where);
$sql.=' ORDER BY s.last_name,s.first_name,s.id LIMIT 150';
$stmt=$pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();
$classes=$pdo->query("SELECT c.id,c.name,g.name grade_name,m.title major_title,ay.name year_name FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN academic_years ay ON ay.id=c.academic_year_id ORDER BY ay.is_current DESC,c.name LIMIT 300")->fetchAll();
$eventsSql='SELECT ev.event_type,ev.event_at,s.first_name,s.last_name,s.student_code,
   actor.first_name actor_first,actor.last_name actor_last
   FROM student_account_events ev
   JOIN students s ON s.id=ev.student_id
   LEFT JOIN users actor ON actor.id=ev.actor_user_id';
$eventsParams=[];
if($filterStudent){$eventsSql.=' WHERE ev.student_id=?';$eventsParams[]=$filterStudent;}
$eventsSql.=' ORDER BY ev.id DESC LIMIT 30';
$eventQ=$pdo->prepare($eventsSql);$eventQ->execute($eventsParams);$recentEvents=$eventQ->fetchAll();
$eventNames=['created'=>'ایجاد حساب','password_reset'=>'بازنشانی رمز','activated'=>'فعال‌سازی','deactivated'=>'غیرفعال‌سازی','password_changed'=>'تغییر رمز توسط دانش‌آموز','self_registered'=>'ثبت‌نام توسط دانش‌آموز'];
require __DIR__.'/../includes/header.php';
?>
<section class="card">
  <h2>مدیریت ورود دانش‌آموزان</h2>
  <p class="help-text">حساب هر دانش‌آموز مستقل است. رمز اولیه به‌صورت تصادفی تولید و فقط یک بار نمایش داده می‌شود؛ آن را فقط از مسیر امن به خود دانش‌آموز یا ولی مجاز تحویل دهید. دانش‌آموز در نخستین ورود باید رمز را عوض کند. غیرفعال‌کردن حساب، سوابق حضور و غیاب را حذف نمی‌کند.</p>
  <?php if($oneTimeCredential && is_array($oneTimeCredential)): ?>
    <div class="alert alert-warning" style="overflow-wrap:anywhere">
      <strong>مشخصات ورود موقت — فقط یک بار نمایش داده می‌شود</strong><br>
      دانش‌آموز: <?=e($oneTimeCredential['name'])?><br>
      نام کاربری: <code dir="ltr"><?=e($oneTimeCredential['username'])?></code><br>
      رمز موقت: <code dir="ltr"><?=e($oneTimeCredential['password'])?></code><br>
      <strong>پس از خروج از این صفحه، نمایش دوباره رمز ممکن نیست و باید آن را بازنشانی کنید.</strong>
    </div>
  <?php endif; ?>
  <form method="get" class="filters" style="grid-template-columns:2fr 2fr auto">
    <div class="filter-item"><label>نام، کد دانش‌آموزی یا نام کاربری</label><input name="q" value="<?=e($q)?>"></div>
    <div class="filter-item"><label>کلاس</label><select name="class_id"><option value="0">همه کلاس‌ها</option><?php foreach($classes as $c): ?><option value="<?=$c['id']?>" <?=$filterClass===(int)$c['id']?'selected':''?>><?=e(school_class_label($c))?></option><?php endforeach; ?></select></div>
    <button class="btn" type="submit">جستجو</button>
  </form>
  <?php if($filterStudent): ?><p><a class="btn secondary small" href="<?=e(url('admin/student_accounts.php'))?>">نمایش همه دانش‌آموزان</a></p><?php endif; ?>
</section>
<section class="card"><h2>حساب‌ها و دسترسی‌ها</h2><div class="table-wrap"><table>
<thead><tr><th>دانش‌آموز</th><th>کلاس</th><th>حساب</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
<?php foreach($rows as $r): ?>
<tr>
<td><strong><?=e(full_name($r))?></strong><div class="help-text"><?=e($r['student_code'])?></div></td>
<td><?=e(school_class_label($r))?></td>
<td><?= $r['user_id']!==null ? '<code dir="ltr">'.e($r['username']).'</code>' : 'ساخته نشده' ?></td>
<td><?= $r['user_id']===null?'—':($r['account_active']?'<span class="badge success">فعال</span>':'<span class="badge warning">غیرفعال</span>') ?>
<?php if(!(int)$r['student_active']): ?><span class="badge warning">پرونده غیرفعال</span><?php endif; ?>
<?php if($r['user_id'] && (int)$r['must_change_password']): ?><div class="help-text">نیازمند تغییر رمز اولیه</div><?php endif; ?></td>
<td>
<?php if($r['user_id']===null): ?>
<form method="post" class="inline-form"><?=csrf_field()?><input type="hidden" name="action" value="create"><input type="hidden" name="student_id" value="<?=$r['id']?>">
<small class="help-text">نام کاربری: کد ملی ثبت‌شده</small>
<button class="btn small" type="submit" <?=!(int)$r['student_active']?'disabled':''?>>ساخت حساب</button></form>
<?php else: ?>
<form method="post" class="inline-form" onsubmit="return confirm('رمز فعلی این دانش‌آموز باطل و رمز موقت جدید ایجاد شود؟');"><?=csrf_field()?><input type="hidden" name="action" value="reset"><input type="hidden" name="student_id" value="<?=$r['id']?>"><button class="btn secondary small" type="submit">بازنشانی رمز</button></form>
<form method="post" class="inline-form"><?=csrf_field()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="student_id" value="<?=$r['id']?>"><button class="btn secondary small" type="submit"><?=$r['account_active']?'غیرفعال‌سازی':'فعال‌سازی'?></button></form>
<?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if(!$rows): ?><tr><td colspan="5" class="empty">دانش‌آموزی مطابق فیلتر پیدا نشد.</td></tr><?php endif; ?>
</tbody></table></div><p class="help-text">حداکثر ۱۵۰ نتیجه نمایش داده می‌شود. برای مشاهده افراد دیگر از جستجو استفاده کنید.</p></section>
<section class="card"><h2>آخرین رویدادهای حساب دانش‌آموزان</h2>
<p class="help-text">این تاریخچه شامل زمان و عامل تغییر است، اما خود رمز عبور را ذخیره نمی‌کند.</p>
<div class="table-wrap"><table><thead><tr><th>زمان</th><th>دانش‌آموز</th><th>رویداد</th><th>انجام‌دهنده</th></tr></thead><tbody>
<?php foreach($recentEvents as $event): ?><tr>
<td><?=e(jalali_date_display(substr($event['event_at'],0,10)).' · '.substr($event['event_at'],11,8))?></td><td><?=e(full_name($event).' / '.$event['student_code'])?></td>
<td><?=e($eventNames[$event['event_type']]??$event['event_type'])?></td>
<td><?=e(trim((string)$event['actor_first'].' '.(string)$event['actor_last']) ?: 'خودثبت‌نام / سامانه')?></td></tr><?php endforeach; ?>
<?php if(!$recentEvents): ?><tr><td colspan="4" class="empty">رویدادی ثبت نشده است.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
