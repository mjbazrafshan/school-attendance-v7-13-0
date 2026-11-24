-- V6: additive and repeatable upgrade for databases already on v5.
-- BACK UP THE DATABASE, then stop attendance writes while upgrading.
-- This script creates new tables; it does NOT guess the timetable slot of legacy sessions.
-- DATE(UTC_TIMESTAMP()+INTERVAL 210 MINUTE) is Iran local date (UTC+03:30).

CREATE TABLE IF NOT EXISTS attendance_session_revisions (
    session_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    updated_by BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_session_revision_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(id) ON DELETE CASCADE,
    CONSTRAINT fk_session_revision_actor FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_class_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    class_id BIGINT UNSIGNED NOT NULL,
    valid_from DATE NOT NULL,
    valid_until DATE NULL COMMENT 'Exclusive end date',
    source ENUM('initial','manual','import') NOT NULL DEFAULT 'manual',
    changed_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_student_history_dates (student_id, valid_from, valid_until),
    INDEX idx_class_history_dates (class_id, valid_from, valid_until),
    CONSTRAINT fk_student_history_student FOREIGN KEY (student_id) REFERENCES students(id),
    CONSTRAINT fk_student_history_class FOREIGN KEY (class_id) REFERENCES school_classes(id),
    CONSTRAINT fk_student_history_actor FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Immutable event log: even multiple corrections on one date remain traceable.
CREATE TABLE IF NOT EXISTS student_class_change_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    old_class_id BIGINT UNSIGNED NULL,
    new_class_id BIGINT UNSIGNED NULL,
    effective_date DATE NOT NULL,
    source ENUM('manual','import') NOT NULL,
    changed_by BIGINT UNSIGNED NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_class_change_student (student_id, changed_at),
    INDEX idx_class_change_date (effective_date, changed_at),
    CONSTRAINT fk_class_change_student FOREIGN KEY (student_id) REFERENCES students(id),
    CONSTRAINT fk_class_change_old FOREIGN KEY (old_class_id) REFERENCES school_classes(id) ON DELETE SET NULL,
    CONSTRAINT fk_class_change_new FOREIGN KEY (new_class_id) REFERENCES school_classes(id) ON DELETE SET NULL,
    CONSTRAINT fk_class_change_actor FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_attendance_event_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    attendance_date DATE NOT NULL,
    old_status ENUM('present','absent','late','leave') NULL,
    new_status ENUM('present','absent','late','leave') NOT NULL,
    old_check_in TIME NULL,
    old_check_out TIME NULL,
    new_check_in TIME NULL,
    new_check_out TIME NULL,
    old_note VARCHAR(500) NULL,
    new_note VARCHAR(500) NULL,
    reason VARCHAR(500) NULL,
    changed_by BIGINT UNSIGNED NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_staff_events_date (attendance_date, changed_at),
    INDEX idx_staff_events_user (user_id, changed_at),
    CONSTRAINT fk_staff_event_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_staff_event_actor FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_rate_limits (
    rate_key CHAR(64) NOT NULL PRIMARY KEY,
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    window_started DATETIME NOT NULL,
    locked_until DATETIME NULL,
    INDEX idx_login_limits_expiry (window_started, locked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historical class memberships cannot be reconstructed reliably from a single current class_id.
-- Mark the existing membership as known only from the upgrade date forward.
-- Safe on rerun: never overwrite an existing student's history.
INSERT INTO student_class_history (student_id,class_id,valid_from,source)
SELECT s.id,s.class_id,DATE(UTC_TIMESTAMP()+ INTERVAL 210 MINUTE),'initial'
FROM students s
WHERE s.class_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM student_class_history h WHERE h.student_id=s.id);

CREATE TABLE IF NOT EXISTS legacy_session_link_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 session_id BIGINT UNSIGNED NOT NULL,
 new_schedule_id BIGINT UNSIGNED NOT NULL,
 linked_by BIGINT UNSIGNED NOT NULL,
 linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_legacy_link_session (session_id),
 CONSTRAINT fk_legacy_link_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(id),
 CONSTRAINT fk_legacy_link_schedule FOREIGN KEY (new_schedule_id) REFERENCES teaching_schedule(id),
 CONSTRAINT fk_legacy_link_actor FOREIGN KEY (linked_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
