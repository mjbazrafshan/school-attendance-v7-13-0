-- Apply only after upgrade_finance_v7_11_0.sql, on verified staging backup.
-- Required installment dates are part of the draft and immutable upon publication.
CREATE TABLE IF NOT EXISTS finance_rule_due_dates (
 rule_id BIGINT UNSIGNED NOT NULL,
 installment_no TINYINT UNSIGNED NOT NULL,
 due_date DATE NOT NULL,
 PRIMARY KEY (rule_id, installment_no),
 CONSTRAINT fk_fin_due_rule FOREIGN KEY (rule_id) REFERENCES finance_rules(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
