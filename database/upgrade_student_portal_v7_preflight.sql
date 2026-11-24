-- READ ONLY: execute against the selected V6 application database, not information_schema.
SELECT DATABASE() AS selected_database;
SELECT COUNT(*) AS users_before FROM users;
SELECT role,COUNT(*) AS accounts_before FROM users GROUP BY role;
SELECT COUNT(*) AS students_before FROM students;
SELECT COUNT(*) AS attendance_records_before FROM attendance_records;
SELECT COUNT(*) AS active_students_without_class FROM students WHERE active=1 AND class_id IS NULL;
SELECT COUNT(*) AS v6_memberships FROM student_class_history;
SELECT COUNT(*) AS v6_login_rate_limit_rows FROM login_rate_limits;
