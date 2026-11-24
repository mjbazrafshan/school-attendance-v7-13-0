-- V7.5 additive, preserving existing student, teacher, attendance and discipline records.
-- Run ONCE on a backed-up clone of the V7.4 database, then verify.
CREATE TABLE IF NOT EXISTS course_assessments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 assignment_id BIGINT UNSIGNED NOT NULL,
 title VARCHAR(120) NOT NULL,
 assessment_type ENUM('exam','quiz','classwork') NOT NULL,
 held_on DATE NOT NULL,
 max_score DECIMAL(5,2) NOT NULL DEFAULT 20.00,
 weight DECIMAL(5,2) NOT NULL DEFAULT 1.00,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_course_assessment_assignment FOREIGN KEY (assignment_id) REFERENCES teaching_assignments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_assessment_author FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
 INDEX idx_course_assessment_assignment (assignment_id,held_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_marks (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 assessment_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NOT NULL,
 score DECIMAL(5,2) NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_course_mark_student (assessment_id,student_id),
 INDEX idx_course_mark_student (student_id),
 CONSTRAINT fk_course_mark_assessment FOREIGN KEY (assessment_id) REFERENCES course_assessments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_mark_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_mark_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_mark_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_grade_adjustments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 assignment_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NOT NULL,
 delta DECIMAL(5,2) NOT NULL,
 reason VARCHAR(250) NOT NULL,
 occurred_on DATE NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 voided_at TIMESTAMP NULL DEFAULT NULL,
 voided_by BIGINT UNSIGNED NULL,
 void_reason VARCHAR(250) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_course_adjustment_student (student_id,assignment_id),
 CONSTRAINT fk_course_adjust_assignment FOREIGN KEY (assignment_id) REFERENCES teaching_assignments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_adjust_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_adjust_author FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_adjust_voider FOREIGN KEY (voided_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_grade_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 assignment_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NULL,
 assessment_id BIGINT UNSIGNED NULL,
 action ENUM('assessment_create','assessment_update','mark_set','mark_clear','adjustment_add','adjustment_void') NOT NULL,
 old_value DECIMAL(5,2) NULL,
 new_value DECIMAL(5,2) NULL,
 explanation VARCHAR(250) NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 happened_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_course_audit_student (student_id,happened_at),
 INDEX idx_course_audit_assignment (assignment_id,happened_at),
 CONSTRAINT fk_course_audit_assignment FOREIGN KEY (assignment_id) REFERENCES teaching_assignments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_audit_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_audit_assessment FOREIGN KEY (assessment_id) REFERENCES course_assessments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
