-- READ ONLY: after migration. Run this on the same database used for preflight.
SELECT DATABASE() AS selected_database;
SHOW COLUMNS FROM users LIKE 'role';
SHOW TABLES LIKE 'student_accounts';
SHOW TABLES LIKE 'student_account_events';
SELECT role,COUNT(*) AS accounts_after FROM users GROUP BY role;
SELECT COUNT(*) AS student_portal_accounts FROM student_accounts;
SELECT COUNT(*) AS invalid_student_accounts FROM student_accounts sa
LEFT JOIN users u ON u.id=sa.user_id
LEFT JOIN students s ON s.id=sa.student_id
WHERE u.id IS NULL OR s.id IS NULL OR u.role<>'student';
SELECT COUNT(*) AS attendance_records_after FROM attendance_records;
