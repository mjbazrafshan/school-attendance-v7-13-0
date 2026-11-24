-- V7.2 ONLY: for an existing V7 / V7.1 installation. Back up first.
-- SELECT DATABASE() before running. Run once, during maintenance; DDL auto-commits.
-- Existing student accounts, attendance and class records remain untouched.
ALTER TABLE student_accounts MODIFY COLUMN provisioned_by BIGINT UNSIGNED NULL;
ALTER TABLE student_accounts ADD COLUMN provisioning_source ENUM('admin','self_registration') NOT NULL DEFAULT 'admin' AFTER provisioned_by;
ALTER TABLE student_account_events MODIFY COLUMN actor_user_id BIGINT UNSIGNED NULL;
ALTER TABLE student_account_events MODIFY COLUMN event_type ENUM('created','password_reset','activated','deactivated','password_changed','self_registered') NOT NULL;

CREATE TABLE student_registration_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 student_id BIGINT UNSIGNED NOT NULL,
 session_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 identity_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 grade_id TINYINT UNSIGNED NOT NULL,
 major_id BIGINT UNSIGNED NOT NULL,
 status ENUM('identified','otp_sent','verified','completed') NOT NULL DEFAULT 'identified',
 mobile VARCHAR(16) NULL,
 mobile_owner ENUM('student','guardian') NULL,
 otp_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 otp_expires_at DATETIME NULL,
 otp_sent_at DATETIME NULL,
 otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 verified_at DATETIME NULL,
 expires_at DATETIME NOT NULL,
 completed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_registration_student (student_id),
 INDEX idx_registration_status (status,created_at),
 CONSTRAINT fk_registration_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_registration_rate_limits (
 rate_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 window_start DATETIME NOT NULL,
 attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_contact_profiles (
 student_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 mobile VARCHAR(16) NOT NULL,
 mobile_owner ENUM('student','guardian') NOT NULL,
 mobile_verified_at DATETIME NOT NULL,
 guardian_name VARCHAR(100) NULL,
 guardian_phone VARCHAR(16) NULL,
 emergency_phone VARCHAR(16) NULL,
 consent_at DATETIME NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_student_profile_mobile (mobile),
 CONSTRAINT fk_student_profile_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_registration_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 request_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NOT NULL,
 event_type ENUM('identified','sms_requested','sms_accepted','sms_failed','otp_rejected','phone_verified','completed') NOT NULL,
 ip_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_reg_events_student(student_id,occurred_at),
 INDEX idx_reg_events_request(request_id,id),
 CONSTRAINT fk_reg_event_request FOREIGN KEY (request_id) REFERENCES student_registration_requests(id) ON DELETE RESTRICT,
 CONSTRAINT fk_reg_event_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
