-- فقط خواندنی؛ ابتدا دیتابیس اصلی سامانه را در phpMyAdmin انتخاب کنید.
SELECT DATABASE() AS selected_database;
SELECT COUNT(*) AS total_users FROM users;
SELECT COUNT(*) AS total_students FROM students;
SELECT COUNT(*) AS total_attendance_records FROM attendance_records;
SELECT TABLE_NAME,ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND ENGINE<>'InnoDB';
