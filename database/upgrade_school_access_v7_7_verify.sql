-- Read-only post-migration verification.
SELECT DATABASE() AS selected_database;
SELECT school_name,school_address,school_phone FROM school_settings WHERE id=1;
SELECT COUNT(*) AS position_permissions FROM admin_position_permissions;
SELECT COUNT(*) AS individual_permissions FROM admin_user_permissions;
SELECT COUNT(*) AS student_records_after FROM students;
SELECT COUNT(*) AS permission_change_events FROM admin_permission_audit;
