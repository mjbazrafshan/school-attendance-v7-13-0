SELECT student_enabled,staff_enabled FROM panel_activation_settings WHERE id=1;
SHOW COLUMNS FROM personnel_profiles LIKE 'national_code';
SHOW COLUMNS FROM personnel_profiles LIKE 'emergency_mobile';
SHOW COLUMNS FROM personnel_profiles LIKE 'mobile_verified_at';
SHOW TABLES LIKE 'staff_registration_requests';
SHOW TABLES LIKE 'staff_registration_events';
SELECT COUNT(*) AS existing_personnel_preserved FROM personnel_profiles;
