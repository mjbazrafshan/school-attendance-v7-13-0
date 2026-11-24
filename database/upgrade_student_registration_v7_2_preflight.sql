-- READ-ONLY: run in your actual school database, not information_schema.
SELECT DATABASE() AS selected_database;
SELECT COUNT(*) AS active_students FROM students WHERE active=1;
SELECT COUNT(*) AS existing_student_accounts FROM student_accounts;
SELECT COUNT(*) AS current_years FROM academic_years WHERE is_current=1;
SELECT COUNT(*) AS empty_national_codes FROM students WHERE active=1 AND (national_code IS NULL OR TRIM(national_code)='');
SELECT national_code,COUNT(*) AS count_students FROM students
 WHERE active=1 AND national_code IS NOT NULL AND TRIM(national_code)<>''
 GROUP BY national_code HAVING COUNT(*)>1 LIMIT 25;
-- Check that these columns exist before migration.
SELECT TABLE_NAME,COLUMN_NAME,IS_NULLABLE,COLUMN_TYPE FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('student_accounts','student_account_events')
 AND COLUMN_NAME IN ('provisioned_by','actor_user_id','event_type') ORDER BY TABLE_NAME,COLUMN_NAME;
