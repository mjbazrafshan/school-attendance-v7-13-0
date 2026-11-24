-- Read-only verification after one successful migration.
SELECT DATABASE() AS selected_database;
SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE()
 AND table_name IN ('course_assessments','course_marks','course_grade_adjustments','course_grade_audit')
 ORDER BY table_name;
SELECT COUNT(*) AS assessments FROM course_assessments;
SELECT COUNT(*) AS recorded_marks FROM course_marks;
SELECT COUNT(*) AS classwork_adjustments FROM course_grade_adjustments;
SELECT COUNT(*) AS grade_audit_events FROM course_grade_audit;
SELECT COUNT(*) AS students_after FROM students;
SELECT COUNT(*) AS assignments_after FROM teaching_assignments;
