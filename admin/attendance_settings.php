<?php
/**
 * راهنمای فایل: admin/attendance_settings.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: allow_only_scheduled_day, attendance_policy_settings.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/../includes/app.php';
require_real_admin();

if (is_post()) {
    verify_csrf();
    $enabled = isset($_POST['allow_only_scheduled_day']) ? 1 : 0;
    $stmt = $pdo->prepare('INSERT INTO attendance_policy_settings (id,allow_only_scheduled_day) VALUES (1,?) ON DUPLICATE KEY UPDATE allow_only_scheduled_day=VALUES(allow_only_scheduled_day)');
    $stmt->execute([$enabled]);
    set_flash('success', $enabled ? 'محدودیت روز برنامه هفتگی فعال شد.' : 'محدودیت روز برنامه هفتگی غیرفعال شد.');
    redirect('admin/attendance_settings.php');
}
$enabled = (int)$pdo->query('SELECT allow_only_scheduled_day FROM attendance_policy_settings WHERE id=1')->fetchColumn() === 1;
$pageTitle = 'تنظیمات حضور و غیاب';
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
    <h2>محدودیت ثبت حضور و غیاب دبیران</h2>
    <p class="help-text">در حالت فعال، دبیر فقط در روزی که کلاس در برنامه هفتگی دارد می‌تواند حضور و غیاب را ثبت یا ویرایش کند. در روزهای دیگر، فهرست دانش‌آموزان را می‌بیند اما امکان تغییر اطلاعات ندارد.</p>
    <form method="post">
        <?= csrf_field() ?>
        <label class="checkbox-row" style="display:flex;gap:10px;align-items:center;margin:20px 0">
            <input type="checkbox" name="allow_only_scheduled_day" value="1" <?= $enabled ? 'checked' : '' ?>>
            <strong>اجبار ثبت حضور و غیاب فقط در روز برنامه هفتگی</strong>
        </label>
        <button class="btn" type="submit">ذخیره تنظیمات</button>
    </form>
    <div class="alert alert-info" style="margin-top:16px">وضعیت فعلی: <?= $enabled ? 'محدودیت فعال است' : 'محدودیت غیرفعال است' ?></div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
