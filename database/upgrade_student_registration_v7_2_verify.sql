-- READ-ONLY: run after successful migration.
SELECT DATABASE() AS selected_database;
SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('student_registration_requests','student_registration_rate_limits','student_registration_events','student_contact_profiles') ORDER BY TABLE_NAME;
SELECT TABLE_NAME,COLUMN_NAME,IS_NULLABLE,COLUMN_TYPE FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('student_accounts','student_account_events')
 AND COLUMN_NAME IN ('provisioned_by','provisioning_source','actor_user_id','event_type') ORDER BY TABLE_NAME,COLUMN_NAME;
SELECT COUNT(*) AS existing_accounts_preserved FROM student_accounts;
SELECT COUNT(*) AS registration_requests FROM student_registration_requests;
