-- ارتقای ساختار پرسنل، سمت‌ها، سلسله‌مراتب و حضور و غیاب پرسنل
-- برای دیتابیس موجود اجرا شود؛ از دیتابیس نسخه پشتیبان بگیرید.
CREATE TABLE IF NOT EXISTS personnel_positions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(120) NOT NULL UNIQUE,
 parent_position_id BIGINT UNSIGNED NULL,
 is_system TINYINT(1) NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_position_parent FOREIGN KEY (parent_position_id) REFERENCES personnel_positions(id) ON DELETE SET NULL,
 INDEX idx_position_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_profiles (
 user_id BIGINT UNSIGNED PRIMARY KEY,
 position_id BIGINT UNSIGNED NULL,
 custom_position_title VARCHAR(120) NULL,
 manager_user_id BIGINT UNSIGNED NULL,
 personnel_code VARCHAR(60) NULL UNIQUE,
 notes VARCHAR(500) NULL,
 attendance_shift ENUM('morning','afternoon','both') NOT NULL DEFAULT 'morning',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_profile_position FOREIGN KEY (position_id) REFERENCES personnel_positions(id) ON DELETE SET NULL,
 CONSTRAINT fk_profile_manager FOREIGN KEY (manager_user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_profile_manager (manager_user_id), INDEX idx_profile_position (position_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_workdays (
 user_id BIGINT UNSIGNED NOT NULL,
 weekday TINYINT UNSIGNED NOT NULL COMMENT '0=Saturday ... 5=Thursday',
 PRIMARY KEY (user_id,weekday),
 CONSTRAINT fk_workday_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_attendance (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 attendance_date DATE NOT NULL,
 status ENUM('present','absent','late','leave') NOT NULL DEFAULT 'present',
 check_in TIME NULL,
 check_out TIME NULL,
 note VARCHAR(500) NULL,
 recorded_by BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_pattendance_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_pattendance_recorder FOREIGN KEY (recorded_by) REFERENCES users(id),
 UNIQUE KEY uq_personnel_attendance_date (user_id,attendance_date),
 INDEX idx_pattendance_date_status (attendance_date,status), INDEX idx_pattendance_user_date (user_id,attendance_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO personnel_positions (title,is_system) VALUES
('دبیر',1),('هنرآموز',1),('معاون آموزشی',1),('معاون فنی',1),('معاون اجرایی',1),('سرپرست کارگاه',1),('مشاور',1),('معاون پرورشی',1);
-- پیوند سلسله‌مراتب پیش‌فرض بر اساس عنوان سمت
UPDATE personnel_positions p JOIN personnel_positions parent ON parent.title='معاون آموزشی' SET p.parent_position_id=parent.id WHERE p.title='دبیر';
UPDATE personnel_positions p JOIN personnel_positions parent ON parent.title='معاون فنی' SET p.parent_position_id=parent.id WHERE p.title='سرپرست کارگاه';
UPDATE personnel_positions p JOIN personnel_positions parent ON parent.title='سرپرست کارگاه' SET p.parent_position_id=parent.id WHERE p.title='هنرآموز';
UPDATE personnel_positions p JOIN personnel_positions parent ON parent.title='معاون پرورشی' SET p.parent_position_id=parent.id WHERE p.title='مشاور';

-- برای کاربران teacher موجود، پروفایل اولیه دبیر ایجاد می‌شود.
INSERT IGNORE INTO personnel_profiles (user_id,position_id)
SELECT u.id,p.id FROM users u JOIN personnel_positions p ON p.title='دبیر' WHERE u.role='teacher';

-- افزودن شیفت حضور برای مسئولان (در صورت وجود جدول از قبل).
SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='personnel_profiles' AND COLUMN_NAME='attendance_shift');
SET @sql := IF(@col_exists=0, 'ALTER TABLE personnel_profiles ADD COLUMN attendance_shift ENUM(\'morning\',\'afternoon\',\'both\') NOT NULL DEFAULT \'morning\' AFTER notes', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Attendance weekday restriction: default ON to preserve the existing policy.
CREATE TABLE IF NOT EXISTS attendance_policy_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    allow_only_scheduled_day TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO attendance_policy_settings (id, allow_only_scheduled_day)
VALUES (1, 1)
ON DUPLICATE KEY UPDATE id=VALUES(id);
