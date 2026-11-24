# فرهنگ جداول دیتابیس

نام جدول‌ها از `database/schema.sql` استخراج شده است. برای تعریف ستون‌ها و کلیدهای خارجی، متن `schema.sql` مرجع قطعی است.

### `academic_years`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS academic_years` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/academic_years.php`, `admin/assignments.php`, `admin/audit_log.php`, `admin/class_report.php`, `admin/classes.php`, `admin/discipline_scopes.php`, `admin/missing_attendance.php`, `admin/readiness.php`, `admin/report_lib.php`, `admin/reports.php`, `admin/student_accounts.php`, `admin/student_registrations.php`, `admin/students.php`, `admin/subjects.php`.

### `admin_permission_audit`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS admin_permission_audit` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/access_control.php`.

### `admin_position_permissions`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS admin_position_permissions` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/access_control.php`, `admin/staff_registrations.php`, `includes/admin_permissions.php`, `includes/staff_registration_service.php`.

### `admin_user_permissions`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS admin_user_permissions` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/access_control.php`, `includes/admin_permissions.php`, `includes/cleanup_test_teacher.php`.

### `administrative_deletions`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS administrative_deletions` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/data_cleanup.php`, `includes/cleanup_test_teacher.php`, `includes/data_cleanup.php`.

### `assignment_co_teacher_events`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS assignment_co_teacher_events` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/assignments.php`, `includes/cleanup_test_teacher.php`.

### `attendance_change_log`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS attendance_change_log` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/audit_log.php`, `includes/cleanup_test_teacher.php`, `includes/data_cleanup.php`, `teacher/attendance.php`.

### `attendance_policy_settings`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS attendance_policy_settings` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/attendance_settings.php`, `admin/readiness.php`, `includes/schedule_helpers.php`, `teacher/attendance.php`.

### `attendance_records`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS attendance_records` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/class_report.php`, `admin/legacy_sessions.php`, `admin/missing_attendance.php`, `admin/report_lib.php`, `admin/reports.php`, `includes/cleanup_test_teacher.php`, `includes/data_cleanup.php`, `includes/student_history.php`, `index.php`, `student/attendance.php`, `student/index.php`, `teacher/attendance.php`, `teacher/personnel.php`.

### `attendance_session_revisions`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS attendance_session_revisions` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `includes/cleanup_test_teacher.php`, `teacher/attendance.php`.

### `attendance_sessions`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS attendance_sessions` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/assignments.php`, `admin/audit_log.php`, `admin/class_report.php`, `admin/legacy_sessions.php`, `admin/missing_attendance.php`, `admin/readiness.php`, `admin/report_lib.php`, `admin/reports.php`, `admin/subjects.php`, `includes/cleanup_test_teacher.php`, `includes/student_history.php`, `index.php`, `student/attendance.php`, `student/index.php`.

### `course_assessments`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS course_assessments` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/course_grades.php`, `includes/cleanup_test_teacher.php`, `includes/course_grades.php`, `student/grades.php`.

### `course_grade_adjustments`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS course_grade_adjustments` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/course_grades.php`, `includes/cleanup_test_teacher.php`, `includes/course_grades.php`, `includes/data_cleanup.php`, `student/grades.php`.

### `course_grade_audit`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS course_grade_audit` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/course_grades.php`, `includes/cleanup_test_teacher.php`, `includes/course_grades.php`, `includes/data_cleanup.php`.

### `course_marks`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS course_marks` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/course_grades.php`, `includes/cleanup_test_teacher.php`, `includes/course_grades.php`, `includes/data_cleanup.php`, `student/grades.php`.

### `discipline_categories`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS discipline_categories` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/discipline_categories.php`, `includes/discipline.php`, `includes/discipline_page.php`.

### `discipline_incident_events`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS discipline_incident_events` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `includes/data_cleanup.php`, `includes/discipline.php`.

### `discipline_incidents`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS discipline_incidents` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/discipline_categories.php`, `includes/data_cleanup.php`, `includes/discipline.php`, `includes/discipline_page.php`, `index.php`, `student/discipline.php`, `student/index.php`.

### `discipline_staff_classes`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS discipline_staff_classes` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/discipline_scopes.php`, `includes/cleanup_test_teacher.php`, `includes/discipline.php`.

### `grades`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS grades` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/assignments.php`, `admin/audit_log.php`, `admin/class_report.php`, `admin/classes.php`, `admin/data_cleanup.php`, `admin/discipline_scopes.php`, `admin/legacy_sessions.php`, `admin/missing_attendance.php`, `admin/program_profile.php`, `admin/programs.php`, `admin/readiness.php`, `admin/report_lib.php`, `admin/reports.php`, `admin/student_accounts.php`.

### `legacy_session_link_log`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS legacy_session_link_log` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/audit_log.php`, `admin/legacy_sessions.php`, `includes/cleanup_test_teacher.php`.

### `login_rate_limits`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS login_rate_limits` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `includes/auth_security.php`.

### `majors`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS majors` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/assignments.php`, `admin/audit_log.php`, `admin/class_report.php`, `admin/classes.php`, `admin/data_cleanup.php`, `admin/discipline_scopes.php`, `admin/legacy_sessions.php`, `admin/majors.php`, `admin/missing_attendance.php`, `admin/program_profile.php`, `admin/programs.php`, `admin/readiness.php`, `admin/report_lib.php`, `admin/reports.php`.

### `panel_activation_settings`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS panel_activation_settings` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/panel_activation.php`, `includes/panel_activation.php`.

### `personnel_attendance`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS personnel_attendance` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/personnel_attendance.php`, `includes/cleanup_test_teacher.php`, `includes/personnel_attendance_helpers.php`, `teacher/personnel.php`.

### `personnel_attendance_change_log`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS personnel_attendance_change_log` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `includes/cleanup_test_teacher.php`, `includes/personnel_attendance_helpers.php`.

### `personnel_attendance_event_log`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS personnel_attendance_event_log` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/audit_log.php`, `includes/cleanup_test_teacher.php`, `includes/personnel_attendance_helpers.php`.

### `personnel_positions`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS personnel_positions` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/access_control.php`, `admin/assignments.php`, `admin/class_report.php`, `admin/discipline_scopes.php`, `admin/import.php`, `admin/personnel_attendance.php`, `admin/reports.php`, `admin/staff_registrations.php`, `admin/teachers.php`, `includes/admin_permissions.php`, `includes/app.php`, `includes/co_teaching.php`, `includes/discipline.php`, `includes/personnel_attendance_helpers.php`.

### `personnel_profiles`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS personnel_profiles` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/access_control.php`, `admin/assignments.php`, `admin/class_report.php`, `admin/discipline_scopes.php`, `admin/import.php`, `admin/personnel_attendance.php`, `admin/readiness.php`, `admin/reports.php`, `admin/teachers.php`, `includes/app.php`, `includes/cleanup_test_teacher.php`, `includes/co_teaching.php`, `includes/discipline.php`, `includes/personnel_attendance_helpers.php`.

### `personnel_workdays`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS personnel_workdays` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/teachers.php`, `includes/cleanup_test_teacher.php`, `includes/personnel_attendance_helpers.php`, `includes/personnel_import.php`.

### `program_subjects`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS program_subjects` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/assignments.php`, `admin/majors.php`, `admin/program_profile.php`, `admin/programs.php`, `admin/subjects.php`, `admin/teacher_profile.php`, `admin/workload_helpers.php`.

### `school_buildings`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS school_buildings` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/assignments.php`, `admin/locations.php`, `admin/missing_attendance.php`, `admin/teacher_profile.php`, `admin/weekly_program.php`, `includes/schedule_helpers.php`, `student/index.php`, `student/schedule.php`, `teacher/index.php`.

### `school_classes`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS school_classes` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/academic_years.php`, `admin/assignments.php`, `admin/audit_log.php`, `admin/class_report.php`, `admin/classes.php`, `admin/discipline_scopes.php`, `admin/import.php`, `admin/legacy_sessions.php`, `admin/majors.php`, `admin/missing_attendance.php`, `admin/program_profile.php`, `admin/programs.php`, `admin/readiness.php`, `admin/report_lib.php`.

### `school_settings`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS school_settings` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/school_settings.php`, `includes/school_profile.php`.

### `school_spaces`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS school_spaces` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/assignments.php`, `admin/locations.php`, `admin/missing_attendance.php`, `admin/teacher_profile.php`, `admin/weekly_program.php`, `includes/schedule_helpers.php`, `student/index.php`, `student/schedule.php`, `teacher/index.php`.

### `staff_registration_events`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS staff_registration_events` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `includes/cleanup_test_teacher.php`, `includes/staff_registration_service.php`.

### `staff_registration_requests`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS staff_registration_requests` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/staff_registrations.php`, `includes/cleanup_test_teacher.php`, `includes/staff_registration_service.php`.

### `student_account_events`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS student_account_events` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/student_accounts.php`, `includes/data_cleanup.php`, `includes/student_registration_service.php`, `student/password.php`.

### `student_accounts`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS student_accounts` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/import.php`, `admin/readiness.php`, `admin/student_accounts.php`, `admin/student_registrations.php`, `admin/students.php`, `includes/app.php`, `includes/data_cleanup.php`, `includes/student_guardian_service.php`, `includes/student_login_otp_service.php`, `includes/student_registration_service.php`, `includes/student_username.php`, `index.php`, `login.php`, `student/password.php`.

### `student_class_change_log`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS student_class_change_log` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/audit_log.php`, `includes/data_cleanup.php`, `includes/student_history.php`.

### `student_class_history`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS student_class_history` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/audit_log.php`, `admin/classes.php`, `admin/readiness.php`, `includes/course_grades.php`, `includes/data_cleanup.php`, `includes/discipline.php`, `includes/student_history.php`.

### `student_discipline_views`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS student_discipline_views` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `includes/data_cleanup.php`, `student/discipline.php`, `student/index.php`.

### `students`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS students` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/audit_log.php`, `admin/class_report.php`, `admin/classes.php`, `admin/course_grades.php`, `admin/import.php`, `admin/missing_attendance.php`, `admin/readiness.php`, `admin/report_lib.php`, `admin/student_accounts.php`, `admin/student_registrations.php`, `admin/students.php`, `includes/app.php`, `includes/course_grades.php`, `includes/data_cleanup.php`.

### `subjects`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS subjects` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/assignments.php`, `admin/audit_log.php`, `admin/legacy_sessions.php`, `admin/majors.php`, `admin/missing_attendance.php`, `admin/program_profile.php`, `admin/programs.php`, `admin/readiness.php`, `admin/report_lib.php`, `admin/subjects.php`, `admin/teacher_profile.php`, `admin/weekly_program.php`, `admin/workload_helpers.php`, `includes/course_grades.php`.

### `teaching_assignments`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS teaching_assignments` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/assignments.php`, `admin/audit_log.php`, `admin/class_report.php`, `admin/classes.php`, `admin/legacy_sessions.php`, `admin/locations.php`, `admin/missing_attendance.php`, `admin/program_profile.php`, `admin/programs.php`, `admin/readiness.php`, `admin/report_lib.php`, `admin/reports.php`, `admin/subjects.php`, `admin/teacher_profile.php`.

### `teaching_schedule`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS teaching_schedule` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/assignments.php`, `admin/audit_log.php`, `admin/class_report.php`, `admin/export_report.php`, `admin/legacy_sessions.php`, `admin/locations.php`, `admin/missing_attendance.php`, `admin/readiness.php`, `admin/subjects.php`, `admin/teacher_profile.php`, `admin/weekly_program.php`, `includes/cleanup_test_teacher.php`, `includes/co_teaching.php`, `includes/data_cleanup.php`.

### `users`
- ساختار: جستجوی `CREATE TABLE IF NOT EXISTS users` در `database/schema.sql`.
- نمونه فایل‌های استفاده‌کننده: `admin/access_control.php`, `admin/assignments.php`, `admin/audit_log.php`, `admin/class_report.php`, `admin/course_grades.php`, `admin/data_cleanup.php`, `admin/discipline_scopes.php`, `admin/import.php`, `admin/legacy_sessions.php`, `admin/missing_attendance.php`, `admin/personnel_attendance.php`, `admin/program_profile.php`, `admin/programs.php`, `admin/readiness.php`.


## جدول‌های جدید نسخه ۷.۱۰.۰

### `system_security_state`
- `id`: کلید ردیف singleton، مقدار ۱.
- `auth_generation`: توکن تصادفی ۶۴ نویسه‌ای نسل نشست، هنگام بازیابی کامل بازتولید می‌شود.
- `updated_at`: زمان آخرین تغییر.
- اتصال: `current_user()` در `includes/app.php` نشست‌های با نسل قدیمی را رد می‌کند؛ مسیرهای ورود نسل جاری را داخل session می‌گذارند.

### `data_transfer_events`
- `id`: شناسه رویداد.
- `event_type`: یکی از `export`, `backup`, `restore`.
- `actor_username`: نام کاربری مدیر اجراکننده در زمان عملیات.
- `file_sha256`: اثر انگشت فایل خروجی/بکاپ، نه خود فایل و نه گذرواژه.
- `table_count`, `row_count`: شمار جداول/ردیف‌های عملیاتی.
- `notes`: خلاصه بدون اطلاعات محرمانه.
- `created_at`: زمان انجام عملیات.
