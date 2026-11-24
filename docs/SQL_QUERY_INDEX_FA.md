# نمایهٔ دستورات پایگاه داده و اتصال‌ها

این فهرست از تمامی فراخوانی‌های مستقیم `PDO::prepare/query/exec` در فایل‌های PHP تولید شده است. شماره خط‌ها مربوط به همین نسخه‌اند. برای فهم کامل شرط `WHERE` و پارامترهای bind شده، همان خط و چند خط بعد را در فایل باز کنید.

این نمایه خودکار است؛ دستورهای SQL چندخطی و عبارت‌های ساخته‌شده به‌صورت پویا ممکن است در یک سطر به‌طور کامل تحلیل نشوند.

**527 محل فراخوانی مستقیم PDO**

### `admin/academic_years.php:26`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$previous=$pdo->prepare('SELECT is_current FROM academic_years WHERE id=? FOR UPDATE');`

### `admin/academic_years.php:30`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `if ($current) $pdo->exec('UPDATE academic_years SET is_current=0');`

### `admin/academic_years.php:32`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$stmt = $pdo->prepare('UPDATE academic_years SET name=?, is_current=? WHERE id=?');`

### `admin/academic_years.php:35`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$stmt = $pdo->prepare('INSERT INTO academic_years (name,is_current) VALUES (?,?)');`

### `admin/academic_years.php:42`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$check=$pdo->prepare('SELECT id FROM academic_years WHERE id=? FOR UPDATE');`

### `admin/academic_years.php:45`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$pdo->exec('UPDATE academic_years SET is_current=0');`

### `admin/academic_years.php:46`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `if ($id > 0) { $s=$pdo->prepare('UPDATE academic_years SET is_current=1 WHERE id=?'); $s->execute([$id]); }`

### `admin/academic_years.php:51`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `if (isset($_GET['edit'])) { $s=$pdo->prepare('SELECT * FROM academic_years WHERE id=?'); $s->execute([(int)$_GET['edit']]); $edit=$s->fetch() ?: null;`

### `admin/academic_years.php:52`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, school_classes.
- ابتدای عبارت: `$years = $pdo->query('SELECT ay.*, (SELECT COUNT(*) FROM school_classes c WHERE c.academic_year_id=ay.id) class_count FROM academic_years ay ORDER BY `

### `admin/access_control.php:22`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions.
- ابتدای عبارت: `$positions=$pdo->query("SELECT id,title FROM personnel_positions WHERE active=1 ORDER BY title")->fetchAll();`

### `admin/access_control.php:23`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, users.
- ابتدای عبارت: `$personnel=$pdo->query("SELECT u.id,u.username,u.first_name,u.last_name,COALESCE(pp.custom_position_title,pos.title,'بدون سمت') AS position_title FROM`

### `admin/access_control.php:34`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, users.
- ابتدای عبارت: `$q=$pdo->prepare($kind==='position'?'SELECT id FROM personnel_positions WHERE id=? AND active=1':"SELECT id FROM users WHERE id=? AND role='teacher'")`

### `admin/access_control.php:40`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: admin_position_permissions, admin_user_permissions.
- ابتدای عبارت: `$oldQuery=$pdo->prepare($kind==='position'?'SELECT permission_key FROM admin_position_permissions WHERE position_id=? FOR UPDATE':'SELECT permission_k`

### `admin/access_control.php:44`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: admin_position_permissions.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM admin_position_permissions WHERE position_id=?')->execute([$targetId]);`

### `admin/access_control.php:45`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: admin_position_permissions.
- ابتدای عبارت: `$stmt=$pdo->prepare('INSERT INTO admin_position_permissions(position_id,permission_key) VALUES(?,?)');`

### `admin/access_control.php:48`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: admin_user_permissions.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM admin_user_permissions WHERE user_id=?')->execute([$targetId]);`

### `admin/access_control.php:49`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: admin_user_permissions.
- ابتدای عبارت: `$stmt=$pdo->prepare('INSERT INTO admin_user_permissions(user_id,permission_key,is_allowed) VALUES(?,?,?)');`

### `admin/access_control.php:52`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: admin_position_permissions, admin_user_permissions.
- ابتدای عبارت: `$afterQuery=$pdo->prepare($kind==='position'?'SELECT permission_key FROM admin_position_permissions WHERE position_id=?':'SELECT permission_key,is_all`

### `admin/access_control.php:55`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: admin_permission_audit.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO admin_permission_audit(actor_user_id,subject_kind,subject_id,previous_grants,current_grants) VALUES(?,?,?,?,?)')->execute([`

### `admin/access_control.php:66`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: admin_position_permissions, admin_user_permissions.
- ابتدای عبارت: `$q=$pdo->prepare($kind==='position'?'SELECT permission_key FROM admin_position_permissions WHERE position_id=?':'SELECT permission_key,is_allowed FROM`

### `admin/access_control.php:73`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$profileQuery=$pdo->prepare("SELECT u.id,u.role,u.active,pp.position_id,pos.title AS position_title,pos.active AS position_active`

### `admin/assignments.php:41`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_classes.
- ابتدای عبارت: `$classProgramStmt = $pdo->prepare('SELECT grade_id,major_id FROM school_classes WHERE id=? AND active=1 LIMIT 1');`

### `admin/assignments.php:49`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: subjects.
- ابتدای عبارت: `$subjectStmt = $pdo->prepare('SELECT weekly_hours,is_workshop FROM subjects WHERE id=? AND active=1');`

### `admin/assignments.php:55`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, users.
- ابتدای عبارت: `$teacherStmt = $pdo->prepare("SELECT u.id FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id JOIN personnel_positions p ON p.id=pp.position_id`

### `admin/assignments.php:61`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles, users.
- ابتدای عبارت: `$lockTeacher=$pdo->prepare("SELECT u.id FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id`

### `admin/assignments.php:67`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, school_classes.
- ابتدای عبارت: `$lockClass=$pdo->prepare('SELECT c.id FROM school_classes c JOIN academic_years ay ON ay.id=c.academic_year_id`

### `admin/assignments.php:71`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: subjects.
- ابتدای عبارت: `$lockSubject=$pdo->prepare('SELECT weekly_hours,is_workshop FROM subjects WHERE id=? AND active=1 FOR UPDATE');`

### `admin/assignments.php:79`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$other=$pdo->prepare('SELECT id FROM teaching_assignments WHERE class_id=? AND subject_id=? AND teacher_user_id<>? AND active=1 FOR UPDATE');`

### `admin/assignments.php:82`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$check=$pdo->prepare('SELECT id,active,workload_type,co_teacher_user_id FROM teaching_assignments WHERE class_id=? AND subject_id=? AND teacher_user_i`

### `admin/assignments.php:93`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$pdo->prepare('UPDATE teaching_assignments SET active=1,workload_type=?,co_teacher_user_id=? WHERE id=?')->execute([$category,$coTeacherId?:null,(int)`

### `admin/assignments.php:98`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO teaching_assignments(class_id,subject_id,teacher_user_id,co_teacher_user_id,workload_type) VALUES(?,?,?,?,?)')`

### `admin/assignments.php:110`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, school_classes, subjects, teaching_assignments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT ta.*,s.weekly_hours,s.is_workshop,y.is_current FROM teaching_assignments ta JOIN subjects s ON s.id=ta.subject_id JOIN school`

### `admin/assignments.php:116`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$pdo->prepare('UPDATE teaching_assignments SET co_teacher_user_id=? WHERE id=?')->execute([$coTeacherId?:null,$assignmentId]);`

### `admin/assignments.php:117`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: assignment_co_teacher_events.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO assignment_co_teacher_events(assignment_id,old_teacher_id,new_teacher_id,actor_user_id) VALUES(?,?,?,?)')`

### `admin/assignments.php:125`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$slotQ=$pdo->prepare('SELECT ts.id,ts.assignment_id,ts.weekday,ts.shift,s.weekly_hours`

### `admin/assignments.php:130`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$lock=$pdo->prepare('SELECT id FROM teaching_assignments WHERE id=? FOR UPDATE');`

### `admin/assignments.php:134`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions.
- ابتدای عبارت: `$legacy=$pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE assignment_id=? AND schedule_id IS NULL');`

### `admin/assignments.php:141`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$slotsQ=$pdo->prepare('SELECT id FROM teaching_schedule WHERE assignment_id=? AND weekday=? AND shift=? FOR UPDATE');`

### `admin/assignments.php:144`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$slotsQ=$pdo->prepare('SELECT id FROM teaching_schedule WHERE id=? FOR UPDATE');`

### `admin/assignments.php:150`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions.
- ابتدای عبارت: `$history=$pdo->prepare("SELECT COUNT(*) FROM attendance_sessions WHERE schedule_id IN ($marks)");`

### `admin/assignments.php:155`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$delete=$pdo->prepare("DELETE FROM teaching_schedule WHERE id IN ($marks)");`

### `admin/assignments.php:164`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$lock = $pdo->prepare('SELECT id FROM teaching_assignments WHERE id=? FOR UPDATE');`

### `admin/assignments.php:168`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions.
- ابتدای عبارت: `$history = $pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE assignment_id=?');`

### `admin/assignments.php:174`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$deleteSchedule = $pdo->prepare('DELETE FROM teaching_schedule WHERE assignment_id=?');`

### `admin/assignments.php:176`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$deleteAssignment = $pdo->prepare('DELETE FROM teaching_assignments WHERE id=?');`

### `admin/assignments.php:186`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT teacher_user_id FROM teaching_assignments WHERE id=?');`

### `admin/assignments.php:189`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' FOR UPDATE");`

### `admin/assignments.php:191`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT ta.workload_type,ta.active,s.weekly_hours,ay.is_current FROM teaching_assignments ta`

### `admin/assignments.php:197`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE assignment_id=?');`

### `admin/assignments.php:203`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: subjects, teaching_assignments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT ta.co_teacher_user_id,ta.class_id,s.is_workshop FROM teaching_assignments ta JOIN subjects s ON s.id=ta.subject_id WHERE ta.i`

### `admin/assignments.php:206`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$pdo->prepare('UPDATE teaching_assignments SET workload_type=? WHERE id=?')->execute([$category,$assignmentId]);`

### `admin/assignments.php:213`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$s=$pdo->prepare('SELECT ta.*,s.weekly_hours,s.active subject_active,c.grade_id,c.major_id,c.active class_active,c.academic_year_id,ay.is_current`

### `admin/assignments.php:220`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$lockTeacher=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' AND active=1 FOR UPDATE");`

### `admin/assignments.php:224`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_classes.
- ابتدای عبارت: `$lockClass=$pdo->prepare('SELECT id FROM school_classes WHERE id=? FOR UPDATE');`

### `admin/assignments.php:227`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$lock=$pdo->prepare('SELECT active FROM teaching_assignments WHERE id=? FOR UPDATE');`

### `admin/assignments.php:230`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$pdo->prepare('UPDATE teaching_assignments SET active=0 WHERE id=?')->execute([$assignmentId]);`

### `admin/assignments.php:238`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$other=$pdo->prepare('SELECT id FROM teaching_assignments WHERE class_id=? AND subject_id=? AND teacher_user_id<>? AND active=1 FOR UPDATE');`

### `admin/assignments.php:243`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$slots=$pdo->prepare('SELECT weekday,shift,period_no,space_id FROM teaching_schedule WHERE assignment_id=? AND active=1');`

### `admin/assignments.php:252`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_buildings, school_spaces.
- ابتدای عبارت: `$roomLock=$pdo->prepare('SELECT sp.id FROM school_spaces sp JOIN school_buildings b ON b.id=sp.building_id WHERE sp.id=? AND sp.active=1 AND b.active=`

### `admin/assignments.php:261`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$pdo->prepare('UPDATE teaching_assignments SET active=1 WHERE id=?')->execute([$assignmentId]);`

### `admin/assignments.php:274`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, grades, majors, school_classes.
- ابتدای عبارت: `$classes = $pdo->query('SELECT c.id,c.name,c.code,c.grade_id,c.major_id,g.name grade_name,m.title major_title,ay.name year_name FROM school_classes c `

### `admin/assignments.php:275`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: program_subjects, subjects.
- ابتدای عبارت: `$subjects = $pdo->query("SELECT s.id,s.title,s.code,s.weekly_hours,s.subject_type,s.is_workshop,s.grade_id,s.major_id,COALESCE((SELECT GROUP_CONCAT(CO`

### `admin/assignments.php:276`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: program_subjects.
- ابتدای عبارت: `$programSubjectCount = (int)$pdo->query('SELECT COUNT(*) FROM program_subjects WHERE active=1')->fetchColumn();`

### `admin/assignments.php:277`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_buildings, school_spaces.
- ابتدای عبارت: `$spaces = $pdo->query("SELECT sp.id,sp.name,sp.space_type,b.name building_name FROM school_spaces sp JOIN school_buildings b ON b.id=sp.building_id WH`

### `admin/assignments.php:278`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, users.
- ابتدای عبارت: `$teachers = $pdo->query("SELECT u.id,u.first_name,u.last_name,u.username,p.title position_title FROM users u JOIN personnel_profiles pp ON pp.user_id=`

### `admin/assignments.php:279`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, grades, majors, school_classes, subjects, teaching_assignments, users.
- ابتدای عبارت: `$rows = $pdo->query('SELECT ta.*,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,ay.name year_name,s.title subject_title,s.w`

### `admin/assignments.php:280`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_buildings, school_spaces, teaching_schedule.
- ابتدای عبارت: `$scheduleRows = $pdo->query('SELECT ts.id schedule_id,ts.assignment_id,ts.weekday,ts.shift,ts.period_no,sp.name space_name,b.name building_name FROM t`

### `admin/attendance_settings.php:17`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: allow_only_scheduled_day, attendance_policy_settings.
- ابتدای عبارت: `$stmt = $pdo->prepare('INSERT INTO attendance_policy_settings (id,allow_only_scheduled_day) VALUES (1,?) ON DUPLICATE KEY UPDATE allow_only_scheduled_`

### `admin/attendance_settings.php:22`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_policy_settings.
- ابتدای عبارت: `$enabled = (int)$pdo->query('SELECT allow_only_scheduled_day FROM attendance_policy_settings WHERE id=1')->fetchColumn() === 1;`

### `admin/audit_log.php:18`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$rows=$pdo->query("SELECT al.*,actor.first_name actor_first,actor.last_name actor_last,st.student_code,st.first_name student_first,st.last_name studen`

### `admin/audit_log.php:24`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$rows=$pdo->query("SELECT al.*,p.first_name person_first,p.last_name person_last,actor.first_name actor_first,actor.last_name actor_last`

### `admin/audit_log.php:28`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$rows=$pdo->query("SELECT h.*,st.student_code,st.first_name student_first,st.last_name student_last,`

### `admin/audit_log.php:34`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$rows=$pdo->query("SELECT ev.*,st.student_code,st.first_name student_first,st.last_name student_last,`

### `admin/audit_log.php:40`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$rows=$pdo->query("SELECT al.*,ses.session_date,ses.session_no,c.name class_name,g.name grade_name,m.title major_title,sub.title subject_title,`

### `admin/class_report.php:18`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, grades, majors, school_classes.
- ابتدای عبارت: `$classStmt = $pdo->prepare('SELECT c.id,c.name,c.code,c.active,g.name grade_name,m.title major_title,ay.name year_name FROM school_classes c JOIN grad`

### `admin/class_report.php:28`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$summaryStmt = $pdo->prepare("SELECT COUNT(*) total_count,SUM(ar.status='present') present_count,SUM(ar.status='absent') absent_count,SUM(ar.status='l`

### `admin/class_report.php:48`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$rosterStmt = $pdo->prepare($rosterSql);`

### `admin/class_report.php:56`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$detailStmt = $pdo->prepare($detailSql);`

### `admin/class_report.php:59`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, users.
- ابتدای عبارت: `$teachers = $pdo->query("SELECT u.id,u.first_name,u.last_name FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id JOIN personnel_positions p ON`

### `admin/classes.php:14`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_classes.
- ابتدای عبارت: `$oldStmt=$pdo->prepare('SELECT academic_year_id,grade_id,major_id FROM school_classes WHERE id=? FOR UPDATE');`

### `admin/classes.php:19`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_class_history, students, teaching_assignments.
- ابتدای عبارت: `$history=$pdo->prepare('SELECT (SELECT COUNT(*) FROM teaching_assignments WHERE class_id=?) + (SELECT COUNT(*) FROM student_class_history WHERE class_`

### `admin/classes.php:23`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: school_classes.
- ابتدای عبارت: `$s=$pdo->prepare('UPDATE school_classes SET academic_year_id=?,grade_id=?,major_id=?,name=?,code=? WHERE id=?');`

### `admin/classes.php:26`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: school_classes.
- ابتدای عبارت: `}else{$s=$pdo->prepare('INSERT INTO school_classes(academic_year_id,grade_id,major_id,name,code) VALUES(?,?,?,?,?)');$s->execute([$year,$grade,$major,`

### `admin/classes.php:27`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_classes.
- ابتدای عبارت: `if(isset($_GET['edit'])){$s=$pdo->prepare('SELECT * FROM school_classes WHERE id=?');$s->execute([(int)$_GET['edit']]);$edit=$s->fetch()?:null;}`

### `admin/classes.php:28`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, grades, majors, school_classes, students.
- ابتدای عبارت: `$years=$pdo->query('SELECT * FROM academic_years ORDER BY is_current DESC,id DESC')->fetchAll();$grades=$pdo->query('SELECT * FROM grades ORDER BY sor`

### `admin/course_grades.php:19`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT DISTINCT s.id,s.first_name,s.last_name,s.student_code`

### `admin/course_grades.php:39`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: course_grade_audit, students, users.
- ابتدای عبارت: `<?php $q=$pdo->prepare('SELECT a.*,u.first_name,u.last_name,s.first_name student_first,s.last_name student_last FROM course_grade_audit a JOIN users u`

### `admin/data_cleanup.php:29`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$st=$pdo->prepare("SELECT password_hash FROM users WHERE id=? AND role='admin' AND active=1");$st->execute([(int)$actor['id']]);`

### `admin/data_cleanup.php:55`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$st=$pdo->prepare($sql);$st->execute($args);$rows=$st->fetchAll();`

### `admin/data_cleanup.php:62`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$st=$pdo->prepare("SELECT id,{$def['label']} AS entity_name{$extraClassColumns} FROM {$def['table']} WHERE id=? AND {$def['where']} LIMIT 1");`

### `admin/data_cleanup.php:70`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: administrative_deletions, users.
- ابتدای عبارت: `$recent=$pdo->query('SELECT d.entity_type,d.entity_id,d.operation,d.performed_at,u.first_name,u.last_name FROM administrative_deletions d JOIN users u`

### `admin/discipline_categories.php:25`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: discipline_categories.
- ابتدای عبارت: `$q=$pdo->prepare('UPDATE discipline_categories SET title=?,point_delta=?,description=? WHERE id=?');`

### `admin/discipline_categories.php:27`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_categories.
- ابتدای عبارت: `if(!$q->rowCount()){$q=$pdo->prepare('SELECT id FROM discipline_categories WHERE id=?');$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeExce`

### `admin/discipline_categories.php:29`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: discipline_categories.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO discipline_categories(title,point_delta,description,created_by) VALUES(?,?,?,?)')->execute([$title,$value,$description!==''`

### `admin/discipline_categories.php:33`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: discipline_categories.
- ابتدای عبارت: `$q=$pdo->prepare('UPDATE discipline_categories SET active=1-active WHERE id=?');$q->execute([$id]);if(!$q->rowCount())throw new RuntimeException('مورد`

### `admin/discipline_categories.php:37`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_categories.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id FROM discipline_categories WHERE id=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('مو`

### `admin/discipline_categories.php:38`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_incidents.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT COUNT(*) FROM discipline_incidents WHERE category_id=?');$q->execute([$id]);if((int)$q->fetchColumn()>0)throw new RuntimeExce`

### `admin/discipline_categories.php:39`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: discipline_categories.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM discipline_categories WHERE id=?')->execute([$id]);$pdo->commit();set_flash('success','مورد فاقد سابقه حذف شد.');`

### `admin/discipline_categories.php:44`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_categories.
- ابتدای عبارت: `$edit=null;if(isset($_GET['edit'])){$q=$pdo->prepare('SELECT * FROM discipline_categories WHERE id=?');$q->execute([(int)$_GET['edit']]);$edit=$q->fet`

### `admin/discipline_categories.php:45`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_categories, discipline_incidents.
- ابتدای عبارت: `$rows=$pdo->query('SELECT dc.*, (SELECT COUNT(*) FROM discipline_incidents i WHERE i.category_id=dc.id) usage_count FROM discipline_categories dc ORDE`

### `admin/discipline_scopes.php:18`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, users.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT u.id FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id LEFT JOIN personnel_positions pos ON pos.id=pp.position_id WH`

### `admin/discipline_scopes.php:20`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, school_classes.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT c.id FROM school_classes c JOIN academic_years y ON y.id=c.academic_year_id WHERE c.id=? AND c.active=1 AND y.is_current=1 FO`

### `admin/discipline_scopes.php:21`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: discipline_staff_classes, granted_by.
- ابتدای عبارت: `if($action==='grant') $pdo->prepare('INSERT INTO discipline_staff_classes(user_id,class_id,granted_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE granted_b`

### `admin/discipline_scopes.php:22`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: discipline_staff_classes.
- ابتدای عبارت: `elseif($action==='revoke') $pdo->prepare('DELETE FROM discipline_staff_classes WHERE user_id=? AND class_id=?')->execute([$staffId,$classId]);`

### `admin/discipline_scopes.php:28`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, users.
- ابتدای عبارت: `$staff=$pdo->query("SELECT u.id,u.first_name,u.last_name,COALESCE(NULLIF(pp.custom_position_title,''),pos.title,'بدون سمت') position_title FROM users `

### `admin/discipline_scopes.php:30`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, discipline_staff_classes, grades, majors, school_classes, users.
- ابتدای عبارت: `$scopes=$pdo->query('SELECT sc.user_id,sc.class_id,CONCAT_WS(CHAR(32),u.first_name,u.last_name) staff_name,c.name class_name,g.name grade_name,m.title`

### `admin/export_report.php:14`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$stmt=$pdo->prepare($sql);$stmt->execute($params);`

### `admin/import.php:37`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_classes.
- ابتدای عبارت: `if($classCode!==''){$c=$pdo->prepare('SELECT id FROM school_classes WHERE code=? AND active=1 LIMIT 1');$c->execute([$classCode]);$found=$c->fetchColu`

### `admin/import.php:38`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,active FROM students WHERE student_code=? FOR UPDATE');$q->execute([$code]);$existingStudent=$q->fetch();`

### `admin/import.php:41`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$s=$pdo->prepare('UPDATE students SET first_name=?,last_name=?,national_code=?,active=1 WHERE id=?');`

### `admin/import.php:44`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_accounts SET auth_version=auth_version+1 WHERE student_id=?')->execute([$existing]);`

### `admin/import.php:46`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_accounts, users.
- ابتدای عبارت: `$pdo->prepare("UPDATE users u JOIN student_accounts sa ON sa.user_id=u.id SET u.first_name=?,u.last_name=? WHERE sa.student_id=? AND u.role='student'"`

### `admin/import.php:52`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$s=$pdo->prepare('INSERT INTO students(student_code,first_name,last_name,national_code,class_id,active) VALUES(?,?,?,?,NULL,1)');`

### `admin/import.php:61`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,role FROM users WHERE username=?');$q->execute([$username]);$existing=$q->fetch();`

### `admin/import.php:63`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `if($existing){if($password!==''&&strlen($password)<10)throw new RuntimeException('رمز عبور جدید باید حداقل ۱۰ نویسه باشد.');if($password!==''){$s=$pdo`

### `admin/import.php:64`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `else{if(strlen($password)<10)throw new RuntimeException('برای دبیر جدید، رمز عبور حداقل ۱۰ نویسه لازم است.');$s=$pdo->prepare("INSERT INTO users(usern`

### `admin/import.php:66`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT id FROM users WHERE username=? AND role='teacher'");`

### `admin/import.php:68`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles.
- ابتدای عبارت: `$q=$pdo->prepare("INSERT IGNORE INTO personnel_profiles(user_id,position_id)`

### `admin/import.php:71`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles.
- ابتدای عبارت: `$pdo->prepare("UPDATE personnel_profiles pp JOIN personnel_positions pos ON pos.title='دبیر'`

### `admin/legacy_sessions.php:23`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,assignment_id,session_no,session_date,schedule_id FROM attendance_sessions WHERE id=? FOR UPDATE');`

### `admin/legacy_sessions.php:26`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,assignment_id,weekday,period_no,shift FROM teaching_schedule WHERE id=? FOR UPDATE');`

### `admin/legacy_sessions.php:33`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id FROM attendance_sessions WHERE schedule_id=? AND session_date=? AND id<>? LIMIT 1 FOR UPDATE');`

### `admin/legacy_sessions.php:36`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions.
- ابتدای عبارت: `$pdo->prepare('UPDATE attendance_sessions SET schedule_id=? WHERE id=? AND schedule_id IS NULL')->execute([$slotId,$sessionId]);`

### `admin/legacy_sessions.php:37`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: legacy_session_link_log.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO legacy_session_link_log(session_id,new_schedule_id,linked_by) VALUES(?,?,?)')`

### `admin/legacy_sessions.php:47`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$rows=$pdo->query("SELECT ses.id,ses.assignment_id,ses.session_date,ses.session_no,`

### `admin/legacy_sessions.php:54`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions.
- ابتدای عبارت: `$total=(int)$pdo->query('SELECT COUNT(*) FROM attendance_sessions WHERE schedule_id IS NULL')->fetchColumn();`

### `admin/legacy_sessions.php:55`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$slotQuery=$pdo->prepare('SELECT ts.id,ts.weekday,ts.shift,ts.period_no,ts.active,`

### `admin/locations.php:25`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: school_buildings.
- ابتدای عبارت: `$stmt = $pdo->prepare('UPDATE school_buildings SET name=?,address=? WHERE id=?');`

### `admin/locations.php:28`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: school_buildings.
- ابتدای عبارت: `$stmt = $pdo->prepare('INSERT INTO school_buildings(name,address) VALUES(?,?)');`

### `admin/locations.php:40`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_buildings.
- ابتدای عبارت: `$buildingCheck = $pdo->prepare('SELECT id FROM school_buildings WHERE id=? AND active=1');`

### `admin/locations.php:44`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: school_spaces.
- ابتدای عبارت: `$stmt = $pdo->prepare('UPDATE school_spaces SET building_id=?,name=?,space_type=? WHERE id=?');`

### `admin/locations.php:47`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: school_spaces.
- ابتدای عبارت: `$stmt = $pdo->prepare('INSERT INTO school_spaces(building_id,name,space_type) VALUES(?,?,?)');`

### `admin/locations.php:53`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_buildings.
- ابتدای عبارت: `$check = $pdo->prepare('SELECT active FROM school_buildings WHERE id=?');`

### `admin/locations.php:58`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_spaces, teaching_assignments, teaching_schedule.
- ابتدای عبارت: `$used = $pdo->prepare('SELECT COUNT(*) FROM teaching_schedule ts JOIN school_spaces sp ON sp.id=ts.space_id JOIN teaching_assignments ta ON ta.id=ts.a`

### `admin/locations.php:62`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: school_buildings.
- ابتدای عبارت: `$stmt = $pdo->prepare('UPDATE school_buildings SET active=1-active WHERE id=?');`

### `admin/locations.php:67`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_spaces.
- ابتدای عبارت: `$check = $pdo->prepare('SELECT active FROM school_spaces WHERE id=?');`

### `admin/locations.php:72`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments, teaching_schedule.
- ابتدای عبارت: `$used = $pdo->prepare('SELECT COUNT(*) FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id WHERE ts.space_id=? AND ts.act`

### `admin/locations.php:76`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: school_spaces.
- ابتدای عبارت: `$stmt = $pdo->prepare('UPDATE school_spaces SET active=1-active WHERE id=?');`

### `admin/locations.php:86`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_buildings, school_spaces.
- ابتدای عبارت: `$buildings = $pdo->query('SELECT b.*,COUNT(sp.id) space_count FROM school_buildings b LEFT JOIN school_spaces sp ON sp.building_id=b.id GROUP BY b.id `

### `admin/locations.php:87`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_buildings, school_spaces.
- ابتدای عبارت: `$spaces = $pdo->query('SELECT sp.*,b.name building_name FROM school_spaces sp JOIN school_buildings b ON b.id=sp.building_id ORDER BY b.name,sp.name')`

### `admin/majors.php:12`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: active, majors, program_subjects, subjects.
- ابتدای عبارت: `if (is_post()) { verify_csrf(); $action=post_string('action',30); try { if ($action==='save') { $id=(int)($_POST['id']??0); $title=post_string('title'`

### `admin/majors.php:13`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: majors.
- ابتدای عبارت: `if(isset($_GET['edit'])){$s=$pdo->prepare('SELECT * FROM majors WHERE id=?');$s->execute([(int)$_GET['edit']]);$edit=$s->fetch()?:null;}`

### `admin/majors.php:14`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: majors, school_classes.
- ابتدای عبارت: `$rows=$pdo->query('SELECT m.*, (SELECT COUNT(*) FROM school_classes c WHERE c.major_id=m.id) class_count FROM majors m ORDER BY m.title')->fetchAll();`

### `admin/missing_attendance.php:22`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT ts.id schedule_id,ts.weekday,ts.shift,ts.period_no,ta.id assignment_id,`

### `admin/panel_activation.php:21`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: panel_activation_settings.
- ابتدای عبارت: `$pdo->prepare('UPDATE panel_activation_settings SET student_enabled=?,staff_enabled=?,updated_by=? WHERE id=1')->execute([$student,$staff,(int)$actor[`

### `admin/personnel_attendance.php:59`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare($sql);$q->execute($args);$rows=$q->fetchAll();`

### `admin/program_profile.php:17`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: grades, majors.
- ابتدای عبارت: `$profileStmt = $pdo->prepare('SELECT g.id grade_id,g.name grade_name,m.id major_id,m.title major_title,m.active major_active FROM grades g CROSS JOIN `

### `admin/program_profile.php:33`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: subjects.
- ابتدای عبارت: `$subjectStmt = $pdo->prepare('SELECT id,subject_type,grade_id,major_id FROM subjects WHERE id=? AND active=1');`

### `admin/program_profile.php:44`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: program_subjects.
- ابتدای عبارت: `$existingStmt = $pdo->prepare('SELECT id,active FROM program_subjects WHERE grade_id=? AND major_id=? AND subject_id=? LIMIT 1');`

### `admin/program_profile.php:51`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: program_subjects.
- ابتدای عبارت: `$update = $pdo->prepare('UPDATE program_subjects SET active=1 WHERE id=?');`

### `admin/program_profile.php:54`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: program_subjects.
- ابتدای عبارت: `$insert = $pdo->prepare('INSERT INTO program_subjects(grade_id,major_id,subject_id,active) VALUES(?,?,?,1)');`

### `admin/program_profile.php:62`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: program_subjects, subjects.
- ابتدای عبارت: `$mappingStmt = $pdo->prepare('SELECT ps.subject_id,s.subject_type FROM program_subjects ps JOIN subjects s ON s.id=ps.subject_id WHERE ps.id=? AND ps.`

### `admin/program_profile.php:68`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_classes, teaching_assignments.
- ابتدای عبارت: `$usageStmt = $pdo->prepare('SELECT COUNT(*) FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id WHERE c.grade_id=? AND c.major_id=?`

### `admin/program_profile.php:73`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: program_subjects.
- ابتدای عبارت: `$remove = $pdo->prepare('UPDATE program_subjects SET active=0 WHERE id=?');`

### `admin/program_profile.php:83`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$summaryStmt = $pdo->prepare("SELECT`

### `admin/program_profile.php:96`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$subjectsStmt = $pdo->prepare("SELECT ps.id mapping_id,s.id subject_id,s.title,s.code,s.weekly_hours,s.subject_type,s.grade_id subject_grade_id,s.majo`

### `admin/program_profile.php:112`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: subjects.
- ابتدای عبارت: `$availableStmt = $pdo->prepare("SELECT s.id,s.title,s.weekly_hours,s.code FROM subjects s`

### `admin/programs.php:30`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$rows = $pdo->query($sql)->fetchAll();`

### `admin/readiness.php:31`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `function scalar_int(PDO $pdo,string $sql):int { return (int)$pdo->query($sql)->fetchColumn(); }`

### `admin/readiness.php:55`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->query("SELECT ta.id,sub.title,sub.weekly_hours,c.name class_name,g.name grade_name,m.title major_title,COUNT(ts.id) scheduled`

### `admin/reports.php:21`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$summary = $pdo->prepare("SELECT COUNT(*) total, SUM(ar.status='present') present_count, SUM(ar.status='absent') absent_count, SUM(ar.status='late') l`

### `admin/reports.php:48`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$classStmt = $pdo->prepare($classSql);`

### `admin/reports.php:52`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, grades, majors, school_classes.
- ابتدای عبارت: `$classes = $pdo->query('SELECT c.id,c.name,c.code,g.name grade_name,m.title major_title,ay.name year_name FROM school_classes c JOIN grades g ON g.id=`

### `admin/reports.php:53`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, users.
- ابتدای عبارت: `$teachers = $pdo->query("SELECT u.id,u.first_name,u.last_name FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id JOIN personnel_positions p ON`

### `admin/school_settings.php:23`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: school_name, school_settings.
- ابتدای عبارت: `$stmt=$pdo->prepare('INSERT INTO school_settings(id,school_name,school_address,school_phone,updated_by) VALUES(1,?,?,?,?) ON DUPLICATE KEY UPDATE scho`

### `admin/staff_registrations.php:34`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: admin_position_permissions.
- ابتدای عبارت: `$rows=$pdo->query("SELECT r.id,r.first_name,r.last_name,r.national_code,r.personnel_code,r.mobile,r.emergency_mobile,r.status,r.mobile_verified_at,r.o`

### `admin/student_accounts.php:28`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,student_code,national_code,first_name,last_name,active FROM students WHERE id=? FOR UPDATE');`

### `admin/student_accounts.php:32`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_accounts, users.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT sa.user_id,sa.student_id,u.active,u.role,u.username FROM student_accounts sa JOIN users u ON u.id=sa.user_id WHERE sa.student`

### `admin/student_accounts.php:41`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id FROM users WHERE username=? FOR UPDATE');$q->execute([$username]);`

### `admin/student_accounts.php:44`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,active) VALUES (?,?,'student',?,?,1)")`

### `admin/student_accounts.php:47`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO student_accounts(student_id,user_id,provisioned_by) VALUES(?,?,?)')`

### `admin/student_accounts.php:56`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND role='student'")`

### `admin/student_accounts.php:58`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_accounts SET must_change_password=1,auth_version=auth_version+1,last_password_reset_at=NOW() WHERE student_id=?')`

### `admin/student_accounts.php:63`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$pdo->prepare("UPDATE users SET active=? WHERE id=? AND role='student'")->execute([$newActive,$userId]);`

### `admin/student_accounts.php:64`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_accounts SET auth_version=auth_version+1 WHERE student_id=?')->execute([$studentId]);`

### `admin/student_accounts.php:70`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_account_events.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO student_account_events(student_id,user_id,event_type,actor_user_id) VALUES(?,?,?,?)')`

### `admin/student_accounts.php:117`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$stmt=$pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();`

### `admin/student_accounts.php:118`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, grades, majors, school_classes.
- ابتدای عبارت: `$classes=$pdo->query("SELECT c.id,c.name,g.name grade_name,m.title major_title,ay.name year_name FROM school_classes c JOIN grades g ON g.id=c.grade_i`

### `admin/student_accounts.php:127`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$eventQ=$pdo->prepare($eventsSql);$eventQ->execute($eventsParams);$recentEvents=$eventQ->fetchAll();`

### `admin/student_login_settings.php:22`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_login_settings.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_login_settings SET otp_login_enabled=? WHERE id=1')->execute([$enabled]);`

### `admin/student_login_settings.php:27`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_login_settings.
- ابتدای عبارت: `$enabled=(int)$pdo->query('SELECT otp_login_enabled FROM student_login_settings WHERE id=1')->fetchColumn()===1;`

### `admin/student_registrations.php:14`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$summary=$pdo->query("SELECT`

### `admin/student_registrations.php:24`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$rows=$pdo->query("SELECT r.id,r.status,r.mobile,r.mobile_owner,r.created_at,r.updated_at,r.expires_at,r.verified_at,r.completed_at,cp.mobile AS conta`

### `admin/student_registrations.php:31`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, school_classes, students.
- ابتدای عبارت: `$allNational=$pdo->query("SELECT s.id,s.national_code,c.grade_id,c.major_id,ay.is_current, s.active FROM students s LEFT JOIN school_classes c ON c.id`

### `admin/student_registrations.php:41`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$contactDupRows=$pdo->query("SELECT s.id,s.first_name,s.last_name,c.name AS class_name,g.name AS grade_name,m.title AS major_title,`

### `admin/student_registrations.php:51`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_contact_profiles.
- ابتدای عبارت: `$legacyPrimaryGuardianCount=(int)$pdo->query("SELECT COUNT(*) FROM student_contact_profiles WHERE mobile_owner='guardian'")->fetchColumn();`

### `admin/students.php:30`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$s=$pdo->prepare('UPDATE students SET student_code=?,first_name=?,last_name=?,national_code=? WHERE id=?');`

### `admin/students.php:33`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$check=$pdo->prepare('SELECT id FROM students WHERE id=?');$check->execute([$id]);`

### `admin/students.php:37`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$s=$pdo->prepare('INSERT INTO students(student_code,first_name,last_name,national_code,class_id) VALUES(?,?,?,?,NULL)');`

### `admin/students.php:44`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_accounts, users.
- ابتدای عبارت: `$pdo->prepare("UPDATE users u JOIN student_accounts sa ON sa.user_id=u.id SET u.first_name=?,u.last_name=? WHERE sa.student_id=? AND u.role='student'"`

### `admin/students.php:52`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$pdo->prepare('SELECT id FROM students WHERE id=? FOR UPDATE')->execute([$studentToggleId]);`

### `admin/students.php:53`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$pdo->prepare('UPDATE students SET active=1-active WHERE id=?')->execute([$studentToggleId]);`

### `admin/students.php:54`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_accounts SET auth_version=auth_version+1 WHERE student_id=?')->execute([$studentToggleId]);`

### `admin/students.php:64`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `if(isset($_GET['edit'])){$s=$pdo->prepare('SELECT * FROM students WHERE id=?');$s->execute([(int)$_GET['edit']]);$edit=$s->fetch()?:null;}`

### `admin/students.php:65`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, grades, majors, school_classes, students.
- ابتدای عبارت: `$q=trim((string)($_GET['q']??''));$classFilter=(int)($_GET['class_id']??0);$where=[];$params=[];if($q!==''){$where[]='(s.student_code LIKE ? OR s.firs`

### `admin/subjects.php:36`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: grades.
- ابتدای عبارت: `$gradeCheck = $pdo->prepare('SELECT id FROM grades WHERE id=?');`

### `admin/subjects.php:41`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: majors.
- ابتدای عبارت: `$majorCheck = $pdo->prepare('SELECT id FROM majors WHERE id=? AND active=1');`

### `admin/subjects.php:53`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: subjects.
- ابتدای عبارت: `$oldStmt = $pdo->prepare('SELECT weekly_hours,subject_type,grade_id,major_id,is_workshop FROM subjects WHERE id=? FOR UPDATE');`

### `admin/subjects.php:63`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT COUNT(*) FROM teaching_assignments WHERE subject_id=? AND co_teacher_user_id IS NOT NULL');$q->execute([$id]);`

### `admin/subjects.php:68`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions, teaching_assignments, teaching_schedule.
- ابتدای عبارت: `$scheduledStmt = $pdo->prepare('SELECT (SELECT COUNT(*) FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id WHERE ta.subj`

### `admin/subjects.php:82`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$mismatch = $pdo->prepare($sql);`

### `admin/subjects.php:91`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, school_classes, teaching_assignments.
- ابتدای عبارت: `$affectedStmt = $pdo->prepare('SELECT member.teacher_id AS teacher_user_id,ta.workload_type,COUNT(*) assignment_count FROM teaching_assignments ta JOI`

### `admin/subjects.php:97`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$teacherStmt = $pdo->prepare("SELECT first_name,last_name FROM users WHERE id=? AND role='teacher'");`

### `admin/subjects.php:104`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: subjects.
- ابتدای عبارت: `$s = $pdo->prepare('UPDATE subjects SET title=?,code=?,weekly_hours=?,subject_type=?,grade_id=?,major_id=?,is_workshop=? WHERE id=?');`

### `admin/subjects.php:109`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: subjects.
- ابتدای عبارت: `$s = $pdo->prepare('INSERT INTO subjects(title,code,weekly_hours,subject_type,grade_id,major_id,is_workshop) VALUES(?,?,?,?,?,?,?)');`

### `admin/subjects.php:118`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: subjects.
- ابتدای عبارت: `$s = $pdo->prepare('UPDATE subjects SET active=1-active WHERE id=?');`

### `admin/subjects.php:130`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: subjects.
- ابتدای عبارت: `$s = $pdo->prepare('SELECT * FROM subjects WHERE id=?');`

### `admin/subjects.php:134`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: grades.
- ابتدای عبارت: `$grades = $pdo->query('SELECT id,name FROM grades ORDER BY sort_order,id')->fetchAll();`

### `admin/subjects.php:135`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: majors.
- ابتدای عبارت: `$majors = $pdo->query('SELECT id,title FROM majors WHERE active=1 ORDER BY title')->fetchAll();`

### `admin/subjects.php:136`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: grades, majors, program_subjects, subjects, teaching_assignments.
- ابتدای عبارت: `$rows = $pdo->query("SELECT s.*,(SELECT COUNT(*) FROM teaching_assignments ta WHERE ta.subject_id=s.id AND ta.active=1) assign_count,(SELECT COUNT(*) `

### `admin/teacher_profile.php:17`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$teacherStmt = $pdo->prepare("SELECT * FROM users WHERE id=? AND role='teacher' LIMIT 1");`

### `admin/teacher_profile.php:30`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$classes = $pdo->query("SELECT c.id,c.name,c.code,c.grade_id,c.major_id,g.name grade_name,m.title major_title,ay.name year_name`

### `admin/teacher_profile.php:33`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: program_subjects, subjects.
- ابتدای عبارت: `$subjects = $pdo->query("SELECT s.id,s.title,s.code,s.weekly_hours,s.subject_type,s.is_workshop,s.grade_id,s.major_id,COALESCE((SELECT GROUP_CONCAT(CO`

### `admin/teacher_profile.php:34`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_buildings, school_spaces.
- ابتدای عبارت: `$spaces = $pdo->query("SELECT sp.id,sp.name,sp.space_type,b.name building_name FROM school_spaces sp JOIN school_buildings b ON b.id=sp.building_id WH`

### `admin/teacher_profile.php:35`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$assignmentStmt = $pdo->prepare('SELECT ta.*,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,ay.name year_name,s.title subje`

### `admin/teacher_profile.php:41`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_buildings, school_spaces, teaching_assignments, teaching_schedule.
- ابتدای عبارت: `$scheduleStmt = $pdo->prepare('SELECT ts.id schedule_id,ts.assignment_id,ts.weekday,ts.shift,ts.period_no,sp.name space_name,b.name building_name FROM`

### `admin/teachers.php:19`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions.
- ابتدای عبارت: `$positions = $pdo->query("SELECT id,title FROM personnel_positions WHERE active=1 ORDER BY id")->fetchAll();`

### `admin/teachers.php:20`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, users.
- ابتدای عبارت: `$staff = $pdo->query("SELECT u.id,u.first_name,u.last_name,u.username,p.title position_title FROM users u LEFT JOIN personnel_profiles pp ON pp.user_i`

### `admin/teachers.php:32`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `if($managerId>0) { $chk=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' AND active=1");$chk->execute([$managerId]);if(!$chk->fetchCo`

### `admin/teachers.php:47`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles.
- ابتدای عبارت: `$oldManagerStmt=$pdo->prepare('SELECT manager_user_id FROM personnel_profiles WHERE user_id=? FOR UPDATE');`

### `admin/teachers.php:53`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions.
- ابتدای عبارت: `$safePositionStmt=$pdo->prepare('SELECT title FROM personnel_positions WHERE id=? AND active=1');`

### `admin/teachers.php:59`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, users.
- ابتدای عبارت: `$target=$pdo->prepare("SELECT pp.position_id,pos.title FROM users u LEFT JOIN personnel_profiles pp ON pp.user_id=u.id LEFT JOIN personnel_positions p`

### `admin/teachers.php:72`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT manager_user_id FROM personnel_profiles WHERE user_id=? FOR UPDATE');$q->execute([$cursor]);`

### `admin/teachers.php:76`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions.
- ابتدای عبارت: `if($custom!=='') { $st=$pdo->prepare('SELECT id FROM personnel_positions WHERE title=?');$st->execute([$custom]);$found=(int)$st->fetchColumn(); if(!$`

### `admin/teachers.php:78`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$previousPhone=null; if($id>0){$oldPhoneQuery=$pdo->prepare('SELECT phone FROM users WHERE id=? FOR UPDATE');$oldPhoneQuery->execute([$id]);$previousP`

### `admin/teachers.php:80`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `if($password!=='') { if(strlen($password)<10) throw new RuntimeException('رمز عبور جدید باید حداقل ۱۰ نویسه باشد.'); $st=$pdo->prepare("UPDATE users S`

### `admin/teachers.php:81`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `else { $st=$pdo->prepare("UPDATE users SET username=?,first_name=?,last_name=?,phone=? WHERE id=? AND role='teacher'");$st->execute([$username,$first,`

### `admin/teachers.php:82`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `} else { $st=$pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,phone) VALUES(?,?,'teacher',?,?,?)");$st->execute([$use`

### `admin/teachers.php:83`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles, position_id.
- ابتدای عبارت: `$st=$pdo->prepare('INSERT INTO personnel_profiles(user_id,position_id,manager_user_id,personnel_code,notes,attendance_shift) VALUES(?,?,?,?,?,?) ON DU`

### `admin/teachers.php:84`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles.
- ابتدای عبارت: `$pdo->prepare('UPDATE personnel_profiles SET national_code=?,emergency_mobile=? WHERE user_id=?')->execute([$nationalCode,$emergencyPhone,$id]);`

### `admin/teachers.php:86`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles.
- ابتدای عبارت: `if($previousPhone!==null && (string)$previousPhone!==$phone) $pdo->prepare('UPDATE personnel_profiles SET mobile_verified_at=NULL WHERE user_id=?')->e`

### `admin/teachers.php:87`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions.
- ابتدای عبارت: `$positionQuery=$pdo->prepare('SELECT title FROM personnel_positions WHERE id=? AND active=1 FOR UPDATE');`

### `admin/teachers.php:92`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: personnel_workdays.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM personnel_workdays WHERE user_id=?')->execute([$id]);`

### `admin/teachers.php:93`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: personnel_workdays.
- ابتدای عبارت: `$ins=$pdo->prepare('INSERT INTO personnel_workdays(user_id,weekday) VALUES(?,?)');`

### `admin/teachers.php:100`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, users.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT pp.position_id,pos.title FROM users u LEFT JOIN personnel_profiles pp ON pp.user_id=u.id LEFT JOIN personnel_positions pos ON`

### `admin/teachers.php:103`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$pdo->prepare("UPDATE users SET active=1-active WHERE id=? AND role='teacher'")->execute([(int)($_POST['id']??0)]);set_flash('success','وضعیت پرسنل تغ`

### `admin/teachers.php:106`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles, personnel_workdays, users.
- ابتدای عبارت: `if(isset($_GET['edit'])) { $st=$pdo->prepare("SELECT u.*,pp.position_id,pp.manager_user_id,pp.personnel_code,pp.national_code,pp.emergency_mobile,pp.m`

### `admin/teachers.php:107`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, teaching_assignments, users.
- ابتدای عبارت: `$q=trim((string)($_GET['q']??''));$sql="SELECT u.*,pp.position_id,pp.manager_user_id,pp.personnel_code,pp.national_code,pp.emergency_mobile,pp.mobile_`

### `admin/weekly_program.php:16`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$currentYearId=(int)$pdo->query('SELECT id FROM academic_years WHERE is_current=1 ORDER BY id DESC LIMIT 1')->fetchColumn();`

### `admin/weekly_program.php:17`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: grades.
- ابتدای عبارت: `$grades = $pdo->query('SELECT id,name FROM grades ORDER BY sort_order,id')->fetchAll();`

### `admin/weekly_program.php:18`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: majors.
- ابتدای عبارت: `$majors = $pdo->query('SELECT id,title FROM majors WHERE active=1 ORDER BY title')->fetchAll();`

### `admin/weekly_program.php:19`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$classes = $pdo->query("SELECT c.id,c.name,c.code,c.academic_year_id,c.grade_id,c.major_id,`

### `admin/weekly_program.php:68`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q = $pdo->prepare("SELECT ts.weekday,ts.shift,ts.period_no,s.title subject_title,u.first_name,u.last_name,`

### `admin/workload_helpers.php:22`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$stmt = $pdo->prepare("SELECT`

### `admin/workload_helpers.php:59`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$stmt = $pdo->prepare($sql);`

### `admin/workload_helpers.php:125`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: program_subjects.
- ابتدای عبارت: `$pdo->prepare('UPDATE program_subjects SET active=0 WHERE subject_id=?')->execute([$subjectId]);`

### `admin/workload_helpers.php:129`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: majors.
- ابتدای عبارت: `$majors = $pdo->query('SELECT id FROM majors WHERE active=1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);`

### `admin/workload_helpers.php:135`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: active, program_subjects.
- ابتدای عبارت: `$upsert = $pdo->prepare('INSERT INTO program_subjects(grade_id,major_id,subject_id,active) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE active=1');`

### `admin/workload_helpers.php:150`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: program_subjects.
- ابتدای عبارت: `$stmt = $pdo->prepare('SELECT 1 FROM program_subjects WHERE grade_id=? AND major_id=? AND subject_id=? AND active=1 LIMIT 1');`

### `create_admin.php:12`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$count = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();`

### `create_admin.php:36`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$stmt = $pdo->prepare("INSERT INTO users (username,password_hash,role,first_name,last_name,active) VALUES (?,?, 'admin',?,?,1)");`

### `includes/admin_permissions.php:203`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: admin_position_permissions, personnel_positions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT ap.permission_key FROM admin_position_permissions ap JOIN personnel_positions pos ON pos.id=ap.position_id AND pos.active=1 W`

### `includes/admin_permissions.php:207`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: admin_user_permissions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT permission_key,is_allowed FROM admin_user_permissions WHERE user_id=?');`

### `includes/admin_permissions.php:306`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: admin_user_permissions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT 1 FROM admin_user_permissions WHERE user_id=? AND is_allowed=1 LIMIT 1');`

### `includes/admin_permissions.php:311`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: admin_position_permissions, personnel_positions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT 1 FROM admin_position_permissions ap JOIN personnel_positions pos ON pos.id=ap.position_id AND pos.active=1 WHERE ap.position`

### `includes/app.php:52`
- نوع: تنظیم؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$pdo->exec("SET time_zone = '+03:30'");`

### `includes/app.php:199`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$stmt = $pdo->prepare('SELECT u.id, u.username, u.role, u.first_name, u.last_name, u.active,`

### `includes/auth_security.php:36`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: login_rate_limits.
- ابتدای عبارت: `$pdo->prepare('INSERT IGNORE INTO login_rate_limits(rate_key,window_started) VALUES(?,?)')->execute([$key,$now]);`

### `includes/auth_security.php:37`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: login_rate_limits.
- ابتدای عبارت: `$q = $pdo->prepare('SELECT attempts,window_started,locked_until FROM login_rate_limits WHERE rate_key=? FOR UPDATE');`

### `includes/auth_security.php:42`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: login_rate_limits.
- ابتدای عبارت: `$pdo->prepare('UPDATE login_rate_limits SET attempts=0,window_started=?,locked_until=NULL WHERE rate_key=?')->execute([$now,$key]);`

### `includes/auth_security.php:60`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: login_rate_limits.
- ابتدای عبارت: `$pdo->prepare('INSERT IGNORE INTO login_rate_limits(rate_key,window_started) VALUES(?,?)')->execute([$key,$now]);`

### `includes/auth_security.php:61`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: login_rate_limits.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT attempts,window_started FROM login_rate_limits WHERE rate_key=? FOR UPDATE');`

### `includes/auth_security.php:65`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: login_rate_limits.
- ابتدای عبارت: `$pdo->prepare('UPDATE login_rate_limits SET attempts=?,window_started=?,locked_until=? WHERE rate_key=?')`

### `includes/auth_security.php:80`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: login_rate_limits.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM login_rate_limits WHERE rate_key=?')->execute([$keys[1]]);`

### `includes/cleanup_test_teacher.php:28`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$st = $pdo->prepare($sql);`

### `includes/cleanup_test_teacher.php:73`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$st=$pdo->prepare('SELECT COUNT(*) FROM teaching_assignments WHERE (teacher_user_id=? AND co_teacher_user_id IS NOT NULL) OR co_teacher_user_id=?');`

### `includes/cleanup_test_teacher.php:87`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: information_schema.
- ابتدای عبارت: `$st=$pdo->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE`

### `includes/cleanup_test_teacher.php:98`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$st=$pdo->prepare("SELECT COUNT(*) FROM $table WHERE $col=?");`

### `includes/cleanup_test_teacher.php:118`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT id,role FROM users WHERE id=? AND role='teacher' FOR UPDATE");`

### `includes/cleanup_test_teacher.php:121`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,teacher_user_id,co_teacher_user_id FROM teaching_assignments WHERE teacher_user_id=? OR co_teacher_user_id=? FOR UPDATE');`

### `includes/cleanup_test_teacher.php:145`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `foreach ($byAssignments as $sql) $pdo->prepare($sql)->execute([$teacherId]);`

### `includes/cleanup_test_teacher.php:158`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `] as $sql) $pdo->prepare($sql)->execute([$teacherId]);`

### `includes/cleanup_test_teacher.php:167`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: assignment_co_teacher_events.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT COUNT(*) FROM assignment_co_teacher_events WHERE $column=?");`

### `includes/cleanup_test_teacher.php:175`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$st=$pdo->prepare("DELETE FROM users WHERE id=? AND role='teacher'");`

### `includes/cleanup_test_teacher.php:179`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: administrative_deletions.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO administrative_deletions(entity_type,entity_id,operation,counts_summary,performed_by) VALUES(?,?,?,?,?)')`

### `includes/co_teaching.php:42`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles, users.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT u.id FROM users u JOIN personnel_profiles pp ON pp.user_id=u.id JOIN personnel_positions p ON p.id=pp.position_id WHERE u.id=`

### `includes/co_teaching.php:45`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT weekday,shift,period_no,space_id FROM teaching_schedule WHERE assignment_id=? AND active=1');`

### `includes/course_grades.php:99`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `return $pdo->query("SELECT ta.id,ta.class_id,sub.title subject_title,c.name class_name,g.name grade_name,m.title major_title,y.name year_name,`

### `includes/course_grades.php:111`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$st=$pdo->prepare("SELECT ta.id,ta.class_id,sub.title subject_title,c.name class_name,g.name grade_name,m.title major_title,y.name year_name`

### `includes/course_grades.php:129`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$st=$pdo->prepare("SELECT ta.id,ta.class_id,ta.teacher_user_id,ta.co_teacher_user_id,ta.active,c.active class_active,`

### `includes/course_grades.php:153`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: course_grade_audit.
- ابتدای عبارت: `$st=$pdo->prepare('INSERT INTO course_grade_audit(assignment_id,student_id,assessment_id,action,old_value,new_value,explanation,actor_user_id) VALUES(`

### `includes/course_grades.php:172`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: course_assessments.
- ابتدای عبارت: `$q=$pdo->prepare('INSERT INTO course_assessments(assignment_id,title,assessment_type,held_on,max_score,weight,created_by) VALUES(?,?,?,?,?,?,?)');`

### `includes/course_grades.php:192`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: course_assessments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT * FROM course_assessments WHERE id=? FOR UPDATE');$q->execute([$assessmentId]);$a=$q->fetch();`

### `includes/course_grades.php:195`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: course_grade_audit.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT COUNT(*) FROM course_grade_audit WHERE assessment_id=? AND action IN ('mark_set','mark_clear')");$q->execute([$assessmentId])`

### `includes/course_grades.php:197`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: course_assessments.
- ابتدای عبارت: `$pdo->prepare('UPDATE course_assessments SET title=?,assessment_type=?,held_on=?,max_score=?,weight=? WHERE id=?')->execute([$title,$type,$date,$max,$`

### `includes/course_grades.php:214`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: course_assessments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT * FROM course_assessments WHERE id=? FOR UPDATE');$q->execute([$assessmentId]);$assessment=$q->fetch();`

### `includes/course_grades.php:218`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id FROM students WHERE class_id=? AND active=1 ORDER BY id FOR UPDATE');`

### `includes/course_grades.php:229`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: course_marks.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT student_id,score FROM course_marks WHERE assessment_id=? FOR UPDATE');$q->execute([$assessmentId]);`

### `includes/course_grades.php:237`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: course_marks.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM course_marks WHERE assessment_id=? AND student_id=?')->execute([$assessmentId,$studentId]);`

### `includes/course_grades.php:239`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: course_marks, score.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO course_marks(assessment_id,student_id,score,created_by,updated_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE score=VALUES(s`

### `includes/course_grades.php:264`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id FROM students WHERE id=? AND class_id=? AND active=1 FOR UPDATE');$q->execute([$studentId,(int)$assignment['class_id']]);`

### `includes/course_grades.php:267`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_class_history.
- ابتدای عبارت: `$membership=$pdo->prepare('SELECT class_id FROM student_class_history WHERE student_id=? AND valid_from<=? AND (valid_until IS NULL OR valid_until>?) `

### `includes/course_grades.php:271`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: course_grade_adjustments.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO course_grade_adjustments(assignment_id,student_id,delta,reason,occurred_on,created_by) VALUES(?,?,?,?,?,?)')->execute([$ass`

### `includes/course_grades.php:288`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: course_grade_adjustments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT * FROM course_grade_adjustments WHERE id=? FOR UPDATE');$q->execute([$adjustmentId]);$a=$q->fetch();`

### `includes/course_grades.php:292`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: course_grade_adjustments.
- ابتدای عبارت: `$pdo->prepare('UPDATE course_grade_adjustments SET voided_at=NOW(),voided_by=?,void_reason=? WHERE id=?')->execute([(int)$actor['id'],trim($reason),$a`

### `includes/course_grades.php:306`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: course_assessments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT * FROM course_assessments WHERE assignment_id=? ORDER BY held_on,id');`

### `includes/course_grades.php:312`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: course_marks.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT m.student_id,m.assessment_id,m.score FROM course_marks m`

### `includes/course_grades.php:317`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT ga.*,u.first_name author_first,u.last_name author_last`

### `includes/data_cleanup.php:46`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$st=$pdo->prepare("SELECT COUNT(*) FROM $table WHERE $column=?");$st->execute([$id]);return (int)$st->fetchColumn();`

### `includes/data_cleanup.php:99`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT is_current FROM academic_years WHERE id=?');`

### `includes/data_cleanup.php:122`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT id FROM {$def['table']} WHERE id=? AND {$def['where']} FOR UPDATE");$q->execute([$id]);`

### `includes/data_cleanup.php:130`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$st=$pdo->prepare('SELECT user_id FROM student_accounts WHERE student_id=? FOR UPDATE');$st->execute([$id]);$studentUser=(int)($st->fetchColumn()?:0);`

### `includes/data_cleanup.php:149`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `foreach($steps as $sql){$pdo->prepare($sql)->execute([$id]);}`

### `includes/data_cleanup.php:151`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$role=$pdo->prepare('SELECT role FROM users WHERE id=? FOR UPDATE');$role->execute([$studentUser]);`

### `includes/data_cleanup.php:154`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: student_login_otp_requests.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM student_login_otp_requests WHERE user_id=?')->execute([$studentUser]);`

### `includes/data_cleanup.php:155`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM users WHERE id=? AND role=\'student\'')->execute([$studentUser]);`

### `includes/data_cleanup.php:157`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM students WHERE id=?')->execute([$id]);`

### `includes/data_cleanup.php:160`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$currentQ=$pdo->prepare('SELECT is_current FROM academic_years WHERE id=? FOR UPDATE');`

### `includes/data_cleanup.php:166`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `if($type==='assignment')$pdo->prepare('DELETE FROM teaching_schedule WHERE assignment_id=?')->execute([$id]);`

### `includes/data_cleanup.php:167`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$st=$pdo->prepare("DELETE FROM {$def['table']} WHERE id=? AND {$def['where']}");$st->execute([$id]);`

### `includes/data_cleanup.php:171`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: administrative_deletions.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO administrative_deletions(entity_type,entity_id,operation,counts_summary,performed_by) VALUES(?,?,?,?,?)')`

### `includes/discipline.php:22`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$rows=$pdo->query('SELECT id FROM academic_years WHERE is_current=1 LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);`

### `includes/discipline.php:63`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_classes, teaching_assignments.
- ابتدای عبارت: `$st=$pdo->prepare("SELECT 1 FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id`

### `includes/discipline.php:69`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_staff_classes.
- ابتدای عبارت: `$st=$pdo->prepare("SELECT 1 FROM discipline_staff_classes ds`

### `includes/discipline.php:88`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `return $pdo->query("SELECT c.id,c.name, g.name grade_name,m.title major_title`

### `includes/discipline.php:94`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$st=$pdo->prepare("SELECT DISTINCT c.id,c.name,g.name grade_name,m.title major_title`

### `includes/discipline.php:117`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_incidents.
- ابتدای عبارت: `$st=$pdo->prepare('SELECT COALESCE(SUM(point_delta_snapshot),0) delta,COUNT(*) cases FROM discipline_incidents WHERE student_id=? AND academic_year_id`

### `includes/discipline.php:135`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, school_classes, students.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT s.id,s.class_id,s.active,c.academic_year_id,c.active class_active,y.is_current FROM students s JOIN school_classes c ON c.id=`

### `includes/discipline.php:141`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_class_history.
- ابتدای عبارت: `$membership=$pdo->prepare('SELECT class_id FROM student_class_history WHERE student_id=? AND valid_from<=? AND (valid_until IS NULL OR valid_until>?) `

### `includes/discipline.php:147`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_categories.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,title,point_delta FROM discipline_categories WHERE id=? AND active=1 FOR UPDATE');$q->execute([$categoryId]);$category=$q-`

### `includes/discipline.php:149`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: discipline_incidents.
- ابتدای عبارت: `$q=$pdo->prepare('INSERT INTO discipline_incidents(student_id,class_id,academic_year_id,category_id,category_title_snapshot,point_delta_snapshot,occur`

### `includes/discipline.php:152`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: discipline_incident_events.
- ابتدای عبارت: `$pdo->prepare("INSERT INTO discipline_incident_events(incident_id,action,actor_user_id) VALUES(?,'created',?)")->execute([$id,(int)$actor['id']]);`

### `includes/discipline.php:169`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_incidents.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,voided_at FROM discipline_incidents WHERE id=? FOR UPDATE');$q->execute([$incidentId]);$row=$q->fetch();`

### `includes/discipline.php:171`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: discipline_incidents.
- ابتدای عبارت: `$pdo->prepare('UPDATE discipline_incidents SET voided_at=NOW(),voided_by=?,void_reason=? WHERE id=?')->execute([(int)$actor['id'],$reason,$incidentId]`

### `includes/discipline.php:172`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: discipline_incident_events.
- ابتدای عبارت: `$pdo->prepare("INSERT INTO discipline_incident_events(incident_id,action,actor_user_id,explanation) VALUES(?,'voided',?,?)")->execute([$incidentId,(in`

### `includes/discipline_page.php:37`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_categories.
- ابتدای عبارت: `$students=[];$cases=[];$categories=$pdo->query('SELECT id,title,point_delta FROM discipline_categories WHERE active=1 ORDER BY title')->fetchAll();`

### `includes/discipline_page.php:39`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_incidents, students.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT s.id,s.first_name,s.last_name,s.student_code,COALESCE(SUM(IF(di.voided_at IS NULL,di.point_delta_snapshot,0)),0) score_delta,`

### `includes/discipline_page.php:41`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_incidents, students, users.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT di.*,s.first_name,s.last_name,u.first_name author_first,u.last_name author_last FROM discipline_incidents di JOIN students s `

### `includes/panel_activation.php:22`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: panel_activation_settings.
- ابتدای عبارت: `$row=$pdo->query('SELECT student_enabled,staff_enabled FROM panel_activation_settings WHERE id=1')->fetch();`

### `includes/personnel_attendance_helpers.php:21`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles.
- ابتدای عبارت: `$rows=$pdo->query('SELECT user_id,manager_user_id FROM personnel_profiles')->fetchAll();`

### `includes/personnel_attendance_helpers.php:46`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles.
- ابتدای عبارت: `$stmt=$pdo->prepare('SELECT manager_user_id FROM personnel_profiles WHERE user_id=? FOR UPDATE');`

### `includes/personnel_attendance_helpers.php:85`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles.
- ابتدای عبارت: `$p=$pdo->prepare('SELECT pp.attendance_shift,pos.title FROM personnel_profiles pp LEFT JOIN personnel_positions pos ON pos.id=pp.position_id WHERE pp.`

### `includes/personnel_attendance_helpers.php:89`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, school_classes, teaching_assignments, teaching_schedule.
- ابتدای عبارت: `$s=$pdo->prepare('SELECT 1 FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id JOIN school_classes c ON c.id=ta.class_id `

### `includes/personnel_attendance_helpers.php:93`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_workdays.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT COUNT(*) FROM personnel_workdays WHERE user_id=?');$q->execute([$staffId]);`

### `includes/personnel_attendance_helpers.php:95`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_workdays.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT 1 FROM personnel_workdays WHERE user_id=? AND weekday=?');$q->execute([$staffId,$weekday]);`

### `includes/personnel_attendance_helpers.php:142`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' AND active=1 FOR UPDATE");`

### `includes/personnel_attendance_helpers.php:148`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_attendance.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT * FROM personnel_attendance WHERE user_id=? AND attendance_date=? FOR UPDATE');`

### `includes/personnel_attendance_helpers.php:163`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: personnel_attendance, status.
- ابتدای عبارت: `$q=$pdo->prepare('INSERT INTO personnel_attendance(user_id,attendance_date,status,check_in,check_out,note,recorded_by) VALUES(?,?,?,?,?,?,?) ON DUPLIC`

### `includes/personnel_attendance_helpers.php:166`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: personnel_attendance_change_log.
- ابتدای عبارت: `$q=$pdo->prepare('INSERT INTO personnel_attendance_change_log(user_id,attendance_date,old_status,new_status,changed_by) VALUES(?,?,?,?,?)');`

### `includes/personnel_attendance_helpers.php:169`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: personnel_attendance_event_log.
- ابتدای عبارت: `$q=$pdo->prepare('INSERT INTO personnel_attendance_event_log(user_id,attendance_date,old_status,new_status,old_check_in,old_check_out,new_check_in,new`

### `includes/personnel_import.php:70`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,role FROM users WHERE username=? FOR UPDATE');$q->execute([$username]);$existing=$q->fetch();`

### `includes/personnel_import.php:77`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT id FROM users WHERE username=? AND role='teacher' AND active=1");$q->execute([$manager]);$managerId=(int)$q->fetchColumn();`

### `includes/personnel_import.php:82`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT manager_user_id FROM personnel_profiles WHERE user_id=? FOR UPDATE');$q->execute([$cursor]);$cursor=(int)$q->fetchColumn();}`

### `includes/personnel_import.php:84`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,active FROM personnel_positions WHERE title=? FOR UPDATE');$q->execute([$position]);$positionRow=$q->fetch();`

### `includes/personnel_import.php:87`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions.
- ابتدای عبارت: `else{$q=$pdo->prepare('INSERT INTO personnel_positions(title,is_system,active) VALUES(?,0,1)');$q->execute([$position]);$positionId=(int)$pdo->lastIns`

### `includes/personnel_import.php:89`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles.
- ابتدای عبارت: `if($code!==''){$q=$pdo->prepare('SELECT user_id FROM personnel_profiles WHERE personnel_code=? AND user_id<>?');$q->execute([$code,$id]);if($q->fetchC`

### `includes/personnel_import.php:92`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$pdo->prepare($sql)->execute($args);`

### `includes/personnel_import.php:94`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,phone,active) VALUES(?,?,'teacher',?,?,?,?)")`

### `includes/personnel_import.php:98`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles, position_id.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO personnel_profiles(user_id,position_id,manager_user_id,personnel_code,notes,attendance_shift) VALUES(?,?,?,?,?,?) ON DUPLIC`

### `includes/personnel_import.php:100`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: personnel_workdays.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM personnel_workdays WHERE user_id=?')->execute([$id]);`

### `includes/personnel_import.php:101`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: personnel_workdays.
- ابتدای عبارت: `if(!in_array($position,['دبیر','هنرآموز'],true))foreach($days as $d)$pdo->prepare('INSERT INTO personnel_workdays(user_id,weekday) VALUES(?,?)')->exec`

### `includes/schedule_helpers.php:86`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_policy_settings.
- ابتدای عبارت: `$stmt = $pdo->query('SELECT allow_only_scheduled_day FROM attendance_policy_settings WHERE id=1 LIMIT 1');`

### `includes/schedule_helpers.php:185`
- نوع: اجرای SQL؛ دستور ممکن است در خط بعد آغاز شود؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$stmt = $pdo->prepare($sql);`

### `includes/schedule_helpers.php:262`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$existingStmt = $pdo->prepare('SELECT weekday,shift,period_no FROM teaching_schedule WHERE assignment_id=? AND active=1 ORDER BY period_no');`

### `includes/schedule_helpers.php:281`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT COUNT(*) FROM teaching_schedule WHERE assignment_id=? AND active=1');`

### `includes/schedule_helpers.php:320`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$teacherLock = $pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' AND active=1 FOR UPDATE");`

### `includes/schedule_helpers.php:323`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_classes.
- ابتدای عبارت: `$classLock = $pdo->prepare('SELECT id FROM school_classes WHERE id=? AND active=1 FOR UPDATE');`

### `includes/schedule_helpers.php:330`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_buildings, school_spaces.
- ابتدای عبارت: `$spaceLock = $pdo->prepare('SELECT sp.id FROM school_spaces sp JOIN school_buildings b ON b.id=sp.building_id WHERE sp.id=? AND sp.active=1 AND b.acti`

### `includes/schedule_helpers.php:334`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$existingStmt = $pdo->prepare('SELECT id,active FROM teaching_schedule WHERE assignment_id=? AND weekday=? AND shift=? AND period_no=? LIMIT 1');`

### `includes/schedule_helpers.php:342`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT co_teacher_user_id FROM teaching_assignments WHERE id=? FOR UPDATE');`

### `includes/schedule_helpers.php:345`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$lock=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='teacher' AND active=1 FOR UPDATE");`

### `includes/schedule_helpers.php:350`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$stmt = $pdo->prepare('UPDATE teaching_schedule SET active=1,space_id=? WHERE id=?');`

### `includes/schedule_helpers.php:353`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: teaching_schedule.
- ابتدای عبارت: `$stmt = $pdo->prepare('INSERT INTO teaching_schedule(assignment_id,weekday,shift,period_no,space_id,active) VALUES(?,?,?,?,?,1)');`

### `includes/school_profile.php:25`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_settings.
- ابتدای عبارت: `$row = $pdo->query('SELECT school_name,school_address,school_phone FROM school_settings WHERE id=1 LIMIT 1')->fetch();`

### `includes/staff_registration_service.php:105`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, staff_registration_requests.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT r.*,p.title AS position_title FROM staff_registration_requests r JOIN personnel_positions p ON p.id=r.position_id WHERE r.id=`

### `includes/staff_registration_service.php:119`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_events.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO staff_registration_events(request_id,event_type,actor_user_id) VALUES(?,?,?)')->execute([$id,$event,$actor]);`

### `includes/staff_registration_service.php:137`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id FROM personnel_positions WHERE id=? AND active=1 FOR UPDATE');`

### `includes/staff_registration_service.php:140`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,status,national_code,personnel_code,mobile,otp_sent_at,otp_expires_at,expires_at,created_at FROM staff_registration_reques`

### `includes/staff_registration_service.php:152`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$q=$pdo->prepare("UPDATE staff_registration_requests SET first_name=?,last_name=?,position_id=?,mobile=?,emergency_mobile=?,session_digest=?,status='o`

### `includes/staff_registration_service.php:155`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$q=$pdo->prepare("INSERT INTO staff_registration_requests(first_name,last_name,national_code,personnel_code,position_id,mobile,emergency_mobile,sessio`

### `includes/staff_registration_service.php:188`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$pdo->prepare('UPDATE staff_registration_requests SET otp_digest=?,otp_sent_at=NOW(),otp_expires_at=DATE_ADD(NOW(),INTERVAL 5 MINUTE),otp_attempts=0 W`

### `includes/staff_registration_service.php:197`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `if (!$sent) $pdo->prepare('UPDATE staff_registration_requests SET otp_digest=NULL,otp_expires_at=NULL,otp_sent_at=NULL WHERE id=?')->execute([$id]);`

### `includes/staff_registration_service.php:220`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$pdo->prepare('UPDATE staff_registration_requests SET otp_attempts=otp_attempts+1 WHERE id=?')->execute([(int)$r['id']]);`

### `includes/staff_registration_service.php:224`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$pdo->prepare("UPDATE staff_registration_requests SET status='verified',mobile_verified_at=NOW(),otp_digest=NULL,otp_expires_at=NULL,expires_at=DATE_A`

### `includes/staff_registration_service.php:243`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT active FROM personnel_positions WHERE id=? FOR UPDATE');$q->execute([(int)$r['position_id']]);`

### `includes/staff_registration_service.php:245`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$pdo->prepare("UPDATE staff_registration_requests SET status='pending',password_hash=?,otp_digest=NULL WHERE id=?")->execute([$hash,(int)$r['id']]);`

### `includes/staff_registration_service.php:260`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$q=$pdo->prepare("UPDATE staff_registration_requests SET status='rejected',session_digest=?,`

### `includes/staff_registration_service.php:300`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,status FROM staff_registration_requests WHERE id=? FOR UPDATE');`

### `includes/staff_registration_service.php:320`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT * FROM staff_registration_requests WHERE id=? FOR UPDATE');$q->execute([$requestId]);$r=$q->fetch();`

### `includes/staff_registration_service.php:325`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id FROM personnel_positions WHERE id=? AND active=1 FOR UPDATE');$q->execute([(int)$r['position_id']]);`

### `includes/staff_registration_service.php:327`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: admin_position_permissions.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT COUNT(*) FROM admin_position_permissions WHERE position_id=?');$q->execute([(int)$r['position_id']]);`

### `includes/staff_registration_service.php:329`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT u.id,u.role,u.first_name,u.last_name,u.username,pp.position_id,pp.national_code,pp.personnel_code`

### `includes/staff_registration_service.php:342`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$pdo->prepare("UPDATE users SET active=1,phone=?,password_hash=? WHERE id=? AND role='teacher'")`

### `includes/staff_registration_service.php:344`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles.
- ابتدای عبارت: `$pdo->prepare("UPDATE personnel_profiles SET national_code=?,emergency_mobile=?,mobile_verified_at=NOW() WHERE user_id=?")`

### `includes/staff_registration_service.php:349`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id FROM users WHERE username=? FOR UPDATE');$q->execute([$username]);`

### `includes/staff_registration_service.php:351`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,phone,active) VALUES(?,?,'teacher',?,?,?,1)")`

### `includes/staff_registration_service.php:354`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: personnel_profiles.
- ابتدای عبارت: `$pdo->prepare("INSERT INTO personnel_profiles(user_id,position_id,personnel_code,national_code,emergency_mobile,mobile_verified_at,registration_source`

### `includes/staff_registration_service.php:357`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$pdo->prepare("UPDATE staff_registration_requests SET status='approved',linked_user_id=?,password_hash=NULL,reviewed_by=?,reviewed_at=NOW(),reviewed_n`

### `includes/staff_registration_service.php:362`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: staff_registration_requests.
- ابتدای عبارت: `$pdo->prepare("UPDATE staff_registration_requests SET status='rejected',password_hash=NULL,otp_digest=NULL,reviewed_by=?,reviewed_at=NOW(),reviewed_no`

### `includes/student_guardian_service.php:27`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_contact_profiles.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT mobile,mobile_verified_at FROM student_contact_profiles WHERE student_id=?');`

### `includes/student_guardian_service.php:39`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_guardian_verifications.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT otp_sent_at FROM student_guardian_verifications WHERE user_id=? FOR UPDATE');`

### `includes/student_guardian_service.php:42`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_guardian_verifications.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO student_guardian_verifications(user_id,student_id,session_digest,guardian_name,guardian_phone,otp_digest,otp_expires_at,otp`

### `includes/student_guardian_service.php:50`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: student_guardian_verifications.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM student_guardian_verifications WHERE user_id=? AND otp_digest=?')->execute([$uid,$digest]);`

### `includes/student_guardian_service.php:72`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_guardian_verifications.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT * FROM student_guardian_verifications WHERE user_id=? FOR UPDATE');`

### `includes/student_guardian_service.php:81`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_guardian_verifications.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_guardian_verifications SET attempts=attempts+1 WHERE user_id=?')->execute([$uid]);`

### `includes/student_guardian_service.php:84`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_accounts, students, users.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT s.id,u.id AS uid FROM students s JOIN student_accounts sa ON sa.student_id=s.id JOIN users u ON u.id=sa.user_id WHERE s.id=? `

### `includes/student_guardian_service.php:87`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_contact_profiles.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT mobile,mobile_verified_at FROM student_contact_profiles WHERE student_id=? FOR UPDATE');`

### `includes/student_guardian_service.php:94`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_contact_profiles.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_contact_profiles`

### `includes/student_guardian_service.php:97`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: student_guardian_verifications.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM student_guardian_verifications WHERE user_id=?')->execute([$uid]);`

### `includes/student_history.php:30`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$q = $pdo->prepare('SELECT class_id FROM students WHERE id=? FOR UPDATE');`

### `includes/student_history.php:37`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, school_classes.
- ابتدای عبارت: `$q = $pdo->prepare('SELECT c.id FROM school_classes c JOIN academic_years ay ON ay.id=c.academic_year_id WHERE c.id=? AND c.active=1 AND ay.is_current`

### `includes/student_history.php:41`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_records, attendance_sessions.
- ابتدای عبارت: `$q = $pdo->prepare('SELECT COUNT(*) FROM attendance_records ar JOIN attendance_sessions ses ON ses.id=ar.session_id WHERE ar.student_id=? AND ses.sess`

### `includes/student_history.php:46`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_class_history.
- ابتدای عبارت: `$q = $pdo->prepare('SELECT id,valid_from,class_id FROM student_class_history WHERE student_id=? AND valid_until IS NULL ORDER BY id DESC LIMIT 1 FOR U`

### `includes/student_history.php:51`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: student_class_history.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM student_class_history WHERE id=?')->execute([(int)$open['id']]);`

### `includes/student_history.php:53`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_class_history.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_class_history SET class_id=?,source=?,changed_by=? WHERE id=?')->execute([$newClassId,$source,$actorId,(int)$open['id']]`

### `includes/student_history.php:56`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_class_history.
- ابتدای عبارت: `if ($open) $pdo->prepare('UPDATE student_class_history SET valid_until=? WHERE id=?')->execute([$today,(int)$open['id']]);`

### `includes/student_history.php:58`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_class_history.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO student_class_history(student_id,class_id,valid_from,source,changed_by) VALUES(?,?,?,?,?)')`

### `includes/student_history.php:62`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$pdo->prepare('UPDATE students SET class_id=? WHERE id=?')->execute([$newClassId,$studentId]);`

### `includes/student_history.php:63`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_class_change_log.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO student_class_change_log(student_id,old_class_id,new_class_id,effective_date,source,changed_by) VALUES(?,?,?,?,?,?)')`

### `includes/student_login_otp_service.php:25`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_login_settings.
- ابتدای عبارت: `return (int)$pdo->query('SELECT otp_login_enabled FROM student_login_settings WHERE id=1')->fetchColumn()===1;`

### `includes/student_login_otp_service.php:41`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT u.id,cp.mobile,cp.mobile_owner,cp.guardian_phone,cp.mobile_verified_at,cp.guardian_mobile_verified_at`

### `includes/student_login_otp_service.php:57`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_login_otp_requests.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT otp_sent_at FROM student_login_otp_requests WHERE user_id=? FOR UPDATE');`

### `includes/student_login_otp_service.php:60`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_login_otp_requests.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO student_login_otp_requests(user_id,session_digest,mobile,otp_digest,otp_sent_at,otp_expires_at,attempts)`

### `includes/student_login_otp_service.php:69`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_login_otp_requests.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT otp_digest FROM student_login_otp_requests WHERE user_id=? FOR UPDATE');`

### `includes/student_login_otp_service.php:72`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: student_login_otp_requests.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM student_login_otp_requests WHERE user_id=?')->execute([$uid]);`

### `includes/student_login_otp_service.php:95`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_login_otp_requests.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT * FROM student_login_otp_requests WHERE user_id=? FOR UPDATE');`

### `includes/student_login_otp_service.php:103`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_login_otp_requests.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_login_otp_requests SET attempts=attempts+1 WHERE user_id=?')->execute([$uid]);`

### `includes/student_login_otp_service.php:106`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT u.id,sa.auth_version,cp.mobile,cp.mobile_owner,cp.guardian_phone,cp.mobile_verified_at,cp.guardian_mobile_verified_at`

### `includes/student_login_otp_service.php:115`
- نوع: حذف؛ جدول/موضوع ظاهرشده در همان خط: student_login_otp_requests.
- ابتدای عبارت: `$pdo->prepare('DELETE FROM student_login_otp_requests WHERE user_id=?')->execute([$uid]);`

### `includes/student_registration_service.php:41`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_registration_rate_limits.
- ابتدای عبارت: `$pdo->prepare('INSERT IGNORE INTO student_registration_rate_limits(rate_key,window_start,attempts) VALUES(?,NOW(),0)')->execute([$key]);`

### `includes/student_registration_service.php:42`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_registration_rate_limits.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT attempts,UNIX_TIMESTAMP(window_start) AS window_time FROM student_registration_rate_limits WHERE rate_key=? FOR UPDATE');`

### `includes/student_registration_service.php:49`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_rate_limits.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_registration_rate_limits SET attempts=1,window_start=NOW() WHERE rate_key=?')->execute([$key]);`

### `includes/student_registration_service.php:51`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_rate_limits.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_registration_rate_limits SET attempts=attempts+1 WHERE rate_key=?')->execute([$key]);`

### `includes/student_registration_service.php:71`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT * FROM student_registration_requests WHERE id=?' . ($forUpdate ? ' FOR UPDATE' : ''));`

### `includes/student_registration_service.php:87`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_registration_events.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO student_registration_events(request_id,student_id,event_type,ip_digest) VALUES(?,?,?,?)')`

### `includes/student_registration_service.php:103`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$scan=$pdo->query("SELECT id,national_code FROM students WHERE national_code IS NOT NULL AND national_code<>''");`

### `includes/student_registration_service.php:113`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT s.id,s.national_code,s.active,c.grade_id,c.major_id,c.active AS class_active,`

### `includes/student_registration_service.php:126`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `if ((int)$pdo->query('SELECT COUNT(*) FROM academic_years WHERE is_current=1')->fetchColumn()!==1) return false;`

### `includes/student_registration_service.php:132`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$s=$pdo->prepare('SELECT id,active FROM students WHERE id=? FOR UPDATE');$s->execute([$id]);`

### `includes/student_registration_service.php:134`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$linked=$pdo->prepare('SELECT student_id FROM student_accounts WHERE student_id=? FOR UPDATE');$linked->execute([$id]);`

### `includes/student_registration_service.php:136`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id,status,expires_at FROM student_registration_requests WHERE student_id=? FOR UPDATE');$q->execute([$id]);$existing=$q->fetc`

### `includes/student_registration_service.php:142`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare("UPDATE student_registration_requests SET session_digest=?,identity_digest=?,grade_id=?,major_id=?,status='identified',mobile=NULL,mobil`

### `includes/student_registration_service.php:145`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare("INSERT INTO student_registration_requests(student_id,session_digest,identity_digest,grade_id,major_id,status,expires_at) VALUES(?,?,?,?`

### `includes/student_registration_service.php:182`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare("UPDATE student_registration_requests SET status='otp_sent',mobile=?,mobile_owner=?,otp_digest=?,otp_attempts=0,otp_expires_at=DATE_ADD(`

### `includes/student_registration_service.php:196`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare("UPDATE student_registration_requests SET status='identified',otp_digest=NULL,otp_expires_at=NULL,updated_at=NOW() WHERE id=?")->execute`

### `includes/student_registration_service.php:223`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_registration_requests SET otp_attempts=otp_attempts+1 WHERE id=?')->execute([$id]);`

### `includes/student_registration_service.php:227`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare("UPDATE student_registration_requests SET status='verified',otp_digest=NULL,otp_expires_at=NULL,verified_at=NOW(),updated_at=NOW() WHERE`

### `includes/student_registration_service.php:246`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare("UPDATE student_registration_requests SET status='identified',otp_digest=NULL,otp_expires_at=NULL,verified_at=NULL,`

### `includes/student_registration_service.php:268`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_registration_requests SET guardian_verified_at=NULL,guardian_otp_digest=NULL,`

### `includes/student_registration_service.php:302`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_registration_requests SET guardian_name_pending=?,guardian_mobile_pending=?,guardian_otp_digest=?,guardian_otp_expires_a`

### `includes/student_registration_service.php:314`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_registration_requests SET guardian_otp_digest=NULL,guardian_otp_expires_at=NULL WHERE id=?')->execute([(int)$locked['id'`

### `includes/student_registration_service.php:342`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_registration_requests SET guardian_otp_attempts=guardian_otp_attempts+1 WHERE id=?')->execute([(int)$row['id']]);`

### `includes/student_registration_service.php:346`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_registration_requests SET guardian_verified_at=NOW(),guardian_otp_digest=NULL,guardian_otp_expires_at=NULL,expires_at=DA`

### `includes/student_registration_service.php:372`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT s.id,s.student_code,s.first_name,s.last_name,s.national_code,s.active,c.grade_id,c.major_id,c.active AS class_active,ay.is_cu`

### `includes/student_registration_service.php:378`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT user_id FROM student_accounts WHERE student_id=? FOR UPDATE');$q->execute([$studentId]);`

### `includes/student_registration_service.php:382`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id FROM users WHERE username=? FOR UPDATE');$q->execute([$username]);`

### `includes/student_registration_service.php:386`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,phone,active) VALUES(?,?,'student',?,?,?,1)")`

### `includes/student_registration_service.php:389`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$pdo->prepare("INSERT INTO student_accounts(student_id,user_id,must_change_password,provisioned_by,provisioning_source) VALUES(?,?,0,NULL,'self_regist`

### `includes/student_registration_service.php:391`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_contact_profiles.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO student_contact_profiles(student_id,mobile,mobile_owner,mobile_verified_at,guardian_name,guardian_phone,guardian_mobile_ver`

### `includes/student_registration_service.php:394`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_account_events.
- ابتدای عبارت: `$pdo->prepare("INSERT INTO student_account_events(student_id,user_id,event_type,actor_user_id) VALUES(?,?,'self_registered',NULL)")`

### `includes/student_registration_service.php:396`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_registration_requests.
- ابتدای عبارت: `$pdo->prepare("UPDATE student_registration_requests SET status='completed',session_digest=?,completed_at=NOW(),updated_at=NOW() WHERE id=?")`

### `includes/student_username.php:21`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_accounts, users.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT sa.user_id,u.username FROM student_accounts sa JOIN users u ON u.id=sa.user_id WHERE sa.student_id=? FOR UPDATE');`

### `includes/student_username.php:26`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT COUNT(*) FROM students WHERE national_code=? AND id<>?');$q->execute([$code,$studentId]);`

### `includes/student_username.php:28`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id FROM users WHERE username=? AND id<>? LIMIT 1 FOR UPDATE');$q->execute([$code,(int)$linked['user_id']]);`

### `includes/student_username.php:31`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$pdo->prepare("UPDATE users SET username=? WHERE id=? AND role='student'")->execute([$code,(int)$linked['user_id']]);`

### `includes/student_username.php:33`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_accounts SET auth_version=auth_version+1 WHERE user_id=?')->execute([(int)$linked['user_id']]);`

### `index.php:19`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$stats['student_accounts'] = (int)$pdo->query("SELECT COUNT(*) FROM student_accounts")->fetchColumn();`

### `index.php:20`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$stats['students'] = (int)$pdo->query('SELECT COUNT(*) FROM students WHERE active=1')->fetchColumn();`

### `index.php:21`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$stats['teachers'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='teacher' AND active=1")->fetchColumn();`

### `index.php:22`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: school_classes.
- ابتدای عبارت: `$stats['classes'] = (int)$pdo->query('SELECT COUNT(*) FROM school_classes WHERE active=1')->fetchColumn();`

### `index.php:23`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments.
- ابتدای عبارت: `$stats['assignments'] = (int)$pdo->query('SELECT COUNT(*) FROM teaching_assignments WHERE active=1')->fetchColumn();`

### `index.php:24`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: teaching_assignments, teaching_schedule.
- ابتدای عبارت: `$stats['unassigned_rooms'] = (int)$pdo->query('SELECT COUNT(*) FROM teaching_schedule ts JOIN teaching_assignments ta ON ta.id=ts.assignment_id WHERE `

### `index.php:25`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_incidents.
- ابتدای عبارت: `$stats['discipline_cases'] = (int)$pdo->query('SELECT COUNT(*) FROM discipline_incidents WHERE voided_at IS NULL')->fetchColumn();`

### `index.php:27`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions.
- ابتدای عبارت: `$todaySessionsStmt = $pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE session_date=?');`

### `index.php:30`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_records, attendance_sessions.
- ابتدای عبارت: `$todayStmt = $pdo->prepare("SELECT COUNT(*) total, SUM(status='absent') absent, SUM(status='present') present, SUM(status='late') late FROM attendance`

### `login.php:19`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$adminMissing=((int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn()===0);`

### `login.php:37`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$stmt = $pdo->prepare('SELECT u.id,u.username,u.password_hash,u.role,u.active,`

### `login.php:67`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_login_settings.
- ابتدای عبارت: `$settings=$pdo->query('SELECT otp_login_enabled FROM student_login_settings WHERE id=1')->fetchColumn();`

### `register.php:109`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, grades, school_classes.
- ابتدای عبارت: `$grades=$pdo->query('SELECT DISTINCT g.id,g.name FROM grades g JOIN school_classes c ON c.grade_id=g.id JOIN academic_years ay ON ay.id=c.academic_yea`

### `register.php:110`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, majors, school_classes.
- ابتدای عبارت: `$majors=$pdo->query('SELECT DISTINCT m.id,m.title FROM majors m JOIN school_classes c ON c.major_id=m.id JOIN academic_years ay ON ay.id=c.academic_ye`

### `staff_register.php:54`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions.
- ابتدای عبارت: `$positions=$ready?$pdo->query('SELECT id,title FROM personnel_positions WHERE active=1 ORDER BY id')->fetchAll():[];`

### `student/attendance.php:16`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$currentYear=(int)$pdo->query('SELECT id FROM academic_years WHERE is_current=1 ORDER BY id DESC LIMIT 1')->fetchColumn();`

### `student/attendance.php:20`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_records.
- ابتدای عبارت: `$subjectQ=$pdo->prepare('SELECT DISTINCT sub.id,sub.title FROM attendance_records ar`

### `student/attendance.php:39`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$countQ=$pdo->prepare('SELECT COUNT(*) '.$from.$where);$countQ->execute($params);$total=(int)$countQ->fetchColumn();`

### `student/attendance.php:41`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT ses.session_date,ses.session_no,ts.shift,ts.period_no,sub.title subject_title,`

### `student/discipline.php:16`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$yearId=(int)$pdo->query('SELECT id FROM academic_years WHERE is_current=1 ORDER BY id DESC LIMIT 1')->fetchColumn();`

### `student/discipline.php:18`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_incidents, grades, majors, school_classes, users.
- ابتدای عبارت: `$st=$pdo->prepare('SELECT di.id,di.occurred_on,di.category_title_snapshot,di.point_delta_snapshot,di.details,di.created_at, c.name class_name,g.name g`

### `student/discipline.php:22`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: last_seen_incident_id, student_discipline_views.
- ابتدای عبارت: `$pdo->prepare('INSERT INTO student_discipline_views(student_id,last_seen_incident_id) VALUES(?,?) ON DUPLICATE KEY UPDATE last_seen_incident_id=GREATE`

### `student/grades.php:15`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$st=$pdo->prepare("SELECT DISTINCT ta.id,ta.class_id,sub.title subject_title,c.name class_name,g.name grade_name,m.title major_title,`

### `student/grades.php:34`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT class_id FROM students WHERE id=?');$q->execute([$studentId]);`

### `student/guardian_contact.php:25`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_contact_profiles.
- ابتدای عبارت: `$c=$pdo->prepare('SELECT mobile FROM student_contact_profiles WHERE student_id=?');`

### `student/guardian_contact.php:46`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_contact_profiles.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT mobile,mobile_owner,mobile_verified_at,guardian_name,guardian_phone,guardian_mobile_verified_at FROM student_contact_profiles`

### `student/index.php:18`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_contact_profiles.
- ابتدای عبارت: `$qContact=$pdo->prepare('SELECT mobile,mobile_owner,guardian_phone,guardian_mobile_verified_at FROM student_contact_profiles WHERE student_id=?');`

### `student/index.php:24`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT s.student_code,s.first_name,s.last_name,s.class_id,s.active,c.name class_name,c.active class_active,g.name grade_name,m.title`

### `student/index.php:32`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years, school_classes, subjects, teaching_assignments.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT COUNT(*) FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id JOIN academic_years ay ON ay.id=c.academic_ye`

### `student/index.php:35`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT COUNT(*) total,COALESCE(SUM(ar.status='present'),0) present,COALESCE(SUM(ar.status='absent'),0) absent,COALESCE(SUM(ar.status`

### `student/index.php:43`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT sub.title,ts.shift,ts.period_no,sp.name space_name,b.name building_name,u.first_name teacher_first,u.last_name teacher_last,c`

### `student/index.php:53`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT ses.session_date,sub.title subject_title,ar.status`

### `student/index.php:59`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: academic_years.
- ابتدای عبارت: `$disciplineYear=(int)$pdo->query('SELECT id FROM academic_years WHERE is_current=1 ORDER BY id DESC LIMIT 1')->fetchColumn();`

### `student/index.php:64`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: discipline_incidents.
- ابتدای عبارت: `$st=$pdo->prepare('SELECT COUNT(*) FROM discipline_incidents di`

### `student/password.php:27`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT student_code FROM students WHERE id=? AND active=1');`

### `student/password.php:35`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT id FROM students WHERE id=? AND active=1 FOR UPDATE');`

### `student/password.php:37`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT must_change_password,auth_version FROM student_accounts WHERE user_id=? AND student_id=? FOR UPDATE');`

### `student/password.php:39`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT password_hash FROM users WHERE id=? AND role='student' AND active=1 FOR UPDATE");`

### `student/password.php:47`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: users.
- ابتدای عبارت: `$pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND role='student'")`

### `student/password.php:49`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: student_accounts.
- ابتدای عبارت: `$pdo->prepare('UPDATE student_accounts SET must_change_password=0,auth_version=auth_version+1 WHERE user_id=? AND student_id=?')`

### `student/password.php:51`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: student_account_events.
- ابتدای عبارت: `$pdo->prepare("INSERT INTO student_account_events(student_id,user_id,event_type,actor_user_id) VALUES(?,?,'password_changed',?)")`

### `student/schedule.php:16`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT s.class_id,c.name class_name,g.name grade_name,m.title major_title,ay.name year_name`

### `student/schedule.php:22`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT ts.weekday,ts.shift,ts.period_no,sub.title subject_title,`

### `student/subjects.php:15`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT s.class_id,c.name class_name,g.name grade_name,m.title major_title,ay.name year_name`

### `student/subjects.php:21`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT ta.id assignment_id,sub.title,sub.code,sub.weekly_hours,`

### `teacher/attendance.php:17`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$assignmentStmt = $pdo->prepare("SELECT ta.id assignment_id,ta.class_id,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,ay.n`

### `teacher/attendance.php:38`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$scheduleContextStmt = $pdo->prepare("SELECT ts.id,ts.weekday,ts.shift,ts.period_no`

### `teacher/attendance.php:58`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions.
- ابتدای عبارت: `$legacyStmt=$pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE assignment_id=? AND session_date=? AND session_no=? AND schedule_id IS NULL'`

### `teacher/attendance.php:78`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$verify=$pdo->prepare("SELECT ta.active,c.active class_active,ay.is_current,ts.active slot_active,`

### `teacher/attendance.php:87`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_policy_settings.
- ابتدای عبارت: `$policyStmt=$pdo->query('SELECT allow_only_scheduled_day FROM attendance_policy_settings WHERE id=1 FOR UPDATE');`

### `teacher/attendance.php:101`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$roster=$pdo->prepare('SELECT id FROM students WHERE class_id=? AND active=1 ORDER BY id FOR UPDATE');`

### `teacher/attendance.php:115`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions, id.
- ابتدای عبارت: `$sessionInsert=$pdo->prepare('INSERT INTO attendance_sessions(assignment_id,session_date,session_no,schedule_id,created_by) VALUES(?,?,?,?,?) ON DUPLI`

### `teacher/attendance.php:119`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_sessions.
- ابتدای عبارت: `$sessionInfo=$pdo->prepare('SELECT assignment_id FROM attendance_sessions WHERE id=? FOR UPDATE');`

### `teacher/attendance.php:122`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: attendance_session_revisions.
- ابتدای عبارت: `$pdo->prepare('INSERT IGNORE INTO attendance_session_revisions(session_id,revision) VALUES(?,0)')->execute([$sessionId]);`

### `teacher/attendance.php:123`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_session_revisions.
- ابتدای عبارت: `$revStmt=$pdo->prepare('SELECT revision FROM attendance_session_revisions WHERE session_id=? FOR UPDATE');`

### `teacher/attendance.php:128`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_records.
- ابتدای عبارت: `$prevStmt=$pdo->prepare('SELECT student_id,status FROM attendance_records WHERE session_id=? FOR UPDATE');`

### `teacher/attendance.php:131`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: attendance_change_log.
- ابتدای عبارت: `$audit=$pdo->prepare('INSERT INTO attendance_change_log(session_id,student_id,old_status,new_status,changed_by) VALUES(?,?,?,?,?)');`

### `teacher/attendance.php:132`
- نوع: افزودن؛ جدول/موضوع ظاهرشده در همان خط: attendance_records, status.
- ابتدای عبارت: `$save=$pdo->prepare('INSERT INTO attendance_records(session_id,student_id,status,note,marked_by) VALUES(?,?,?,NULL,?) ON DUPLICATE KEY UPDATE status=V`

### `teacher/attendance.php:142`
- نوع: به‌روزرسانی؛ جدول/موضوع ظاهرشده در همان خط: attendance_session_revisions.
- ابتدای عبارت: `$pdo->prepare('UPDATE attendance_session_revisions SET revision=revision+1,updated_by=? WHERE session_id=?')`

### `teacher/attendance.php:154`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_session_revisions, attendance_sessions.
- ابتدای عبارت: `$sessionStmt=$pdo->prepare('SELECT ses.id,COALESCE(rev.revision,0) revision FROM attendance_sessions ses LEFT JOIN attendance_session_revisions rev ON`

### `teacher/attendance.php:162`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: attendance_records.
- ابتدای عبارت: `$recordStmt = $pdo->prepare('SELECT student_id,status FROM attendance_records WHERE session_id=?');`

### `teacher/attendance.php:166`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$rosterStmt = $pdo->prepare('SELECT id,student_code,first_name,last_name FROM students WHERE class_id=? AND active=1 ORDER BY last_name,first_name');`

### `teacher/grades.php:45`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: students.
- ابتدای عبارت: `$st=$pdo->prepare('SELECT id,first_name,last_name,student_code FROM students WHERE class_id=? AND active=1 ORDER BY last_name,first_name,id');`

### `teacher/index.php:18`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$stmt = $pdo->prepare("SELECT ta.id assignment_id,c.name class_name,c.code class_code,g.name grade_name,m.title major_title,ay.name year_name,s.title `

### `teacher/index.php:30`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$scheduleStmt = $pdo->prepare("SELECT ts.id schedule_id,ts.weekday,ts.shift,ts.period_no,ta.id assignment_id,c.name class_name,g.name grade_name,m.tit`

### `teacher/personnel.php:34`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT u.id,u.first_name,u.last_name,u.username,p.title position_title,pp.custom_position_title,pp.attendance_shift`

### `teacher/personnel.php:39`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_attendance.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT pa.* FROM personnel_attendance pa WHERE pa.user_id IN ($marks) AND pa.attendance_date=?");`

### `teacher/personnel.php:42`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT COUNT(DISTINCT ses.id) sessions, COUNT(ar.id) marked,`

### `teacher/personnel.php:47`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: ارجاع در خط/تابع مجاور.
- ابتدای عبارت: `$q=$pdo->prepare("SELECT u.first_name teacher_first,u.last_name teacher_last,u2.first_name co_teacher_first,u2.last_name co_teacher_last,su.first_name`

### `teacher/personnel.php:57`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_attendance.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT * FROM personnel_attendance WHERE user_id=? AND attendance_date=?');`

### `teacher/personnel.php:59`
- نوع: خواندن؛ جدول/موضوع ظاهرشده در همان خط: personnel_positions, personnel_profiles.
- ابتدای عبارت: `$q=$pdo->prepare('SELECT pp.attendance_shift,p.title FROM personnel_profiles pp LEFT JOIN personnel_positions p ON p.id=pp.position_id WHERE pp.user_i`


## نسخه ۷.۱۰.۰ — کوئری‌های پویا و محافظت

توابع `transfer_tables`, `transfer_columns` و `transfer_schema_fingerprint` از `INFORMATION_SCHEMA` اطلاعات ساختار را می‌خوانند. نام جدول و ستون در خروجی فقط پس از تطبیق با فهرست واقعی دیتابیس و `transfer_identifier()` داخل SQL استفاده می‌شود. مقادیر فیلترهای سال، کلاس و شناسه از Prepared Statement می‌گذرند.

در بازیابی، پس از اعتبارسنجی ساختار، روی همه جداول `DELETE` و `INSERT` داخل تراکنش InnoDB اجرا می‌شود؛ `TRUNCATE` و `DROP` انجام نمی‌شوند. سپس تمام روابط FK بررسی می‌شوند و قبل از COMMIT نسل نشست‌ها تغییر می‌کند.
