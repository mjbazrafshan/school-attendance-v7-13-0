-- SELECT THE SCHOOL DATABASE FIRST. Read-only checks before migration.
SELECT DATABASE() AS selected_database;
SELECT COUNT(*) AS admins_before FROM users WHERE role='admin';
SELECT COUNT(*) AS staff_before FROM users WHERE role='teacher';
SELECT COUNT(*) AS positions_before FROM personnel_positions;
SELECT COUNT(*) AS students_before FROM students;
