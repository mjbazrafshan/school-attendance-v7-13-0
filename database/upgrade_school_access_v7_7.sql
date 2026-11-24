
-- V7.7 School profile and delegated access grants.
CREATE TABLE IF NOT EXISTS school_settings (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 school_name VARCHAR(160) NOT NULL,
 school_address VARCHAR(400) NOT NULL DEFAULT '',
 school_phone VARCHAR(40) NOT NULL DEFAULT '',
 updated_by BIGINT UNSIGNED NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_school_settings_editor FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO school_settings (id,school_name,school_address,school_phone)
 VALUES (1,'هنرستان فرصت شیرازی','','') ON DUPLICATE KEY UPDATE id=id;

CREATE TABLE IF NOT EXISTS admin_position_permissions (
 position_id BIGINT UNSIGNED NOT NULL,
 permission_key VARCHAR(60) NOT NULL,
 PRIMARY KEY (position_id,permission_key),
 CONSTRAINT fk_admin_position_grant FOREIGN KEY (position_id) REFERENCES personnel_positions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS admin_user_permissions (
 user_id BIGINT UNSIGNED NOT NULL,
 permission_key VARCHAR(60) NOT NULL,
 is_allowed TINYINT(1) NOT NULL DEFAULT 1,
 PRIMARY KEY (user_id,permission_key),
 CONSTRAINT fk_admin_user_grant FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_permission_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 subject_kind ENUM('position','user') NOT NULL,
 subject_id BIGINT UNSIGNED NOT NULL,
 previous_grants LONGTEXT NOT NULL,
 current_grants LONGTEXT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_admin_permission_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT,
 INDEX idx_admin_permission_audit_subject (subject_kind,subject_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
