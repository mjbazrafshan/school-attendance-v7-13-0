-- v7.11.4.3: apply ONCE on an up-to-date 7.11.4.2 database BEFORE uploading PHP.
-- Non-destructive schema changes; no educational or financial rows are deleted here.
CREATE TABLE IF NOT EXISTS administrative_bulk_resets (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 reset_mode ENUM('attendance','teaching','classes','catalog') NOT NULL,
 counts_json TEXT NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_bulk_reset_time(occurred_at),
 CONSTRAINT fk_bulk_reset_admin FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_assessment_plans (
 assessment_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 starts_at TIME NULL,
 duration_minutes SMALLINT UNSIGNED NULL,
 venue VARCHAR(160) NOT NULL DEFAULT '',
 instructions VARCHAR(500) NOT NULL DEFAULT '',
 status ENUM('draft','published','cancelled') NOT NULL DEFAULT 'draft',
 published_at DATETIME NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_course_assessment_plan FOREIGN KEY(assessment_id) REFERENCES course_assessments(id) ON DELETE RESTRICT,
 INDEX idx_assessment_plan_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
