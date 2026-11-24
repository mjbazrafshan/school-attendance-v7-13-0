SELECT DATABASE() AS selected_database;
SELECT COUNT(*) AS student_accounts_without_national_code FROM student_accounts sa JOIN students s ON s.id=sa.student_id WHERE s.national_code IS NULL OR s.national_code NOT REGEXP '^[0-9]{10}$';
SELECT national_code,COUNT(*) AS duplicates FROM students WHERE national_code IS NOT NULL AND national_code<>'' GROUP BY national_code HAVING COUNT(*)>1;
SELECT s.id AS student_id,s.national_code,u.username AS existing_username,collision.id AS collision_user_id FROM student_accounts sa JOIN students s ON s.id=sa.student_id JOIN users u ON u.id=sa.user_id JOIN users collision ON collision.username=s.national_code AND collision.id<>u.id;
SELECT COUNT(*) AS active_assignments FROM teaching_assignments WHERE active=1;
