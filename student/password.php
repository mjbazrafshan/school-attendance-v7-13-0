<?php
/**
 * راهنمای فایل: student/password.php
 * مسئولیت: کنترل و نمایش عملیات در پنل دانش‌آموز.
 * مسیر اجرا: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/student_portal_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: student_account_events, student_accounts, students, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$user=require_student(true);
require __DIR__.'/../includes/student_portal_helpers.php';
$pageTitle='تغییر رمز عبور من';
$error='';
$forced=(int)$user['must_change_password']===1;
if(is_post()) {
    verify_csrf();
    $old=$_POST['old_password']??'';
    $next=$_POST['new_password']??'';
    $confirm=$_POST['confirm_password']??'';
    if(!is_string($old)||!is_string($next)||!is_string($confirm)) {
        $error='فرمت ورودی معتبر نیست.';
    } elseif($next!==$confirm) {
        $error='تکرار رمز جدید مطابقت ندارد.';
    } else {
        $q=$pdo->prepare('SELECT student_code FROM students WHERE id=? AND active=1');
        $q->execute([(int)$user['student_id']]);$studentCode=(string)($q->fetchColumn()?:'');
        $error=student_password_error($next,(string)$user['username'],$studentCode)??'';
        if(!$error) {
            try {
                $pdo->beginTransaction();
                // Consistent lock order across account provisioning and password changes:
                // students -> student_accounts -> users.
                $q=$pdo->prepare('SELECT id FROM students WHERE id=? AND active=1 FOR UPDATE');
                $q->execute([(int)$user['student_id']]);$studentStillActive=$q->fetchColumn();
                $q=$pdo->prepare('SELECT must_change_password,auth_version FROM student_accounts WHERE user_id=? AND student_id=? FOR UPDATE');
                $q->execute([(int)$user['id'],(int)$user['student_id']]);$linked=$q->fetch();
                $q=$pdo->prepare("SELECT password_hash FROM users WHERE id=? AND role='student' AND active=1 FOR UPDATE");
                $q->execute([(int)$user['id']]);$oldHash=$q->fetchColumn();
                if (!$studentStillActive || $oldHash===false || !$linked ||
                    (int)$linked['auth_version']!==(int)$user['auth_version'] ||
                    !password_verify($old,$oldHash)) {
                    throw new RuntimeException('رمز فعلی صحیح نیست.');
                }
                if(password_verify($next,$oldHash)) throw new RuntimeException('رمز جدید باید با رمز فعلی متفاوت باشد.');
                $pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND role='student'")
                    ->execute([password_hash($next,PASSWORD_DEFAULT),(int)$user['id']]);
                $pdo->prepare('UPDATE student_accounts SET must_change_password=0,auth_version=auth_version+1 WHERE user_id=? AND student_id=?')
                    ->execute([(int)$user['id'],(int)$user['student_id']]);
                $pdo->prepare("INSERT INTO student_account_events(student_id,user_id,event_type,actor_user_id) VALUES(?,?,'password_changed',?)")
                    ->execute([(int)$user['student_id'],(int)$user['id'],(int)$user['id']]);
                $pdo->commit();
                // Invalidate pre-change authentication state; require login again.
                $_SESSION=[];
                session_regenerate_id(true);
                set_flash('success','رمز عبور با موفقیت تغییر کرد. لطفاً با رمز جدید دوباره وارد شوید.');
                redirect('login.php');
            } catch(Throwable $e) {
                if($pdo->inTransaction()) $pdo->rollBack();
                $error=$e instanceof RuntimeException?$e->getMessage():'امکان ذخیره رمز جدید وجود ندارد.';
            }
        }
    }
}
require __DIR__.'/../includes/header.php';
?>
<section class="card student-password-card" style="max-width:650px;margin-inline:auto">
<div class="student-tiny-hint" style="margin-bottom:10px">نام کاربری شما: <code dir="ltr"><?=e($user['username'])?></code> — این نام کاربری را برای ورودهای بعدی نگه دارید.</div>
<div style="margin-bottom:10px"><a class="btn secondary small" href="<?=e(url('student/guardian_contact.php'))?>">تأیید موبایل ولی</a></div>
<h1 class="student-password-heading"><?=$forced?'تغییر اجباری رمز اولیه':'تغییر رمز عبور'?></h1>
<?php if($forced): ?><div class="alert alert-warning">این نخستین ورود شماست یا مدیر رمزتان را بازنشانی کرده است. برای مشاهده درس‌ها و حضور و غیاب، ابتدا رمز موقت را عوض کنید.</div><?php endif; ?>
<?php if($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>
<form method="post" autocomplete="off"><?=csrf_field()?>
<div class="form-grid">
<div class="field full"><label for="old">رمز عبور فعلی<?= $forced?' (رمز موقت)':'' ?></label><input id="old" name="old_password" type="password" autocomplete="current-password" required></div>
<div class="field full"><label for="next">رمز جدید</label><input id="next" name="new_password" type="password" minlength="8" maxlength="256" autocomplete="new-password" required></div>
<div class="field full"><label for="repeat">تکرار رمز جدید</label><input id="repeat" name="confirm_password" type="password" minlength="8" maxlength="256" autocomplete="new-password" required></div>
</div><p class="help-text">حداقل ۸ نویسه؛ نیازی به ترکیب اجباری حرف و عدد نیست. از نام کاربری و کد دانش‌آموزی داخل رمز استفاده نکنید. رمز را در اختیار دیگران نگذارید.</p>
<div class="actions"><button class="btn" type="submit">ذخیره رمز جدید</button><?php if(!$forced): ?><a class="btn secondary" href="<?=e(url('student/index.php'))?>">بازگشت</a><?php endif; ?></div></form>
</section>
<?php require __DIR__.'/../includes/footer.php'; ?>
