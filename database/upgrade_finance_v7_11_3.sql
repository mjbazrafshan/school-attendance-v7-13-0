-- 7.11.3: approval workflow. Execute only after v7.11.0-2 on a verified staging copy.
-- Existing ledger tables remain append-only. Never run this against information_schema.
CREATE TABLE IF NOT EXISTS finance_adjustment_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 charge_id BIGINT UNSIGNED NOT NULL,
 amount_toman BIGINT NOT NULL COMMENT 'Positive discount or waiver; cannot exceed unallocated charge outstanding',
 kind ENUM('discount','waiver') NOT NULL,
 reason VARCHAR(500) NOT NULL,
 state ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
 requested_by BIGINT UNSIGNED NOT NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 reviewed_at DATETIME NULL,
 review_note VARCHAR(500) NULL,
 adjustment_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_far_state (state,created_at),
 INDEX idx_far_charge (charge_id),
 UNIQUE KEY uq_far_adjustment (adjustment_id),
 CONSTRAINT fk_far_charge FOREIGN KEY(charge_id) REFERENCES finance_student_charges(id) ON DELETE RESTRICT,
 CONSTRAINT fk_far_requester FOREIGN KEY(requested_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_far_reviewer FOREIGN KEY(reviewed_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_far_adjustment FOREIGN KEY(adjustment_id) REFERENCES finance_adjustments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_refund_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 payment_id BIGINT UNSIGNED NOT NULL,
 amount_toman BIGINT NOT NULL,
 reason VARCHAR(500) NOT NULL,
 state ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
 requested_by BIGINT UNSIGNED NOT NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 reviewed_at DATETIME NULL,
 review_note VARCHAR(500) NULL,
 refund_id BIGINT UNSIGNED NULL,
 refunded_on DATE NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_frr_state (state,created_at),
 INDEX idx_frr_payment (payment_id),
 UNIQUE KEY uq_frr_refund (refund_id),
 CONSTRAINT fk_frr_payment FOREIGN KEY(payment_id) REFERENCES finance_payments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_frr_requester FOREIGN KEY(requested_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_frr_reviewer FOREIGN KEY(reviewed_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_frr_refund FOREIGN KEY(refund_id) REFERENCES finance_refunds(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
