<?php
/**
 * راهنمای فایل: admin/assignments.php
 * مسئولیت: ثبت تخصیص درس، دبیر مشترک و زنگ‌های برنامه، کنترل تداخل و ساعات.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/co_teaching.php, /../includes/footer.php, /../includes/header.php, /../includes/schedule_helpers.php, /workload_helpers.php.
 * جدول‌های اشاره‌شده در SQL این فایل: academic_years, assignment_co_teacher_events, attendance_sessions, grades, majors, personnel_positions, personnel_profiles, program_subjects, school_buildings, school_classes, school_spaces, subjects, teaching_assignments, teaching_schedule, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
require_admin();
require __DIR__.'/workload_helpers.php';
require __DIR__.'/../includes/schedule_helpers.php';
require __DIR__.'/../includes/co_teaching.php';
$pageTitle = 'تخصیص دبیر و برنامه هفتگی';

if (is_post()) {
    verify_csrf();
    $action = post_string('action', 30);
    $returnTeacherId=(int)($_POST['return_teacher_id']??0);
    $returnPath=$returnTeacherId>0 ? 'admin/teacher_profile.php?id='.$returnTeacherId : 'admin/assignments.php';
    try {
        if ($action === 'save') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            $teacherId = (int)($_POST['teacher_user_id'] ?? 0);
            $coTeacherId = (int)($_POST['co_teacher_user_id'] ?? 0);
            $category = post_string('workload_type', 20);
            $dayRaw = $_POST['weekday'] ?? '';
            $day = $dayRaw === '' ? -1 : (int)$dayRaw;
            $shift = post_string('shift', 20);
            $period = (int)($_POST['period_no'] ?? 0);
            $spaceRaw = (int)($_POST['space_id'] ?? 0); $spaceId = $spaceRaw > 0 ? $spaceRaw : null;

            if (!$classId || !$subjectId || !$teacherId) throw new RuntimeException('کلاس، درس و دبیر را انتخاب کنید.');
            if ($spaceId === null) throw new RuntimeException('برای زمان تدریس باید یک کلاس یا کارگاه از بخش ساختمان‌ها انتخاب کنید.');
            if (!in_array($category, ['employed','non_employed'], true)) throw new RuntimeException('نوع ساعت تدریس را انتخاب کنید.');
            validate_school_slot($day, $shift, $period);

            $classProgramStmt = $pdo->prepare('SELECT grade_id,major_id FROM school_classes WHERE id=? AND active=1 LIMIT 1');
            $classProgramStmt->execute([$classId]);
            $classProgram = $classProgramStmt->fetch();
            if (!$classProgram) throw new RuntimeException('کلاس انتخاب‌شده فعال نیست.');
            if (!subject_is_assigned_to_program($pdo, (int)$classProgram['grade_id'], (int)$classProgram['major_id'], $subjectId)) {
                throw new RuntimeException('ابتدا این درس را از بخش «پایه‌ها و رشته‌ها» به برنامه آموزشی پایه و رشته این کلاس اختصاص دهید.');
            }

            $subjectStmt = $pdo->prepare('SELECT weekly_hours,is_workshop FROM subjects WHERE id=? AND active=1');
            $subjectStmt->execute([$subjectId]);
            $subjectInfo = $subjectStmt->fetch(); $hours = $subjectInfo['weekly_hours'] ?? false;
            if ($hours === false) throw new RuntimeException('درس فعال انتخاب کنید.');
            if ((float)$hours <= 0) throw new RuntimeException('ابتدا ساعت هفتگی درس را در بخش مدیریت درس‌ها مشخص کنید.');

            $teacherStmt = $pdo->prepare("SELECT u.id FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id JOIN personnel_positions p ON p.id=pp.position_id WHERE u.id=? AND u.role='teacher' AND u.active=1 AND p.title IN ('دبیر','هنرآموز','هنر آموز','هنر‌آموز') LIMIT 1");
            $teacherStmt->execute([$teacherId]);
            if (!$teacherStmt->fetchColumn()) throw new RuntimeException('دبیر فعال انتخاب کنید.');

            $pdo->beginTransaction();
            // Serialize all assignment mutations per teacher before checking the 24h cap.
            $lockTeacher=$pdo->prepare("SELECT u.id FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id
                JOIN personnel_positions pos ON pos.id=pp.position_id
                WHERE u.id=? AND u.role='teacher' AND u.active=1
                AND pos.title IN ('دبیر','هنرآموز') FOR UPDATE");
            $lockTeacher->execute([$teacherId]);
            if (!$lockTeacher->fetchColumn()) throw new RuntimeException('دبیر فعال انتخاب نشده است.');
            $lockClass=$pdo->prepare('SELECT c.id FROM school_classes c JOIN academic_years ay ON ay.id=c.academic_year_id
                WHERE c.id=? AND c.active=1 AND ay.is_current=1 FOR UPDATE');
            $lockClass->execute([$classId]);
            if (!$lockClass->fetchColumn()) throw new RuntimeException('تخصیص جدید فقط به کلاس سال تحصیلی جاری و فعال مجاز است.');
            $lockSubject=$pdo->prepare('SELECT weekly_hours,is_workshop FROM subjects WHERE id=? AND active=1 FOR UPDATE');
            $lockSubject->execute([$subjectId]);
            $subjectInfo=$lockSubject->fetch();$hours=$subjectInfo['weekly_hours']??false;
            if ($hours===false || (float)$hours<=0) throw new RuntimeException('ساعت هفتگی این درس معتبر نیست.');
            if (!subject_is_assigned_to_program($pdo,(int)$classProgram['grade_id'],(int)$classProgram['major_id'],$subjectId)) {
                throw new RuntimeException('درس به برنامه پایه و رشته این کلاس تخصیص داده نشده است.');
            }
            // A class/subject can have one ACTIVE teacher; previous inactive assignments retain history.
            $other=$pdo->prepare('SELECT id FROM teaching_assignments WHERE class_id=? AND subject_id=? AND teacher_user_id<>? AND active=1 FOR UPDATE');
            $other->execute([$classId,$subjectId,$teacherId]);
            if ($other->fetchColumn()) throw new RuntimeException('این درس برای همین کلاس به دبیر دیگری تخصیص فعال دارد. ابتدا تخصیص قبلی را غیرفعال کنید.');
            $check=$pdo->prepare('SELECT id,active,workload_type,co_teacher_user_id FROM teaching_assignments WHERE class_id=? AND subject_id=? AND teacher_user_id=? FOR UPDATE');
            $check->execute([$classId,$subjectId,$teacherId]);
            $existing=$check->fetch();
            if($existing && !array_key_exists('co_teacher_user_id',$_POST))$coTeacherId=(int)($existing['co_teacher_user_id']??0);
            if ($existing && (int)$existing['active']===1) {
                if ((int)($existing['co_teacher_user_id']??0)!==$coTeacherId) throw new RuntimeException('برای تغییر دبیر دوم از گزینه «ویرایش دبیر دوم» در فهرست تخصیص‌ها استفاده کنید.');
                if ($existing['workload_type']!==$category) throw new RuntimeException('نوع ساعت این تخصیص با مقدار قبلی متفاوت است. برای اصلاح نوع ساعت، ابتدا تخصیص را غیرفعال و مجدداً فعال کنید.');
                $assignmentId=(int)$existing['id'];
            } elseif ($existing) {
                ensure_teacher_workload_capacity($pdo,$teacherId,$category,(float)$hours);
                check_co_teacher($pdo,$coTeacherId,$teacherId,$classId,(int)$existing['id'],(int)$subjectInfo['is_workshop'],$category,(float)$hours);
                $pdo->prepare('UPDATE teaching_assignments SET active=1,workload_type=?,co_teacher_user_id=? WHERE id=?')->execute([$category,$coTeacherId?:null,(int)$existing['id']]);
                $assignmentId=(int)$existing['id'];
            } else {
                ensure_teacher_workload_capacity($pdo,$teacherId,$category,(float)$hours);
                check_co_teacher($pdo,$coTeacherId,$teacherId,$classId,0,(int)$subjectInfo['is_workshop'],$category,(float)$hours);
                $pdo->prepare('INSERT INTO teaching_assignments(class_id,subject_id,teacher_user_id,co_teacher_user_id,workload_type) VALUES(?,?,?,?,?)')
                    ->execute([$classId,$subjectId,$teacherId,$coTeacherId?:null,$category]);
                $assignmentId=(int)$pdo->lastInsertId();
            }
            $periods=add_school_schedule_block($pdo,$assignmentId,$classId,$teacherId,$day,$shift,$period,(float)$hours,$spaceId);
            $pdo->commit();
            set_flash('success','تخصیص و '.count($periods).' زنگ برنامه هفتگی ذخیره شد.');
            redirect($returnPath);
        } elseif ($action === 'set_co_teacher') {
            $assignmentId=(int)($_POST['id']??0);$coTeacherId=(int)($_POST['co_teacher_user_id']??0);
            if($assignmentId<1||$coTeacherId<0)throw new RuntimeException('تخصیص یا دبیر دوم معتبر نیست.');
            $pdo->beginTransaction();
            $q=$pdo->prepare('SELECT ta.*,s.weekly_hours,s.is_workshop,y.is_current FROM teaching_assignments ta JOIN subjects s ON s.id=ta.subject_id JOIN school_classes c ON c.id=ta.class_id JOIN academic_years y ON y.id=c.academic_year_id WHERE ta.id=? FOR UPDATE');
            $q->execute([$assignmentId]);$a=$q->fetch();
            if(!$a || (int)$a['is_current']!==1)throw new RuntimeException('فقط تخصیص سال جاری قابل تغییر است.');
            $old=(int)($a['co_teacher_user_id']??0);
            if($old!==$coTeacherId){
                if($coTeacherId>0)check_co_teacher($pdo,$coTeacherId,(int)$a['teacher_user_id'],(int)$a['class_id'],$assignmentId,(int)$a['is_workshop'],(string)$a['workload_type'],(int)$a['active']===1?(float)$a['weekly_hours']:0.0);
                $pdo->prepare('UPDATE teaching_assignments SET co_teacher_user_id=? WHERE id=?')->execute([$coTeacherId?:null,$assignmentId]);
                $pdo->prepare('INSERT INTO assignment_co_teacher_events(assignment_id,old_teacher_id,new_teacher_id,actor_user_id) VALUES(?,?,?,?)')
                    ->execute([$assignmentId,$old?:null,$coTeacherId?:null,(int)current_user()['id']]);
            }
            $pdo->commit();set_flash('success','دبیر دوم این درس به‌روزرسانی شد؛ هر دو دبیر اکنون به پرونده مشترک دسترسی دارند.');redirect($returnPath);
        } elseif ($action === 'remove_slot') {
            $slotId=(int)($_POST['schedule_id']??0);
            if ($slotId<1) throw new RuntimeException('زمان برنامه معتبر نیست.');
            $pdo->beginTransaction();
            $slotQ=$pdo->prepare('SELECT ts.id,ts.assignment_id,ts.weekday,ts.shift,s.weekly_hours
                FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id
                JOIN subjects s ON s.id=ta.subject_id WHERE ts.id=?');
            $slotQ->execute([$slotId]);$slot=$slotQ->fetch();
            if (!$slot) throw new RuntimeException('زمان برنامه پیدا نشد.');
            $lock=$pdo->prepare('SELECT id FROM teaching_assignments WHERE id=? FOR UPDATE');
            $lock->execute([(int)$slot['assignment_id']]);
            if (!$lock->fetchColumn()) throw new RuntimeException('تخصیص تدریس معتبر نیست.');
            // V5 legacy sessions are not tied to a slot. Do not silently change this timetable.
            $legacy=$pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE assignment_id=? AND schedule_id IS NULL');
            $legacy->execute([(int)$slot['assignment_id']]);
            if ((int)$legacy->fetchColumn()>0) {
                throw new RuntimeException('این تخصیص سوابق قدیمیِ بررسی‌نشده دارد. ابتدا از بخش «سوابق قدیمی» تعیین تکلیف کنید.');
            }
            $block=in_array((float)$slot['weekly_hours'],[4.0,8.0],true);
            if ($block) {
                $slotsQ=$pdo->prepare('SELECT id FROM teaching_schedule WHERE assignment_id=? AND weekday=? AND shift=? FOR UPDATE');
                $slotsQ->execute([(int)$slot['assignment_id'],(int)$slot['weekday'],$slot['shift']]);
            } else {
                $slotsQ=$pdo->prepare('SELECT id FROM teaching_schedule WHERE id=? FOR UPDATE');
                $slotsQ->execute([$slotId]);
            }
            $slotIds=array_map('intval',$slotsQ->fetchAll(PDO::FETCH_COLUMN));
            if (!$slotIds) throw new RuntimeException('زمان برنامه یافت نشد.');
            $marks=implode(',',array_fill(0,count($slotIds),'?'));
            $history=$pdo->prepare("SELECT COUNT(*) FROM attendance_sessions WHERE schedule_id IN ($marks)");
            $history->execute($slotIds);
            if ((int)$history->fetchColumn()>0) {
                throw new RuntimeException('این زنگ یا بخشی از بلوک آن دارای سابقه ثبت حضور است. برای حفظ سوابق، حذف مجاز نیست.');
            }
            $delete=$pdo->prepare("DELETE FROM teaching_schedule WHERE id IN ($marks)");
            $delete->execute($slotIds);
            $pdo->commit();
            set_flash('success',$block?'بلوک کامل برنامه هفتگی حذف شد.':'زنگ برنامه حذف شد.');
            redirect($returnPath);
        } elseif ($action === 'delete_assignment') {
            $assignmentId = (int)($_POST['id'] ?? 0);
            if ($assignmentId <= 0) throw new RuntimeException('شناسه تخصیص معتبر نیست.');
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id FROM teaching_assignments WHERE id=? FOR UPDATE');
            $lock->execute([$assignmentId]);
            if (!$lock->fetchColumn()) throw new RuntimeException('تخصیص تدریس پیدا نشد.');
            // Preserve every recorded session, even if it has no student records yet.
            $history = $pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE assignment_id=?');
            $history->execute([$assignmentId]);
            if ((int)$history->fetchColumn() > 0) {
                throw new RuntimeException('برای این تخصیص سابقه جلسه حضور و غیاب وجود دارد؛ برای حفظ سوابق، حذف کامل مجاز نیست. از غیرفعال‌سازی استفاده کنید.');
            }
            // The schedule is a child of the assignment; delete it explicitly for older schemas too.
            $deleteSchedule = $pdo->prepare('DELETE FROM teaching_schedule WHERE assignment_id=?');
            $deleteSchedule->execute([$assignmentId]);
            $deleteAssignment = $pdo->prepare('DELETE FROM teaching_assignments WHERE id=?');
            $deleteAssignment->execute([$assignmentId]);
            $pdo->commit();
            set_flash('success','تخصیص اشتباه و تمام زمان‌های هفتگی آن حذف شد.');
            redirect($returnPath);
        } elseif ($action === 'change_category') {
            $assignmentId=(int)($_POST['id']??0);
            $category=post_string('workload_type',20);
            if ($assignmentId<1 || !in_array($category,['employed','non_employed'],true)) throw new RuntimeException('تخصیص یا نوع ساعت معتبر نیست.');
            $pdo->beginTransaction();
            $q=$pdo->prepare('SELECT teacher_user_id FROM teaching_assignments WHERE id=?');
            $q->execute([$assignmentId]);$teacherId=(int)$q->fetchColumn();
            if($teacherId<1)throw new RuntimeException('تخصیص یافت نشد.');
            $q=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' FOR UPDATE");
            $q->execute([$teacherId]);if(!$q->fetchColumn())throw new RuntimeException('حساب دبیر معتبر نیست.');
            $q=$pdo->prepare('SELECT ta.workload_type,ta.active,s.weekly_hours,ay.is_current FROM teaching_assignments ta
                JOIN subjects s ON s.id=ta.subject_id JOIN school_classes c ON c.id=ta.class_id
                JOIN academic_years ay ON ay.id=c.academic_year_id WHERE ta.id=? FOR UPDATE');
            $q->execute([$assignmentId]);$row=$q->fetch();
            if(!$row)throw new RuntimeException('تخصیص یافت نشد.');
            if($row['workload_type']!==$category){
                $q=$pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE assignment_id=?');
                $q->execute([$assignmentId]);
                if((int)$q->fetchColumn()>0)throw new RuntimeException('تخصیص دارای سابقه ثبت حضور است؛ برای حفظ سوابق نوع ساعت آن قابل تغییر نیست.');
                if((int)$row['active']===1){
                    if(!(int)$row['is_current'])throw new RuntimeException('ویرایش نوع ساعت تخصیص مربوط به سال‌های گذشته مجاز نیست.');
                    ensure_teacher_workload_capacity($pdo,$teacherId,$category,(float)$row['weekly_hours'],$assignmentId);
                    $q=$pdo->prepare('SELECT ta.co_teacher_user_id,ta.class_id,s.is_workshop FROM teaching_assignments ta JOIN subjects s ON s.id=ta.subject_id WHERE ta.id=?');$q->execute([$assignmentId]);$pair=$q->fetch();
                    if((int)$pair['co_teacher_user_id']>0)check_co_teacher($pdo,(int)$pair['co_teacher_user_id'],$teacherId,(int)$pair['class_id'],$assignmentId,(int)$pair['is_workshop'],$category,(float)$row['weekly_hours']);
                }
                $pdo->prepare('UPDATE teaching_assignments SET workload_type=? WHERE id=?')->execute([$category,$assignmentId]);
            }
            $pdo->commit();set_flash('success','نوع ساعت تخصیص به‌روزرسانی شد.');redirect($returnPath);
        } elseif ($action === 'toggle') {
            $assignmentId=(int)($_POST['id']??0);
            if ($assignmentId<1) throw new RuntimeException('شناسه تخصیص نامعتبر است.');
            $pdo->beginTransaction();
            $s=$pdo->prepare('SELECT ta.*,s.weekly_hours,s.active subject_active,c.grade_id,c.major_id,c.active class_active,c.academic_year_id,ay.is_current
                FROM teaching_assignments ta JOIN subjects s ON s.id=ta.subject_id
                JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_year_id
                WHERE ta.id=?');
            $s->execute([$assignmentId]);$assignment=$s->fetch();
            if (!$assignment) throw new RuntimeException('تخصیص پیدا نشد.');
            // Always acquire teacher lock before assignment lock, just as in save.
            $lockTeacher=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' AND active=1 FOR UPDATE");
            $lockTeacher->execute([(int)$assignment['teacher_user_id']]);
            if (!$lockTeacher->fetchColumn()) throw new RuntimeException('دبیر این تخصیص فعال نیست.');
            // Serialize a reactivation against timetable saves for this class.
            $lockClass=$pdo->prepare('SELECT id FROM school_classes WHERE id=? FOR UPDATE');
            $lockClass->execute([(int)$assignment['class_id']]);
            if (!$lockClass->fetchColumn()) throw new RuntimeException('کلاس تخصیص یافت نشد.');
            $lock=$pdo->prepare('SELECT active FROM teaching_assignments WHERE id=? FOR UPDATE');
            $lock->execute([$assignmentId]);$isActive=(int)$lock->fetchColumn();
            if ($isActive===1) {
                $pdo->prepare('UPDATE teaching_assignments SET active=0 WHERE id=?')->execute([$assignmentId]);
            } else {
                if (!(int)$assignment['class_active'] || !(int)$assignment['subject_active'] || !(int)$assignment['is_current']) {
                    throw new RuntimeException('تنها تخصیص کلاس، درس و سال تحصیلی جاری و فعال قابل فعال‌سازی است.');
                }
                if (!subject_is_assigned_to_program($pdo,(int)$assignment['grade_id'],(int)$assignment['major_id'],(int)$assignment['subject_id'])) {
                    throw new RuntimeException('درس در برنامه پایه و رشته این کلاس فعال نیست.');
                }
                $other=$pdo->prepare('SELECT id FROM teaching_assignments WHERE class_id=? AND subject_id=? AND teacher_user_id<>? AND active=1 FOR UPDATE');
                $other->execute([(int)$assignment['class_id'],(int)$assignment['subject_id'],(int)$assignment['teacher_user_id']]);
                if ($other->fetchColumn()) throw new RuntimeException('برای همین درس و کلاس دبیر فعال دیگری وجود دارد.');
                ensure_teacher_workload_capacity($pdo,(int)$assignment['teacher_user_id'],(string)$assignment['workload_type'],(float)$assignment['weekly_hours']);
                if((int)$assignment['co_teacher_user_id']>0)check_co_teacher($pdo,(int)$assignment['co_teacher_user_id'],(int)$assignment['teacher_user_id'],(int)$assignment['class_id'],$assignmentId,1,(string)$assignment['workload_type'],(float)$assignment['weekly_hours']);
                $slots=$pdo->prepare('SELECT weekday,shift,period_no,space_id FROM teaching_schedule WHERE assignment_id=? AND active=1');
                $slots->execute([$assignmentId]);
                $existingSlots=$slots->fetchAll();
                $roomIds=[];
                foreach ($existingSlots as $slot) {
                    if (empty($slot['space_id'])) throw new RuntimeException('این تخصیص فاقد مکان است؛ برنامه را بررسی کنید.');
                    $roomIds[(int)$slot['space_id']]=(int)$slot['space_id'];
                }
                sort($roomIds,SORT_NUMERIC);
                $roomLock=$pdo->prepare('SELECT sp.id FROM school_spaces sp JOIN school_buildings b ON b.id=sp.building_id WHERE sp.id=? AND sp.active=1 AND b.active=1 FOR UPDATE');
                foreach($roomIds as $spaceId) {
                    $roomLock->execute([$spaceId]);
                    if (!$roomLock->fetchColumn()) throw new RuntimeException('مکان یکی از زنگ‌ها غیرفعال شده است.');
                }
                foreach ($existingSlots as $slot) {
                    assert_schedule_slot_available($pdo,(int)$assignment['class_id'],(int)$assignment['teacher_user_id'],(int)$slot['weekday'],(string)$slot['shift'],(int)$slot['period_no'],$assignmentId,(int)$slot['space_id']);
                    if((int)$assignment['co_teacher_user_id']>0)assert_schedule_slot_available($pdo,(int)$assignment['class_id'],(int)$assignment['co_teacher_user_id'],(int)$slot['weekday'],(string)$slot['shift'],(int)$slot['period_no'],$assignmentId,(int)$slot['space_id']);
                }
                $pdo->prepare('UPDATE teaching_assignments SET active=1 WHERE id=?')->execute([$assignmentId]);
            }
            $pdo->commit();
            set_flash('success','وضعیت تخصیص تغییر کرد.');
            redirect($returnPath);
        }

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('error',$e instanceof RuntimeException ? $e->getMessage() : db_error_message($e));
    }
}

$classes = $pdo->query('SELECT c.id,c.name,c.code,c.grade_id,c.major_id,g.name grade_name,m.title major_title,ay.name year_name FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN academic_years ay ON ay.id=c.academic_year_id WHERE c.active=1 AND ay.is_current=1 ORDER BY ay.is_current DESC,ay.id DESC,g.sort_order,m.title,c.name')->fetchAll();
$subjects = $pdo->query("SELECT s.id,s.title,s.code,s.weekly_hours,s.subject_type,s.is_workshop,s.grade_id,s.major_id,COALESCE((SELECT GROUP_CONCAT(CONCAT(ps.grade_id,':',ps.major_id) SEPARATOR ',') FROM program_subjects ps WHERE ps.subject_id=s.id AND ps.active=1),'') program_pairs FROM subjects s WHERE s.active=1 ORDER BY s.title")->fetchAll();
$programSubjectCount = (int)$pdo->query('SELECT COUNT(*) FROM program_subjects WHERE active=1')->fetchColumn();
$spaces = $pdo->query("SELECT sp.id,sp.name,sp.space_type,b.name building_name FROM school_spaces sp JOIN school_buildings b ON b.id=sp.building_id WHERE sp.active=1 AND b.active=1 ORDER BY b.name,sp.name")->fetchAll();
$teachers = $pdo->query("SELECT u.id,u.first_name,u.last_name,u.username,p.title position_title FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id JOIN personnel_positions p ON p.id=pp.position_id WHERE u.role='teacher' AND u.active=1 AND p.title IN ('دبیر','هنرآموز','هنر آموز','هنر‌آموز') ORDER BY u.last_name,u.first_name")->fetchAll();
$rows = $pdo->query('SELECT ta.*,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,ay.name year_name,s.title subject_title,s.weekly_hours,s.is_workshop,u.id teacher_id,u.first_name teacher_first,u.last_name teacher_last,u.username,co.first_name co_first,co.last_name co_last FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id JOIN academic_years ay ON ay.id=c.academic_year_id JOIN subjects s ON s.id=ta.subject_id JOIN users u ON u.id=ta.teacher_user_id LEFT JOIN users co ON co.id=ta.co_teacher_user_id ORDER BY ta.active DESC,ay.is_current DESC,c.name,s.title,u.last_name')->fetchAll();
$scheduleRows = $pdo->query('SELECT ts.id schedule_id,ts.assignment_id,ts.weekday,ts.shift,ts.period_no,sp.name space_name,b.name building_name FROM teaching_schedule ts LEFT JOIN school_spaces sp ON sp.id=ts.space_id LEFT JOIN school_buildings b ON b.id=sp.building_id WHERE ts.active=1 ORDER BY ts.weekday,ts.shift,ts.period_no')->fetchAll();
$scheduleMap = [];
foreach ($scheduleRows as $slot) $scheduleMap[(int)$slot['assignment_id']][] = $slot;
$days = school_week_days();
$shifts = school_shifts();
require __DIR__.'/../includes/header.php';
?>
<div class="grid">
    <div class="col-4"><section class="card"><h2>تخصیص درس و زمان هفتگی</h2>
        <?php if (!$classes || !$subjects || !$teachers): ?><div class="alert alert-warning">برای ثبت تخصیص، باید کلاس، درس و حساب فعال دبیر یا هنرآموز داشته باشید.</div><?php endif; ?>
        <?php if (!$spaces): ?><div class="alert alert-warning">ابتدا در بخش «ساختمان‌ها و کارگاه‌ها» ساختمان و کلاس/کارگاه فعال تعریف کنید؛ انتخاب مکان برای برنامه هر زنگ الزامی است.</div><?php endif; ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><div class="form-grid">
            <div class="field full"><label>کلاس</label><select name="class_id" required><option value="">انتخاب کنید</option><?php foreach ($classes as $c): ?><option value="<?= $c['id'] ?>" data-grade="<?= (int)$c['grade_id'] ?>" data-major="<?= (int)$c['major_id'] ?>"><?= e(school_class_label($c)) ?></option><?php endforeach; ?></select></div>
            <div class="field full"><label>درس و ساعت هفتگی</label><select name="subject_id" required><option value="">انتخاب کنید</option><?php foreach ($subjects as $s): ?><option value="<?= $s['id'] ?>" data-programs="<?= e('|'.str_replace(',', '|', (string)$s['program_pairs']).'|') ?>" data-type="<?= e($s['subject_type'] ?? '') ?>" data-grade="<?= (int)($s['grade_id'] ?? 0) ?>" data-hours="<?= e($s['weekly_hours']) ?>" data-workshop="<?=(int)$s['is_workshop']?>" <?= (float)$s['weekly_hours'] <= 0 ? 'disabled' : '' ?>><?= e($s['title'].' — '.format_weekly_hours($s['weekly_hours']).' ساعت در هفته'.($s['subject_type']==='general'?' · عمومی':($s['subject_type']==='specialty'?' · تخصصی':''))) ?></option><?php endforeach; ?></select></div>
            <div class="field full"><label>دبیر / هنرآموز</label><select name="teacher_user_id" required><option value="">انتخاب کنید</option><?php foreach ($teachers as $t): ?><option value="<?= $t['id'] ?>"><?= e(full_name($t).' — '.$t['position_title'].' ('.$t['username'].')') ?></option><?php endforeach; ?></select></div>
            <div class="field full"><label>دبیر دوم — فقط برای درس کارگاهی</label><select name="co_teacher_user_id" id="co-teacher-select"><option value="0">بدون دبیر دوم</option><?php foreach($teachers as $t):?><option value="<?=(int)$t['id']?>"><?=e(full_name($t))?></option><?php endforeach;?></select><small>هر دو دبیر، حضور و غیاب و نمرات یکسان و مشترک دارند؛ برنامه فقط یک بار ثبت می‌شود.</small></div>
            <div class="field full"><label>نوع ساعت تدریس</label><select name="workload_type" required><option value="employed">موظف</option><option value="non_employed">غیرموظف</option></select><small>ساعت موظف/غیرموظف در جمع ساعات دبیر محاسبه می‌شود؛ افزودن زنگ جدید به همان تخصیص ساعت موظف را دوباره جمع نمی‌زند.</small></div>
            <div class="field full"><label>ساختمان / کلاس یا کارگاه</label><select name="space_id" required><option value="">انتخاب مکان الزامی است</option><?php foreach ($spaces as $sp): ?><option value="<?= (int)$sp['id'] ?>"><?= e($sp['building_name'].' / '.$sp['name'].' ('.($sp['space_type']==='workshop'?'کارگاه':'کلاس').')') ?></option><?php endforeach; ?></select><small>هر زنگ باید یک مکان فعال داشته باشد. مکان مشترک در یک زمان نمی‌تواند به دو کلاس اختصاص یابد.</small></div>
            <div class="field full"><label>روز هفته</label><select name="weekday" required><option value="">انتخاب روز</option><?php foreach ($days as $dayNo => $dayName): ?><option value="<?= $dayNo ?>"><?= e($dayName) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label>شیفت</label><select name="shift" required><?php foreach ($shifts as $shiftKey => $shiftInfo): ?><option value="<?= e($shiftKey) ?>"><?= e($shiftInfo['label']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label>زنگ شروع / بلوک</label><select name="period_no" id="period-select" required><?php foreach ([1,2,3] as $periodNo): ?><option value="<?= $periodNo ?>"><?= e($shifts['morning']['periods'][$periodNo]['label']) ?></option><?php endforeach; ?></select><small id="period-time-hint">برای درس ۸ ساعته، هر سه زنگ شیفت پر می‌شوند؛ درس ۴ ساعته دو زنگ متوالی می‌گیرد.</small></div>
        </div><div class="actions"><button class="btn" type="submit" <?= (!$classes || !$subjects || !$teachers || !$spaces)?'disabled':'' ?>>ثبت تخصیص و زمان</button></div></form>
        <p class="help-text">درس ۸ ساعته: سه زنگ یک شیفت کامل. درس ۴ ساعته: دو زنگ متوالی؛ شروع از زنگ اول یا دوم. برای این دو نوع فقط یک بلوک هفتگی ثبت می‌شود. سایر ساعت‌ها در هر بار ثبت یک زنگ می‌گیرند و می‌توانند در روزهای دیگر تکرار شوند.</p><?php if ($programSubjectCount===0): ?><div class="alert alert-warning">ابتدا در بخش «پایه‌ها و رشته‌ها» درس‌ها را به پایه و رشته مربوط اختصاص دهید.</div><?php endif; ?>
    </section></div>
    <div class="col-8"><section class="card"><h2>تخصیص‌ها و برنامه‌های هفتگی</h2><div class="table-wrap"><table><thead><tr><th>کلاس</th><th>درس و ساعت هفتگی</th><th>دبیر</th><th>نوع ساعت</th><th>برنامه هفتگی</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr>
            <td><?= e(school_class_label($r)) ?><small class="table-subtext"><?= e($r['year_name'].' · '.$r['class_code']) ?></small></td>
            <td><?= e($r['subject_title']) ?><small class="table-subtext"><?= format_weekly_hours($r['weekly_hours']) ?> ساعت در هفته</small></td>
            <td><?= e(trim($r['teacher_first'].' '.$r['teacher_last'])) ?><?=!empty($r['co_teacher_user_id'])?' + '.e(trim($r['co_first'].' '.$r['co_last'])):''?><small class="table-subtext"><a href="<?= e(url('admin/teacher_profile.php?id='.$r['teacher_id'])) ?>">پروفایل دبیر</a></small></td>
            <td><?= e(workload_category_label($r['workload_type'])) ?></td>
            <td><div class="schedule-chip-list">
                <?php foreach (($scheduleMap[(int)$r['id']] ?? []) as $slot): ?>
                    <div class="schedule-chip"><span><?= e(school_slot_label((int)$slot['weekday'],(string)$slot['shift'],(int)$slot['period_no'])) ?><?= !empty($slot['space_name']) ? ' · '.e(($slot['building_name'] ? $slot['building_name'].' / ' : '').$slot['space_name']) : '' ?></span><form method="post" class="inline-form" onsubmit="return confirm('برای درس‌های ۴ و ۸ ساعته، کل بلوک زنگ‌های همین روز و شیفت حذف می‌شود. ادامه می‌دهید؟')"><?= csrf_field() ?><input type="hidden" name="action" value="remove_slot"><input type="hidden" name="schedule_id" value="<?= (int)$slot['schedule_id'] ?>"><button class="schedule-remove" type="submit" aria-label="حذف زمان">×</button></form></div>
                <?php endforeach; ?>
                <?php if (empty($scheduleMap[(int)$r['id']])): ?><span class="muted">زمان‌بندی نشده</span><?php endif; ?>
            </div></td>
            <td><?= $r['active'] ? '<span class="badge success">فعال</span>' : '<span class="badge">غیرفعال</span>' ?></td>
            <td><?php if((int)$r['is_workshop']===1):?><form class="inline-form" method="post" style="margin-bottom:6px"><?=csrf_field()?><input type="hidden" name="action" value="set_co_teacher"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><select name="co_teacher_user_id" aria-label="دبیر دوم" style="max-width:145px"><option value="0">بدون دبیر دوم</option><?php foreach($teachers as $t):if((int)$t['id']===(int)$r['teacher_user_id'])continue;?><option value="<?=(int)$t['id']?>" <?=(int)($r['co_teacher_user_id']??0)===(int)$t['id']?'selected':''?>><?=e(full_name($t))?></option><?php endforeach;?></select><button class="btn small secondary" type="submit">ویرایش دبیر دوم</button></form><?php else:?><small class="table-subtext">دبیر دوم فقط برای درس کارگاهی</small><?php endif;?><div class="actions" style="display:flex;gap:6px;flex-wrap:wrap"><form class="inline-form" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn small secondary" type="submit"><?= $r['active'] ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?></button></form><form class="inline-form" method="post" onsubmit="return confirm('آیا از حذف کامل این تخصیص و تمام زمان‌های برنامه هفتگی آن مطمئن هستید؟ اگر سابقه حضور و غیاب وجود داشته باشد، سامانه اجازه حذف نمی‌دهد.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_assignment"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn small secondary" type="submit" style="color:#b91c1c;border-color:#fecaca">حذف تخصیص</button></form></div></td>
        </tr><?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="7" class="empty">تخصیص تدریسی ثبت نشده است.</td></tr><?php endif; ?>
    </tbody></table></div></section></div>
</div>
<script>
(function(){
 const classSelect=document.querySelector('select[name="class_id"]');
 const subjectSelect=document.querySelector('select[name="subject_id"]');
 const shiftSelect=document.querySelector('select[name="shift"]');
 const periodSelect=document.querySelector('select[name="period_no"]');
 const hint=document.getElementById('period-time-hint');
 const coSelect=document.getElementById('co-teacher-select');
 if(classSelect&&subjectSelect){
  const options=Array.from(subjectSelect.options).filter(o=>o.value!=='');
  /**
   * تابع filterSubjects: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
   * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
   * خروجی/قرارداد: نوع بازگشت صریح در امضای تابع تعریف نشده است؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
   * فایل و ارتباطات: admin/assignments.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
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
  * فایل و ارتباطات: admin/assignments.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
  */
 function selectedHours(){const o=subjectSelect?.options[subjectSelect.selectedIndex];return o?Number(o.dataset.hours||0):0;}
 /**
  * تابع updatePeriodRule: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
  * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
  * خروجی/قرارداد: نوع بازگشت صریح در امضای تابع تعریف نشده است؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
  * فایل و ارتباطات: admin/assignments.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
  */
 function updatePeriodRule(){
  if(coSelect){const opt=subjectSelect?.options[subjectSelect.selectedIndex];const enabled=opt?.dataset.workshop==='1';coSelect.disabled=!enabled;if(!enabled)coSelect.value='0';}
  if(!periodSelect)return;
  const hours=selectedHours();
  const isFull=Math.abs(hours-8)<0.001;
  const isDouble=Math.abs(hours-4)<0.001;
  Array.from(periodSelect.options).forEach(o=>{const p=Number(o.value);o.disabled=(isDouble&&p===3)||isFull&&p!==1; o.hidden=o.disabled;o.textContent=(isFull&&p===1)?'کل شیفت (سه زنگ)':['زنگ اول','زنگ دوم','زنگ سوم'][p-1];});
  if(isFull)periodSelect.value='1';
  else if(isDouble&&Number(periodSelect.value)===3)periodSelect.value='1';
  updateTime();
 }
 /**
  * تابع updateTime: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
  * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
  * خروجی/قرارداد: نوع بازگشت صریح در امضای تابع تعریف نشده است؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
  * فایل و ارتباطات: admin/assignments.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
  */
 function updateTime(){
  if(!shiftSelect||!periodSelect||!hint)return;
  const hours=selectedHours(), isFull=Math.abs(hours-8)<0.001, isDouble=Math.abs(hours-4)<0.001;
  const period=Number(periodSelect.value||1), all=times[shiftSelect.value]||times.morning;
  if(isFull)hint.textContent='شیفت کامل: '+all.join('، ');
  else if(isDouble)hint.textContent='دو زنگ متوالی: '+all[period-1]+' و '+all[period]+' (شروع از زنگ اول یا دوم)';
  else hint.textContent='ساعت انتخاب‌شده: '+all[period-1];
 }
 subjectSelect?.addEventListener('change',updatePeriodRule);
 shiftSelect?.addEventListener('change',updateTime);periodSelect?.addEventListener('change',updateTime);updatePeriodRule();
})();
</script>
<?php require __DIR__.'/../includes/footer.php'; ?>
