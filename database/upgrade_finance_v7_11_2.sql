-- v7.11.2: add replay protection to payment receipt writes.
-- Run ONCE after v7.11.0 and v7.11.1 on verified staging backup.
-- Nullable allows existing empty databases/legacy manually loaded receipts to remain valid.
ALTER TABLE finance_payments
 ADD COLUMN request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 ADD UNIQUE KEY uq_fin_payment_request (request_key);
