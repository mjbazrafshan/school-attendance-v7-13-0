<?php
/**
 * راهنمای فایل: admin/subjects.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /workload_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, attendance_sessions, grades, majors, program_subjects, school_classes, subjects, teaching_assignments, teaching_schedule, the, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_admin();
require __DIR__.'/workload_helpers.php';
$pageTitle = 'مدیریت درس‌ها';
$edit = null;

if (is_post()) {
    verify_csrf();
    $action = post_string('action', 30);
    try {
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $title = post_string('title', 150);
            $code = post_string('code', 60);
            $subjectType = post_string('subject_type', 20);
            $isWorkshop = !empty($_POST['is_workshop']) ? 1 : 0;
            $gradeId = (int)($_POST['grade_id'] ?? 0);
            $majorInput = (int)($_POST['major_id'] ?? 0);
            $majorId = $subjectType === 'specialty' ? $majorInput : null;
            $rawHours = str_replace(',', '.', normalize_digits(post_string('weekly_hours', 12)));

            if ($title === '') throw new RuntimeException('نام درس را وارد کنید.');
            if (!in_array($subjectType, ['general', 'specialty'], true)) throw new RuntimeException('نوع درس را انتخاب کنید: عمومی یا تخصصی.');
            if ($isWorkshop && $subjectType!=='specialty') throw new RuntimeException('درس کارگاهی باید از نوع تخصصی باشد.');
            if ($gradeId < 1) throw new RuntimeException('پایه درس را انتخاب کنید.');
            $gradeCheck = $pdo->prepare('SELECT id FROM grades WHERE id=?');
            $gradeCheck->execute([$gradeId]);
            if (!$gradeCheck->fetchColumn()) throw new RuntimeException('پایه انتخاب‌شده معتبر نیست.');
            if ($subjectType === 'specialty') {
                if (!$majorId) throw new RuntimeException('برای درس تخصصی انتخاب رشته الزامی است.');
                $majorCheck = $pdo->prepare('SELECT id FROM majors WHERE id=? AND active=1');
                $majorCheck->execute([$majorId]);
                if (!$majorCheck->fetchColumn()) throw new RuntimeException('رشته انتخاب‌شده فعال نیست.');
            }
            if (!is_numeric($rawHours)) throw new RuntimeException('تعداد ساعت هفتگی را به‌درستی وارد کنید.');
            $hours = (float)$rawHours;
            if ($hours < 0.5 || $hours > 24 || abs($hours * 2 - round($hours * 2)) > 0.00001) {
                throw new RuntimeException('ساعت هفتگی باید از ۰٫۵ تا ۲۴ و با گام نیم‌ساعت باشد.');
            }

            $pdo->beginTransaction();
            if ($id) {
                $oldStmt = $pdo->prepare('SELECT weekly_hours,subject_type,grade_id,major_id,is_workshop FROM subjects WHERE id=? FOR UPDATE');
                $oldStmt->execute([$id]);
                $oldSubject = $oldStmt->fetch();
                if (!$oldSubject) throw new RuntimeException('درس موردنظر پیدا نشد.');
                $oldHours = (float)$oldSubject['weekly_hours'];
                $oldType = $oldSubject['subject_type'] !== null ? (string)$oldSubject['subject_type'] : '';
                $oldGrade = $oldSubject['grade_id'] !== null ? (int)$oldSubject['grade_id'] : 0;
                $oldMajor = $oldSubject['major_id'] !== null ? (int)$oldSubject['major_id'] : 0;
                $scopeChanged = $oldType !== $subjectType || $oldGrade !== $gradeId || $oldMajor !== (int)($majorId ?? 0);
                if (!$isWorkshop && (int)$oldSubject['is_workshop']===1) {
                    $q=$pdo->prepare('SELECT COUNT(*) FROM teaching_assignments WHERE subject_id=? AND co_teacher_user_id IS NOT NULL');$q->execute([$id]);
                    if ((int)$q->fetchColumn()>0) throw new RuntimeException('این درس دبیر دوم دارد؛ ابتدا دبیر دوم را از تخصیص‌ها حذف کنید.');
                }

                if (abs($hours - $oldHours) > 0.00001) {
                    $scheduledStmt = $pdo->prepare('SELECT (SELECT COUNT(*) FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id WHERE ta.subject_id=?) + (SELECT COUNT(*) FROM attendance_sessions ses JOIN teaching_assignments ta ON ta.id=ses.assignment_id WHERE ta.subject_id=?)');
                    $scheduledStmt->execute([$id,$id]);
                    if ((int)$scheduledStmt->fetchColumn() > 0) {
                        throw new RuntimeException('ساعت هفتگی درس دارای برنامه یا سابقه حضور قابل تغییر نیست؛ برای تعریف ساعت جدید یک درس جداگانه ایجاد کنید.');
                    }
                }

                if ($scopeChanged) {
                    $sql = 'SELECT COUNT(*) FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id WHERE ta.subject_id=? AND ta.active=1 AND c.grade_id<>?';
                    $params = [$id, $gradeId];
                    if ($subjectType === 'specialty') {
                        $sql = 'SELECT COUNT(*) FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id WHERE ta.subject_id=? AND ta.active=1 AND (c.grade_id<>? OR c.major_id<>?)';
                        $params = [$id, $gradeId, $majorId];
                    }
                    $mismatch = $pdo->prepare($sql);
                    $mismatch->execute($params);
                    if ((int)$mismatch->fetchColumn() > 0) {
                        throw new RuntimeException('نوع، پایه یا رشته این درس با کلاس‌های دارای تخصیص فعال سازگار نیست. ابتدا تخصیص‌های فعال ناسازگار را غیرفعال کنید یا برای برنامه جدید یک درس جداگانه بسازید.');
                    }
                }

                $delta = $hours - $oldHours;
                if ($delta > 0.00001) {
                    $affectedStmt = $pdo->prepare('SELECT member.teacher_id AS teacher_user_id,ta.workload_type,COUNT(*) assignment_count FROM teaching_assignments ta JOIN (SELECT id,teacher_user_id AS teacher_id FROM teaching_assignments UNION ALL SELECT id,co_teacher_user_id FROM teaching_assignments WHERE co_teacher_user_id IS NOT NULL) member ON member.id=ta.id JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_year_id WHERE ta.subject_id=? AND ta.active=1 AND ay.is_current=1 GROUP BY member.teacher_id,ta.workload_type');
                    $affectedStmt->execute([$id]);
                    foreach ($affectedStmt->fetchAll() as $affected) {
                        $current = teacher_category_hours($pdo, (int)$affected['teacher_user_id'], (string)$affected['workload_type']);
                        $newTotal = $current + $delta * (int)$affected['assignment_count'];
                        if ($newTotal > 24.00001) {
                            $teacherStmt = $pdo->prepare("SELECT first_name,last_name FROM users WHERE id=? AND role='teacher'");
                            $teacherStmt->execute([(int)$affected['teacher_user_id']]);
                            $teacherRow = $teacherStmt->fetch() ?: [];
                            throw new RuntimeException('افزایش ساعت این درس باعث عبور ساعت '.workload_category_label((string)$affected['workload_type']).' دبیر '.full_name($teacherRow).' از سقف ۲۴ می‌شود. ابتدا تخصیص‌های او را اصلاح کنید.');
                        }
                    }
                }
                $s = $pdo->prepare('UPDATE subjects SET title=?,code=?,weekly_hours=?,subject_type=?,grade_id=?,major_id=?,is_workshop=? WHERE id=?');
                $s->execute([$title, $code !== '' ? $code : null, $hours, $subjectType, $gradeId, $majorId, $isWorkshop, $id]);
                // Mapping is generated from the selected course scope: grade-wide for general, one grade+major for specialty.
                sync_subject_program_mappings($pdo, $id, $subjectType, $gradeId, $majorId, $scopeChanged);
            } else {
                $s = $pdo->prepare('INSERT INTO subjects(title,code,weekly_hours,subject_type,grade_id,major_id,is_workshop) VALUES(?,?,?,?,?,?,?)');
                $s->execute([$title, $code !== '' ? $code : null, $hours, $subjectType, $gradeId, $majorId, $isWorkshop]);
                $newId = (int)$pdo->lastInsertId();
                sync_subject_program_mappings($pdo, $newId, $subjectType, $gradeId, $majorId);
            }
            $pdo->commit();
            set_flash('success', $subjectType === 'general' ? 'درس عمومی ذخیره شد و به همه رشته‌های پایه انتخاب‌شده اختصاص یافت.' : 'درس تخصصی ذخیره شد و به پایه و رشته انتخاب‌شده اختصاص یافت.');
            redirect('admin/subjects.php');
        } elseif ($action === 'toggle') {
            $s = $pdo->prepare('UPDATE subjects SET active=1-active WHERE id=?');
            $s->execute([(int)($_POST['id'] ?? 0)]);
            set_flash('success', 'وضعیت درس تغییر کرد.');
            redirect('admin/subjects.php');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('error', $e instanceof RuntimeException ? $e->getMessage() : db_error_message($e));
    }
}

if (isset($_GET['edit'])) {
    $s = $pdo->prepare('SELECT * FROM subjects WHERE id=?');
    $s->execute([(int)$_GET['edit']]);
    $edit = $s->fetch() ?: null;
}
$grades = $pdo->query('SELECT id,name FROM grades ORDER BY sort_order,id')->fetchAll();
$majors = $pdo->query('SELECT id,title FROM majors WHERE active=1 ORDER BY title')->fetchAll();
$rows = $pdo->query("SELECT s.*,(SELECT COUNT(*) FROM teaching_assignments ta WHERE ta.subject_id=s.id AND ta.active=1) assign_count,(SELECT COUNT(*) FROM program_subjects ps WHERE ps.subject_id=s.id AND ps.active=1) program_count,g.name grade_name,m.title major_title FROM subjects s LEFT JOIN grades g ON g.id=s.grade_id LEFT JOIN majors m ON m.id=s.major_id ORDER BY s.title")->fetchAll();
require __DIR__.'/../includes/header.php';
?>
<div class="grid">
    <div class="col-4">
        <section class="card">
            <h2><?= $edit ? 'ویرایش درس' : 'افزودن درس' ?></h2>
            <p class="help-text">درس عمومی فقط به پایه وابسته است و خودکار برای همه رشته‌های آن پایه فعال می‌شود. درس تخصصی به یک پایه و یک رشته مشخص تعلق دارد.</p>
            <form method="post" id="subject-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= e($edit['id'] ?? 0) ?>">
                <div class="form-grid">
                    <div class="field full"><label>نام درس</label><input name="title" value="<?= e($edit['title'] ?? '') ?>" required></div>
                    <div class="field full"><label>کد درس (اختیاری)</label><input name="code" value="<?= e($edit['code'] ?? '') ?>"></div>
                    <div class="field full"><label>نوع درس</label><select name="subject_type" id="subject-type" required><option value="">انتخاب نوع درس</option><option value="general" <?= ($edit['subject_type'] ?? '') === 'general' ? 'selected' : '' ?>>عمومی — همه رشته‌های یک پایه</option><option value="specialty" <?= ($edit['subject_type'] ?? '') === 'specialty' ? 'selected' : '' ?>>تخصصی — یک پایه و یک رشته</option></select></div>
                    <div class="field full"><label>پایه</label><select name="grade_id" required><option value="">انتخاب پایه</option><?php foreach ($grades as $g): ?><option value="<?= (int)$g['id'] ?>" <?= (int)($edit['grade_id'] ?? 0) === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select></div>
                    <div class="field full" id="major-field"><label>رشته</label><select name="major_id" id="subject-major"><option value="">انتخاب رشته</option><?php foreach ($majors as $m): ?><option value="<?= (int)$m['id'] ?>" <?= (int)($edit['major_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['title']) ?></option><?php endforeach; ?></select><small>برای درس عمومی انتخاب رشته لازم نیست.</small></div>
                    <div class="field full"><label><input type="checkbox" name="is_workshop" value="1" style="width:auto;min-height:0" <?=!empty($edit['is_workshop'])?'checked':''?>> درس کارگاهی (امکان تعریف دو دبیر هم‌سطح)</label></div><div class="field full"><label>ساعت هفتگی درس</label><input type="number" inputmode="decimal" min="0.5" max="24" step="0.5" name="weekly_hours" value="<?= e($edit['weekly_hours'] ?? '1') ?>" required><small>درس ۸ ساعته هنگام زمان‌بندی یک شیفت کامل و درس ۴ ساعته دو زنگ متوالی می‌گیرد.</small></div>
                </div>
                <div class="actions"><button class="btn" type="submit">ذخیره درس</button><?php if ($edit): ?><a class="btn secondary" href="<?= e(url('admin/subjects.php')) ?>">انصراف</a><?php endif; ?></div>
            </form>
        </section>
    </div>
    <div class="col-8">
        <section class="card">
            <h2>فهرست درس‌ها</h2>
            <div class="table-wrap"><table><thead><tr><th>نام درس</th><th>نوع</th><th>پایه / رشته</th><th>ساعت هفتگی</th><th>برنامه‌های مرتبط</th><th>تخصیص فعال</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e($r['title']) ?><?=!empty($r['is_workshop'])?'<span class="badge">کارگاهی</span>':''?><small class="table-subtext"><?= e($r['code'] ?? '—') ?></small></td>
                    <td><?php if ($r['subject_type'] === 'general'): ?><span class="badge success">عمومی</span><?php elseif ($r['subject_type'] === 'specialty'): ?><span class="badge">تخصصی</span><?php else: ?><span class="badge warning">نیازمند تکمیل</span><?php endif; ?></td>
                    <td><?= e($r['grade_name'] ?? '—') ?><?php if (($r['subject_type'] ?? '') === 'specialty'): ?><small class="table-subtext"><?= e($r['major_title'] ?? 'رشته تعریف نشده') ?></small><?php elseif (($r['subject_type'] ?? '') === 'general'): ?><small class="table-subtext">همه رشته‌ها</small><?php else: ?><small class="table-subtext">نوع/پایه را ویرایش کنید</small><?php endif; ?></td>
                    <td><strong><?= format_weekly_hours($r['weekly_hours']) ?></strong> ساعت</td>
                    <td><?= number_format((int)$r['program_count']) ?></td>
                    <td><?= number_format((int)$r['assign_count']) ?></td>
                    <td><?= $r['active'] ? '<span class="badge success">فعال</span>' : '<span class="badge">غیرفعال</span>' ?></td>
                    <td><a class="btn secondary small" href="<?= e(url('admin/subjects.php?edit='.$r['id'])) ?>">ویرایش</a> <form class="inline-form" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn small secondary" type="submit"><?= $r['active'] ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?></button></form> <?php if((current_user()['role']??'')==='admin'):?><a class="btn secondary small" href="<?=e(url('admin/data_cleanup.php?type=subject&id='.(int)$r['id']))?>" title="بررسی وابستگی‌ها و تأیید حذف">حذف</a><?php endif;?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="8" class="empty">درسی ثبت نشده است.</td></tr><?php endif; ?>
            </tbody></table></div>
        </section>
    </div>
</div>
<script>
(function(){
 const type=document.getElementById('subject-type');
 const majorField=document.getElementById('major-field');
 const major=document.getElementById('subject-major');
 /**
  * تابع sync: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
  * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
  * خروجی/قرارداد: نوع بازگشت صریح در امضای تابع تعریف نشده است؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
  * فایل و ارتباطات: admin/subjects.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
  */
 function sync(){
  const specialty=type && type.value==='specialty';
  if(majorField) majorField.hidden=!specialty;
  if(major){major.required=!!specialty;if(!specialty)major.value='';}
 }
 type?.addEventListener('change',sync);sync();
})();
</script>
<?php require __DIR__.'/../includes/footer.php'; ?>
