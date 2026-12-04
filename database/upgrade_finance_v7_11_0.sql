-- V7.11.0: Finance foundation for existing school-attendance 7.10.1.
-- Do NOT execute schema.sql over an existing database. Run after verified backup/staging test.
-- This migration creates new tables only, does not enable payments or student visibility.
-- All monetary columns store signed integer TOMAN. PHP must not convert money to floats.
CREATE TABLE IF NOT EXISTS finance_settings (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 enabled TINYINT(1) NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO finance_settings (id,enabled) VALUES (1,0);

CREATE TABLE IF NOT EXISTS finance_rules (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 academic_year_id BIGINT UNSIGNED NOT NULL,
 code VARCHAR(60) NOT NULL,
 title VARCHAR(160) NOT NULL,
 amount_toman BIGINT NOT NULL,
 installment_count TINYINT UNSIGNED NOT NULL DEFAULT 1,
 state ENUM('draft','published','retired') NOT NULL DEFAULT 'draft',
 version INT UNSIGNED NOT NULL DEFAULT 1,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 published_at DATETIME NULL,
 UNIQUE KEY uq_finance_rule_year_code (academic_year_id,code),
 CONSTRAINT fk_fin_rule_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_rule_actor FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_rule_scopes (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 rule_id BIGINT UNSIGNED NOT NULL,
 grade_id TINYINT UNSIGNED NULL,
 major_id BIGINT UNSIGNED NULL,
 class_id BIGINT UNSIGNED NULL,
 scope_key VARCHAR(100) NOT NULL,
 UNIQUE KEY uq_fin_scope (rule_id,scope_key),
 CONSTRAINT fk_fin_scope_rule FOREIGN KEY (rule_id) REFERENCES finance_rules(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_scope_grade FOREIGN KEY (grade_id) REFERENCES grades(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_scope_major FOREIGN KEY (major_id) REFERENCES majors(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_scope_class FOREIGN KEY (class_id) REFERENCES school_classes(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_student_charges (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 rule_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NOT NULL,
 academic_year_id BIGINT UNSIGNED NOT NULL,
 class_id_snapshot BIGINT UNSIGNED NULL,
 title_snapshot VARCHAR(160) NOT NULL,
 amount_toman BIGINT NOT NULL,
 state ENUM('active','void') NOT NULL DEFAULT 'active',
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_fin_charge_rule_student (rule_id,student_id),
 INDEX idx_fin_charge_student_year (student_id,academic_year_id),
 CONSTRAINT fk_fin_charge_rule FOREIGN KEY (rule_id) REFERENCES finance_rules(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_charge_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_charge_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_charge_class FOREIGN KEY (class_id_snapshot) REFERENCES school_classes(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_charge_actor FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_installments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 charge_id BIGINT UNSIGNED NOT NULL,
 installment_no TINYINT UNSIGNED NOT NULL,
 due_date DATE NOT NULL,
 amount_toman BIGINT NOT NULL,
 UNIQUE KEY uq_fin_installment (charge_id,installment_no),
 INDEX idx_fin_due (due_date),
 CONSTRAINT fk_fin_installment_charge FOREIGN KEY (charge_id) REFERENCES finance_student_charges(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_adjustments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 charge_id BIGINT UNSIGNED NOT NULL,
 amount_toman BIGINT NOT NULL COMMENT 'Positive=discount/waiver; negative=discount reversal',
 reason VARCHAR(500) NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 approved_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_fin_adj_charge (charge_id),
 CONSTRAINT fk_fin_adj_charge FOREIGN KEY (charge_id) REFERENCES finance_student_charges(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_adj_actor FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_adj_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_payments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 student_id BIGINT UNSIGNED NOT NULL,
 academic_year_id BIGINT UNSIGNED NOT NULL,
 amount_toman BIGINT NOT NULL,
 method ENUM('cash','pos','card_transfer') NOT NULL,
 reference_no VARCHAR(120) NULL,
 receipt_no BIGINT UNSIGNED NOT NULL,
 received_on DATE NOT NULL,
 recorded_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_fin_receipt_year (academic_year_id,receipt_no),
 INDEX idx_fin_payment_student_year (student_id,academic_year_id),
 CONSTRAINT fk_fin_payment_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_payment_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_payment_actor FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_payment_allocations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 payment_id BIGINT UNSIGNED NOT NULL,
 charge_id BIGINT UNSIGNED NOT NULL,
 amount_toman BIGINT NOT NULL,
 UNIQUE KEY uq_fin_allocation_payment_charge (payment_id,charge_id),
 INDEX idx_fin_allocation_charge (charge_id),
 CONSTRAINT fk_fin_alloc_payment FOREIGN KEY (payment_id) REFERENCES finance_payments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_alloc_charge FOREIGN KEY (charge_id) REFERENCES finance_student_charges(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_payment_reversals (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 payment_id BIGINT UNSIGNED NOT NULL,
 reason VARCHAR(500) NOT NULL,
 reversed_by BIGINT UNSIGNED NOT NULL,
 reversed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_fin_reversal_payment (payment_id),
 CONSTRAINT fk_fin_reversal_payment FOREIGN KEY (payment_id) REFERENCES finance_payments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_reversal_actor FOREIGN KEY (reversed_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_refunds (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 payment_id BIGINT UNSIGNED NOT NULL,
 amount_toman BIGINT NOT NULL,
 reason VARCHAR(500) NOT NULL,
 approved_by BIGINT UNSIGNED NOT NULL,
 recorded_by BIGINT UNSIGNED NOT NULL,
 refunded_on DATE NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_fin_refund_payment (payment_id),
 CONSTRAINT fk_fin_refund_payment FOREIGN KEY (payment_id) REFERENCES finance_payments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_refund_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fin_refund_actor FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_receipt_counters (
 academic_year_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 last_receipt_no BIGINT UNSIGNED NOT NULL DEFAULT 0,
 CONSTRAINT fk_fin_counter_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_audit_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 actor_id BIGINT UNSIGNED NOT NULL,
 action_key VARCHAR(80) NOT NULL,
 entity_type VARCHAR(80) NOT NULL,
 entity_id BIGINT UNSIGNED NOT NULL,
 reason VARCHAR(500) NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_fin_audit_entity (entity_type,entity_id,occurred_at),
 CONSTRAINT fk_fin_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
