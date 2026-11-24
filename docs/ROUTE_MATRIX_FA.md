# ماتریس مسیرهای مدیریت — نسخه ۷.۹.۰

ستون «مجوز مشاهده» از کاتالوگ واقعی PHP خوانده شده است؛ مسیرهای بدون مجوز واگذاری فقط برای مدیر اصلی هستند. هر POST ناشناخته برای کاربر واگذارشده ۴۰۳ است.

| مسیر | مجوز مشاهدهٔ واگذارشده | عملیات قابل واگذاری |
|---|---|---|
| `admin/academic_years.php` | **فقط مدیر اصلی** | بدون عملیات قابل واگذاری |
| `admin/access_control.php` | **فقط مدیر اصلی** | بدون عملیات قابل واگذاری |
| `admin/assignments.php` | `assignments` | `assignments.create`، `assignments.edit`، `assignments.toggle`، `assignments.delete` |
| `admin/attendance_settings.php` | **فقط مدیر اصلی** | بدون عملیات قابل واگذاری |
| `admin/audit_log.php` | `audit_log` | بدون عملیات قابل واگذاری |
| `admin/class_report.php` | `reports` | بدون عملیات قابل واگذاری |
| `admin/classes.php` | `classes` | `classes.create`، `classes.edit`، `classes.toggle` |
| `admin/course_grades.php` | `grades` | بدون عملیات قابل واگذاری |
| `admin/data_cleanup.php` | **فقط مدیر اصلی** | بدون عملیات قابل واگذاری |
| `admin/discipline.php` | `discipline` | `discipline.add` |
| `admin/discipline_categories.php` | `discipline_categories` | `discipline_categories.create`، `discipline_categories.edit`، `discipline_categories.toggle`، `discipline_categories.delete` |
| `admin/discipline_scopes.php` | **فقط مدیر اصلی** | بدون عملیات قابل واگذاری |
| `admin/export_report.php` | `reports` | بدون عملیات قابل واگذاری |
| `admin/import.php` | `import` | `import.students` |
| `admin/legacy_sessions.php` | **فقط مدیر اصلی** | بدون عملیات قابل واگذاری |
| `admin/locations.php` | `locations` | `locations.create`، `locations.edit`، `locations.toggle` |
| `admin/majors.php` | `majors` | `majors.create`، `majors.edit`، `majors.toggle` |
| `admin/missing_attendance.php` | `reports` | بدون عملیات قابل واگذاری |
| `admin/panel_activation.php` | **فقط مدیر اصلی** | بدون عملیات قابل واگذاری |
| `admin/personnel_attendance.php` | `personnel_attendance` | `personnel_attendance.record` |
| `admin/program_profile.php` | `programs` | `programs.add`، `programs.remove` |
| `admin/programs.php` | `programs` | `programs.add`، `programs.remove` |
| `admin/readiness.php` | `readiness` | بدون عملیات قابل واگذاری |
| `admin/reports.php` | `reports` | بدون عملیات قابل واگذاری |
| `admin/school_settings.php` | **فقط مدیر اصلی** | بدون عملیات قابل واگذاری |
| `admin/staff_registrations.php` | **فقط مدیر اصلی** | بدون عملیات قابل واگذاری |
| `admin/student_accounts.php` | `student_accounts` | `student_accounts.create`، `student_accounts.toggle` |
| `admin/student_login_settings.php` | **فقط مدیر اصلی** | بدون عملیات قابل واگذاری |
| `admin/student_registrations.php` | `student_registrations` | بدون عملیات قابل واگذاری |
| `admin/students.php` | `students` | `students.create`، `students.edit`، `students.toggle` |
| `admin/subjects.php` | `subjects` | `subjects.create`، `subjects.edit`، `subjects.toggle` |
| `admin/teacher_profile.php` | `assignments` | فرم‌های آن به `assignments.php` ارسال می‌شوند |
| `admin/teachers.php` | `teachers` | `teachers.create`، `teachers.edit`، `teachers.toggle` |
| `admin/weekly_program.php` | `weekly_program` | بدون عملیات قابل واگذاری |


## نسخه ۷.۱۰.۰ — صفحات جدید فقط برای مدیر اصلی

| مسیر | GET | POST | کنترل |
|---|---|---|---|
| `admin/data_export.php` | انتخاب بخش، ستون و فیلتر | ساخت ZIP انتخابی | `require_real_admin`, CSRF, HTTPS |
| `admin/data_backup.php` | تولید/پیش‌نمایش/تاریخچه | ساخت بکاپ، آپلود، بازیابی | `require_real_admin`, CSRF, HTTPS, رمز مدیر؛ بازیابی با تأیید چندمرحله‌ای |

## الحاق نسخه ۷.۱۰.۱

- `admin/registration_participation.php` → مجوز مشاهدهٔ `registration_participation`؛ فقط GET و CSV؛ بدون عملیات نوشتنی.
