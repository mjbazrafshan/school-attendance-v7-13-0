-- Read-only checks before migration; execute separately in phpMyAdmin.
SELECT COUNT(*) AS historical_sessions FROM attendance_sessions;
SELECT COUNT(*) AS historical_attendance_records FROM attendance_records;
SELECT COUNT(*) AS sessions_without_records FROM attendance_sessions s WHERE NOT EXISTS (SELECT 1 FROM attendance_records r WHERE r.session_id=s.id);
SELECT COUNT(*) AS active_years FROM academic_years WHERE is_current=1;
SELECT COUNT(*) AS duplicate_legacy_slot_candidates FROM (
 SELECT assignment_id,session_date,session_no,COUNT(*) n FROM attendance_sessions
 GROUP BY assignment_id,session_date,session_no HAVING COUNT(*)>1
) x;
