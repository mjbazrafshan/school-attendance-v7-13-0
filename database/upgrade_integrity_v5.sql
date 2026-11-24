-- V5: run ONLY after a verified full database backup. Existing sessions remain unchanged.
-- Do not run twice. Run on the existing database, not on a fresh install.
-- Existing legacy sessions have schedule_id=NULL and are preserved for reports.
ALTER TABLE attendance_sessions
  ADD COLUMN schedule_id BIGINT UNSIGNED NULL AFTER session_no;
ALTER TABLE attendance_sessions
  ADD CONSTRAINT fk_session_schedule FOREIGN KEY (schedule_id) REFERENCES teaching_schedule(id) ON DELETE SET NULL;
ALTER TABLE attendance_sessions DROP INDEX uq_session;
ALTER TABLE attendance_sessions ADD UNIQUE KEY uq_session_schedule (schedule_id, session_date);

CREATE TABLE IF NOT EXISTS attendance_change_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 session_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NOT NULL,
 old_status ENUM('present','absent','late') NULL,
 new_status ENUM('present','absent','late') NOT NULL,
 changed_by BIGINT UNSIGNED NOT NULL,
 changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_attendance_audit_session (session_id,changed_at),
 CONSTRAINT fk_attendance_audit_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(id),
 CONSTRAINT fk_attendance_audit_student FOREIGN KEY (student_id) REFERENCES students(id),
 CONSTRAINT fk_attendance_audit_user FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS personnel_attendance_change_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 attendance_date DATE NOT NULL,
 old_status ENUM('present','absent','late','leave') NULL,
 new_status ENUM('present','absent','late','leave') NOT NULL,
 changed_by BIGINT UNSIGNED NOT NULL,
 changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_personnel_audit_user_date (user_id,attendance_date),
 CONSTRAINT fk_personnel_audit_user FOREIGN KEY (user_id) REFERENCES users(id),
 CONSTRAINT fk_personnel_audit_actor FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
