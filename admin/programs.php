<?php
/**
 * راهنمای فایل: admin/programs.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: grades, majors, program_subjects, school_classes, subjects, teaching_assignments, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/../includes/app.php';
require_admin();
$pageTitle = 'پایه‌ها و رشته‌ها';

$sql = "SELECT g.id grade_id, g.name grade_name, g.sort_order, m.id major_id, m.title major_title,
    (SELECT COUNT(*) FROM program_subjects ps JOIN subjects s ON s.id=ps.subject_id
        WHERE ps.grade_id=g.id AND ps.major_id=m.id AND ps.active=1 AND s.active=1) subject_count,
    (SELECT COUNT(DISTINCT u.id)
        FROM teaching_assignments ta
        JOIN (SELECT id,teacher_user_id teacher_id FROM teaching_assignments UNION ALL SELECT id,co_teacher_user_id FROM teaching_assignments WHERE co_teacher_user_id IS NOT NULL) tt ON tt.id=ta.id
        JOIN school_classes c ON c.id=ta.class_id AND c.active=1
        JOIN program_subjects ps ON ps.grade_id=c.grade_id AND ps.major_id=c.major_id AND ps.subject_id=ta.subject_id AND ps.active=1
        JOIN subjects s ON s.id=ta.subject_id AND s.active=1
        JOIN users u ON u.id=tt.teacher_id AND u.active=1
        WHERE c.grade_id=g.id AND c.major_id=m.id AND ta.active=1) teacher_count,
    (SELECT COUNT(*) FROM school_classes c WHERE c.grade_id=g.id AND c.major_id=m.id AND c.active=1) class_count
    FROM grades g CROSS JOIN majors m
    WHERE m.active=1
    ORDER BY g.sort_order, m.title";
$rows = $pdo->query($sql)->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
    <h2>برنامه آموزشی هر پایه و رشته</h2>
    <p class="help-text">از هر پروفایل می‌توانید درس‌های مربوط به همان پایه و رشته را تعیین کنید. سپس در پروفایل دبیر، دبیر را به درس و کلاس تخصیص دهید. تعداد درس‌ها، کلاس‌ها و دبیران فعال به‌صورت خودکار محاسبه می‌شود.</p>
    <div class="table-wrap"><table>
        <thead><tr><th>پایه / رشته</th><th>تعداد درس‌ها</th><th>دبیران تخصیص‌یافته</th><th>کلاس‌های فعال</th><th>عملیات</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><strong><?= e($r['grade_name'] . ' / ' . $r['major_title']) ?></strong></td>
                <td><span class="badge"><?= number_format((int)$r['subject_count']) ?> درس</span></td>
                <td><span class="badge"><?= number_format((int)$r['teacher_count']) ?> دبیر</span></td>
                <td><?= number_format((int)$r['class_count']) ?></td>
                <td><a class="btn small" href="<?= e(url('admin/program_profile.php?grade_id='.$r['grade_id'].'&major_id='.$r['major_id'])) ?>">مشاهده پروفایل</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5" class="empty">برای نمایش پروفایل، ابتدا از بخش «رشته‌ها» یک رشته فعال تعریف کنید.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
<section class="card">
    <h2>ترتیب کار پیشنهادی</h2>
    <div class="grid">
        <div class="col-4"><div class="note"><strong>۱.</strong> پایه و رشته را از فهرست انتخاب کنید.</div></div>
        <div class="col-4"><div class="note"><strong>۲.</strong> درس‌های مرتبط را به پروفایل اضافه کنید.</div></div>
        <div class="col-4"><div class="note"><strong>۳.</strong> در پروفایل دبیر، همان درس را برای کلاس‌های مربوطه تخصیص دهید.</div></div>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
