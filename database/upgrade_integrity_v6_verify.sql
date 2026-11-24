-- READ ONLY -- Execute AFTER upgrade_integrity_v6.sql against the STAGING COPY.
SELECT DATABASE() AS connected_database, VERSION() AS mysql_or_mariadb_version;
SELECT table_name FROM information_schema.tables
 WHERE table_schema=DATABASE() AND table_name IN
 ('attendance_session_revisions','student_class_history','student_class_change_log',
  'personnel_attendance_event_log','login_rate_limits','legacy_session_link_log')
 ORDER BY table_name;
-- All six V6 tables must appear above.
SELECT 'users' AS data_set,COUNT(*) AS rows_after FROM users
UNION ALL SELECT 'students',COUNT(*) FROM students
UNION ALL SELECT 'attendance_sessions',COUNT(*) FROM attendance_sessions
UNION ALL SELECT 'attendance_records',COUNT(*) FROM attendance_records
UNION ALL SELECT 'personnel_attendance',COUNT(*) FROM personnel_attendance
UNION ALL SELECT 'student_class_history',COUNT(*) FROM student_class_history
UNION ALL SELECT 'student_class_change_log',COUNT(*) FROM student_class_change_log
UNION ALL SELECT 'unlinked_sessions',COUNT(*) FROM attendance_sessions WHERE schedule_id IS NULL;
SELECT COUNT(*) AS current_memberships_inconsistent
 FROM students st
 WHERE st.class_id IS NOT NULL AND NOT EXISTS (
    SELECT 1 FROM student_class_history h
    WHERE h.student_id=st.id AND h.class_id=st.class_id AND h.valid_until IS NULL);
SELECT COUNT(*) AS duplicate_open_memberships FROM
 (SELECT student_id FROM student_class_history WHERE valid_until IS NULL
  GROUP BY student_id HAVING COUNT(*)>1) duplicates;
-- Historical status events are not reconstructed: only new changes are logged.
-- Existing attendance and personnel rows must equal the PRE-FLIGHT counts.
