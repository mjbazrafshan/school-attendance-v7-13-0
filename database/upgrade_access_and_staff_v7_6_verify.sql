SELECT DATABASE() AS selected_database;
SHOW COLUMNS FROM subjects LIKE 'is_workshop';
SHOW COLUMNS FROM teaching_assignments LIKE 'co_teacher_user_id';
SELECT COUNT(*) AS co_teaching_assignments FROM teaching_assignments WHERE co_teacher_user_id IS NOT NULL;
SELECT COUNT(*) AS remaining_mismatched_student_usernames FROM users u JOIN student_accounts sa ON sa.user_id=u.id JOIN students s ON s.id=sa.student_id WHERE s.national_code REGEXP '^[0-9]{10}$' AND u.username<>s.national_code;

SELECT COUNT(*) AS discipline_alert_view_rows FROM student_discipline_views;
