<?php
/**
 * راهنمای فایل: admin/teacher_profile.php
 * مسئولیت: کنترل و نمایش عملیات در پنل مدیریت.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php, /../includes/schedule_helpers.php, /workload_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, grades, majors, program_subjects, school_buildings, school_classes, school_spaces, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_admin();
require __DIR__.'/workload_helpers.php';
require __DIR__.'/../includes/schedule_helpers.php';

$teacherId = (int)($_GET['id'] ?? 0);
$teacherStmt = $pdo->prepare("SELECT * FROM users WHERE id=? AND role='teacher' LIMIT 1");
$teacherStmt->execute([$teacherId]);
$teacher = $teacherStmt->fetch();
if (!$teacher) {
    http_response_code(404);
    exit('دبیر موردنظر پیدا نشد.');
}
$pageTitle = 'پروفایل دبیر: ' . full_name($teacher);

// All mutations are routed to the centrally validated, transactional assignment controller.
// This profile is a read-only view except for forms POSTing to admin/assignments.php.

$totals = teacher_workload_totals($pdo, $teacherId);
$classes = $pdo->query("SELECT c.id,c.name,c.code,c.grade_id,c.major_id,g.name grade_name,m.title major_title,ay.name year_name
    FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN academic_years ay ON ay.id=c.academic_year_id
    WHERE c.active=1 AND ay.is_current=1 ORDER BY ay.is_current DESC,ay.id DESC,g.sort_order,m.title,c.name")->fetchAll();
$subjects = $pdo->query("SELECT s.id,s.title,s.code,s.weekly_hours,s.subject_type,s.is_workshop,s.grade_id,s.major_id,COALESCE((SELECT GROUP_CONCAT(CONCAT(ps.grade_id,':',ps.major_id) SEPARATOR ',') FROM program_subjects ps WHERE ps.subject_id=s.id AND ps.active=1),'') program_pairs FROM subjects s WHERE s.active=1 ORDER BY s.title")->fetchAll();
$spaces = $pdo->query("SELECT sp.id,sp.name,sp.space_type,b.name building_name FROM school_spaces sp JOIN school_buildings b ON b.id=sp.building_id WHERE sp.active=1 AND b.active=1 ORDER BY b.name,sp.name")->fetchAll();
$eligibleCoTeachers=$pdo->query("SELECT u.id,u.first_name,u.last_name,p.title position_title FROM users u
    JOIN personnel_profiles pp ON pp.user_id=u.id
    JOIN personnel_positions p ON p.id=pp.position_id
    WHERE u.role='teacher' AND u.active=1 AND p.active=1 AND p.title IN ('دبیر','هنرآموز','هنر آموز','هنر‌آموز')
    ORDER BY u.last_name,u.first_name")->fetchAll();
$assignmentStmt = $pdo->prepare('SELECT ta.*,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,ay.name year_name,s.title subject_title,s.code subject_code,s.weekly_hours,s.is_workshop,
    main_teacher.first_name primary_first,main_teacher.last_name primary_last,
    co_teacher.first_name co_first,co_teacher.last_name co_last
    FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
    JOIN academic_years ay ON ay.id=c.academic_year_id JOIN subjects s ON s.id=ta.subject_id
    JOIN users main_teacher ON main_teacher.id=ta.teacher_user_id
    LEFT JOIN users co_teacher ON co_teacher.id=ta.co_teacher_user_id
    WHERE (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) ORDER BY ta.active DESC,g.sort_order,m.title,c.name,s.title');
$assignmentStmt->execute([$teacherId,$teacherId]);
$assignments = $assignmentStmt->fetchAll();
$scheduleStmt = $pdo->prepare('SELECT ts.id schedule_id,ts.assignment_id,ts.weekday,ts.shift,ts.period_no,sp.name space_name,b.name building_name FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id LEFT JOIN school_spaces sp ON sp.id=ts.space_id LEFT JOIN school_buildings b ON b.id=sp.building_id WHERE (ta.teacher_user_id=? OR ta.co_teacher_user_id=?) ORDER BY ts.weekday,FIELD(ts.shift,\'morning\',\'afternoon\'),ts.period_no');
$scheduleStmt->execute([$teacherId,$teacherId]);
$scheduleMap = [];
foreach ($scheduleStmt->fetchAll() as $slot) $scheduleMap[(int)$slot['assignment_id']][] = $slot;
$days = school_week_days();
$shifts = school_shifts();
require __DIR__.'/../includes/header.php';
?>
<section class="card teacher-profile-card">
    <div class="teacher-profile-head">
        <div><span class="role-chip">پروفایل دبیر</span><h2><?= e(full_name($teacher)) ?></h2><p class="help-text">نام کاربری: <?= e($teacher['username']) ?> · تلفن: <?= e($teacher['phone'] ?: 'ثبت نشده') ?></p></div>
        <div class="actions"><a class="btn secondary" href="<?= e(url('admin/teachers.php')) ?>">بازگشت به دبیران</a><a class="btn secondary" href="<?= e(url('admin/teachers.php?edit='.$teacherId)) ?>">ویرایش اطلاعات دبیر</a></div>
    </div>
    <div class="grid workload-summary">
        <div class="col-4"><div class="stat-card"><div class="stat-label">ساعت موظف هفتگی</div><div class="stat-number"><?= format_weekly_hours($totals['employed_hours']) ?><small> / ۲۴ ساعت</small></div><div class="stat-caption">از مجموع درس‌های فعال</div><div class="workload-progress"><span style="width:<?= min(100, ($totals['employed_hours']/24)*100) ?>%"></span></div></div></div>
        <div class="col-4"><div class="stat-card"><div class="stat-label">ساعت غیرموظف هفتگی</div><div class="stat-number"><?= format_weekly_hours($totals['non_employed_hours']) ?><small> / ۲۴ ساعت</small></div><div class="stat-caption">از مجموع درس‌های فعال</div><div class="workload-progress non-employed"><span style="width:<?= min(100, ($totals['non_employed_hours']/24)*100) ?>%"></span></div></div></div>
        <div class="col-4"><div class="stat-card"><div class="stat-label">مجموع ساعت تخصیص‌یافته</div><div class="stat-number"><?= format_weekly_hours($totals['total_hours']) ?><small> ساعت در هفته</small></div><div class="stat-caption">حداکثر مجموع ممکن در این سامانه ۴۸ ساعت است.</div></div></div>
    </div>
</section>
<div class="grid">
    <div class="col-4">
        <section class="card">
            <h2>اختصاص درس به دبیر</h2>
            <p class="help-text">ساعت هر تخصیص از ساعت هفتگی تعریف‌شده برای درس محاسبه می‌شود. سقف هر گروه موظف و غیرموظف ۲۴ ساعت است.</p>
            <?php if (!$spaces): ?><div class="alert alert-warning">ابتدا در بخش «ساختمان‌ها و کارگاه‌ها» حداقل یک ساختمان و کلاس/کارگاه فعال تعریف کنید.</div><?php endif; ?>
            <form method="post" action="<?=e(url('admin/assignments.php'))?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="save">
                <input type="hidden" name="teacher_user_id" value="<?= (int)$teacherId ?>">
                <input type="hidden" name="return_teacher_id" value="<?= (int)$teacherId ?>">
                <div class="form-grid">
                    <div class="field full"><label>کلاس</label><select name="class_id" required><option value="">انتخاب کلاس</option><?php foreach ($classes as $c): ?><option value="<?= $c['id'] ?>" data-grade="<?= (int)$c['grade_id'] ?>" data-major="<?= (int)$c['major_id'] ?>"><?= e(school_class_label($c)) ?></option><?php endforeach; ?></select></div>
                    <div class="field full"><label>درس و ساعت هفتگی</label><select name="subject_id" required><option value="">انتخاب درس</option><?php foreach ($subjects as $s): ?><option value="<?= $s['id'] ?>" data-programs="<?= e('|'.str_replace(',', '|', (string)$s['program_pairs']).'|') ?>" data-type="<?= e($s['subject_type'] ?? '') ?>" data-grade="<?= (int)($s['grade_id'] ?? 0) ?>" data-hours="<?= e($s['weekly_hours']) ?>" data-workshop="<?= (int)$s['is_workshop'] ?>" <?= (float)$s['weekly_hours'] <= 0 ? 'disabled' : '' ?>><?= e($s['title'].' — '.format_weekly_hours($s['weekly_hours']).' ساعت'.($s['subject_type']==='general'?' · عمومی':($s['subject_type']==='specialty'?' · تخصصی':''))) ?><?= (float)$s['weekly_hours'] <= 0 ? ' (ابتدا ساعت را تعریف کنید)' : '' ?></option><?php endforeach; ?></select><small>اگر ساعت درسی ثبت نشده، ابتدا آن را در بخش «درس‌ها» اصلاح کنید.</small></div>
                    <div class="field full" id="co-teacher-field" hidden><label>هنرآموز / دبیر دوم (اختیاری)</label>
                      <select name="co_teacher_user_id" id="profile-co-teacher"><option value="0">بدون دبیر دوم</option><?php foreach($eligibleCoTeachers as $colleague):if((int)$colleague['id']===$teacherId)continue;?><option value="<?=(int)$colleague['id']?>"><?=e(full_name($colleague).' — '.$colleague['position_title'])?></option><?php endforeach;?></select>
                      <small>فقط درس‌هایی که در «مدیریت درس‌ها» به‌عنوان کارگاهی ثبت شده‌اند می‌توانند دو هنرآموز داشته باشند. هر دو در یک تخصیص مشترک ثبت می‌شوند.</small></div>
                    <div class="field full"><label>نوع ساعت</label><select name="workload_type" required><option value="employed">موظف</option><option value="non_employed">غیرموظف</option></select></div>
                    <div class="field full"><label>ساختمان / کلاس یا کارگاه</label><select name="space_id" required><option value="">انتخاب مکان الزامی است</option><?php foreach ($spaces as $sp): ?><option value="<?= (int)$sp['id'] ?>"><?= e($sp['building_name'].' / '.$sp['name'].' ('.($sp['space_type']==='workshop'?'کارگاه':'کلاس').')') ?></option><?php endforeach; ?></select><small>هر زنگ باید یک مکان فعال داشته باشد؛ رزرو هم‌زمان یک مکان برای دو کلاس مجاز نیست.</small></div>
                    <div class="field full"><label>روز هفته</label><select name="weekday" required><option value="">انتخاب روز</option><?php foreach ($days as $dayNo => $dayName): ?><option value="<?= $dayNo ?>"><?= e($dayName) ?></option><?php endforeach; ?></select></div>
                    <div class="field"><label>شیفت</label><select name="shift" required><?php foreach ($shifts as $shiftKey => $shiftInfo): ?><option value="<?= e($shiftKey) ?>"><?= e($shiftInfo['label']) ?></option><?php endforeach; ?></select></div>
                    <div class="field"><label>زنگ شروع / بلوک</label><select name="period_no" id="period-select" required><?php foreach ([1,2,3] as $periodNo): ?><option value="<?= $periodNo ?>"><?= e($shifts['morning']['periods'][$periodNo]['label']) ?></option><?php endforeach; ?></select><small id="period-time-hint">درس ۸ ساعته هر سه زنگ و درس ۴ ساعته دو زنگ متوالی را می‌گیرد.</small></div>
                </div>
                <div class="actions"><button class="btn" type="submit" <?= !$classes || !$spaces || !array_filter($subjects, static fn($s)=>(float)$s['weekly_hours']>0) ? 'disabled' : '' ?>>اختصاص درس و زمان</button></div>
                <p class="help-text">درس ۸ ساعته یک شیفت کامل، درس ۴ ساعته دو زنگ متوالی می‌گیرد و برای هرکدام فقط یک بلوک هفتگی مجاز است. سایر درس‌ها در هر بار ثبت یک زنگ می‌گیرند و در صورت نیاز می‌توان آن‌ها را در روزهای دیگر هم زمان‌بندی کرد.</p>
            </form>
        </section>
    </div>
    <div class="col-8">
        <section class="card">
            <h2>درس‌ها و کلاس‌های این دبیر</h2>
            <div class="table-wrap"><table><thead><tr><th>کلاس / پایه / رشته</th><th>درس</th><th>ساعت هفتگی</th><th>برنامه هفتگی</th><th>نوع ساعت</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
            <?php foreach ($assignments as $a): ?>
                <tr>
                    <td><?= e(school_class_label($a)) ?><small class="table-subtext"><?= e($a['year_name'].' · '.$a['class_code']) ?></small></td>
                    <td><?= e($a['subject_title']) ?><?php if((int)$a['is_workshop']===1):?><small class="table-subtext">کارگاهی · <?=e(trim($a['primary_first'].' '.$a['primary_last']))?><?=!empty($a['co_teacher_user_id'])?' + '.e(trim($a['co_first'].' '.$a['co_last'])):''?></small><?php endif;?></td>
                    <td><strong><?= format_weekly_hours($a['weekly_hours']) ?></strong> ساعت</td>
                    <td><div class="schedule-chip-list"><?php foreach (($scheduleMap[(int)$a['id']] ?? []) as $slot): ?><span class="schedule-chip"><?= e(school_slot_label((int)$slot['weekday'],(string)$slot['shift'],(int)$slot['period_no'])) ?><?= !empty($slot['space_name']) ? ' · '.e(($slot['building_name'] ? $slot['building_name'].' / ' : '').$slot['space_name']) : '' ?></span><?php endforeach; ?><?php if (empty($scheduleMap[(int)$a['id']])): ?><span class="muted">زمان‌بندی نشده</span><?php endif; ?></div></td>
                    <td><form method="post" action="<?=e(url('admin/assignments.php'))?>" class="workload-type-form"><?= csrf_field() ?><input type="hidden" name="action" value="change_category"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="return_teacher_id" value="<?= (int)$teacherId ?>"><select name="workload_type" aria-label="نوع ساعت"><option value="employed" <?= $a['workload_type']==='employed'?'selected':'' ?>>موظف</option><option value="non_employed" <?= $a['workload_type']==='non_employed'?'selected':'' ?>>غیرموظف</option></select><button class="btn secondary small" type="submit">تغییر</button></form></td>
                    <td><?= $a['active'] ? '<span class="badge success">فعال</span>' : '<span class="badge">غیرفعال</span>' ?></td>
                    <td>
                      <?php if((int)$a['is_workshop']===1):?>
                      <form method="post" action="<?=e(url('admin/assignments.php'))?>" class="inline-form" style="margin-bottom:6px">
                       <?=csrf_field()?><input type="hidden" name="action" value="set_co_teacher"><input type="hidden" name="id" value="<?=(int)$a['id']?>"><input type="hidden" name="return_teacher_id" value="<?=(int)$teacherId?>">
                       <select name="co_teacher_user_id" aria-label="هنرآموز دوم" style="max-width:180px">
                         <option value="0">بدون دبیر دوم</option>
                         <?php foreach($eligibleCoTeachers as $colleague):if((int)$colleague['id']===(int)$a['teacher_user_id'])continue;?><option value="<?=(int)$colleague['id']?>" <?=(int)($a['co_teacher_user_id']??0)===(int)$colleague['id']?'selected':''?>><?=e(full_name($colleague))?></option><?php endforeach;?>
                       </select><button class="btn secondary small" type="submit">ثبت هنرآموز دوم</button>
                      </form>
                      <?php endif;?>
                      <form class="inline-form" method="post" action="<?=e(url('admin/assignments.php'))?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="return_teacher_id" value="<?= (int)$teacherId ?>"><button class="btn secondary small" type="submit"><?= $a['active'] ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?></button></form>
                      <?php if((current_user()['role']??'')==='admin'):?><a class="btn secondary small" href="<?=e(url('admin/data_cleanup.php?type=assignment&id='.(int)$a['id']))?>">حذف</a><?php endif;?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$assignments): ?><tr><td colspan="7" class="empty">هنوز درسی به این دبیر اختصاص داده نشده است.</td></tr><?php endif; ?>
            </tbody></table></div>
            <p class="help-text">ساعت تخصیص‌های غیرفعال در جمع ساعات موظف و غیرموظف محاسبه نمی‌شود.</p>
        </section>
    </div>
</div>
<script>
(function(){
 const classSelect=document.querySelector('select[name="class_id"]');
 const subjectSelect=document.querySelector('select[name="subject_id"]');
 const shiftSelect=document.querySelector('select[name="shift"]');
 const periodSelect=document.querySelector('select[name="period_no"]');
 const hint=document.getElementById('period-time-hint');
 const coTeacherSelect=document.getElementById('profile-co-teacher');
 const coTeacherField=document.getElementById('co-teacher-field');
 if(classSelect&&subjectSelect){
  const options=Array.from(subjectSelect.options).filter(o=>o.value!=='');
  /**
   * تابع filterSubjects: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
   * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
   * خروجی/قرارداد: نوع بازگشت صریح در امضای تابع تعریف نشده است؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
   * فایل و ارتباطات: admin/teacher_profile.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
   */
  function filterSubjects(){
   const selected=classSelect.options[classSelect.selectedIndex];
   const grade=selected&&selected.dataset.grade?Number(selected.dataset.grade):0;
   const major=selected&&selected.dataset.major?Number(selected.dataset.major):0;
   let selectedStillValid=false;
   options.forEach(option=>{
    const key=grade&&major?grade+':'+major:'';
    const mappingAllowed=!!key&&(option.dataset.programs||'').includes('|'+key+'|');
    const generalAllowed=option.dataset.type==='general'&&Number(option.dataset.grade)===grade;
    const allowed=mappingAllowed||generalAllowed;
    option.hidden=!allowed;option.disabled=!allowed||Number(option.dataset.hours)<=0;
    if(option.selected&&allowed)selectedStillValid=true;
   });
   if(subjectSelect.value&&!selectedStillValid)subjectSelect.value='';
   updatePeriodRule();
  }
  classSelect.addEventListener('change',filterSubjects);filterSubjects();
 }
 const times={morning:['۰۷:۳۰ تا ۰۸:۵۰','۰۹:۰۰ تا ۱۰:۲۰','۱۰:۳۰ تا ۱۱:۵۰'],afternoon:['۱۳:۰۰ تا ۱۴:۲۰','۱۴:۳۰ تا ۱۵:۵۰','۱۶:۰۰ تا ۱۷:۲۰']};
 /**
  * تابع selectedHours: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
  * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
  * خروجی/قرارداد: نوع بازگشت صریح در امضای تابع تعریف نشده است؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
  * فایل و ارتباطات: admin/teacher_profile.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
  */
 function selectedHours(){const o=subjectSelect?.options[subjectSelect.selectedIndex];return o?Number(o.dataset.hours||0):0;}
 /**
  * تابع updatePeriodRule: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
  * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
  * خروجی/قرارداد: نوع بازگشت صریح در امضای تابع تعریف نشده است؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
  * فایل و ارتباطات: admin/teacher_profile.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
  */
 function updatePeriodRule(){
  const chosen=subjectSelect?.options[subjectSelect.selectedIndex];
  const isWorkshop=chosen?.dataset.workshop==='1';
  if(coTeacherField)coTeacherField.hidden=!isWorkshop;
  if(coTeacherSelect){coTeacherSelect.disabled=!isWorkshop;if(!isWorkshop)coTeacherSelect.value='0';}
  if(!periodSelect)return;
  const hours=selectedHours(),isFull=Math.abs(hours-8)<0.001,isDouble=Math.abs(hours-4)<0.001;
  Array.from(periodSelect.options).forEach(o=>{const p=Number(o.value);o.disabled=(isDouble&&p===3)||(isFull&&p!==1);o.hidden=o.disabled;o.textContent=(isFull&&p===1)?'کل شیفت (سه زنگ)':['زنگ اول','زنگ دوم','زنگ سوم'][p-1];});
  if(isFull)periodSelect.value='1';else if(isDouble&&Number(periodSelect.value)===3)periodSelect.value='1';
  updateTime();
 }
 /**
  * تابع updateTime: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
  * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
  * خروجی/قرارداد: نوع بازگشت صریح در امضای تابع تعریف نشده است؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
  * فایل و ارتباطات: admin/teacher_profile.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
  */
 function updateTime(){
  if(!shiftSelect||!periodSelect||!hint)return;
  const hours=selectedHours(),isFull=Math.abs(hours-8)<0.001,isDouble=Math.abs(hours-4)<0.001;
  const period=Number(periodSelect.value||1),all=times[shiftSelect.value]||times.morning;
  if(isFull)hint.textContent='شیفت کامل: '+all.join('، ');
  else if(isDouble)hint.textContent='دو زنگ متوالی: '+all[period-1]+' و '+all[period]+' (شروع از زنگ اول یا دوم)';
  else hint.textContent='ساعت انتخاب‌شده: '+all[period-1];
 }
 subjectSelect?.addEventListener('change',updatePeriodRule);shiftSelect?.addEventListener('change',updateTime);periodSelect?.addEventListener('change',updateTime);updatePeriodRule();
})();
</script>
<?php require __DIR__.'/../includes/footer.php'; ?>
