-- Run after upgrade v7.11.0 + v7.11.1, on intended school database.
SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'finance_%' ORDER BY TABLE_NAME;
SELECT COUNT(*) AS orphan_due_dates FROM finance_rule_due_dates d LEFT JOIN finance_rules r ON r.id=d.rule_id WHERE r.id IS NULL;
SELECT COUNT(*) AS duplicate_student_rule_charges FROM (SELECT rule_id,student_id FROM finance_student_charges GROUP BY rule_id,student_id HAVING COUNT(*)>1) t;
SELECT COUNT(*) AS invalid_year_charges FROM finance_student_charges c JOIN finance_rules r ON r.id=c.rule_id WHERE c.academic_year_id<>r.academic_year_id;
SELECT COUNT(*) AS installment_mismatch_charges FROM (SELECT c.id,c.amount_toman,COALESCE(SUM(i.amount_toman),0) total FROM finance_student_charges c LEFT JOIN finance_installments i ON i.charge_id=c.id GROUP BY c.id,c.amount_toman HAVING c.amount_toman<>total) t;
