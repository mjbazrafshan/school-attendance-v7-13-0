-- ارتقای دیتابیس برای ساختمان‌ها، کلاس‌ها و کارگاه‌ها
-- قبل از اجرا از دیتابیس پشتیبان بگیرید. این اسکریپت را می‌توان دوباره اجرا کرد.
-- ابتدا باید upgrade_weekly_schedule.sql اجرا شده باشد تا teaching_schedule وجود داشته باشد.

CREATE TABLE IF NOT EXISTS school_buildings (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL UNIQUE,
 address VARCHAR(255) NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS school_spaces (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 building_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(120) NOT NULL,
 space_type ENUM('classroom','workshop') NOT NULL DEFAULT 'classroom',
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_space_building FOREIGN KEY (building_id) REFERENCES school_buildings(id),
 UNIQUE KEY uq_space_building_name (building_id,name),
 INDEX idx_space_type_active (space_type,active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- افزودن space_id فقط اگر هنوز وجود ندارد (سازگار با نسخه‌های رایج MySQL/MariaDB)
SET @db_name = DATABASE();
SET @column_exists = (
 SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
 WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='teaching_schedule' AND COLUMN_NAME='space_id'
);
SET @sql = IF(@column_exists=0,
 'ALTER TABLE teaching_schedule ADD COLUMN space_id BIGINT UNSIGNED NULL',
 'SELECT ''ستون space_id از قبل وجود دارد'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- افزودن کلید خارجی فقط اگر قبلاً ثبت نشده است
SET @fk_exists = (
 SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA=@db_name AND TABLE_NAME='teaching_schedule'
   AND CONSTRAINT_NAME='fk_schedule_space' AND CONSTRAINT_TYPE='FOREIGN KEY'
);
SET @sql = IF(@fk_exists=0,
 'ALTER TABLE teaching_schedule ADD CONSTRAINT fk_schedule_space FOREIGN KEY (space_id) REFERENCES school_spaces(id) ON DELETE SET NULL',
 'SELECT ''کلید خارجی fk_schedule_space از قبل وجود دارد'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
