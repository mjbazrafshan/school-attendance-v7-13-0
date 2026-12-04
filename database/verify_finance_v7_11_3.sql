-- Expect two tables and both request states pending/approved/rejected.
SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('finance_adjustment_requests','finance_refund_requests');
SELECT 'adjustment requests' AS kind,state,COUNT(*) AS records FROM finance_adjustment_requests GROUP BY state
UNION ALL SELECT 'refund requests',state,COUNT(*) FROM finance_refund_requests GROUP BY state;
SELECT 'unlinked approved adjustments' AS issue,COUNT(*) AS count FROM finance_adjustment_requests WHERE state='approved' AND adjustment_id IS NULL
UNION ALL SELECT 'unlinked approved refunds',COUNT(*) FROM finance_refund_requests WHERE state='approved' AND refund_id IS NULL;
