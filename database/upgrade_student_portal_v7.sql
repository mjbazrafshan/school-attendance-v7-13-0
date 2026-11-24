-- V7: run ONLY after V6 tables are installed. Backup and test on staging first.
-- Maintenance window: disable writes until the PHP code has been upgraded.
-- Compatible with MySQL 8 / MariaDB (InnoDB). DDL implicitly commits.
-- Step 1: add the student role, preserving admin/teacher data.
ALTER TABLE users MODIFY COLUMN role ENUM('admin','teacher','student') NOT NULL;

-- Step 2: provision no accounts automatically: the administrator issues one-time passwords explicitly.
CREATE TABLE IF NOT EXISTS student_accounts (
    student_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    must_change_password TINYINT(1) NOT NULL DEFAULT 1,
    auth_version INT UNSIGNED NOT NULL DEFAULT 1,
    provisioned_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_password_reset_at TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_student_account_student FOREIGN KEY(student_id) REFERENCES students(id) ON DELETE RESTRICT,
    CONSTRAINT fk_student_account_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_student_account_actor FOREIGN KEY(provisioned_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_account_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    event_type ENUM('created','password_reset','activated','deactivated','password_changed') NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    event_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_student_account_event_student(student_id,event_at),
    CONSTRAINT fk_student_account_event_student FOREIGN KEY(student_id) REFERENCES students(id),
    CONSTRAINT fk_student_account_event_user FOREIGN KEY(user_id) REFERENCES users(id),
    CONSTRAINT fk_student_account_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
