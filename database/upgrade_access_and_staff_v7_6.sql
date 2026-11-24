-- V7.6: Run after V7.5 on a TEST COPY. Backup first. Do not rerun blindly.
-- Existing attendance and grade records remain tied to the same assignment_id.
ALTER TABLE subjects ADD COLUMN is_workshop TINYINT(1) NOT NULL DEFAULT 0 AFTER subject_type;
ALTER TABLE teaching_assignments ADD COLUMN co_teacher_user_id BIGINT UNSIGNED NULL AFTER teacher_user_id,
  ADD INDEX idx_assignment_co_teacher_active (co_teacher_user_id,active),
  ADD CONSTRAINT fk_assign_co_teacher FOREIGN KEY (co_teacher_user_id) REFERENCES users(id) ON DELETE RESTRICT;
-- Student usernames: only unambiguous valid-format codes, never overwrite a conflicting username.
-- Reconcile remaining accounts manually using preflight results; password and sessions are unchanged.
UPDATE users u
JOIN student_accounts sa ON sa.user_id=u.id
JOIN students s ON s.id=sa.student_id
LEFT JOIN users collision ON collision.username=TRIM(s.national_code) AND collision.id<>u.id
SET u.username=TRIM(s.national_code)
WHERE u.role='student' AND s.national_code REGEXP '^[0-9]{10}$'
  AND u.username<>TRIM(s.national_code)
  AND (SELECT COUNT(*) FROM students same WHERE same.national_code=s.national_code)=1
  AND collision.id IS NULL;

CREATE TABLE IF NOT EXISTS assignment_co_teacher_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 assignment_id BIGINT UNSIGNED NOT NULL,
 old_teacher_id BIGINT UNSIGNED NULL,
 new_teacher_id BIGINT UNSIGNED NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_assignment_co_events_assignment (assignment_id,changed_at),
 CONSTRAINT fk_assignment_co_events_assignment FOREIGN KEY(assignment_id) REFERENCES teaching_assignments(id) ON DELETE CASCADE,
 CONSTRAINT fk_assignment_co_events_actor FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_discipline_views (
 student_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 last_seen_incident_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_student_disc_views_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Initial rollout: existing cases are historical; only cases added afterward show a new alert.
INSERT INTO student_discipline_views(student_id,last_seen_incident_id)
 SELECT student_id,MAX(id) FROM discipline_incidents WHERE voided_at IS NULL GROUP BY student_id
 ON DUPLICATE KEY UPDATE last_seen_incident_id=GREATEST(last_seen_incident_id,VALUES(last_seen_incident_id));
