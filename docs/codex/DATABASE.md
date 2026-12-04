# پایگاه داده و مهاجرت

## نصب تازه بر مبنای 7.11.4.4

اسکیمای کامل نصب تازه در `database/schema.sql` قرار دارد. فقط یک بار روی دیتابیس خالی اجرا شود. اولین CREATE برای `users` در صورت وجود جدول خطا می‌دهد تا نصب تازه پیش از رسیدن به seedها متوقف شود. راهنمای جاری در [نصب](../INSTALL_FA.md) و جزئیات تطبیق با مسیر تاریخی در [STAB-001](STAB-001.md) آمده است. جداول مالی مبالغ صحیح تومان دارند. بخش‌های زیر سابقه بررسی 7.6.1 و قراردادهای اولیه را حفظ می‌کنند.

## نقشه نمونه از schema واقعی 7.6.1 (نه فهرست کامل)
| حوزه | جدول‌های مشاهده‌شده |
|---|---|
| هویت و ساختار آموزشی | `users`, `academic_years`, `grades`, `majors`, `school_classes`, `students` |
| درس و برنامه | `subjects`, `program_subjects`, `teaching_assignments`, `school_buildings`, `school_spaces`, `teaching_schedule` |
| حضور | `attendance_sessions`, `attendance_records`, `attendance_change_log`, `attendance_session_revisions`, `attendance_policy_settings` |
| پرسنل | `personnel_positions`, `personnel_profiles`, `personnel_workdays`, `personnel_attendance`, `personnel_attendance_change_log`, `personnel_attendance_event_log` |
| تاریخچه | `student_class_history`, `student_class_change_log`, `legacy_session_link_log` |
| حساب هنرجو و امنیت | `student_accounts`, `student_account_events`, `student_registration_requests`, `student_registration_rate_limits`, `student_contact_profiles`, `student_registration_events`, `student_login_settings`, `student_login_otp_requests`, `student_guardian_verifications`, `login_rate_limits` |
| انضباط | `discipline_categories`, `discipline_staff_classes` و سایر جداولی که باید از schema خوانده شوند |

روابط مهم مشاهده‌شده: `school_classes` به سال/پایه/رشته؛ `teaching_assignments` به کلاس/درس/دبیر و دبیر دوم؛ `teaching_schedule` به تخصیص/فضا؛ `attendance_sessions` به تخصیص/برنامه؛ `attendance_records` به جلسه/هنرجو. کلید یکتا برای `(session_id,student_id)` و `(schedule_id,session_date)` در schema وجود دارد. رفتار دقیق nullable/FK و وضعیت دیتابیس موجود باید بررسی شود.

## پروتکل ارتقا
1. نسخه کد، نسخه موتور DB و وضعیت مهاجرت‌ها را با `information_schema` و مستندات واقعی ثبت کنید؛ ساختار بدون داده حساس را مقایسه کنید.
2. نسخه پشتیبان فایل و DB تهیه و امکان restore را روی محیط ایزوله ثابت کنید؛ نسخه تولید فقط برای مالک.
3. روی staging با داده ساختگی، preflight سپس migration مناسب سپس verify؛ مهاجرت‌های قدیمی را از روی حدس اجرا نکنید. DDL ممکن است implicit commit داشته باشد؛ rollback واقعی مبتنی بر restore آزموده‌شده یا migration جبرانی مصوب است.
4. شمار رکوردها، orphan/duplicate، FK، index، حفظ سوابق، نصب تازه و ارتقا را کنترل کنید. نصب تازه فقط با schema یکپارچه نهایی؛ SQL نصب تازه روی DB فعال ممنوع.
5. هر migration جدید: نام نسخه‌دار، مستندات پیش‌نیاز و ترتیب، کنترل پیش‌شرط، راهبرد retry امن یا توقف روشن، بررسی بعد از اجرا، و عدم حذف داده بدون تأیید.

## مالی — قرارداد طراحی، نه DDL موجود
هسته مالی 7.11.0 در گفتگو با ۱۲ جدول و `FinanceLedger` گزارش شده؛ نام و ساختار واقعی جدول‌ها اینجا در دسترس نیست. از بسته واقعی استخراج کنید. مدل منطقی باید هزینه/تعهد سالانه، تخصیص هزینه، دریافت، تخصیص دریافت، اعتبار، تخفیف/معافیت، برنامه اقساط، ابطال/استرداد و audit را پوشش دهد. کلیدهای یکتایی و idempotency برای جلوگیری از هزینه/پرداخت تکراری، محدودیت تعلق به هنرجو و سال، قفل/تراکنش برای همزمانی و سیاست عدم حذف ثبت مالی لازم است. واحد ریال/تومان و نوع ذخیره‌سازی را مالک/کد تأیید کند؛ از عدد اعشاری شناور برای پول استفاده نشود. تسویه و اعتبار اضافی، تخصیص FIFO در صورت تأیید قواعد و استرداد تأییدشده با تست مرزی مشخص شوند. هیچ نام جدول یا مانده فرضی را به عنوان واقعیت ثبت نکنید.
