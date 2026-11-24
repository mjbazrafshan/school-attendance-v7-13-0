-- افزودن نوع درس عمومی/تخصصی و محدوده پایه/رشته
-- قبل از اجرا پشتیبان دیتابیس بگیرید؛ این فایل را فقط یک بار اجرا کنید.
-- برای درس‌های قبلی تا حد امکان از روابط فعلی program_subjects نوع را تشخیص می‌دهد.

ALTER TABLE subjects
    ADD COLUMN subject_type ENUM('general','specialty') NULL DEFAULT NULL AFTER weekly_hours,
    ADD COLUMN grade_id TINYINT UNSIGNED NULL AFTER subject_type,
    ADD COLUMN major_id BIGINT UNSIGNED NULL AFTER grade_id,
    ADD CONSTRAINT fk_subject_scope_grade FOREIGN KEY (grade_id) REFERENCES grades(id),
    ADD CONSTRAINT fk_subject_scope_major FOREIGN KEY (major_id) REFERENCES majors(id),
    ADD INDEX idx_subject_scope (subject_type, grade_id, major_id);

-- اگر درس فقط در یک پایه و یک رشته فعال بوده، آن را تخصصی فرض کن.
-- اگر در یک پایه و چند رشته فعال بوده، آن را عمومی فرض کن.
-- درس‌های پراکنده در چند پایه یا بدون نگاشت، عمداً نیازمند بازبینی مدیر می‌مانند.
UPDATE subjects s
JOIN (
    SELECT ps.subject_id,
           MIN(ps.grade_id) AS inferred_grade_id,
           COUNT(DISTINCT ps.grade_id) AS grade_count,
           MIN(ps.major_id) AS inferred_major_id,
           COUNT(DISTINCT ps.major_id) AS major_count
    FROM program_subjects ps
    WHERE ps.active = 1
    GROUP BY ps.subject_id
) inferred ON inferred.subject_id = s.id
SET s.grade_id = CASE WHEN inferred.grade_count = 1 THEN inferred.inferred_grade_id ELSE NULL END,
    s.major_id = CASE WHEN inferred.grade_count = 1 AND inferred.major_count = 1 THEN inferred.inferred_major_id ELSE NULL END,
    s.subject_type = CASE
        WHEN inferred.grade_count = 1 AND inferred.major_count = 1 THEN 'specialty'
        WHEN inferred.grade_count = 1 AND inferred.major_count > 1 THEN 'general'
        ELSE NULL
    END;

-- درس عمومی برای تمام رشته‌های فعال در پایه خودش قابل استفاده است.
INSERT INTO program_subjects (grade_id, major_id, subject_id, active)
SELECT DISTINCT s.grade_id, m.id, s.id, 1
FROM subjects s
JOIN majors m ON m.active = 1
WHERE s.subject_type = 'general' AND s.grade_id IS NOT NULL AND s.active = 1
ON DUPLICATE KEY UPDATE active = 1;
