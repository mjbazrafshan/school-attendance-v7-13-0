-- مهاجرت نسخه قبلی به مدیریت ساعت هفتگی درس و ساعت موظف/غیرموظف دبیر
-- فقط یک بار روی دیتابیس موجود اجرا کنید و قبل از اجرا نسخه پشتیبان بگیرید.
-- ساعت درس‌های قدیمی به ۰.۰ مقداردهی اولیه می‌شود؛ لطفاً ساعت واقعی هر درس را در پنل مدیریت وارد کنید.

ALTER TABLE subjects
    ADD COLUMN weekly_hours DECIMAL(4,1) NOT NULL DEFAULT 0.0 AFTER code;

ALTER TABLE teaching_assignments
    ADD COLUMN workload_type ENUM('employed','non_employed') NOT NULL DEFAULT 'employed' AFTER teacher_user_id;

-- پس از اجرا، از منوی «درس‌ها» ساعت هفتگی درس‌های موجود را وارد کنید.
-- تخصیص‌های قبلی به‌صورت پیش‌فرض «موظف» در نظر گرفته شده‌اند؛ در پروفایل هر دبیر قابل تغییر هستند.
