SELECT DATABASE() AS selected_database;
SELECT COUNT(*) AS current_student_accounts FROM student_accounts;
SELECT COUNT(*) AS current_registration_requests FROM student_registration_requests;
SELECT COUNT(*) AS current_contact_profiles FROM student_contact_profiles;
SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_registration_requests' AND COLUMN_NAME='guardian_verified_at';
SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('student_login_settings','student_login_otp_requests','student_guardian_verifications');
