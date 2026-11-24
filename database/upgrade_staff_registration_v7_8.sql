-- V7.8 - Run once, after a tested database backup, on V7.7 schema.
-- No existing user account is activated/disabled by this migration.
CREATE TABLE IF NOT EXISTS panel_activation_settings (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 student_enabled TINYINT(1) NOT NULL DEFAULT 0,
 staff_enabled TINYINT(1) NOT NULL DEFAULT 0,
 updated_by BIGINT UNSIGNED NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_panel_activation_editor FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO panel_activation_settings (id,student_enabled,staff_enabled) VALUES (1,0,0);

-- Nullable for all legacy staff records; required only in staff self-registration.
ALTER TABLE personnel_profiles
 ADD COLUMN national_code VARCHAR(10) NULL,
 ADD COLUMN emergency_mobile VARCHAR(11) NULL,
 ADD COLUMN mobile_verified_at DATETIME NULL,
 ADD COLUMN registration_source ENUM('admin','self_registration') NOT NULL DEFAULT 'admin',
 ADD UNIQUE KEY uq_personnel_national_code (national_code);

CREATE TABLE IF NOT EXISTS staff_registration_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 first_name VARCHAR(100) NOT NULL,
 last_name VARCHAR(100) NOT NULL,
 national_code VARCHAR(10) NOT NULL,
 personnel_code VARCHAR(60) NOT NULL,
 position_id BIGINT UNSIGNED NOT NULL,
 mobile VARCHAR(11) NOT NULL,
 emergency_mobile VARCHAR(11) NOT NULL,
 session_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status ENUM('otp_sent','verified','pending','approved','rejected') NOT NULL DEFAULT 'otp_sent',
 otp_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 otp_sent_at DATETIME NULL,
 otp_expires_at DATETIME NULL,
 otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 mobile_verified_at DATETIME NULL,
 password_hash VARCHAR(255) NULL,
 expires_at DATETIME NOT NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 reviewed_at DATETIME NULL,
 reviewed_note VARCHAR(400) NULL,
 linked_user_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_staff_request_national (national_code),
 UNIQUE KEY uq_staff_request_personnel (personnel_code),
 INDEX idx_staff_request_status (status,updated_at),
 CONSTRAINT fk_staff_request_position FOREIGN KEY (position_id) REFERENCES personnel_positions(id),
 CONSTRAINT fk_staff_request_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT fk_staff_request_user FOREIGN KEY (linked_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_registration_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 request_id BIGINT UNSIGNED NOT NULL,
 event_type ENUM('started','sms_accepted','sms_failed','sms_verified','sms_rejected','submitted','approved','rejected') NOT NULL,
 actor_user_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_staff_reg_event_request FOREIGN KEY (request_id) REFERENCES staff_registration_requests(id) ON DELETE CASCADE,
 CONSTRAINT fk_staff_reg_event_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_staff_reg_event_date (request_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
