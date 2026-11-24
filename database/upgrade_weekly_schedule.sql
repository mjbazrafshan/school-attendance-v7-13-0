-- ارتقای دیتابیس سامانه حضور و غیاب برای برنامه هفتگی دبیران
-- قبل از اجرا از دیتابیس پشتیبان بگیرید. این فایل را فقط یک بار اجرا کنید.
-- برنامه‌های هفتگی جدید از تاریخ ثبت تا پایان سال تحصیلی مربوط به کلاس به‌صورت تکرارشونده در نظر گرفته می‌شوند.

CREATE TABLE IF NOT EXISTS teaching_schedule (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    weekday TINYINT UNSIGNED NOT NULL COMMENT '0=Saturday, 1=Sunday, 2=Monday, 3=Tuesday, 4=Wednesday, 5=Thursday',
    shift ENUM('morning','afternoon') NOT NULL,
    period_no TINYINT UNSIGNED NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_schedule_assignment FOREIGN KEY (assignment_id) REFERENCES teaching_assignments(id) ON DELETE CASCADE,
    UNIQUE KEY uq_teaching_schedule_slot (assignment_id, weekday, shift, period_no),
    INDEX idx_schedule_time (weekday, shift, period_no, active),
    INDEX idx_schedule_assignment_active (assignment_id, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- برنامه‌های قبلی حفظ می‌شوند؛ برای هر تخصیص قدیمی، از صفحه «تخصیص تدریس» روز و زنگ تعریف کنید.
