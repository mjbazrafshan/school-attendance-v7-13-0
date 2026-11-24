SELECT DATABASE() AS database_selected;
SELECT table_name FROM information_schema.tables
 WHERE table_schema=DATABASE() AND table_name IN
 ('discipline_categories','discipline_staff_classes','discipline_incidents','discipline_incident_events','administrative_deletions');
SELECT COUNT(*) AS discipline_cases FROM discipline_incidents;
SELECT COUNT(*) AS students_after FROM students;
