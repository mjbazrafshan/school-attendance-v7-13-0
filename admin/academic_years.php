<?php
/**
 * راهنمای فایل: admin/academic_years.php
 * مسئولیت: تغییر سال تحصیلی و انتخاب سال جاری؛ منحصر به مدیر اصلی.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, school_classes.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/../includes/app.php';
$admin = require_real_admin();
require_once __DIR__.'/../includes/attendance_history.php';
$pageTitle = 'مدیریت سال تحصیلی';
$edit = null;
if (is_post()) {
    verify_csrf();
    $action = post_string('action', 30);
    try {
        if ($action === 'confirm_start') {
            $date = attendance_history_date($_POST['starts_on'] ?? null);
            $today = date('Y-m-d');
            $year = attendance_history_year($pdo);
            if (!$date || !$year || (int)$year['id'] !== (int)($_POST['id'] ?? 0)
                || $date > $today || $today >= attendance_history_year_end($date)) {
                throw new AttendanceHistoryError('تاریخ آغاز برای سال جاری معتبر نیست.');
            }
            $q = $pdo->prepare('UPDATE academic_years SET starts_on=?,starts_on_confirmed_by=?,starts_on_confirmed_at=CURRENT_TIMESTAMP
                WHERE id=? AND is_current=1 AND starts_on IS NULL');
            $q->execute([$date,$admin['id'],$year['id']]);
            if ($q->rowCount()!==1) throw new AttendanceHistoryError('تاریخ آغاز قبلاً تأیید شده است یا سال جاری تغییر کرد.');
            set_flash('success','تاریخ آغاز سال تحصیلی تأیید شد.');
            redirect('admin/academic_years.php');
        } elseif ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $name = post_string('name', 30);
            $current = isset($_POST['is_current']) ? 1 : 0;
            if ($name === '') throw new RuntimeException('عنوان سال تحصیلی را وارد کنید.');
            $pdo->beginTransaction();
            if ($id>0 && !$current) {
                $previous=$pdo->prepare('SELECT is_current FROM academic_years WHERE id=? FOR UPDATE');
                $previous->execute([$id]);
                if ((int)$previous->fetchColumn()===1) throw new RuntimeException('ابتدا سال تحصیلی دیگری را جاری کنید؛ سامانه نباید بدون سال جاری بماند.');
            }
            if ($current) $pdo->exec('UPDATE academic_years SET is_current=0');
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE academic_years SET name=?, is_current=? WHERE id=?');
                $stmt->execute([$name, $current, $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO academic_years (name,is_current) VALUES (?,?)');
                $stmt->execute([$name, $current]);
            }
            $pdo->commit(); set_flash('success', 'سال تحصیلی ذخیره شد.'); redirect('admin/academic_years.php');
        } elseif ($action === 'current') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->beginTransaction();
            $check=$pdo->prepare('SELECT id FROM academic_years WHERE id=? FOR UPDATE');
            $check->execute([$id]);
            if (!$check->fetchColumn()) throw new RuntimeException('سال تحصیلی انتخاب‌شده وجود ندارد.');
            $pdo->exec('UPDATE academic_years SET is_current=0');
            if ($id > 0) { $s=$pdo->prepare('UPDATE academic_years SET is_current=1 WHERE id=?'); $s->execute([$id]); }
            $pdo->commit(); set_flash('success', 'سال تحصیلی جاری تغییر کرد.'); redirect('admin/academic_years.php');
        }
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); set_flash('error', $e instanceof RuntimeException ? $e->getMessage() : db_error_message($e)); }
}
if (isset($_GET['edit'])) { $s=$pdo->prepare('SELECT * FROM academic_years WHERE id=?'); $s->execute([(int)$_GET['edit']]); $edit=$s->fetch() ?: null; }
$years = $pdo->query('SELECT ay.*, (SELECT COUNT(*) FROM school_classes c WHERE c.academic_year_id=ay.id) class_count FROM academic_years ay ORDER BY ay.id DESC')->fetchAll();
$activeYear = attendance_history_year($pdo);
[$jy,$jm] = gregorian_to_jalali((int)date('Y'),(int)date('m'),(int)date('d'));
$suggestedStart = sprintf('%04d/07/01',$jm>=7 ? $jy : $jy-1);
require __DIR__ . '/../includes/header.php';
?>
<?php if ($activeYear): ?>
<section class="card">
<h2>آغاز رسمی سال جاری</h2>
<?php if ($activeYear['starts_on']): ?>
<p><?=e($activeYear['name'])?> · <?=e(jalali_date_display($activeYear['starts_on']))?></p>
<a class="btn secondary" href="<?=e(url('admin/attendance_history.php'))?>">بررسی برنامه و فهرست کلاس‌ها</a>
<a class="btn" href="<?=e(url('admin/attendance_access.php'))?>">مدیریت مجوز حضور گذشته</a>
<?php else: ?>
<form method="post" class="filters">
<?=csrf_field()?><input type="hidden" name="action" value="confirm_start"><input type="hidden" name="id" value="<?=(int)$activeYear['id']?>">
<label>تاریخ شمسی آغاز <input class="jalali-date" name="starts_on" value="<?=e($suggestedStart)?>" required></label>
<button class="btn" type="submit">تأیید تاریخ آغاز</button>
</form>
<?php endif; ?>
</section>
<?php endif; ?>
<div class="grid"><div class="col-4"><section class="card"><h2><?= $edit ? 'ویرایش سال تحصیلی' : 'افزودن سال تحصیلی' ?></h2><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= e($edit['id'] ?? 0) ?>"><div class="form-grid"><div class="field full"><label>عنوان سال تحصیلی</label><input name="name" placeholder="مثلاً ۱۴۰۵-۱۴۰۶" value="<?= e($edit['name'] ?? '') ?>" required></div><div class="field full"><label><input type="checkbox" name="is_current" value="1" <?= !empty($edit['is_current']) ? 'checked' : '' ?> style="width:auto;min-height:0"> سال تحصیلی جاری باشد</label></div></div><div class="actions"><button class="btn" type="submit">ذخیره</button><?php if ($edit): ?><a class="btn secondary" href="<?= e(url('admin/academic_years.php')) ?>">انصراف</a><?php endif; ?></div></form></section><div class="note">قبل از تعریف کلاس‌ها، سال تحصیلی جاری را مشخص کنید.</div></div><div class="col-8"><section class="card"><h2>سال‌های ثبت‌شده</h2><div class="table-wrap"><table><thead><tr><th>سال تحصیلی</th><th>وضعیت</th><th>تعداد کلاس</th><th>عملیات</th></tr></thead><tbody><?php foreach ($years as $y): ?><tr><td><?= e($y['name']) ?></td><td><?= $y['is_current'] ? '<span class="badge success">جاری</span>' : '<span class="badge">غیرجاری</span>' ?></td><td><?= number_format((int)$y['class_count']) ?></td><td><a class="btn secondary small" href="<?= e(url('admin/academic_years.php?edit=' . $y['id'])) ?>">ویرایش</a><?php if (!$y['is_current']): ?> <form class="inline-form" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="current"><input type="hidden" name="id" value="<?= (int)$y['id'] ?>"><button class="btn small" type="submit">انتخاب جاری</button></form><?php endif; ?> <?php if((current_user()['role']??'')==='admin'):?><a class="btn secondary small" href="<?=e(url('admin/data_cleanup.php?type=year&id='.(int)$y['id']))?>" title="بررسی وابستگی‌ها و تأیید حذف">حذف</a><?php endif;?></td></tr><?php endforeach; ?><?php if (!$years): ?><tr><td colspan="4" class="empty">هنوز سال تحصیلی ثبت نشده است.</td></tr><?php endif; ?></tbody></table></div></section></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
