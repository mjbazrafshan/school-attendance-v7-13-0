-- Select the APPLICATION database before running; results are read-only.
SELECT DATABASE() AS chosen_database;
SELECT COUNT(*) AS users_before FROM users;
SELECT COUNT(*) AS profiles_before FROM personnel_profiles;
SELECT COUNT(*) AS active_positions FROM personnel_positions WHERE active=1;
SELECT COUNT(*) AS duplicate_nonempty_personnel_codes FROM
  (SELECT personnel_code FROM personnel_profiles WHERE personnel_code IS NOT NULL AND personnel_code<>'' GROUP BY personnel_code HAVING COUNT(*)>1) x;
SELECT COUNT(*) AS student_accounts_before FROM student_accounts;
