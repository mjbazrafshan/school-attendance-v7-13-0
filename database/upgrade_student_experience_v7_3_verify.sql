SELECT DATABASE() AS selected_database;
SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('student_login_settings','student_login_otp_requests','student_guardian_verifications');
SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_registration_requests' AND COLUMN_NAME IN ('guardian_name_pending','guardian_mobile_pending','guardian_verified_at','guardian_otp_digest');
SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_contact_profiles' AND COLUMN_NAME='guardian_mobile_verified_at';
SELECT otp_login_enabled FROM student_login_settings WHERE id=1;
SELECT COUNT(*) AS current_student_accounts FROM student_accounts;
