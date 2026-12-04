-- Inspect table presence and basic column signatures after migration (read only).
SELECT TABLE_NAME, ENGINE FROM INFORMATION_SCHEMA.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('administrative_bulk_resets','course_assessment_plans');
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('administrative_bulk_resets','course_assessment_plans')
ORDER BY TABLE_NAME,ORDINAL_POSITION;
