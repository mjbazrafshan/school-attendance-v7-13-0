<?php
/**
 * راهنمای فایل: admin/staff_registrations.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/staff_registration_service.php.
 * جدول‌های اشاره‌شده در SQL این فایل: admin_position_permissions, personnel_positions, staff_registration_requests.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/staff_registration_service.php';
$actor=require_real_admin();
$pageTitle='درخواست‌های فعال‌سازی همکاران';
if (is_post()) {
    verify_csrf();
    try {
        $id=(int)($_POST['id']??0);
        $action=post_string('action',20);
        if($action==='cancel_incomplete') {
            if(!staff_registration_cancel_by_admin($pdo,$id,(int)$actor['id'])) throw new RuntimeException('فقط درخواست ناتمام قابل لغو است.');
            set_flash('success','درخواست ناتمام لغو شد و شناسه‌ها برای ثبت‌نام مجدد آزاد شدند.');
        } elseif(in_array($action,['approve','reject'],true)) {
            $approve=$action==='approve';
            // Authentication + CSRF are mandatory; no redundant admin password prompt.
            $note=post_string('reviewed_note',400);
            if(!$approve && $note==='') throw new RuntimeException('برای رد درخواست علت بنویسید.');
            $result=staff_registration_review($pdo,$id,(int)$actor['id'],$approve,$note,($_POST['confirm_privileged']??'')==='1');
            set_flash('success',$approve?'درخواست تأیید و حساب پرسنلی متصل شد. نام کاربری: '.$result['username']:'درخواست رد شد و امکان درخواست مجدد فراهم است.');
        } else throw new RuntimeException('عملیات معتبر نیست.');
    } catch(Throwable $e) { set_flash('error',$e instanceof RuntimeException?$e->getMessage():'ثبت تصمیم مدیر انجام نشد.'); }
    redirect('admin/staff_registrations.php');
}
$rows=$pdo->query("SELECT r.id,r.first_name,r.last_name,r.national_code,r.personnel_code,r.mobile,r.emergency_mobile,r.status,r.mobile_verified_at,r.otp_sent_at,r.otp_expires_at,r.expires_at,r.created_at,r.reviewed_at,r.reviewed_note,p.title AS position_title, (SELECT COUNT(*) FROM admin_position_permissions ap WHERE ap.position_id=r.position_id) AS position_grants
    FROM staff_registration_requests r JOIN personnel_positions p ON p.id=r.position_id ORDER BY (r.status='pending') DESC,r.updated_at DESC LIMIT 200")->fetchAll();
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>درخواست‌های فعال‌سازی همکاران</h2><p class="help-text">شماره موبایل توسط پیامک تأیید شده است، اما کد ملی و سمت به‌تنهایی هویت واقعی را اثبات نمی‌کنند. پیش از تأیید، پرونده پرسنلی و مدارک همکار را بررسی کنید. تأیید به معنی فعال‌شدن حساب در بخش مدیریت پرسنل است.</p>
<div class="table-wrap"><table><thead><tr><th>همکار</th><th>شناسه‌ها</th><th>سمت</th><th>شماره‌های تماس</th><th>وضعیت</th><th>اقدام</th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td><?=e(full_name($r))?></td><td>کد ملی: <?=e(persian_digits($r['national_code']))?><div class="help-text">پرسنلی: <?=e(persian_digits($r['personnel_code']))?></div></td><td><?=e($r['position_title'])?></td><td><?=e(persian_digits($r['mobile']))?><div class="help-text">اضطراری: <?=e(persian_digits($r['emergency_mobile']))?></div></td><td><?=e(staff_registration_review_label($r,time()))?></td><td>
<?php if($r['status']==='pending' && $r['mobile_verified_at']):?><form method="post" class="staff-review-form"><?=csrf_field()?><input type="hidden" name="id" value="<?=e($r['id'])?>"><label>یادداشت یا علت رد<input name="reviewed_note" maxlength="400"></label><?php if((int)$r['position_grants']>0):?><label class="help-text"><input type="checkbox" name="confirm_privileged" value="1"> این سمت مجوزهای مدیریتی دارد؛ از واگذاری دسترسی آن مطمئن هستم.</label><?php endif;?><div class="actions"><button type="submit" class="btn" name="action" value="approve" onclick="return confirm('پس از بررسی هویت و سمت، این همکار فعال شود؟')">تأیید</button><button type="submit" class="btn secondary" name="action" value="reject" onclick="return confirm('این درخواست رد شود؟')">رد</button></div></form><?php elseif(in_array($r['status'],['otp_sent','verified'],true)): ?>
<form method="post" class="staff-review-form" onsubmit="return confirm('درخواست ناتمام لغو شود؟ همکار می‌تواند بلافاصله ثبت‌نام تازه‌ای آغاز کند.');">
<?=csrf_field()?><input type="hidden" name="id" value="<?=e($r['id'])?>">
<button type="submit" name="action" value="cancel_incomplete" class="btn secondary">لغو درخواست ناتمام</button>
</form>
<?php else: ?><small><?=e($r['reviewed_note']??'—')?></small><?php endif; ?></td></tr><?php endforeach; ?>
<?php if(!$rows):?><tr><td colspan="6">درخواستی وجود ندارد.</td></tr><?php endif;?></tbody></table></div></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
