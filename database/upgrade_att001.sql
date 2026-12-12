-- TEST BUILD — NOT APPROVED FOR PRODUCTION
ALTER TABLE academic_years
    ADD COLUMN starts_on DATE NULL DEFAULT NULL,
    ADD COLUMN starts_on_confirmed_by BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN starts_on_confirmed_at TIMESTAMP NULL DEFAULT NULL,
    ADD KEY ix_ay_start_actor (starts_on_confirmed_by),
    ADD CONSTRAINT fk_ay_start_actor FOREIGN KEY (starts_on_confirmed_by)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT ck_ay_start_confirmation CHECK (
        (starts_on IS NULL AND starts_on_confirmed_by IS NULL
            AND starts_on_confirmed_at IS NULL)
        OR (starts_on IS NOT NULL AND starts_on_confirmed_by IS NOT NULL
            AND starts_on_confirmed_at IS NOT NULL)
    );

ALTER TABLE school_classes
    ADD UNIQUE KEY uq_att_class_year (id, academic_year_id);

CREATE TABLE attendance_timetable_ranges (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    class_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    class_label VARCHAR(255) NOT NULL,
    valid_from DATE NOT NULL,
    valid_until DATE NOT NULL,
    evidence_ref VARCHAR(250) NOT NULL,
    change_reason VARCHAR(250) NOT NULL,
    confirmed_by BIGINT UNSIGNED NOT NULL,
    confirmed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attr_class_start (class_id, academic_year_id, valid_from),
    KEY ix_attr_actor (confirmed_by),
    CONSTRAINT ck_attr_dates CHECK (valid_from < valid_until),
    CONSTRAINT fk_attr_class_year FOREIGN KEY (class_id, academic_year_id)
        REFERENCES school_classes(id, academic_year_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_attr_actor FOREIGN KEY (confirmed_by)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_timetable_slots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    range_id BIGINT UNSIGNED NOT NULL,
    assignment_id BIGINT UNSIGNED NOT NULL,
    source_schedule_id BIGINT UNSIGNED NULL DEFAULT NULL,
    subject_id BIGINT UNSIGNED NOT NULL,
    subject_label VARCHAR(160) NOT NULL,
    teacher_id BIGINT UNSIGNED NOT NULL,
    co_teacher_id BIGINT UNSIGNED NULL DEFAULT NULL,
    weekday TINYINT UNSIGNED NOT NULL,
    shift ENUM('morning','afternoon') NOT NULL,
    period_no TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_atts_bell (range_id, weekday, shift, period_no),
    KEY ix_atts_assignment (assignment_id),
    KEY ix_atts_source (source_schedule_id),
    KEY ix_atts_subject (subject_id),
    KEY ix_atts_teacher (teacher_id),
    KEY ix_atts_co_teacher (co_teacher_id),
    CONSTRAINT ck_atts_bell CHECK (weekday BETWEEN 0 AND 5 AND period_no > 0),
    CONSTRAINT ck_atts_teachers CHECK (co_teacher_id IS NULL OR co_teacher_id <> teacher_id),
    CONSTRAINT fk_atts_range FOREIGN KEY (range_id)
        REFERENCES attendance_timetable_ranges(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_atts_assignment FOREIGN KEY (assignment_id)
        REFERENCES teaching_assignments(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_atts_source FOREIGN KEY (source_schedule_id)
        REFERENCES teaching_schedule(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_atts_subject FOREIGN KEY (subject_id)
        REFERENCES subjects(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_atts_teacher FOREIGN KEY (teacher_id)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_atts_co_teacher FOREIGN KEY (co_teacher_id)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_timetable_cancellations (
    slot_id BIGINT UNSIGNED NOT NULL,
    lesson_date DATE NOT NULL,
    reason VARCHAR(250) NOT NULL,
    evidence_ref VARCHAR(250) NOT NULL,
    confirmed_by BIGINT UNSIGNED NOT NULL,
    confirmed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (slot_id, lesson_date),
    KEY ix_attc_actor (confirmed_by),
    CONSTRAINT fk_attc_slot FOREIGN KEY (slot_id)
        REFERENCES attendance_timetable_slots(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_attc_actor FOREIGN KEY (confirmed_by)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_roster_ranges (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    class_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    valid_from DATE NOT NULL,
    valid_until DATE NOT NULL,
    evidence_ref VARCHAR(250) NOT NULL,
    change_reason VARCHAR(250) NOT NULL,
    confirmed_by BIGINT UNSIGNED NOT NULL,
    confirmed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_artr_class_start (class_id, academic_year_id, valid_from),
    KEY ix_artr_actor (confirmed_by),
    CONSTRAINT ck_artr_dates CHECK (valid_from < valid_until),
    CONSTRAINT fk_artr_class_year FOREIGN KEY (class_id, academic_year_id)
        REFERENCES school_classes(id, academic_year_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_artr_actor FOREIGN KEY (confirmed_by)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_roster_intervals (
    range_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    valid_from DATE NOT NULL,
    valid_until DATE NOT NULL,
    reason VARCHAR(250) NULL DEFAULT NULL,
    PRIMARY KEY (range_id, student_id, valid_from),
    KEY ix_ari_student_dates (student_id, valid_from, valid_until),
    CONSTRAINT ck_ari_dates CHECK (valid_from < valid_until),
    CONSTRAINT fk_ari_range FOREIGN KEY (range_id)
        REFERENCES attendance_roster_ranges(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_ari_student FOREIGN KEY (student_id)
        REFERENCES students(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE attendance_sessions
    ADD COLUMN lesson_class_id BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN lesson_shift ENUM('morning','afternoon') NULL DEFAULT NULL,
    ADD COLUMN confirmed_slot_id BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN confirmed_slot_linked_by BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN confirmed_slot_linked_at TIMESTAMP NULL DEFAULT NULL,
    ADD UNIQUE KEY uq_att_actual_bell
        (lesson_class_id, session_date, lesson_shift, session_no),
    ADD UNIQUE KEY uq_att_confirmed_slot (confirmed_slot_id, session_date),
    ADD KEY ix_att_slot_link_actor (confirmed_slot_linked_by),
    ADD CONSTRAINT fk_att_lesson_class FOREIGN KEY (lesson_class_id)
        REFERENCES school_classes(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT fk_att_confirmed_slot FOREIGN KEY (confirmed_slot_id)
        REFERENCES attendance_timetable_slots(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT fk_att_slot_link_actor FOREIGN KEY (confirmed_slot_linked_by)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT ck_att_actual_bell CHECK (
        (lesson_class_id IS NULL AND lesson_shift IS NULL)
        OR (lesson_class_id IS NOT NULL AND lesson_shift IS NOT NULL AND session_no > 0)
    ),
    ADD CONSTRAINT ck_att_slot_link CHECK (
        (confirmed_slot_id IS NULL AND confirmed_slot_linked_by IS NULL
            AND confirmed_slot_linked_at IS NULL)
        OR (confirmed_slot_id IS NOT NULL AND confirmed_slot_linked_by IS NOT NULL
            AND confirmed_slot_linked_at IS NOT NULL AND lesson_class_id IS NOT NULL)
    );
