-- READ ONLY -- Execute against the STAGING COPY of the existing V5 database before upgrading.
-- Do not run V6 on a database that has not successfully completed the V5 schema upgrade.
SELECT DATABASE() AS connected_database, VERSION() AS mysql_or_mariadb_version,
       @@character_set_database AS db_charset, @@sql_mode AS sql_mode;
-- Existing tables and V5 schedule_id must already exist.
SELECT table_name FROM information_schema.tables
 WHERE table_schema=DATABASE() AND table_name IN
 ('users','students','school_classes','academic_years','teaching_assignments','teaching_schedule',
  'attendance_sessions','attendance_records','personnel_profiles','personnel_workdays',
  'personnel_attendance','attendance_policy_settings','attendance_change_log',
  'personnel_attendance_change_log')
 ORDER BY table_name;
SELECT column_name, column_type, is_nullable
 FROM information_schema.columns
 WHERE table_schema=DATABASE() AND table_name='attendance_sessions'
       AND column_name IN ('id','session_date','session_no','schedule_id')
 ORDER BY ordinal_position;
-- Capture counts to compare with post-install verification. THESE STATEMENTS CHANGE NOTHING.
SELECT 'users' AS data_set,COUNT(*) AS rows_before FROM users
UNION ALL SELECT 'students',COUNT(*) FROM students
UNION ALL SELECT 'class_history_existing',COUNT(*) FROM students WHERE class_id IS NOT NULL
UNION ALL SELECT 'attendance_sessions',COUNT(*) FROM attendance_sessions
UNION ALL SELECT 'attendance_records',COUNT(*) FROM attendance_records
UNION ALL SELECT 'personnel_attendance',COUNT(*) FROM personnel_attendance
UNION ALL SELECT 'legacy_unlinked_sessions',COUNT(*) FROM attendance_sessions WHERE schedule_id IS NULL;
SELECT COUNT(*) AS current_year_count FROM academic_years WHERE is_current=1;
SELECT COUNT(*) AS duplicate_active_class_subject
 FROM (SELECT ta.class_id,ta.subject_id FROM teaching_assignments ta
       WHERE ta.active=1 GROUP BY ta.class_id,ta.subject_id HAVING COUNT(*)>1) duplicates;
-- Warning: V6 cannot infer the correct shift for pre-V5 sessions; keep these untouched.
SELECT id,assignment_id,session_date,session_no FROM attendance_sessions
 WHERE schedule_id IS NULL ORDER BY session_date DESC,id DESC LIMIT 30;
