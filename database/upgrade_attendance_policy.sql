-- Attendance weekday restriction: default ON to preserve the existing policy.
CREATE TABLE IF NOT EXISTS attendance_policy_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    allow_only_scheduled_day TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO attendance_policy_settings (id, allow_only_scheduled_day)
VALUES (1, 1)
ON DUPLICATE KEY UPDATE id=VALUES(id);
