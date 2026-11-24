-- Version 7.4: discipline and administrative deletion audit.
-- Run ONCE after a verified backup, against the attendance database (not information_schema).
CREATE TABLE IF NOT EXISTS discipline_categories (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(140) NOT NULL,
 point_delta DECIMAL(5,2) NOT NULL COMMENT 'Negative=penalty, positive=credit',
 description VARCHAR(500) NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_discipline_category_title(title),
 CONSTRAINT fk_discipline_category_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_staff_classes (
 user_id BIGINT UNSIGNED NOT NULL,
 class_id BIGINT UNSIGNED NOT NULL,
 granted_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (user_id,class_id),
 CONSTRAINT fk_discipline_scope_staff FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_discipline_scope_class FOREIGN KEY (class_id) REFERENCES school_classes(id) ON DELETE CASCADE,
 CONSTRAINT fk_discipline_scope_actor FOREIGN KEY (granted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_incidents (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 student_id BIGINT UNSIGNED NOT NULL,
 class_id BIGINT UNSIGNED NOT NULL COMMENT 'Class at recording time, retained as a historical snapshot',
 academic_year_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 category_title_snapshot VARCHAR(140) NOT NULL,
 point_delta_snapshot DECIMAL(5,2) NOT NULL,
 occurred_on DATE NOT NULL,
 details VARCHAR(500) NULL COMMENT 'Visible to student',
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 voided_at DATETIME NULL,
 voided_by BIGINT UNSIGNED NULL,
 void_reason VARCHAR(500) NULL,
 CONSTRAINT fk_disc_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_class FOREIGN KEY (class_id) REFERENCES school_classes(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_category FOREIGN KEY (category_id) REFERENCES discipline_categories(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_author FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_void_actor FOREIGN KEY (voided_by) REFERENCES users(id) ON DELETE RESTRICT,
 INDEX idx_disc_student_year (student_id,academic_year_id,voided_at),
 INDEX idx_disc_class_date (class_id,occurred_on),
 INDEX idx_disc_actor (created_by,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_incident_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 incident_id BIGINT UNSIGNED NOT NULL,
 action ENUM('created','voided') NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 explanation VARCHAR(500) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_disc_event_case FOREIGN KEY (incident_id) REFERENCES discipline_incidents(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_event_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT,
 INDEX idx_disc_event_case (incident_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS administrative_deletions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 entity_type VARCHAR(50) NOT NULL,
 entity_id BIGINT UNSIGNED NOT NULL,
 operation ENUM('safe_delete','student_purge') NOT NULL,
 counts_summary TEXT NULL,
 performed_by BIGINT UNSIGNED NOT NULL,
 performed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_admin_delete_actor FOREIGN KEY (performed_by) REFERENCES users(id) ON DELETE RESTRICT,
 INDEX idx_admin_delete_time (performed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
