<?php
/**
 * راهنمای فایل: admin/locations.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: school_buildings, school_spaces, teaching_assignments, teaching_schedule.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_admin();
$pageTitle = 'مدیریت ساختمان‌ها، کلاس‌ها و کارگاه‌ها';

if (is_post()) {
    verify_csrf();
    try {
        $action = post_string('action', 30);
        if ($action === 'building') {
            $id = (int)($_POST['id'] ?? 0);
            $name = post_string('name', 120);
            $address = post_string('address', 255);
            if ($name === '') throw new RuntimeException('نام ساختمان الزامی است.');
            if ($id) {
                $stmt = $pdo->prepare('UPDATE school_buildings SET name=?,address=? WHERE id=?');
                $stmt->execute([$name, $address ?: null, $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO school_buildings(name,address) VALUES(?,?)');
                $stmt->execute([$name, $address ?: null]);
            }
            set_flash('success', 'ساختمان ذخیره شد.');
        } elseif ($action === 'space') {
            $id = (int)($_POST['id'] ?? 0);
            $buildingId = (int)($_POST['building_id'] ?? 0);
            $name = post_string('name', 120);
            $type = post_string('space_type', 20);
            if (!$buildingId || $name === '' || !in_array($type, ['classroom', 'workshop'], true)) {
                throw new RuntimeException('ساختمان، نام فضا و نوع آن را انتخاب کنید.');
            }
            $buildingCheck = $pdo->prepare('SELECT id FROM school_buildings WHERE id=? AND active=1');
            $buildingCheck->execute([$buildingId]);
            if (!$buildingCheck->fetchColumn()) throw new RuntimeException('ساختمان فعال انتخاب کنید.');
            if ($id) {
                $stmt = $pdo->prepare('UPDATE school_spaces SET building_id=?,name=?,space_type=? WHERE id=?');
                $stmt->execute([$buildingId, $name, $type, $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO school_spaces(building_id,name,space_type) VALUES(?,?,?)');
                $stmt->execute([$buildingId, $name, $type]);
            }
            set_flash('success', 'کلاس یا کارگاه ذخیره شد.');
        } elseif ($action === 'toggle_building') {
            $id = (int)($_POST['id'] ?? 0);
            $check = $pdo->prepare('SELECT active FROM school_buildings WHERE id=?');
            $check->execute([$id]);
            $current = $check->fetchColumn();
            if ($current === false) throw new RuntimeException('ساختمان پیدا نشد.');
            if ((int)$current === 1) {
                $used = $pdo->prepare('SELECT COUNT(*) FROM teaching_schedule ts JOIN school_spaces sp ON sp.id=ts.space_id JOIN teaching_assignments ta ON ta.id=ts.assignment_id WHERE sp.building_id=? AND ts.active=1 AND ta.active=1');
                $used->execute([$id]);
                if ((int)$used->fetchColumn() > 0) throw new RuntimeException('این ساختمان در برنامه هفتگی فعال استفاده می‌شود؛ ابتدا زمان‌های آن را حذف یا به مکان دیگری منتقل کنید.');
            }
            $stmt = $pdo->prepare('UPDATE school_buildings SET active=1-active WHERE id=?');
            $stmt->execute([$id]);
            set_flash('success', 'وضعیت ساختمان تغییر کرد.');
        } elseif ($action === 'toggle_space') {
            $id = (int)($_POST['id'] ?? 0);
            $check = $pdo->prepare('SELECT active FROM school_spaces WHERE id=?');
            $check->execute([$id]);
            $current = $check->fetchColumn();
            if ($current === false) throw new RuntimeException('کلاس یا کارگاه پیدا نشد.');
            if ((int)$current === 1) {
                $used = $pdo->prepare('SELECT COUNT(*) FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id WHERE ts.space_id=? AND ts.active=1 AND ta.active=1');
                $used->execute([$id]);
                if ((int)$used->fetchColumn() > 0) throw new RuntimeException('این مکان در برنامه هفتگی فعال استفاده می‌شود؛ ابتدا زمان‌های آن را حذف یا به مکان دیگری منتقل کنید.');
            }
            $stmt = $pdo->prepare('UPDATE school_spaces SET active=1-active WHERE id=?');
            $stmt->execute([$id]);
            set_flash('success', 'وضعیت فضا تغییر کرد.');
        }
        redirect('admin/locations.php');
    } catch (Throwable $e) {
        set_flash('error', $e instanceof RuntimeException ? $e->getMessage() : db_error_message($e));
    }
}

$buildings = $pdo->query('SELECT b.*,COUNT(sp.id) space_count FROM school_buildings b LEFT JOIN school_spaces sp ON sp.building_id=b.id GROUP BY b.id ORDER BY b.name')->fetchAll();
$spaces = $pdo->query('SELECT sp.*,b.name building_name FROM school_spaces sp JOIN school_buildings b ON b.id=sp.building_id ORDER BY b.name,sp.name')->fetchAll();
require __DIR__.'/../includes/header.php';
?>
<div class="grid">
    <div class="col-4">
        <section class="card">
            <h2>ثبت ساختمان</h2>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="building">
                <div class="field"><label>نام ساختمان</label><input name="name" required placeholder="مثلاً ساختمان اصلی"></div>
                <div class="field"><label>نشانی / توضیح</label><input name="address" placeholder="اختیاری"></div>
                <div class="actions"><button class="btn">ذخیره ساختمان</button></div>
            </form>
            <hr>
            <h2>ثبت کلاس یا کارگاه</h2>
            <?php if (!$buildings): ?><div class="alert alert-warning">ابتدا حداقل یک ساختمان تعریف کنید.</div><?php endif; ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="space">
                <div class="field"><label>ساختمان</label><select name="building_id" required><option value="">انتخاب ساختمان</option><?php foreach ($buildings as $b): if ($b['active']): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['name']) ?></option><?php endif; endforeach; ?></select></div>
                <div class="field"><label>نام فضا</label><input name="name" required placeholder="مثلاً کلاس 102 یا کارگاه 206"></div>
                <div class="field"><label>نوع فضا</label><select name="space_type" required><option value="classroom">کلاس درس</option><option value="workshop">کارگاه تخصصی</option></select></div>
                <div class="actions"><button class="btn" type="submit" <?= !$buildings ? 'disabled' : '' ?>>ذخیره فضا</button></div>
            </form>
            <p class="help-text">مکانی که در برنامه هفتگی فعال استفاده می‌شود، تا وقتی از برنامه حذف یا به مکان دیگری منتقل نشود غیرفعال نخواهد شد.</p>
        </section>
    </div>
    <div class="col-8">
        <section class="card"><h2>ساختمان‌ها</h2><div class="table-wrap"><table><thead><tr><th>نام</th><th>تعداد فضا</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
            <?php foreach ($buildings as $b): ?><tr><td><?= e($b['name']) ?><small class="table-subtext"><?= e($b['address'] ?? '') ?></small></td><td><?= number_format((int)$b['space_count']) ?></td><td><?= $b['active'] ? 'فعال' : 'غیرفعال' ?></td><td><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_building"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><button class="btn secondary small"><?= $b['active'] ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?></button></form> <?php if((current_user()['role']??'')==='admin'):?><a class="btn secondary small" href="<?=e(url('admin/data_cleanup.php?type=building&id='.(int)$b['id']))?>" title="بررسی وابستگی‌ها و تأیید حذف">حذف</a><?php endif;?></td></tr><?php endforeach; ?>
            <?php if (!$buildings): ?><tr><td colspan="4" class="empty">ساختمانی ثبت نشده است.</td></tr><?php endif; ?>
        </tbody></table></div></section>
        <section class="card"><h2>کلاس‌ها و کارگاه‌ها</h2><div class="table-wrap"><table><thead><tr><th>ساختمان</th><th>نام فضا</th><th>نوع</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
            <?php foreach ($spaces as $sp): ?><tr><td><?= e($sp['building_name']) ?></td><td><?= e($sp['name']) ?></td><td><?= $sp['space_type'] === 'workshop' ? 'کارگاه' : 'کلاس درس' ?></td><td><?= $sp['active'] ? 'فعال' : 'غیرفعال' ?></td><td><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_space"><input type="hidden" name="id" value="<?= (int)$sp['id'] ?>"><button class="btn secondary small"><?= $sp['active'] ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?></button></form> <?php if((current_user()['role']??'')==='admin'):?><a class="btn secondary small" href="<?=e(url('admin/data_cleanup.php?type=space&id='.(int)$sp['id']))?>" title="بررسی وابستگی‌ها و تأیید حذف">حذف</a><?php endif;?></td></tr><?php endforeach; ?>
            <?php if (!$spaces): ?><tr><td colspan="5" class="empty">کلاس یا کارگاهی ثبت نشده است.</td></tr><?php endif; ?>
        </tbody></table></div></section>
    </div>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
