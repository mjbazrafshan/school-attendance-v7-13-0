-- Version 7.11.4.2: successful login audit. Apply before PHP update.
-- Stores authenticated user ID and a historical role snapshot, independent of later role changes.
-- Never stores password/OTP, request payload, session identifier, or proxy-supplied headers.
CREATE TABLE IF NOT EXISTS user_login_history (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 role_snapshot ENUM('admin','teacher','student') NOT NULL,
 login_method ENUM('password','student_otp') NOT NULL,
 ip_address VARCHAR(45) NULL,
 user_agent VARCHAR(255) NOT NULL DEFAULT '',
 logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_login_history_date (logged_at,id),
 INDEX idx_login_history_role_date (role_snapshot,logged_at),
 INDEX idx_login_history_user_date (user_id,logged_at),
 CONSTRAINT fk_login_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
