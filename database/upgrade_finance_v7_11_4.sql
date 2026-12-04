-- 7.11.4 does not require a schema modification.
-- finance_settings.enabled exists since 7.11.0 and remains OFF by default.
-- Do not automatically enable student finance. Run verify_finance_v7_11_4.sql.
SELECT '7.11.4: no DDL migration; student finance stays disabled until explicit admin approval' AS notice;
