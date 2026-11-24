-- نسخه ۷.۱۰.۰: پیش از جایگزینی فایل‌های PHP اجرا شود.
-- این فایل هیچ جدول یا ردیف قبلی را حذف/ویرایش نمی‌کند.
CREATE TABLE IF NOT EXISTS system_security_state (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    auth_generation CHAR(64) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- مقدار اولیهٔ تصادفی در اولین اجرا، و بدون تغییر در اجرای مجدد.
INSERT IGNORE INTO system_security_state(id,auth_generation)
VALUES (1,LOWER(SHA2(CONCAT(UUID(),UUID(),RAND()),256)));

CREATE TABLE IF NOT EXISTS data_transfer_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    event_type ENUM('export','backup','restore') NOT NULL,
    actor_username VARCHAR(80) NOT NULL,
    file_sha256 CHAR(64) NOT NULL,
    table_count INT UNSIGNED NOT NULL DEFAULT 0,
    row_count INT UNSIGNED NOT NULL DEFAULT 0,
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_transfer_event_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
