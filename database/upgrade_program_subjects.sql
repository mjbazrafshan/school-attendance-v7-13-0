-- اضافه‌کردن پروفایل برنامه درسی برای هر ترکیب پایه/رشته
-- قبل از اجرا از دیتابیس نسخه پشتیبان تهیه کنید.
-- این فایل را فقط یک بار و پس از مهاجرت‌های قبلی (در صورت نیاز) اجرا کنید.

CREATE TABLE IF NOT EXISTS program_subjects (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    grade_id TINYINT UNSIGNED NOT NULL,
    major_id BIGINT UNSIGNED NOT NULL,
    subject_id BIGINT UNSIGNED NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_program_subject_grade FOREIGN KEY (grade_id) REFERENCES grades(id),
    CONSTRAINT fk_program_subject_major FOREIGN KEY (major_id) REFERENCES majors(id),
    CONSTRAINT fk_program_subject_subject FOREIGN KEY (subject_id) REFERENCES subjects(id),
    UNIQUE KEY uq_program_subject (grade_id, major_id, subject_id),
    INDEX idx_program_subject_profile (grade_id, major_id, active),
    INDEX idx_program_subject_subject (subject_id, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- سازگاری با اطلاعات قبلی: هر درسی که قبلاً در کلاسی تدریس می‌شده،
-- به برنامه درسی همان پایه/رشته منتقل می‌شود؛ تخصیص‌های قبلی حذف نمی‌شوند.
INSERT IGNORE INTO program_subjects (grade_id, major_id, subject_id, active)
SELECT DISTINCT c.grade_id, c.major_id, ta.subject_id, 1
FROM teaching_assignments ta
JOIN school_classes c ON c.id = ta.class_id;
