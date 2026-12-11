<?php
/**
 * راهنمای فایل: register.php
 * مسئولیت: فرم فعال‌سازی حساب دانش‌آموز و تأیید اطلاعات و موبایل.
 * مسیر اجرا: صفحهٔ عمومی یا نقطهٔ ورود.
 * وابستگی‌های مستقیم: /includes/app.php, /includes/panel_activation.php, /includes/student_registration_service.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, grades, majors, school_classes.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/student_registration_service.php';
require_once __DIR__.'/includes/panel_activation.php';
if (current_user()) redirect('index.php');
if (PHP_SAPI!=='cli' && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off')) {
    http_response_code(403); exit('ثبت‌نام فقط از طریق HTTPS امکان‌پذیر است.');
}
header('Referrer-Policy: no-referrer');
$configReady=panel_activation_enabled($pdo,$config,'student');
$error='';
$genericError='امکان ادامه این درخواست وجود ندارد. اطلاعات را بررسی کنید؛ اگر حسابی از قبل دارید، از صفحه ورود استفاده کنید یا با مدرسه تماس بگیرید.';
if ($configReady && is_post()) {
    verify_csrf();
    $action=post_string('action',30);
    try {
        if ($action==='start') {
            unset($_SESSION['_student_registration'],$_SESSION['_registration_draft']);
            $national=registration_national_code(post_string('national_code',20));
            $grade=filter_var($_POST['grade_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $major=filter_var($_POST['major_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$national || !$grade || !$major) $error=$genericError;
            elseif (!registration_rate_take($pdo,'start_ip',registration_ip(),250,3600) ||
                    !registration_rate_take($pdo,'start_identity',$national,8,3600)) $error='تعداد درخواست‌ها بیش از حد مجاز است. لطفاً بعداً تلاش کنید.';
            elseif (registration_start($pdo,$national,(int)$grade,(int)$major,(string)$config['registration_otp_pepper'])) redirect('register.php');
            else $error=$genericError;
        } elseif ($action==='send') {
            $mobile=registration_mobile(post_string('mobile',24));
            $owner=post_string('mobile_owner',20);
            if (!$mobile || $owner!=='student') $error='در این مرحله شماره موبایل خود دانش‌آموز الزامی است.';
            elseif (registration_send_otp($pdo,$config,$mobile,$owner)) {
                set_flash('success','کد تأیید درخواست شد.'); redirect('register.php');
            } else $error='درخواست پیامک پذیرفته نشد یا هنوز زمان ارسال مجدد نرسیده است.';
        } elseif ($action==='verify') {
            $otp=normalize_digits(post_string('otp',6));
            if (registration_verify_otp($pdo,(string)$config['registration_otp_pepper'],$otp)) redirect('register.php');
            $error='کد نامعتبر است، منقضی شده یا تعداد تلاش‌ها به پایان رسیده است.';
        } elseif ($action==='guardian_start') {
            $name=post_string('guardian_name',100);
            $phone=registration_mobile(post_string('guardian_phone',24));
            if (!$phone || !registration_valid_name($name)) $error='نام ولی و شماره موبایل معتبر او الزامی است.';
            else {
                $result=registration_guardian_start($pdo,$config,$name,$phone);
                if ($result==='sent') { set_flash('success','کد تأیید شماره ولی درخواست شد.');redirect('register.php'); }
                $error=$result==='same_mobile'?'شماره موبایل ولی باید با شماره دانش‌آموز متفاوت باشد. لطفاً شماره دیگری وارد کنید.':(($result==='cooldown'||$result==='limited')?'برای ارسال کد جدید کمی بعد تلاش کنید.':'ارسال کد تأیید ولی انجام نشد. اطلاعات را بررسی کنید.');
            }
        } elseif ($action==='guardian_verify') {
            $otp=normalize_digits(post_string('guardian_otp',6));
            if (registration_guardian_verify($pdo,(string)$config['registration_otp_pepper'],$otp)) {
                set_flash('success','موبایل ولی تأیید شد.');redirect('register.php');
            }
            $error='کد تأیید ولی نامعتبر یا منقضی است.';
        } elseif ($action==='finish') {
            $password=$_POST['password']??null;
            $confirm=$_POST['confirm_password']??null;
            $emergencyRaw=post_string('emergency_phone',24);
            $emergency=$emergencyRaw!==''?registration_mobile($emergencyRaw):null;
            $_SESSION['_registration_draft']=['emergency_phone'=>$emergencyRaw];
            if (!is_string($password) || !is_string($confirm) || !hash_equals($password,$confirm)) $error='رمز عبور و تکرار آن یکسان نیست.';
            elseif ($emergencyRaw!=='' && !$emergency) $error='شماره تماس اضطراری معتبر نیست.';
            elseif (($_POST['consent']??'')!=='1') $error='برای ادامه، صحت اطلاعات را تأیید کنید.';
            else {
                $result=registration_complete($pdo,(string)$config['registration_otp_pepper'],$password,$emergency);
                if ($result) {
                    unset($_SESSION['_registration_draft']);
                    session_regenerate_id(true);
                    $_SESSION['_csrf']=bin2hex(random_bytes(32));
                    $_SESSION['user_id']=$result['user_id'];
                    $_SESSION['_security_generation']=security_current_generation($pdo);
                    $_SESSION['_student_auth_version']=$result['auth_version'];
                    $_SESSION['_auth_since']=$_SESSION['_last_seen']=time();
                    set_flash('success','حساب ساخته شد. نام کاربری شما: '.$result['username']);
                    redirect('student/index.php');
                }
                $error=$genericError;
            }
        } elseif ($action==='edit_guardian') {
            if (registration_edit_guardian($pdo)) redirect('register.php');
            $error=$genericError;
        } elseif ($action==='edit_primary') {
            if (registration_edit_primary_phone($pdo)) redirect('register.php');
            $error=$genericError;
        } elseif ($action==='restart') {
            unset($_SESSION['_student_registration'],$_SESSION['_registration_draft']);
            redirect('register.php');
        } else $error='درخواست معتبر نیست.';
    } catch (InvalidArgumentException $ex) {
        $error=$ex->getMessage();
    } catch (Throwable $ex) {
        error_log('Student registration error: '.get_class($ex));
        $error='در حال حاضر امکان تکمیل درخواست وجود ندارد. لطفاً بعداً تلاش کنید.';
    }
}
$state=$configReady?registration_state($pdo):null;
$step=!$state?1:($state['status']==='verified'?3:2);
$studentMobileValid=$state && ($state['mobile_owner']??null)==='student';
$guardianIsDistinct=$state && registration_distinct_mobile_pair((string)($state['mobile']??''),(string)($state['guardian_mobile_pending']??''));
$guardianVerified=$step===3 && $studentMobileValid && $guardianIsDistinct && !empty($state['guardian_verified_at']);
$grades=[];$majors=[];
if ($step===1 && $configReady) {
    $grades=$pdo->query('SELECT g.id,g.name FROM grades g
        WHERE EXISTS (SELECT 1 FROM school_classes c JOIN academic_years ay ON ay.id=c.academic_year_id
            WHERE c.grade_id=g.id AND c.active=1 AND ay.is_current=1)
        ORDER BY g.sort_order,g.id')->fetchAll();
    $majors=$pdo->query('SELECT DISTINCT m.id,m.title FROM majors m JOIN school_classes c ON c.major_id=m.id JOIN academic_years ay ON ay.id=c.academic_year_id AND ay.is_current=1 WHERE m.active=1 AND c.active=1 ORDER BY m.title,m.id')->fetchAll();
}
$old=$_POST;
$retryAt=static function (?string $stamp): int {
    return $stamp ? max(0,90-(time()-strtotime($stamp))) : 0;
};
?><!doctype html>
<html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><title>ثبت‌نام دانش‌آموز | حضور و غیاب هنرستان</title>
<link rel="stylesheet" href="<?=e(url('assets/css/app.css?v='.rawurlencode(APP_VERSION)))?>"><script src="<?=e(url('assets/js/registration.js?v=15.0'))?>" defer></script></head>
<body class="registration-page registration-v73">
<main class="registration-wrap">
<header class="registration-header"><div class="brand-mark" aria-hidden="true"><?=school_brand_icon()?></div><div><h1>فعال‌سازی پنل دانش‌آموز</h1><p>سریع، امن و ویژه موبایل</p></div></header>
<div class="registration-steps" aria-label="مراحل ثبت‌نام">
<?php foreach([1=>'شناسایی',2=>'موبایل',3=>'تکمیل'] as $i=>$label): ?><div class="registration-step <?=$step===$i?'active':($step>$i?'done':'')?>" <?=$step===$i?'aria-current="step"':''?>><span><?=persian_digits((string)$i)?></span><small><?=e($label)?></small></div><?php endforeach; ?>
</div>
<section class="registration-card">
<?php show_flash(); ?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif; ?>
<?php if (!$configReady): ?>
<h2>ثبت‌نام فعلاً فعال نیست</h2><p class="help-text">مسئول سامانه باید سرویس پیامک و ثبت‌نام را فعال کند.</p>
<?php elseif($step===1): ?>
<h2>شناسایی دانش‌آموز</h2><p class="help-text">اطلاعات را مطابق پرونده مدرسه وارد کنید.</p>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="start">
<div class="registration-fields">
<div class="field full"><label for="national">کد ملی</label><input id="national" name="national_code" inputmode="numeric" pattern="[0-9۰-۹٠-٩]{10}" maxlength="10" required autocomplete="off" placeholder="۱۰ رقم" value="<?=e((string)($old['national_code']??''))?>" autofocus></div>
<div class="field full"><label for="grade">پایه تحصیلی</label><select id="grade" name="grade_id" required><option value="">انتخاب پایه</option><?php foreach($grades as $g): ?><option value="<?= (int)$g['id'] ?>" <?=((string)($old['grade_id']??''))===(string)$g['id']?'selected':''?>><?=e($g['name'])?></option><?php endforeach; ?></select></div>
<div class="field full"><label for="major">رشته تحصیلی</label><select id="major" name="major_id" required><option value="">انتخاب رشته</option><?php foreach($majors as $m): ?><option value="<?= (int)$m['id'] ?>" <?=((string)($old['major_id']??''))===(string)$m['id']?'selected':''?>><?=e($m['title'])?></option><?php endforeach; ?></select></div>
</div><button class="btn registration-primary" type="submit">ادامه</button></form>
<?php elseif($step===2): ?>
<h2>تأیید موبایل دانش‌آموز</h2><p class="help-text">شماره موبایل دانش‌آموز را تأیید کنید. شماره ولی را در مرحله بعد جداگانه دریافت و تأیید می‌کنیم.</p>
<?php if ($state['status']==='otp_sent' && !$studentMobileValid): ?>
<div class="alert alert-warning">شماره قبلی به‌عنوان موبایل ولی ثبت شده است. برای ادامه باید موبایل دانش‌آموز را جداگانه تأیید کنید.</div>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="edit_primary"><button class="btn registration-primary" type="submit">اصلاح شماره دانش‌آموز</button></form>
<?php elseif ($state['status']==='otp_sent'): ?>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="verify">
<div class="field full"><label for="otp">کد پیامکی ۶ رقمی</label><input id="otp" name="otp" inputmode="numeric" pattern="[0-9۰-۹٠-٩]{6}" maxlength="6" autocomplete="one-time-code" required autofocus placeholder="- - - - - -"></div>
<button class="btn registration-primary" type="submit">تأیید و ادامه</button></form>
<div class="registration-resend-line" data-resend-timer data-remaining="<?=$retryAt($state['otp_sent_at'])?>">
<span data-countdown-label aria-live="polite"></span>
<details class="registration-edit"><summary>ویرایش شماره یا ارسال مجدد</summary>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="send"><div class="registration-fields"><div class="field full"><label for="mobile">شماره موبایل دانش‌آموز</label><input id="mobile" name="mobile" type="tel" inputmode="tel" maxlength="16" required value="<?=e((string)($state['mobile']??''))?>"></div>
<input type="hidden" name="mobile_owner" value="student"></div><button type="submit" class="btn secondary registration-primary" data-resend-button <?=$retryAt($state['otp_sent_at'])>0?'disabled':''?>>درخواست کد جدید</button></form>
</details></div>
<?php else: ?>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="send"><div class="registration-fields"><div class="field full"><label for="mobile">شماره موبایل دانش‌آموز</label><input id="mobile" name="mobile" type="tel" inputmode="tel" maxlength="16" required placeholder="09xxxxxxxxx" value="<?=e((string)($old['mobile']??$state['mobile']??''))?>"></div>
<input type="hidden" name="mobile_owner" value="student"></div>
<button class="btn registration-primary" type="submit">دریافت کد پیامکی</button></form>
<?php endif; ?>
<?php else: ?>
<?php if (!$studentMobileValid): ?>
<h2>اصلاح شماره دانش‌آموز</h2><p class="help-text">شماره موبایل مرحله قبل متعلق به دانش‌آموز نیست. برای ادامه آن را اصلاح و تأیید کنید.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="edit_primary"><button type="submit" class="btn registration-primary">بازگشت به تأیید موبایل دانش‌آموز</button></form>
<?php elseif (!$guardianVerified): ?>
<h2>اطلاعات و تأیید ولی</h2><p class="help-text">شماره ولی باید با شماره دانش‌آموز متفاوت باشد و با پیامک جداگانه تأیید شود.</p>
<?php if ($state['guardian_mobile_pending'] && !$guardianIsDistinct): ?><div class="alert alert-warning">شماره ولی با شماره دانش‌آموز یکسان است. لطفاً آن را اصلاح کنید.</div><?php endif; ?>
<?php if (!empty($state['guardian_otp_digest']) && $guardianIsDistinct): ?>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="guardian_verify"><div class="field full"><label for="guardian_otp">کد تأیید موبایل ولی (۶ رقم)</label><input id="guardian_otp" name="guardian_otp" inputmode="numeric" maxlength="6" pattern="[0-9۰-۹٠-٩]{6}" autocomplete="one-time-code" required autofocus placeholder="- - - - - -"></div><button class="btn registration-primary" type="submit">تأیید شماره ولی</button></form>
<div class="registration-resend-line" data-resend-timer data-remaining="<?=$retryAt($state['guardian_otp_sent_at'])?>"><span data-countdown-label aria-live="polite"></span><details class="registration-edit"><summary>اصلاح مشخصات ولی یا ارسال مجدد</summary>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="guardian_start"><div class="registration-fields"><div class="field full"><label for="guardian_name">نام ولی</label><input id="guardian_name" name="guardian_name" maxlength="100" required value="<?=e((string)($state['guardian_name_pending']??''))?>"></div><div class="field full"><label for="guardian_phone">موبایل ولی</label><input id="guardian_phone" name="guardian_phone" inputmode="tel" type="tel" maxlength="16" required value="<?=e((string)($state['guardian_mobile_pending']??''))?>"></div></div><button class="btn secondary registration-primary" type="submit" data-resend-button <?=$retryAt($state['guardian_otp_sent_at'])>0?'disabled':''?>>ارسال کد جدید</button></form></details></div>
<?php else: ?>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="guardian_start">
<div class="registration-fields"><div class="field full"><label for="guardian_name">نام و نام خانوادگی ولی</label><input id="guardian_name" name="guardian_name" maxlength="100" required autocomplete="name" value="<?=e((string)($old['guardian_name']??$state['guardian_name_pending']??''))?>"></div>
<div class="field full"><label for="guardian_phone">شماره موبایل ولی</label><input id="guardian_phone" name="guardian_phone" type="tel" inputmode="tel" placeholder="09xxxxxxxxx" maxlength="16" required value="<?=e((string)($old['guardian_phone']??($guardianIsDistinct?$state['guardian_mobile_pending']:'')))?>"></div></div>
<button class="btn registration-primary" type="submit">تأیید شماره ولی و ادامه</button></form>
<?php endif; ?>
<?php else: ?>
<h2>ساخت حساب</h2><p class="help-text">موبایل ولی تأیید شد. فقط رمز و اطلاعات اختیاری باقی مانده است.</p>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="action" value="finish">
<div class="registration-fields"><div class="field full"><label for="emergency_phone">شماره اضطراری (اختیاری)</label><input id="emergency_phone" name="emergency_phone" type="tel" inputmode="tel" maxlength="16" placeholder="09xxxxxxxxx" value="<?=e((string)($old['emergency_phone']??$_SESSION['_registration_draft']['emergency_phone']??''))?>"></div>
<div class="field full"><label for="password">رمز عبور (حداقل ۸ نویسه)</label><input id="password" name="password" type="password" minlength="8" maxlength="256" autocomplete="new-password" required></div>
<div class="field full"><label for="confirm_password">تکرار رمز</label><input id="confirm_password" name="confirm_password" type="password" minlength="8" maxlength="256" autocomplete="new-password" required></div></div>
<label class="registration-check"><input type="checkbox" name="consent" value="1" required <?=($old['consent']??'')==='1'?'checked':''?>><span>صحت اطلاعات را تأیید می‌کنم و با استفاده از شماره تماس برای خدمات مدرسه موافقم.</span></label>
<button class="btn registration-primary" type="submit">ساخت حساب و ورود</button></form>
<?php endif; ?>
<?php endif; ?>
<?php if ($state): ?><div class="registration-bottom-actions">
<?php if ($step===3 && $guardianVerified): ?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="edit_guardian"><button class="registration-link" type="submit">ویرایش اطلاعات ولی</button></form><?php endif; ?>
<?php if ($step===3): ?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="edit_primary"><button class="registration-link" type="submit">ویرایش موبایل مرحله قبل</button></form><?php endif; ?>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="restart"><button class="registration-link" type="submit" onclick="return confirm('اطلاعات تأییدشده این ثبت‌نام پاک می‌شود. ادامه می‌دهید؟')">شروع دوباره</button></form>
</div><?php endif; ?>
<div class="registration-return"><a href="<?=e(url('login.php'))?>">ورود به حساب موجود</a></div>
</section><footer class="registration-footer">حضور و غیاب هنرستان · خدمات آموزشی</footer>
</main></body></html>
