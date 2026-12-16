ALTER TABLE users
    ADD COLUMN history_access_epoch BIGINT UNSIGNED NOT NULL DEFAULT 1,
    ADD CONSTRAINT ck_users_history_epoch CHECK (history_access_epoch > 0);

CREATE TABLE attendance_history_access_policies (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    class_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    valid_from DATE NOT NULL,
    valid_until DATE NOT NULL,
    mode ENUM('all_eligible','selected','closed') NOT NULL,
    origin ENUM('operator','legacy_checkpoint') NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    request_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    segment_no SMALLINT UNSIGNED NOT NULL,
    request_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    prior_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    grants_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reason VARCHAR(250) NOT NULL,
    evidence_ref VARCHAR(250) NOT NULL,
    created_at_utc DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ahap_request (class_id, request_id, segment_no),
    KEY ix_ahap_date (class_id, academic_year_id, valid_from, valid_until, id),
    KEY ix_ahap_actor (actor_id, created_at_utc),
    CONSTRAINT ck_ahap_hashes CHECK (
        request_sha256 REGEXP '^[0-9a-f]{64}$' AND prior_sha256 REGEXP '^[0-9a-f]{64}$'
        AND grants_sha256 REGEXP '^[0-9a-f]{64}$'
    ),
    CONSTRAINT ck_ahap_mode CHECK (mode IN ('all_eligible','selected','closed')),
    CONSTRAINT ck_ahap_dates CHECK (valid_from < valid_until),
    CONSTRAINT ck_ahap_segment CHECK (segment_no > 0),
    CONSTRAINT ck_ahap_origin CHECK (
        (origin = 'operator' AND actor_id IS NOT NULL)
        OR (origin = 'legacy_checkpoint' AND actor_id IS NULL)
    ),
    CONSTRAINT ck_ahap_reason CHECK (
        CHAR_LENGTH(TRIM(reason)) > 0 AND CHAR_LENGTH(TRIM(evidence_ref)) > 0
    ),
    CONSTRAINT fk_ahap_class_year FOREIGN KEY (class_id, academic_year_id)
        REFERENCES school_classes(id, academic_year_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_ahap_actor FOREIGN KEY (actor_id)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_history_access_grants (
    policy_id BIGINT UNSIGNED NOT NULL,
    slot_id BIGINT UNSIGNED NOT NULL,
    teacher_id BIGINT UNSIGNED NOT NULL,
    access_epoch BIGINT UNSIGNED NOT NULL,
    expires_at_utc DATETIME(6) NULL,
    PRIMARY KEY (policy_id, slot_id, teacher_id),
    KEY ix_ahag_teacher (teacher_id, slot_id, policy_id),
    KEY ix_ahag_slot (slot_id, policy_id),
    KEY ix_ahag_expiry (expires_at_utc, policy_id),
    CONSTRAINT ck_ahag_epoch CHECK (access_epoch > 0),
    CONSTRAINT fk_ahag_policy FOREIGN KEY (policy_id)
        REFERENCES attendance_history_access_policies(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_ahag_slot FOREIGN KEY (slot_id)
        REFERENCES attendance_timetable_slots(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_ahag_teacher FOREIGN KEY (teacher_id)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE attendance_change_log
    ADD COLUMN history_policy_id BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN history_slot_id BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN session_revision INT UNSIGNED NULL DEFAULT NULL,
    ADD KEY ix_acl_history_grant (history_policy_id, history_slot_id, changed_by),
    ADD KEY ix_acl_session_revision (session_id, session_revision),
    ADD CONSTRAINT ck_acl_revision CHECK (session_revision IS NULL OR session_revision > 0),
    ADD CONSTRAINT ck_acl_history CHECK (
        (history_policy_id IS NULL AND history_slot_id IS NULL)
        OR (history_policy_id IS NOT NULL AND history_slot_id IS NOT NULL AND session_revision IS NOT NULL)
    ),
    ADD CONSTRAINT fk_acl_history_grant FOREIGN KEY (history_policy_id, history_slot_id, changed_by)
        REFERENCES attendance_history_access_grants(policy_id, slot_id, teacher_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT;
