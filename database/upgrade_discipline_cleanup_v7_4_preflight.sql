-- Read-only preflight. Select the project DB first.
SELECT DATABASE() AS database_selected;
SELECT table_name FROM information_schema.tables
 WHERE table_schema=DATABASE() AND table_name IN
 ('users','students','school_classes','teaching_assignments','student_accounts','attendance_records','student_registration_requests');
SELECT COUNT(*) AS students_before FROM students;
SELECT COUNT(*) AS attendance_before FROM attendance_records;
SELECT COUNT(*) AS accounts_before FROM student_accounts;
