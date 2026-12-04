-- 7.11.4: all statements read-only. Investigate any issues before enabling portal.
SELECT enabled AS student_portal_enabled FROM finance_settings WHERE id=1;
SELECT (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'finance\_%') AS finance_table_count;
SELECT COUNT(*) AS mismatched_charge_years FROM finance_student_charges c JOIN finance_rules r ON r.id=c.rule_id WHERE c.academic_year_id<>r.academic_year_id;
SELECT COUNT(*) AS mismatched_payment_allocations FROM finance_payment_allocations a JOIN finance_payments p ON p.id=a.payment_id JOIN finance_student_charges c ON c.id=a.charge_id WHERE p.student_id<>c.student_id OR p.academic_year_id<>c.academic_year_id;
SELECT COUNT(*) AS reversed_payments_with_refunds FROM finance_payment_reversals r JOIN finance_refunds f ON f.payment_id=r.payment_id;
SELECT COUNT(*) AS negative_or_zero_amounts FROM finance_payments WHERE amount_toman<=0;
SELECT COUNT(*) AS over_allocated_payments FROM (SELECT p.id,p.amount_toman,COALESCE(SUM(a.amount_toman),0) used_toman FROM finance_payments p LEFT JOIN finance_payment_allocations a ON a.payment_id=p.id GROUP BY p.id,p.amount_toman) x WHERE used_toman>amount_toman;
SELECT COUNT(*) AS invalid_finance_installment_totals FROM (SELECT c.id,c.amount_toman,COALESCE(SUM(i.amount_toman),0) installment_total FROM finance_student_charges c LEFT JOIN finance_installments i ON i.charge_id=c.id GROUP BY c.id,c.amount_toman) x WHERE x.amount_toman<>x.installment_total;
