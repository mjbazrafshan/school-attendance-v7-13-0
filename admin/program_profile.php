<?php
/**
 * راهنمای فایل: admin/program_profile.php
 * مسئولیت: نگاشت درس‌ها به پایه و رشته.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /workload_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: grades, majors, program_subjects, school_classes, subjects, teaching_assignments, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__ . '/../includes/app.php';
require_admin();
require __DIR__ . '/workload_helpers.php';

$gradeId = (int)($_GET['grade_id'] ?? 0);
$majorId = (int)($_GET['major_id'] ?? 0);
$profileStmt = $pdo->prepare('SELECT g.id grade_id,g.name grade_name,m.id major_id,m.title major_title,m.active major_active FROM grades g CROSS JOIN majors m WHERE g.id=? AND m.id=? LIMIT 1');
$profileStmt->execute([$gradeId, $majorId]);
$profile = $profileStmt->fetch();
if (!$profile) {
    http_response_code(404);
    exit('پروفایل پایه و رشته پیدا نشد.');
}
$pageTitle = 'پروفایل ' . $profile['grade_name'] . ' / ' . $profile['major_title'];

if (is_post()) {
    verify_csrf();
    $action = post_string('action', 30);
    try {
        if ($action === 'add_subject') {
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            if ($subjectId < 1) throw new RuntimeException('یک درس را انتخاب کنید.');
            $subjectStmt = $pdo->prepare('SELECT id,subject_type,grade_id,major_id FROM subjects WHERE id=? AND active=1');
            $subjectStmt->execute([$subjectId]);
            $subjectRow = $subjectStmt->fetch();
            if (!$subjectRow) throw new RuntimeException('درس انتخاب‌شده فعال نیست.');
            if ($subjectRow['subject_type'] === 'general' && (int)$subjectRow['grade_id'] !== $gradeId) throw new RuntimeException('این درس عمومی به پایه دیگری اختصاص داده شده است.');
            if ($subjectRow['subject_type'] === 'specialty' && ((int)$subjectRow['grade_id'] !== $gradeId || (int)$subjectRow['major_id'] !== $majorId)) throw new RuntimeException('این درس تخصصی به پایه یا رشته دیگری اختصاص داده شده است.');
            if (in_array($subjectRow['subject_type'], ['general','specialty'], true)) {
                sync_subject_program_mappings($pdo, $subjectId, (string)$subjectRow['subject_type'], (int)$subjectRow['grade_id'], $subjectRow['major_id'] !== null ? (int)$subjectRow['major_id'] : null, false);
                set_flash('success', 'ارتباط درس با برنامه آموزشی بر اساس نوع، پایه و رشته آن همگام شد.');
                redirect('admin/program_profile.php?grade_id='.$gradeId.'&major_id='.$majorId);
            }
            $existingStmt = $pdo->prepare('SELECT id,active FROM program_subjects WHERE grade_id=? AND major_id=? AND subject_id=? LIMIT 1');
            $existingStmt->execute([$gradeId, $majorId, $subjectId]);
            $existing = $existingStmt->fetch();
            if ($existing && (int)$existing['active'] === 1) {
                throw new RuntimeException('این درس قبلاً به این پایه و رشته اختصاص داده شده است.');
            }
            if ($existing) {
                $update = $pdo->prepare('UPDATE program_subjects SET active=1 WHERE id=?');
                $update->execute([(int)$existing['id']]);
            } else {
                $insert = $pdo->prepare('INSERT INTO program_subjects(grade_id,major_id,subject_id,active) VALUES(?,?,?,1)');
                $insert->execute([$gradeId, $majorId, $subjectId]);
            }
            set_flash('success', 'درس به برنامه آموزشی این پایه و رشته اضافه شد.');
            redirect('admin/program_profile.php?grade_id='.$gradeId.'&major_id='.$majorId);
        }
        if ($action === 'remove_subject') {
            $mappingId = (int)($_POST['mapping_id'] ?? 0);
            $mappingStmt = $pdo->prepare('SELECT ps.subject_id,s.subject_type FROM program_subjects ps JOIN subjects s ON s.id=ps.subject_id WHERE ps.id=? AND ps.grade_id=? AND ps.major_id=? AND ps.active=1');
            $mappingStmt->execute([$mappingId, $gradeId, $majorId]);
            $mappingRow = $mappingStmt->fetch();
            $subjectId = (int)($mappingRow['subject_id'] ?? 0);
            if ($subjectId < 1) throw new RuntimeException('رابطه درس با این پایه و رشته پیدا نشد.');
            if (in_array($mappingRow['subject_type'] ?? null, ['general','specialty'], true)) throw new RuntimeException('درس‌های دارای نوع عمومی/تخصصی از بخش «مدیریت درس‌ها» کنترل می‌شوند؛ نوع و محدوده آن‌ها را آنجا تغییر دهید.');
            $usageStmt = $pdo->prepare('SELECT COUNT(*) FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id WHERE c.grade_id=? AND c.major_id=? AND ta.subject_id=? AND ta.active=1');
            $usageStmt->execute([$gradeId, $majorId, $subjectId]);
            if ((int)$usageStmt->fetchColumn() > 0) {
                throw new RuntimeException('این درس هنوز به دبیر یا کلاس تخصیص فعال دارد. ابتدا تخصیص‌های تدریس مربوط به آن را غیرفعال کنید.');
            }
            $remove = $pdo->prepare('UPDATE program_subjects SET active=0 WHERE id=?');
            $remove->execute([$mappingId]);
            set_flash('success', 'درس از برنامه آموزشی این پایه و رشته برداشته شد.');
            redirect('admin/program_profile.php?grade_id='.$gradeId.'&major_id='.$majorId);
        }
    } catch (Throwable $e) {
        set_flash('error', $e instanceof RuntimeException ? $e->getMessage() : db_error_message($e));
    }
}

$summaryStmt = $pdo->prepare("SELECT
    (SELECT COUNT(*) FROM program_subjects ps JOIN subjects s ON s.id=ps.subject_id WHERE ps.grade_id=? AND ps.major_id=? AND ps.active=1 AND s.active=1) subject_count,
    (SELECT COUNT(*) FROM school_classes c WHERE c.grade_id=? AND c.major_id=? AND c.active=1) class_count,
    (SELECT COUNT(DISTINCT u.id) FROM teaching_assignments ta
        JOIN (SELECT id,teacher_user_id teacher_id FROM teaching_assignments UNION ALL SELECT id,co_teacher_user_id FROM teaching_assignments WHERE co_teacher_user_id IS NOT NULL) tt ON tt.id=ta.id
        JOIN school_classes c ON c.id=ta.class_id AND c.active=1
        JOIN program_subjects ps ON ps.grade_id=c.grade_id AND ps.major_id=c.major_id AND ps.subject_id=ta.subject_id AND ps.active=1
        JOIN subjects s ON s.id=ta.subject_id AND s.active=1
        JOIN users u ON u.id=tt.teacher_id AND u.active=1
        WHERE c.grade_id=? AND c.major_id=? AND ta.active=1) teacher_count");
$summaryStmt->execute([$gradeId,$majorId,$gradeId,$majorId,$gradeId,$majorId]);
$summary = $summaryStmt->fetch() ?: ['subject_count'=>0,'class_count'=>0,'teacher_count'=>0];

$subjectsStmt = $pdo->prepare("SELECT ps.id mapping_id,s.id subject_id,s.title,s.code,s.weekly_hours,s.subject_type,s.grade_id subject_grade_id,s.major_id subject_major_id,
    COUNT(DISTINCT CASE WHEN ta.active=1 THEN c.id END) assigned_class_count,
    COUNT(DISTINCT CASE WHEN ta.active=1 AND u.active=1 THEN u.id END) teacher_count,
    GROUP_CONCAT(DISTINCT CASE WHEN ta.active=1 AND u.active=1 THEN CONCAT(u.first_name,' ',u.last_name) END ORDER BY u.last_name SEPARATOR '، ') teacher_names
    FROM program_subjects ps
    JOIN subjects s ON s.id=ps.subject_id AND s.active=1
    LEFT JOIN school_classes c ON c.grade_id=ps.grade_id AND c.major_id=ps.major_id AND c.active=1
    LEFT JOIN teaching_assignments ta ON ta.class_id=c.id AND ta.subject_id=s.id
    LEFT JOIN (SELECT id,teacher_user_id teacher_id FROM teaching_assignments UNION ALL SELECT id,co_teacher_user_id FROM teaching_assignments WHERE co_teacher_user_id IS NOT NULL) tt ON tt.id=ta.id
    LEFT JOIN users u ON u.id=tt.teacher_id
    WHERE ps.grade_id=? AND ps.major_id=? AND ps.active=1
    GROUP BY ps.id,s.id,s.title,s.code,s.weekly_hours,s.subject_type,s.grade_id,s.major_id
    ORDER BY s.title");
$subjectsStmt->execute([$gradeId,$majorId]);
$mappedSubjects = $subjectsStmt->fetchAll();

$availableStmt = $pdo->prepare("SELECT s.id,s.title,s.weekly_hours,s.code FROM subjects s
    WHERE s.active=1 AND (s.subject_type IS NULL OR s.grade_id IS NULL) AND NOT EXISTS (SELECT 1 FROM program_subjects ps WHERE ps.grade_id=? AND ps.major_id=? AND ps.subject_id=s.id AND ps.active=1)
    ORDER BY s.title");
$availableStmt->execute([$gradeId,$majorId]);
$availableSubjects = $availableStmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<section class="card teacher-profile-card">
    <div class="teacher-profile-head">
        <div><span class="role-chip">پروفایل برنامه آموزشی</span><h2><?= e($profile['grade_name'].' / '.$profile['major_title']) ?></h2><p class="help-text">درس‌های جدید از بخش «مدیریت درس‌ها» با نوع عمومی یا تخصصی، پایه و در صورت نیاز رشته تعریف می‌شوند و خودکار در این پروفایل ظاهر می‌شوند. این صفحه فقط برای اتصال درس‌های قدیمی و بدون محدوده آموزشی است.</p></div>
        <div class="actions"><a class="btn secondary" href="<?= e(url('admin/programs.php')) ?>">بازگشت به پایه‌ها و رشته‌ها</a><a class="btn secondary" href="<?= e(url('admin/majors.php')) ?>">مدیریت رشته‌ها</a></div>
    </div>
    <div class="grid workload-summary">
        <div class="col-4"><div class="stat-card"><div class="stat-label">درس‌های اختصاص‌یافته</div><div class="stat-number"><?= number_format((int)$summary['subject_count']) ?></div><div class="stat-caption">درس فعال در برنامه این پایه/رشته</div></div></div>
        <div class="col-4"><div class="stat-card"><div class="stat-label">دبیران تخصیص‌یافته</div><div class="stat-number"><?= number_format((int)$summary['teacher_count']) ?></div><div class="stat-caption">دبیر فعال در کلاس‌های این پایه/رشته</div></div></div>
        <div class="col-4"><div class="stat-card"><div class="stat-label">کلاس‌های فعال</div><div class="stat-number"><?= number_format((int)$summary['class_count']) ?></div><div class="stat-caption">در تمام سال‌های تحصیلی ثبت‌شده</div></div></div>
    </div>
</section>
<div class="grid">
    <div class="col-4">
        <section class="card">
            <h2>اتصال درس قدیمی به برنامه</h2>
            <?php if (!$availableSubjects): ?><div class="alert alert-info">درس قدیمیِ بدون نوع/پایه برای اتصال دستی وجود ندارد. برای افزودن درس جدید به «مدیریت درس‌ها» بروید و نوع عمومی یا تخصصی را تعیین کنید.</div><?php endif; ?>
            <form method="post">
                <?= csrf_field() ?><input type="hidden" name="action" value="add_subject">
                <div class="field full"><label>درس</label><select name="subject_id" required><option value="">انتخاب درس</option><?php foreach ($availableSubjects as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['title'].' — '.format_weekly_hours($s['weekly_hours']).' ساعت هفتگی') ?></option><?php endforeach; ?></select></div>
                <div class="actions"><button class="btn" type="submit" <?= !$availableSubjects ? 'disabled' : '' ?>>افزودن به برنامه آموزشی</button></div>
            </form>
            <p class="help-text">درس عمومی برای همه رشته‌های پایه انتخاب‌شده نمایش داده می‌شود؛ درس تخصصی فقط برای رشته تعریف‌شده قابل استفاده است.</p>
        </section>
    </div>
    <div class="col-8">
        <section class="card">
            <h2>درس‌های این برنامه و دبیران اختصاص‌یافته</h2>
            <div class="table-wrap"><table><thead><tr><th>درس</th><th>ساعت هفتگی</th><th>کلاس دارای تخصیص</th><th>دبیران تخصیص‌یافته</th><th>عملیات</th></tr></thead><tbody>
            <?php foreach ($mappedSubjects as $s): ?>
                <tr>
                    <td><strong><?= e($s['title']) ?></strong><?php if (($s['subject_type'] ?? '') === 'general'): ?><small class="table-subtext">عمومی · <?= e($profile['grade_name']) ?> · همه رشته‌ها</small><?php elseif (($s['subject_type'] ?? '') === 'specialty'): ?><small class="table-subtext">تخصصی · <?= e($profile['grade_name'].' / '.$profile['major_title']) ?></small><?php endif; ?><?php if (!empty($s['code'])): ?><small class="table-subtext">کد: <?= e($s['code']) ?></small><?php endif; ?></td>
                    <td><?= format_weekly_hours($s['weekly_hours']) ?> ساعت</td>
                    <td><?= number_format((int)$s['assigned_class_count']) ?></td>
                    <td><?= number_format((int)$s['teacher_count']) ?> دبیر<?php if (!empty($s['teacher_names'])): ?><small class="table-subtext"><?= e($s['teacher_names']) ?></small><?php else: ?><small class="table-subtext">هنوز دبیری تخصیص داده نشده است.</small><?php endif; ?></td>
                    <td>
                        <?php if (empty($s['subject_type']) || empty($s['subject_grade_id'])): ?><form method="post" onsubmit="return confirm('این درس از برنامه آموزشی حذف شود؟');"><?= csrf_field() ?><input type="hidden" name="action" value="remove_subject"><input type="hidden" name="mapping_id" value="<?= $s['mapping_id'] ?>"><button class="btn secondary small" type="submit">حذف از برنامه</button></form><?php else: ?><span class="muted">از نوع درس پیروی می‌کند</span><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$mappedSubjects): ?><tr><td colspan="5" class="empty">هنوز درسی به این پایه و رشته اختصاص داده نشده است.</td></tr><?php endif; ?>
            </tbody></table></div>
            <div class="actions"><a class="btn" href="<?= e(url('admin/assignments.php')) ?>">رفتن به تخصیص دبیر به کلاس و درس</a></div>
        </section>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
