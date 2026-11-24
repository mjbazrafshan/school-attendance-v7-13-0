-- Read-only check. Select the intended school database in phpMyAdmin first.
SELECT DATABASE() AS selected_database;
SELECT table_name FROM information_schema.tables
 WHERE table_schema=DATABASE() AND table_name IN
 ('users','students','school_classes','teaching_assignments','discipline_incidents','course_assessments','course_marks','course_grade_adjustments','course_grade_audit');
SELECT COUNT(*) AS students_before FROM students;
SELECT COUNT(*) AS assignments_before FROM teaching_assignments;
SELECT COUNT(*) AS discipline_cases_before FROM discipline_incidents;
