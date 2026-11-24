-- پس از مهاجرت؛ هیچ اطلاعاتی را تغییر نمی‌دهد.
SELECT 'system_security_state' AS table_name,COUNT(*) AS rows_count FROM system_security_state
UNION ALL SELECT 'data_transfer_events',COUNT(*) FROM data_transfer_events;
SELECT LENGTH(auth_generation) AS generation_length FROM system_security_state WHERE id=1;
