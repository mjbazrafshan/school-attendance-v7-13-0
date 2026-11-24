-- Run ONCE on existing V7.2 database after taking a verified backup.
-- No student accounts or attendance records are removed.
ALTER TABLE student_registration_requests
 ADD COLUMN guardian_name_pending VARCHAR(100) NULL AFTER verified_at,
 ADD COLUMN guardian_mobile_pending VARCHAR(16) NULL AFTER guardian_name_pending,
 ADD COLUMN guardian_otp_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER guardian_mobile_pending,
 ADD COLUMN guardian_otp_expires_at DATETIME NULL AFTER guardian_otp_digest,
 ADD COLUMN guardian_otp_sent_at DATETIME NULL AFTER guardian_otp_expires_at,
 ADD COLUMN guardian_otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER guardian_otp_sent_at,
 ADD COLUMN guardian_verified_at DATETIME NULL AFTER guardian_otp_attempts;
ALTER TABLE student_contact_profiles
 ADD COLUMN guardian_mobile_verified_at DATETIME NULL AFTER guardian_phone;
-- For legacy completed registrations, do NOT guess that an unverified guardian phone was verified.
-- Only if the verified original phone belongs to a guardian and matches guardian_phone,
-- it is appropriate to copy the verification time:
UPDATE student_contact_profiles
 SET guardian_mobile_verified_at=mobile_verified_at
 WHERE mobile_owner='guardian' AND guardian_phone=mobile AND guardian_name IS NOT NULL;
ALTER TABLE student_registration_events MODIFY COLUMN event_type
 ENUM('identified','sms_requested','sms_accepted','sms_failed','otp_rejected','phone_verified',
      'guardian_sms_requested','guardian_sms_accepted','guardian_sms_failed','guardian_otp_rejected','guardian_phone_verified','completed') NOT NULL;
CREATE TABLE student_login_settings (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 otp_login_enabled TINYINT(1) NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO student_login_settings(id,otp_login_enabled) VALUES(1,0);
CREATE TABLE student_login_otp_requests (
 user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 session_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 mobile VARCHAR(16) NOT NULL,
 otp_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 otp_sent_at DATETIME NOT NULL,
 otp_expires_at DATETIME NOT NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 CONSTRAINT fk_login_otp_student FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE student_guardian_verifications (
 user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 student_id BIGINT UNSIGNED NOT NULL,
 session_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 guardian_name VARCHAR(100) NOT NULL,
 guardian_phone VARCHAR(16) NOT NULL,
 otp_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 otp_expires_at DATETIME NOT NULL,
 otp_sent_at DATETIME NOT NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 CONSTRAINT fk_guardian_verify_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_guardian_verify_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
