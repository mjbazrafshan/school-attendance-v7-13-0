-- Run after migration / after test data transactions to detect accounting inconsistencies.
SELECT 'duplicate receipts' AS check_name, COUNT(*) AS problems FROM (
 SELECT academic_year_id,receipt_no FROM finance_payments GROUP BY academic_year_id,receipt_no HAVING COUNT(*)>1
) x;
SELECT 'overallocated payment' AS check_name,COUNT(*) AS problems FROM (
 SELECT p.id,p.amount_toman,COALESCE(SUM(a.amount_toman),0) AS allocated
 FROM finance_payments p LEFT JOIN finance_payment_allocations a ON a.payment_id=p.id
 GROUP BY p.id,p.amount_toman HAVING allocated>p.amount_toman
) x;
SELECT 'cross-student-year allocation' AS check_name,COUNT(*) AS problems
 FROM finance_payment_allocations a
 JOIN finance_payments p ON p.id=a.payment_id
 JOIN finance_student_charges c ON c.id=a.charge_id
 WHERE p.student_id<>c.student_id OR p.academic_year_id<>c.academic_year_id;
SELECT 'reversed and refunded' AS check_name,COUNT(*) AS problems
 FROM finance_payment_reversals r JOIN finance_refunds f ON f.payment_id=r.payment_id;
