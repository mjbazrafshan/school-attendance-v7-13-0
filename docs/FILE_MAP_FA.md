# نقشهٔ فایل‌های سامانه — نسخه ۷.۱۰.۰

این سند از فایل‌های واقعی پروژه ایجاد شده است؛ فهرست جدول‌ها و فایل‌های فراخوان‌شده با جستجوی ارجاعات صریح ساخته شده است. ارجاعات پویا ممکن است در این فهرست دیده نشوند.

برای فهم هر صفحه: مسیر آن را در جدول پیدا کنید، بالای خود فایل توضیح را بخوانید و سپس تابع مرتبط را در `FUNCTION_REFERENCE_FA.md` جستجو کنید.

## `admin/academic_years.php`
- وظیفه: تغییر سال تحصیلی و انتخاب سال جاری؛ منحصر به مدیر اصلی
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `academic_years`, `school_classes`

## `admin/access_control.php`
- وظیفه: رابط مدیریت مجوز سمت و فرد، اعطای عملیات مستقل و ثبت تغییرات در دفتر ممیزی
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `admin_permission_audit`, `admin_position_permissions`, `admin_user_permissions`, `personnel_positions`, `personnel_profiles`, `users`

## `admin/assignments.php`
- وظیفه: ثبت تخصیص درس، دبیر مشترک و زنگ‌های برنامه، کنترل تداخل و ساعات
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/co_teaching.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/schedule_helpers.php`, `/workload_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `assignment_co_teacher_events`, `attendance_sessions`, `grades`, `majors`, `personnel_positions`, `personnel_profiles`, `program_subjects`, `school_buildings`, `school_classes`, `school_spaces`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `admin/attendance_settings.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `allow_only_scheduled_day`, `attendance_policy_settings`

## `admin/audit_log.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `academic_years`, `attendance_change_log`, `attendance_sessions`, `grades`, `legacy_session_link_log`, `majors`, `personnel_attendance_event_log`, `school_classes`, `student_class_change_log`, `student_class_history`, `students`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `admin/class_report.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/report_lib.php`
- جدول‌های اشاره‌شده: `academic_years`, `attendance_records`, `attendance_sessions`, `grades`, `majors`, `personnel_positions`, `personnel_profiles`, `school_classes`, `students`, `teaching_assignments`, `teaching_schedule`, `users`

## `admin/classes.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `academic_years`, `grades`, `majors`, `school_classes`, `student_class_history`, `students`, `teaching_assignments`

## `admin/course_grades.php`
- وظیفه: امتیازهای آزمون و فعالیت کلاسی، محاسبات آموزشی و کنترل مجوز دبیر
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/course_grades.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `course_assessments`, `course_grade_adjustments`, `course_grade_audit`, `course_marks`, `students`, `users`

## `admin/data_cleanup.php`
- وظیفه: فهرست وابستگی‌های حذف، پیش‌نمایش و عملیات پاک‌سازی کنترل‌شده
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/cleanup_test_teacher.php`, `/../includes/data_cleanup.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `administrative_deletions`, `grades`, `majors`, `users`

## `admin/discipline.php`
- وظیفه: کنترل دامنهٔ کلاس، ثبت/ابطال موارد انضباطی و محاسبهٔ امتیاز
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/discipline.php`, `/../includes/discipline_page.php`
- جدول‌های اشاره‌شده: —

## `admin/discipline_categories.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/discipline.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `discipline_categories`, `discipline_incidents`

## `admin/discipline_scopes.php`
- وظیفه: اعطای دسترسی انضباطی کلاس توسط مدیر اصلی؛ محدودیت دامنه هنگام ویرایش مجوز
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/course_grades.php`, `/../includes/discipline.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `academic_years`, `discipline_staff_classes`, `grades`, `granted_by`, `majors`, `personnel_positions`, `personnel_profiles`, `school_classes`, `users`

## `admin/export_report.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/report_lib.php`
- جدول‌های اشاره‌شده: `teaching_schedule`

## `admin/import.php`
- وظیفه: خواندن CSV/XLSX، اعتبارسنجی و ذخیرهٔ ردیف‌ها با تراکنش مجزا
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/import_helpers.php`, `/../includes/personnel_import.php`, `/../includes/student_history.php`, `/../includes/student_registration_helpers.php`, `/../includes/student_username.php`
- جدول‌های اشاره‌شده: `personnel_positions`, `personnel_profiles`, `school_classes`, `student_accounts`, `students`, `users`

## `admin/legacy_sessions.php`
- وظیفه: بررسی و اتصال دستی جلسه‌های قدیمی به برنامه، منحصر به مدیر اصلی
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/schedule_helpers.php`
- جدول‌های اشاره‌شده: `attendance_records`, `attendance_sessions`, `grades`, `legacy_session_link_log`, `majors`, `school_classes`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `admin/locations.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `school_buildings`, `school_spaces`, `teaching_assignments`, `teaching_schedule`

## `admin/majors.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/workload_helpers.php`
- جدول‌های اشاره‌شده: `active`, `majors`, `program_subjects`, `school_classes`, `subjects`

## `admin/missing_attendance.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/schedule_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `attendance_records`, `attendance_sessions`, `grades`, `majors`, `school_buildings`, `school_classes`, `school_spaces`, `students`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `admin/panel_activation.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/panel_activation.php`
- جدول‌های اشاره‌شده: `panel_activation_settings`

## `admin/personnel_attendance.php`
- وظیفه: گزارش و فرم حضور کارکنان؛ محدودهٔ مشاهده و ثبت برای معاون، زیرمجموعه‌های امروز است
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/personnel_attendance_helpers.php`
- جدول‌های اشاره‌شده: `personnel_attendance`, `personnel_positions`, `personnel_profiles`, `users`

## `admin/program_profile.php`
- وظیفه: نگاشت درس‌ها به پایه و رشته
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/workload_helpers.php`
- جدول‌های اشاره‌شده: `grades`, `majors`, `program_subjects`, `school_classes`, `subjects`, `teaching_assignments`, `users`

## `admin/programs.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `grades`, `majors`, `program_subjects`, `school_classes`, `subjects`, `teaching_assignments`, `users`

## `admin/readiness.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/schedule_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `attendance_policy_settings`, `attendance_sessions`, `grades`, `majors`, `personnel_profiles`, `school_classes`, `student_accounts`, `student_class_history`, `students`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `admin/report_lib.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: بازگشت با نشست، بسته به نقش و مجوزهای تعریف‌شده
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `academic_years`, `attendance_records`, `attendance_sessions`, `grades`, `majors`, `school_classes`, `students`, `subjects`, `teaching_assignments`, `users`

## `admin/reports.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/report_lib.php`
- جدول‌های اشاره‌شده: `academic_years`, `attendance_records`, `attendance_sessions`, `grades`, `majors`, `personnel_positions`, `personnel_profiles`, `school_classes`, `teaching_assignments`, `users`

## `admin/school_settings.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `school_name`, `school_settings`

## `admin/staff_registrations.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/staff_registration_service.php`
- جدول‌های اشاره‌شده: `admin_position_permissions`, `personnel_positions`, `staff_registration_requests`

## `admin/student_accounts.php`
- وظیفه: مدیریت حساب دانش‌آموز، ساخت، بازنشانی رمز و فعال‌سازی به همراه ثبت رخداد
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/student_portal_helpers.php`, `/../includes/student_registration_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `grades`, `majors`, `school_classes`, `student_account_events`, `student_accounts`, `students`, `users`

## `admin/student_login_settings.php`
- وظیفه: فعال/غیرفعال‌سازی تنظیمات ورود پیامکی، منحصر به مدیر اصلی
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/student_login_otp_service.php`
- جدول‌های اشاره‌شده: `student_login_settings`

## `admin/student_registrations.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/student_registration_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `grades`, `majors`, `school_classes`, `student_accounts`, `student_contact_profiles`, `student_registration_requests`, `students`

## `admin/students.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/student_history.php`, `/../includes/student_registration_helpers.php`, `/../includes/student_username.php`
- جدول‌های اشاره‌شده: `academic_years`, `grades`, `majors`, `school_classes`, `student_accounts`, `students`, `users`

## `admin/subjects.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/workload_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `attendance_sessions`, `grades`, `majors`, `program_subjects`, `school_classes`, `subjects`, `teaching_assignments`, `teaching_schedule`, `the`, `users`

## `admin/teacher_profile.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/schedule_helpers.php`, `/workload_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `grades`, `majors`, `program_subjects`, `school_buildings`, `school_classes`, `school_spaces`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `admin/teachers.php`
- وظیفه: فرم ثبت و ویرایش پرسنل و رابطهٔ مدیریتی؛ واگذاری تغییردهندهٔ دامنه فقط برای مدیر اصلی
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/student_registration_helpers.php`
- جدول‌های اشاره‌شده: `personnel_positions`, `personnel_profiles`, `personnel_workdays`, `position_id`, `teaching_assignments`, `users`

## `admin/weekly_program.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/schedule_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `grades`, `majors`, `school_buildings`, `school_classes`, `school_spaces`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `admin/workload_helpers.php`
- وظیفه: کنترل و نمایش عملیات در پنل مدیریت
- سطح دسترسی: بازگشت با نشست، بسته به نقش و مجوزهای تعریف‌شده
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `academic_years`, `active`, `majors`, `program_subjects`, `school_classes`, `subjects`, `teaching_assignments`

## `config/config.php`
- وظیفه: کنترل و نمایش عملیات در پنل سامانه
- سطح دسترسی: صفحهٔ عمومی یا نقطهٔ ورود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: —

## `create_admin.php`
- وظیفه: کنترل و نمایش عملیات در پنل سامانه
- سطح دسترسی: صفحهٔ عمومی یا نقطهٔ ورود
- فایل‌های واردشده: `/includes/app.php`
- جدول‌های اشاره‌شده: `users`

## `includes/admin_permissions.php`
- وظیفه: تعریف مجوزهای صفحه و عملیات و تصمیم نهایی اجازه یا ممنوعیت بر اساس نقش، سمت و فرد
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `admin_position_permissions`, `admin_user_permissions`, `personnel_positions`

## `includes/app.php`
- وظیفه: هستهٔ اتصال پایگاه داده، نشست امن، احراز هویت، اعتبارسنجی فرم و ابزارهای مشترک
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: `/../config/config.php`, `/admin_permissions.php`, `/class_labels.php`, `/school_profile.php`, `/version.php`
- جدول‌های اشاره‌شده: `personnel_positions`, `personnel_profiles`, `student_accounts`, `students`, `the`, `users`

## `includes/auth_security.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `login_rate_limits`

## `includes/class_labels.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: —

## `includes/cleanup_test_teacher.php`
- وظیفه: بررسی و حذف کنترل‌شدهٔ داده‌های کاملاً آزمایشی یک دبیر
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `admin_user_permissions`, `administrative_deletions`, `assignment_co_teacher_events`, `attendance_change_log`, `attendance_records`, `attendance_session_revisions`, `attendance_sessions`, `course_assessments`, `course_grade_adjustments`, `course_grade_audit`, `course_marks`, `discipline_staff_classes`, `information_schema`, `legacy_session_link_log`, `personnel_attendance`, `personnel_attendance_change_log`, `personnel_attendance_event_log`, `personnel_profiles`, `personnel_workdays`, `staff_registration_events`, `staff_registration_requests`, `teaching_assignments`, `teaching_schedule`, `users`

## `includes/co_teaching.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `personnel_positions`, `personnel_profiles`, `teaching_schedule`, `users`

## `includes/course_grades.php`
- وظیفه: امتیازهای آزمون و فعالیت کلاسی، محاسبات آموزشی و کنترل مجوز دبیر
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: `/class_labels.php`
- جدول‌های اشاره‌شده: `academic_years`, `course_assessments`, `course_grade_adjustments`, `course_grade_audit`, `course_marks`, `grades`, `majors`, `school_classes`, `score`, `student_class_history`, `students`, `subjects`, `teaching_assignments`, `users`

## `includes/data_cleanup.php`
- وظیفه: فهرست وابستگی‌های حذف، پیش‌نمایش و عملیات پاک‌سازی کنترل‌شده
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `academic_years`, `administrative_deletions`, `attendance_change_log`, `attendance_records`, `course_grade_adjustments`, `course_grade_audit`, `course_marks`, `discipline_incident_events`, `discipline_incidents`, `is`, `or`, `student_account_events`, `student_accounts`, `student_class_change_log`, `student_class_history`, `student_contact_profiles`, `student_discipline_views`, `student_guardian_verifications`, `student_login_otp_requests`, `student_registration_events`, `student_registration_requests`, `students`, `teaching_schedule`, `users`

## `includes/discipline.php`
- وظیفه: کنترل دامنهٔ کلاس، ثبت/ابطال موارد انضباطی و محاسبهٔ امتیاز
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `academic_years`, `discipline_categories`, `discipline_incident_events`, `discipline_incidents`, `discipline_staff_classes`, `grades`, `majors`, `personnel_positions`, `personnel_profiles`, `school_classes`, `student_class_history`, `students`, `teaching_assignments`

## `includes/discipline_page.php`
- وظیفه: رابط مشترک ثبت انضباط برای مدیر و دبیر بر اساس کلاس‌های مجاز
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: `/footer.php`, `/header.php`
- جدول‌های اشاره‌شده: `discipline_categories`, `discipline_incidents`, `students`, `users`

## `includes/footer.php`
- وظیفه: پایان صفحه، فایل‌های JS و نوارهای کاربری وابسته به نقش
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: —

## `includes/header.php`
- وظیفه: شروع HTML، برند مدرسه و ساخت منو بر اساس نقش و مجوزهای مؤثر
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: `/teacher_bottom_nav.php`
- جدول‌های اشاره‌شده: —

## `includes/import_helpers.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: —

## `includes/login_captcha.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: —

## `includes/panel_activation.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `panel_activation_settings`

## `includes/personnel_attendance_helpers.php`
- وظیفه: محاسبهٔ زیرمجموعه‌ها، اعتبارسنجی زمان و ثبت تراکنشی حضور کارکنان و تاریخچه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `academic_years`, `another`, `personnel_attendance`, `personnel_attendance_change_log`, `personnel_attendance_event_log`, `personnel_positions`, `personnel_profiles`, `personnel_workdays`, `school_classes`, `status`, `teaching_assignments`, `teaching_schedule`, `users`

## `includes/personnel_import.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `personnel_positions`, `personnel_profiles`, `personnel_workdays`, `position_id`, `users`

## `includes/schedule_helpers.php`
- وظیفه: قوانین زنگ، بلوک‌های زمانی و تداخل دبیر، کلاس و فضا در برنامه هفتگی
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `attendance_policy_settings`, `being`, `grades`, `majors`, `school_buildings`, `school_classes`, `school_spaces`, `subjects`, `teaching_assignments`, `teaching_schedule`, `the`, `users`

## `includes/school_profile.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `school_settings`, `yet`

## `includes/sms_limosms.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: —

## `includes/staff_registration_service.php`
- وظیفه: مراحل ثبت‌نام همکار، تأیید پیامک و اتصال درخواست به پرونده پرسنلی
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: `/panel_activation.php`, `/student_registration_helpers.php`, `/student_registration_service.php`
- جدول‌های اشاره‌شده: `admin_position_permissions`, `personnel_positions`, `personnel_profiles`, `staff_registration_events`, `staff_registration_requests`, `users`

## `includes/student_guardian_service.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: `/student_registration_service.php`
- جدول‌های اشاره‌شده: `session_digest`, `student_accounts`, `student_contact_profiles`, `student_guardian_verifications`, `students`, `the`, `users`

## `includes/student_history.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: `academic_years`, `attendance_records`, `attendance_sessions`, `school_classes`, `student_class_change_log`, `student_class_history`, `students`

## `includes/student_login_otp_service.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: `/auth_security.php`, `/student_registration_service.php`
- جدول‌های اشاره‌شده: `POST`, `session_digest`, `student_accounts`, `student_contact_profiles`, `student_login_otp_requests`, `student_login_settings`, `students`, `users`

## `includes/student_portal_helpers.php`
- وظیفه: خواندن درس‌ها، برنامه و سابقهٔ حضور اختصاصی دانش‌آموز احرازشده
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: —

## `includes/student_registration_helpers.php`
- وظیفه: اعتبارسنجی داده‌های ثبت‌نام، کد ملی، تلفن و کد پیامکی
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: —

## `includes/student_registration_service.php`
- وظیفه: مراحل ثبت‌نام دانش‌آموز، تطبیق هویت اولیه و ایجاد حساب مرتبط با پرونده
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: `/sms_limosms.php`, `/student_portal_helpers.php`, `/student_registration_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `majors`, `mobile`, `school_classes`, `student_account_events`, `student_accounts`, `student_contact_profiles`, `student_registration_events`, `student_registration_rate_limits`, `student_registration_requests`, `students`, `the`, `unavailable`, `users`

## `includes/student_username.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: `/student_registration_helpers.php`
- جدول‌های اشاره‌شده: `but`, `student_accounts`, `students`, `users`

## `includes/teacher_bottom_nav.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: —

## `includes/version.php`
- وظیفه: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه
- سطح دسترسی: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود
- فایل‌های واردشده: —
- جدول‌های اشاره‌شده: —

## `index.php`
- وظیفه: هدایت نقش‌ها به داشبورد مناسب پس از ورود
- سطح دسترسی: صفحهٔ عمومی یا نقطهٔ ورود
- فایل‌های واردشده: `/includes/app.php`, `/includes/footer.php`, `/includes/header.php`
- جدول‌های اشاره‌شده: `attendance_records`, `attendance_sessions`, `discipline_incidents`, `school_classes`, `student_accounts`, `students`, `teaching_assignments`, `teaching_schedule`, `users`

## `login.php`
- وظیفه: فرم ورود و کپچا، اعتبارسنجی رمز و هدایت به نقش مربوط
- سطح دسترسی: صفحهٔ عمومی یا نقطهٔ ورود
- فایل‌های واردشده: `/includes/app.php`, `/includes/auth_security.php`, `/includes/login_captcha.php`, `/includes/panel_activation.php`
- جدول‌های اشاره‌شده: `student_accounts`, `student_login_settings`, `students`, `users`

## `logout.php`
- وظیفه: کنترل و نمایش عملیات در پنل سامانه
- سطح دسترسی: صفحهٔ عمومی یا نقطهٔ ورود
- فایل‌های واردشده: `/includes/app.php`
- جدول‌های اشاره‌شده: —

## `otp_login.php`
- وظیفه: کنترل و نمایش عملیات در پنل سامانه
- سطح دسترسی: صفحهٔ عمومی یا نقطهٔ ورود
- فایل‌های واردشده: `/includes/app.php`, `/includes/student_login_otp_service.php`
- جدول‌های اشاره‌شده: —

## `register.php`
- وظیفه: فرم فعال‌سازی حساب دانش‌آموز و تأیید اطلاعات و موبایل
- سطح دسترسی: صفحهٔ عمومی یا نقطهٔ ورود
- فایل‌های واردشده: `/includes/app.php`, `/includes/panel_activation.php`, `/includes/student_registration_service.php`
- جدول‌های اشاره‌شده: `academic_years`, `grades`, `majors`, `school_classes`

## `staff_register.php`
- وظیفه: فرم فعال‌سازی همکار، ارسال و تأیید پیامک و انتظار بررسی مدیر
- سطح دسترسی: صفحهٔ عمومی یا نقطهٔ ورود
- فایل‌های واردشده: `/includes/app.php`, `/includes/staff_registration_service.php`
- جدول‌های اشاره‌شده: `personnel_positions`

## `student/attendance.php`
- وظیفه: سوابق حضور فقط برای student_id متصل به نشست جاری
- سطح دسترسی: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/student_portal_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `attendance_records`, `attendance_sessions`, `grades`, `majors`, `school_classes`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `student/discipline.php`
- وظیفه: کنترل دامنهٔ کلاس، ثبت/ابطال موارد انضباطی و محاسبهٔ امتیاز
- سطح دسترسی: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/discipline.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `academic_years`, `discipline_incidents`, `grades`, `last_seen_incident_id`, `majors`, `school_classes`, `student_discipline_views`, `users`

## `student/grades.php`
- وظیفه: نمایش نمرات شخصی دانش‌آموز، بدون امکان ویرایش
- سطح دسترسی: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/course_grades.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `a`, `academic_years`, `course_assessments`, `course_grade_adjustments`, `course_marks`, `grades`, `majors`, `school_classes`, `students`, `subjects`, `teaching_assignments`, `the`

## `student/guardian_contact.php`
- وظیفه: کنترل و نمایش عملیات در پنل دانش‌آموز
- سطح دسترسی: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/student_guardian_service.php`
- جدول‌های اشاره‌شده: `student_contact_profiles`

## `student/index.php`
- وظیفه: خلاصهٔ شخصی دانش‌آموز شامل کلاس، حضور، نمره و هشدار انضباط
- سطح دسترسی: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/discipline.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/schedule_helpers.php`, `/../includes/student_portal_helpers.php`, `/../includes/student_registration_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `attendance_records`, `attendance_sessions`, `discipline_incidents`, `grades`, `majors`, `school_buildings`, `school_classes`, `school_spaces`, `student_contact_profiles`, `student_discipline_views`, `students`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `student/password.php`
- وظیفه: کنترل و نمایش عملیات در پنل دانش‌آموز
- سطح دسترسی: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/student_portal_helpers.php`
- جدول‌های اشاره‌شده: `student_account_events`, `student_accounts`, `students`, `users`

## `student/schedule.php`
- وظیفه: کنترل و نمایش عملیات در پنل دانش‌آموز
- سطح دسترسی: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/schedule_helpers.php`, `/../includes/student_portal_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `grades`, `majors`, `school_buildings`, `school_classes`, `school_spaces`, `students`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `student/subjects.php`
- وظیفه: کنترل و نمایش عملیات در پنل دانش‌آموز
- سطح دسترسی: نقش student؛ شناسهٔ دانش‌آموز از نشست خوانده می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/student_portal_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `grades`, `majors`, `school_classes`, `students`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `teacher/attendance.php`
- وظیفه: فرم حضور و غیاب دانش‌آموز در جلسه درس و کنترل تخصیص دبیر
- سطح دسترسی: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/schedule_helpers.php`
- جدول‌های اشاره‌شده: `a`, `academic_years`, `attendance_change_log`, `attendance_policy_settings`, `attendance_records`, `attendance_session_revisions`, `attendance_sessions`, `grades`, `id`, `majors`, `school_classes`, `status`, `students`, `subjects`, `teaching_assignments`, `teaching_schedule`, `users`

## `teacher/discipline.php`
- وظیفه: کنترل دامنهٔ کلاس، ثبت/ابطال موارد انضباطی و محاسبهٔ امتیاز
- سطح دسترسی: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/discipline.php`, `/../includes/discipline_page.php`
- جدول‌های اشاره‌شده: —

## `teacher/grades.php`
- وظیفه: ثبت آزمون، نمره و امتیاز کلاسی با کنترل دبیر و کلاس
- سطح دسترسی: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/course_grades.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: `class`, `students`

## `teacher/index.php`
- وظیفه: هدایت نقش‌ها به داشبورد مناسب پس از ورود
- سطح دسترسی: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/schedule_helpers.php`
- جدول‌های اشاره‌شده: `academic_years`, `grades`, `majors`, `school_buildings`, `school_classes`, `school_spaces`, `subjects`, `teaching_assignments`, `teaching_schedule`

## `teacher/personnel.php`
- وظیفه: نمایش و ثبت حضور کارکنان زیرمجموعه با کنترل رابطهٔ گزارش‌دهی
- سطح دسترسی: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود
- فایل‌های واردشده: `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`, `/../includes/personnel_attendance_helpers.php`
- جدول‌های اشاره‌شده: `attendance_records`, `attendance_sessions`, `grades`, `majors`, `personnel_attendance`, `personnel_positions`, `personnel_profiles`, `school_classes`, `students`, `subjects`, `teaching_assignments`, `users`

## `teacher/workload.php`
- وظیفه: کنترل و نمایش عملیات در پنل دبیر
- سطح دسترسی: نقش teacher؛ دامنهٔ کلاس/زیرمجموعه در تابع سرویس کنترل می‌شود
- فایل‌های واردشده: `/../admin/workload_helpers.php`, `/../includes/app.php`, `/../includes/footer.php`, `/../includes/header.php`
- جدول‌های اشاره‌شده: —

## فایل‌های جدید نسخه ۷.۱۰.۰

### `admin/data_export.php`
- وظیفه: نمایش تمامی جدول‌های موجود در پایگاه داده بر اساس دسته، انتخاب ستون‌ها و شناسه رکوردها، تولید ZIP/CSV برای Excel.
- کنترل دسترسی: `require_real_admin()` و `verify_csrf()`؛ HTTPS اجباری.
- سرویس: `includes/data_transfer.php`؛ فیلتر کلاس/سال فقط در صورت رابطه معتبر.

### `admin/data_backup.php`
- وظیفه: ساخت بکاپ کامل رمزگذاری‌شده، پیش‌نمایش فایل آپلودی و بازیابی کنترل‌شده کل داده‌ها.
- کنترل دسترسی: مدیر اصلی + تأیید مجدد رمز مدیر + عبارت تأیید + CSRF + HTTPS.
- دیتابیس: همه جدول‌ها؛ `data_transfer_events` برای ثبت رویداد و `system_security_state` برای ابطال نشست.
- هشدار: ZIP/CSV خروجی این صفحه **برای بازیابی نیست**؛ فقط فایل `.fbackup` از همین ابزار مناسب است.

### `includes/data_transfer.php`
- وظیفه: کشف جداول/ستون‌ها، ساخت CSV و ZIP، گرفتن snapshot تراکنشی، رمزگذاری AES-GCM، کنترل ساختار، FK و بازیابی.
- مسیر فراخوان: `admin/data_export.php` و `admin/data_backup.php`.
- ورودی جدول‌ها و ستون‌ها فقط از whitelist واقعی متادیتای MySQL انتخاب می‌شود تا امکان تزریق SQL نباشد.

### `database/upgrade_data_transfer_v7_10.sql`
- جداول `system_security_state` و `data_transfer_events` را اضافه می‌کند؛ اطلاعات تاریخی را حذف نمی‌کند.
- پیش از آپلود فایل‌های PHP باید اجرا شود.

## الحاق نسخه ۷.۱۰.۱

- `admin/registration_participation.php`: گزارش مشارکت فعال‌سازی کلاس‌ها، فیلترها و خروجی CSV؛ از `includes/registration_participation.php` داده می‌گیرد و از مجوز مستقل `registration_participation` استفاده می‌کند.
