-- سامانه حضور و غیاب هنرستان
-- نصب تازه 7.11.4.4 فقط روی دیتابیس خالی. راهنما در docs/INSTALL_FA.md.
-- DDL در MySQL ممکن است implicit commit شود. در صورت شکست، دیتابیس آزمایشی خالی را از نو بسازید.
SET NAMES utf8mb4;

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin','teacher','student') NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    phone VARCHAR(40) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role_active (role, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_years (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(30) NOT NULL UNIQUE,
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS grades (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(30) NOT NULL UNIQUE,
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO grades (id, name, sort_order) VALUES (1, 'دهم', 10), (2, 'یازدهم', 11), (3, 'دوازدهم', 12);

CREATE TABLE IF NOT EXISTS majors (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL UNIQUE,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS school_classes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    grade_id TINYINT UNSIGNED NOT NULL,
    major_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    code VARCHAR(60) NOT NULL UNIQUE,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_classes_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    CONSTRAINT fk_classes_grade FOREIGN KEY (grade_id) REFERENCES grades(id),
    CONSTRAINT fk_classes_major FOREIGN KEY (major_id) REFERENCES majors(id),
    INDEX idx_classes_year_grade (academic_year_id, grade_id),
    INDEX idx_classes_major (major_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS students (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_code VARCHAR(80) NOT NULL UNIQUE,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    national_code VARCHAR(20) NULL,
    class_id BIGINT UNSIGNED NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_students_class FOREIGN KEY (class_id) REFERENCES school_classes(id) ON DELETE SET NULL,
    INDEX idx_students_class_active (class_id, active),
    INDEX idx_students_name (last_name, first_name),
    INDEX idx_students_national_code (national_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subjects (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    code VARCHAR(60) NULL UNIQUE,
    weekly_hours DECIMAL(4,1) NOT NULL DEFAULT 0.0,
    subject_type ENUM('general','specialty') NULL DEFAULT NULL,
    is_workshop TINYINT(1) NOT NULL DEFAULT 0,
    grade_id TINYINT UNSIGNED NULL,
    major_id BIGINT UNSIGNED NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_subject_scope_grade FOREIGN KEY (grade_id) REFERENCES grades(id),
    CONSTRAINT fk_subject_scope_major FOREIGN KEY (major_id) REFERENCES majors(id),
    INDEX idx_subjects_title (title),
    INDEX idx_subject_scope (subject_type, grade_id, major_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS program_subjects (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    grade_id TINYINT UNSIGNED NOT NULL,
    major_id BIGINT UNSIGNED NOT NULL,
    subject_id BIGINT UNSIGNED NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_program_subject_grade FOREIGN KEY (grade_id) REFERENCES grades(id),
    CONSTRAINT fk_program_subject_major FOREIGN KEY (major_id) REFERENCES majors(id),
    CONSTRAINT fk_program_subject_subject FOREIGN KEY (subject_id) REFERENCES subjects(id),
    UNIQUE KEY uq_program_subject (grade_id, major_id, subject_id),
    INDEX idx_program_subject_profile (grade_id, major_id, active),
    INDEX idx_program_subject_subject (subject_id, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teaching_assignments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    class_id BIGINT UNSIGNED NOT NULL,
    subject_id BIGINT UNSIGNED NOT NULL,
    teacher_user_id BIGINT UNSIGNED NOT NULL,
    co_teacher_user_id BIGINT UNSIGNED NULL,
    workload_type ENUM('employed','non_employed') NOT NULL DEFAULT 'employed',
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_assign_class FOREIGN KEY (class_id) REFERENCES school_classes(id),
    CONSTRAINT fk_assign_subject FOREIGN KEY (subject_id) REFERENCES subjects(id),
    CONSTRAINT fk_assign_co_teacher FOREIGN KEY (co_teacher_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX idx_assignment_co_teacher_active (co_teacher_user_id,active),
    CONSTRAINT fk_assign_teacher FOREIGN KEY (teacher_user_id) REFERENCES users(id),
    UNIQUE KEY uq_teaching_assignment (class_id, subject_id, teacher_user_id),
    INDEX idx_assign_teacher_active (teacher_user_id, active),
    INDEX idx_assign_class_active (class_id, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS school_buildings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    address VARCHAR(255) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS school_spaces (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    building_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    space_type ENUM('classroom','workshop') NOT NULL DEFAULT 'classroom',
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_space_building FOREIGN KEY (building_id) REFERENCES school_buildings(id),
    UNIQUE KEY uq_space_building_name (building_id,name),
    INDEX idx_space_type_active (space_type,active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teaching_schedule (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    weekday TINYINT UNSIGNED NOT NULL COMMENT '0=Saturday, 1=Sunday, 2=Monday, 3=Tuesday, 4=Wednesday, 5=Thursday',
    shift ENUM('morning','afternoon') NOT NULL,
    period_no TINYINT UNSIGNED NOT NULL,
    space_id BIGINT UNSIGNED NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_schedule_assignment FOREIGN KEY (assignment_id) REFERENCES teaching_assignments(id) ON DELETE CASCADE,
    CONSTRAINT fk_schedule_space FOREIGN KEY (space_id) REFERENCES school_spaces(id) ON DELETE SET NULL,
    UNIQUE KEY uq_teaching_schedule_slot (assignment_id, weekday, shift, period_no),
    INDEX idx_schedule_time (weekday, shift, period_no, active),
    INDEX idx_schedule_assignment_active (assignment_id, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    session_date DATE NOT NULL,
    session_no TINYINT UNSIGNED NOT NULL DEFAULT 1,
    schedule_id BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_session_assignment FOREIGN KEY (assignment_id) REFERENCES teaching_assignments(id),
    CONSTRAINT fk_session_schedule FOREIGN KEY (schedule_id) REFERENCES teaching_schedule(id) ON DELETE SET NULL,
    CONSTRAINT fk_session_creator FOREIGN KEY (created_by) REFERENCES users(id),
    UNIQUE KEY uq_session_schedule (schedule_id, session_date),
    INDEX idx_session_date (session_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_records (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    status ENUM('present','absent','late') NOT NULL DEFAULT 'present',
    note VARCHAR(255) NULL,
    marked_by BIGINT UNSIGNED NOT NULL,
    marked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_record_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(id),
    CONSTRAINT fk_record_student FOREIGN KEY (student_id) REFERENCES students(id),
    CONSTRAINT fk_record_marker FOREIGN KEY (marked_by) REFERENCES users(id),
    UNIQUE KEY uq_session_student (session_id, student_id),
    INDEX idx_record_student_status (student_id, status),
    INDEX idx_record_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS attendance_change_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 session_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NOT NULL,
 old_status ENUM('present','absent','late') NULL,
 new_status ENUM('present','absent','late') NOT NULL,
 changed_by BIGINT UNSIGNED NOT NULL,
 changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_attendance_audit_session (session_id,changed_at),
 CONSTRAINT fk_attendance_audit_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(id),
 CONSTRAINT fk_attendance_audit_student FOREIGN KEY (student_id) REFERENCES students(id),
 CONSTRAINT fk_attendance_audit_user FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_positions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(120) NOT NULL UNIQUE,
 parent_position_id BIGINT UNSIGNED NULL,
 is_system TINYINT(1) NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_position_parent FOREIGN KEY (parent_position_id) REFERENCES personnel_positions(id) ON DELETE SET NULL,
 INDEX idx_position_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_profiles (
 user_id BIGINT UNSIGNED PRIMARY KEY,
 position_id BIGINT UNSIGNED NULL,
 custom_position_title VARCHAR(120) NULL,
 manager_user_id BIGINT UNSIGNED NULL,
 personnel_code VARCHAR(60) NULL UNIQUE,
 notes VARCHAR(500) NULL,
 attendance_shift ENUM('morning','afternoon','both') NOT NULL DEFAULT 'morning',
 national_code VARCHAR(10) NULL UNIQUE,
 emergency_mobile VARCHAR(11) NULL,
 mobile_verified_at DATETIME NULL,
 registration_source ENUM('admin','self_registration') NOT NULL DEFAULT 'admin',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_profile_position FOREIGN KEY (position_id) REFERENCES personnel_positions(id) ON DELETE SET NULL,
 CONSTRAINT fk_profile_manager FOREIGN KEY (manager_user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_profile_manager (manager_user_id), INDEX idx_profile_position (position_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_workdays (
 user_id BIGINT UNSIGNED NOT NULL,
 weekday TINYINT UNSIGNED NOT NULL COMMENT '0=Saturday ... 5=Thursday',
 PRIMARY KEY (user_id,weekday),
 CONSTRAINT fk_workday_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_attendance (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 attendance_date DATE NOT NULL,
 status ENUM('present','absent','late','leave') NOT NULL DEFAULT 'present',
 check_in TIME NULL,
 check_out TIME NULL,
 note VARCHAR(500) NULL,
 recorded_by BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_pattendance_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_pattendance_recorder FOREIGN KEY (recorded_by) REFERENCES users(id),
 UNIQUE KEY uq_personnel_attendance_date (user_id,attendance_date),
 INDEX idx_pattendance_date_status (attendance_date,status), INDEX idx_pattendance_user_date (user_id,attendance_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO personnel_positions (title,is_system) VALUES
('دبیر',1),('هنرآموز',1),('معاون آموزشی',1),('معاون فنی',1),('معاون اجرایی',1),('سرپرست کارگاه',1),('مشاور',1),('معاون پرورشی',1);
-- پیوند سلسله‌مراتب پیش‌فرض بر اساس عنوان سمت
UPDATE personnel_positions p JOIN personnel_positions parent ON parent.title='معاون آموزشی' SET p.parent_position_id=parent.id WHERE p.title='دبیر';
UPDATE personnel_positions p JOIN personnel_positions parent ON parent.title='معاون فنی' SET p.parent_position_id=parent.id WHERE p.title='سرپرست کارگاه';
UPDATE personnel_positions p JOIN personnel_positions parent ON parent.title='سرپرست کارگاه' SET p.parent_position_id=parent.id WHERE p.title='هنرآموز';
UPDATE personnel_positions p JOIN personnel_positions parent ON parent.title='معاون پرورشی' SET p.parent_position_id=parent.id WHERE p.title='مشاور';

-- برای کاربران teacher موجود، پروفایل اولیه دبیر ایجاد می‌شود.
INSERT IGNORE INTO personnel_profiles (user_id,position_id)
SELECT u.id,p.id FROM users u JOIN personnel_positions p ON p.title='دبیر' WHERE u.role='teacher';

CREATE TABLE IF NOT EXISTS attendance_policy_settings (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 allow_only_scheduled_day TINYINT(1) NOT NULL DEFAULT 1,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO attendance_policy_settings (id,allow_only_scheduled_day) VALUES (1,1);

CREATE TABLE IF NOT EXISTS personnel_attendance_change_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 attendance_date DATE NOT NULL,
 old_status ENUM('present','absent','late','leave') NULL,
 new_status ENUM('present','absent','late','leave') NOT NULL,
 changed_by BIGINT UNSIGNED NOT NULL,
 changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_personnel_audit_user_date (user_id,attendance_date),
 CONSTRAINT fk_personnel_audit_user FOREIGN KEY (user_id) REFERENCES users(id),
 CONSTRAINT fk_personnel_audit_actor FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- V6 operational integrity: current session concurrency, class membership history, full staff audit, login throttling.
CREATE TABLE IF NOT EXISTS attendance_session_revisions (
 session_id BIGINT UNSIGNED PRIMARY KEY,revision INT UNSIGNED NOT NULL DEFAULT 0,
 updated_by BIGINT UNSIGNED NULL,updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_session_revision_session FOREIGN KEY(session_id) REFERENCES attendance_sessions(id) ON DELETE CASCADE,
 CONSTRAINT fk_session_revision_actor FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS student_class_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,student_id BIGINT UNSIGNED NOT NULL,class_id BIGINT UNSIGNED NOT NULL,
 valid_from DATE NOT NULL,valid_until DATE NULL COMMENT 'Exclusive end date',
 source ENUM('initial','manual','import') NOT NULL DEFAULT 'manual',changed_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_student_history_dates(student_id,valid_from,valid_until),INDEX idx_class_history_dates(class_id,valid_from,valid_until),
 CONSTRAINT fk_student_history_student FOREIGN KEY(student_id) REFERENCES students(id),
 CONSTRAINT fk_student_history_class FOREIGN KEY(class_id) REFERENCES school_classes(id),
 CONSTRAINT fk_student_history_actor FOREIGN KEY(changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Immutable event log: even multiple corrections on one date remain traceable.
CREATE TABLE IF NOT EXISTS student_class_change_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    old_class_id BIGINT UNSIGNED NULL,
    new_class_id BIGINT UNSIGNED NULL,
    effective_date DATE NOT NULL,
    source ENUM('manual','import') NOT NULL,
    changed_by BIGINT UNSIGNED NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_class_change_student (student_id, changed_at),
    INDEX idx_class_change_date (effective_date, changed_at),
    CONSTRAINT fk_class_change_student FOREIGN KEY (student_id) REFERENCES students(id),
    CONSTRAINT fk_class_change_old FOREIGN KEY (old_class_id) REFERENCES school_classes(id) ON DELETE SET NULL,
    CONSTRAINT fk_class_change_new FOREIGN KEY (new_class_id) REFERENCES school_classes(id) ON DELETE SET NULL,
    CONSTRAINT fk_class_change_actor FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_attendance_event_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,attendance_date DATE NOT NULL,
 old_status ENUM('present','absent','late','leave') NULL,new_status ENUM('present','absent','late','leave') NOT NULL,
 old_check_in TIME NULL,old_check_out TIME NULL,new_check_in TIME NULL,new_check_out TIME NULL,
 old_note VARCHAR(500) NULL,new_note VARCHAR(500) NULL,reason VARCHAR(500) NULL,
 changed_by BIGINT UNSIGNED NOT NULL,changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_staff_events_date(attendance_date,changed_at),INDEX idx_staff_events_user(user_id,changed_at),
 CONSTRAINT fk_staff_event_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_staff_event_actor FOREIGN KEY(changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS login_rate_limits (
 rate_key CHAR(64) PRIMARY KEY,attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 window_started DATETIME NOT NULL,locked_until DATETIME NULL,
 INDEX idx_login_limits_expiry(window_started,locked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS legacy_session_link_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 session_id BIGINT UNSIGNED NOT NULL,new_schedule_id BIGINT UNSIGNED NOT NULL,
 linked_by BIGINT UNSIGNED NOT NULL,linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_legacy_link_session(session_id),
 CONSTRAINT fk_legacy_link_session FOREIGN KEY(session_id) REFERENCES attendance_sessions(id),
 CONSTRAINT fk_legacy_link_schedule FOREIGN KEY(new_schedule_id) REFERENCES teaching_schedule(id),
 CONSTRAINT fk_legacy_link_actor FOREIGN KEY(linked_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- V7: one unique login per student. No plaintext passwords are stored.
CREATE TABLE IF NOT EXISTS student_accounts (
    student_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    must_change_password TINYINT(1) NOT NULL DEFAULT 1,
    auth_version INT UNSIGNED NOT NULL DEFAULT 1,
    provisioned_by BIGINT UNSIGNED NULL,
    provisioning_source ENUM('admin','self_registration') NOT NULL DEFAULT 'admin',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_password_reset_at TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_student_account_student FOREIGN KEY(student_id) REFERENCES students(id) ON DELETE RESTRICT,
    CONSTRAINT fk_student_account_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_student_account_actor FOREIGN KEY(provisioned_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_account_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    event_type ENUM('created','password_reset','activated','deactivated','password_changed','self_registered') NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    event_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_student_account_event_student(student_id,event_at),
    CONSTRAINT fk_student_account_event_student FOREIGN KEY(student_id) REFERENCES students(id),
    CONSTRAINT fk_student_account_event_user FOREIGN KEY(user_id) REFERENCES users(id),
    CONSTRAINT fk_student_account_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- V7.2: secure student self-registration and verified contact profile
CREATE TABLE student_registration_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 student_id BIGINT UNSIGNED NOT NULL,
 session_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 identity_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 grade_id TINYINT UNSIGNED NOT NULL,
 major_id BIGINT UNSIGNED NOT NULL,
 status ENUM('identified','otp_sent','verified','completed') NOT NULL DEFAULT 'identified',
 mobile VARCHAR(16) NULL,
 mobile_owner ENUM('student','guardian') NULL,
 otp_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 otp_expires_at DATETIME NULL,
 otp_sent_at DATETIME NULL,
 otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 verified_at DATETIME NULL,
 guardian_name_pending VARCHAR(100) NULL,
 guardian_mobile_pending VARCHAR(16) NULL,
 guardian_otp_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 guardian_otp_expires_at DATETIME NULL,
 guardian_otp_sent_at DATETIME NULL,
 guardian_otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 guardian_verified_at DATETIME NULL,
 expires_at DATETIME NOT NULL,
 completed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_registration_student (student_id),
 INDEX idx_registration_status (status,created_at),
 CONSTRAINT fk_registration_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_registration_rate_limits (
 rate_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 window_start DATETIME NOT NULL,
 attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_contact_profiles (
 student_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 mobile VARCHAR(16) NOT NULL,
 mobile_owner ENUM('student','guardian') NOT NULL,
 mobile_verified_at DATETIME NOT NULL,
 guardian_name VARCHAR(100) NULL,
 guardian_phone VARCHAR(16) NULL,
 guardian_mobile_verified_at DATETIME NULL,
 emergency_phone VARCHAR(16) NULL,
 consent_at DATETIME NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_student_profile_mobile (mobile),
 CONSTRAINT fk_student_profile_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_registration_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 request_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NOT NULL,
 event_type ENUM('identified','sms_requested','sms_accepted','sms_failed','otp_rejected','phone_verified','guardian_sms_requested','guardian_sms_accepted','guardian_sms_failed','guardian_otp_rejected','guardian_phone_verified','completed') NOT NULL,
 ip_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_reg_events_student(student_id,occurred_at),
 INDEX idx_reg_events_request(request_id,id),
 CONSTRAINT fk_reg_event_request FOREIGN KEY (request_id) REFERENCES student_registration_requests(id) ON DELETE RESTRICT,
 CONSTRAINT fk_reg_event_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- V7.3: optional OTP login (student role only); disabled by default.
CREATE TABLE student_login_settings (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 otp_login_enabled TINYINT(1) NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO student_login_settings(id,otp_login_enabled) VALUES(1,0);
CREATE TABLE student_login_otp_requests (
 user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 session_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 mobile VARCHAR(16) NOT NULL,
 otp_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 otp_sent_at DATETIME NOT NULL,
 otp_expires_at DATETIME NOT NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 CONSTRAINT fk_login_otp_student FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- V7.3 guardian contact definitions for fresh installation.
CREATE TABLE student_guardian_verifications (
 user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 student_id BIGINT UNSIGNED NOT NULL,
 session_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 guardian_name VARCHAR(100) NOT NULL,
 guardian_phone VARCHAR(16) NOT NULL,
 otp_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 otp_expires_at DATETIME NOT NULL,
 otp_sent_at DATETIME NOT NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 CONSTRAINT fk_guardian_verify_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_guardian_verify_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Version 7.4: discipline and administrative deletion audit.
-- Fresh-install discipline and administrative audit tables.
CREATE TABLE IF NOT EXISTS discipline_categories (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(140) NOT NULL,
 point_delta DECIMAL(5,2) NOT NULL COMMENT 'Negative=penalty, positive=credit',
 description VARCHAR(500) NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_discipline_category_title(title),
 CONSTRAINT fk_discipline_category_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_staff_classes (
 user_id BIGINT UNSIGNED NOT NULL,
 class_id BIGINT UNSIGNED NOT NULL,
 granted_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (user_id,class_id),
 CONSTRAINT fk_discipline_scope_staff FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_discipline_scope_class FOREIGN KEY (class_id) REFERENCES school_classes(id) ON DELETE CASCADE,
 CONSTRAINT fk_discipline_scope_actor FOREIGN KEY (granted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_incidents (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 student_id BIGINT UNSIGNED NOT NULL,
 class_id BIGINT UNSIGNED NOT NULL COMMENT 'Class at recording time, retained as a historical snapshot',
 academic_year_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 category_title_snapshot VARCHAR(140) NOT NULL,
 point_delta_snapshot DECIMAL(5,2) NOT NULL,
 occurred_on DATE NOT NULL,
 details VARCHAR(500) NULL COMMENT 'Visible to student',
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 voided_at DATETIME NULL,
 voided_by BIGINT UNSIGNED NULL,
 void_reason VARCHAR(500) NULL,
 CONSTRAINT fk_disc_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_class FOREIGN KEY (class_id) REFERENCES school_classes(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_category FOREIGN KEY (category_id) REFERENCES discipline_categories(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_author FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_void_actor FOREIGN KEY (voided_by) REFERENCES users(id) ON DELETE RESTRICT,
 INDEX idx_disc_student_year (student_id,academic_year_id,voided_at),
 INDEX idx_disc_class_date (class_id,occurred_on),
 INDEX idx_disc_actor (created_by,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- V7.6: per-student acknowledgement cursor for new disciplinary entries.
CREATE TABLE IF NOT EXISTS student_discipline_views (
 student_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 last_seen_incident_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_student_disc_views_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_incident_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 incident_id BIGINT UNSIGNED NOT NULL,
 action ENUM('created','voided') NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 explanation VARCHAR(500) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_disc_event_case FOREIGN KEY (incident_id) REFERENCES discipline_incidents(id) ON DELETE RESTRICT,
 CONSTRAINT fk_disc_event_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT,
 INDEX idx_disc_event_case (incident_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS administrative_deletions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 entity_type VARCHAR(50) NOT NULL,
 entity_id BIGINT UNSIGNED NOT NULL,
 operation ENUM('safe_delete','student_purge') NOT NULL,
 counts_summary TEXT NULL,
 performed_by BIGINT UNSIGNED NOT NULL,
 performed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_admin_delete_actor FOREIGN KEY (performed_by) REFERENCES users(id) ON DELETE RESTRICT,
 INDEX idx_admin_delete_time (performed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- جدول‌های نمرات برای نصب تازه؛ ارتقای نصب موجود از اسکریپت نسخه مربوط انجام می‌شود.

CREATE TABLE IF NOT EXISTS assignment_co_teacher_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 assignment_id BIGINT UNSIGNED NOT NULL,
 old_teacher_id BIGINT UNSIGNED NULL,
 new_teacher_id BIGINT UNSIGNED NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_assignment_co_events_assignment (assignment_id,changed_at),
 CONSTRAINT fk_assignment_co_events_assignment FOREIGN KEY(assignment_id) REFERENCES teaching_assignments(id) ON DELETE CASCADE,
 CONSTRAINT fk_assignment_co_events_actor FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_assessments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 assignment_id BIGINT UNSIGNED NOT NULL,
 title VARCHAR(120) NOT NULL,
 assessment_type ENUM('exam','quiz','classwork') NOT NULL,
 held_on DATE NOT NULL,
 max_score DECIMAL(5,2) NOT NULL DEFAULT 20.00,
 weight DECIMAL(5,2) NOT NULL DEFAULT 1.00,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_course_assessment_assignment FOREIGN KEY (assignment_id) REFERENCES teaching_assignments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_assessment_author FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
 INDEX idx_course_assessment_assignment (assignment_id,held_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_marks (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 assessment_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NOT NULL,
 score DECIMAL(5,2) NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_course_mark_student (assessment_id,student_id),
 INDEX idx_course_mark_student (student_id),
 CONSTRAINT fk_course_mark_assessment FOREIGN KEY (assessment_id) REFERENCES course_assessments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_mark_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_mark_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_mark_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_grade_adjustments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 assignment_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NOT NULL,
 delta DECIMAL(5,2) NOT NULL,
 reason VARCHAR(250) NOT NULL,
 occurred_on DATE NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 voided_at TIMESTAMP NULL DEFAULT NULL,
 voided_by BIGINT UNSIGNED NULL,
 void_reason VARCHAR(250) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_course_adjustment_student (student_id,assignment_id),
 CONSTRAINT fk_course_adjust_assignment FOREIGN KEY (assignment_id) REFERENCES teaching_assignments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_adjust_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_adjust_author FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_adjust_voider FOREIGN KEY (voided_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_grade_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 assignment_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NULL,
 assessment_id BIGINT UNSIGNED NULL,
 action ENUM('assessment_create','assessment_update','mark_set','mark_clear','adjustment_add','adjustment_void') NOT NULL,
 old_value DECIMAL(5,2) NULL,
 new_value DECIMAL(5,2) NULL,
 explanation VARCHAR(250) NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 happened_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_course_audit_student (student_id,happened_at),
 INDEX idx_course_audit_assignment (assignment_id,happened_at),
 CONSTRAINT fk_course_audit_assignment FOREIGN KEY (assignment_id) REFERENCES teaching_assignments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_audit_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_audit_assessment FOREIGN KEY (assessment_id) REFERENCES course_assessments(id) ON DELETE RESTRICT,
 CONSTRAINT fk_course_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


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
-- V7.8 staff activation (fresh install)
CREATE TABLE IF NOT EXISTS panel_activation_settings (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 student_enabled TINYINT(1) NOT NULL DEFAULT 0,
 staff_enabled TINYINT(1) NOT NULL DEFAULT 0,
 updated_by BIGINT UNSIGNED NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_panel_activation_editor FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO panel_activation_settings (id,student_enabled,staff_enabled) VALUES (1,0,0);


CREATE TABLE IF NOT EXISTS staff_registration_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 first_name VARCHAR(100) NOT NULL,
 last_name VARCHAR(100) NOT NULL,
 national_code VARCHAR(10) NOT NULL,
 personnel_code VARCHAR(60) NOT NULL,
 position_id BIGINT UNSIGNED NOT NULL,
 mobile VARCHAR(11) NOT NULL,
 emergency_mobile VARCHAR(11) NOT NULL,
 session_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status ENUM('otp_sent','verified','pending','approved','rejected') NOT NULL DEFAULT 'otp_sent',
 otp_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 otp_sent_at DATETIME NULL,
 otp_expires_at DATETIME NULL,
 otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 mobile_verified_at DATETIME NULL,
 password_hash VARCHAR(255) NULL,
 expires_at DATETIME NOT NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 reviewed_at DATETIME NULL,
 reviewed_note VARCHAR(400) NULL,
 linked_user_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_staff_request_national (national_code),
 UNIQUE KEY uq_staff_request_personnel (personnel_code),
 INDEX idx_staff_request_status (status,updated_at),
 CONSTRAINT fk_staff_request_position FOREIGN KEY (position_id) REFERENCES personnel_positions(id),
 CONSTRAINT fk_staff_request_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT fk_staff_request_user FOREIGN KEY (linked_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_registration_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 request_id BIGINT UNSIGNED NOT NULL,
 event_type ENUM('started','sms_accepted','sms_failed','sms_verified','sms_rejected','submitted','approved','rejected') NOT NULL,
 actor_user_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_staff_reg_event_request FOREIGN KEY (request_id) REFERENCES staff_registration_requests(id) ON DELETE CASCADE,
 CONSTRAINT fk_staff_reg_event_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_staff_reg_event_date (request_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7.10.0 — مدیریت بکاپ، ثبت رویدادها و ابطال نشست‌های قبلی پس از بازیابی
CREATE TABLE IF NOT EXISTS system_security_state (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 auth_generation CHAR(64) NOT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO system_security_state(id,auth_generation)
VALUES (1,LOWER(SHA2(CONCAT(UUID(),UUID(),RAND()),256)));
CREATE TABLE IF NOT EXISTS data_transfer_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 event_type ENUM('export','backup','restore') NOT NULL,
 actor_username VARCHAR(80) NOT NULL,
 file_sha256 CHAR(64) NOT NULL,
 table_count INT UNSIGNED NOT NULL DEFAULT 0,
 row_count INT UNSIGNED NOT NULL DEFAULT 0,
 notes VARCHAR(255) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_transfer_event_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- V7.11.4.2 login audit for fresh installation
-- Version 7.11.4.2: successful login audit table.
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

-- Fresh-install definitions from upgrade_finance_v7_11_0.sql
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
 request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 UNIQUE KEY uq_fin_payment_request (request_key),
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

-- Fresh-install definitions from upgrade_finance_v7_11_1.sql
CREATE TABLE IF NOT EXISTS finance_rule_due_dates (
 rule_id BIGINT UNSIGNED NOT NULL,
 installment_no TINYINT UNSIGNED NOT NULL,
 due_date DATE NOT NULL,
 PRIMARY KEY (rule_id, installment_no),
 CONSTRAINT fk_fin_due_rule FOREIGN KEY (rule_id) REFERENCES finance_rules(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fresh-install definitions from upgrade_finance_v7_11_3.sql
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

-- Fresh-install definitions from upgrade_personnel_password_reset_v7_11_4_1.sql
CREATE TABLE IF NOT EXISTS personnel_password_state (
 user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 auth_version INT UNSIGNED NOT NULL DEFAULT 1,
 must_change_password TINYINT(1) NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_personnel_pwd_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_password_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 action ENUM('admin_reset','self_change') NOT NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_personnel_password_event (user_id,occurred_at),
 CONSTRAINT fk_personnel_pwd_event_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_personnel_pwd_event_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fresh-install definitions from upgrade_school_admin_v7_11_4_3.sql
CREATE TABLE IF NOT EXISTS administrative_bulk_resets (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 reset_mode ENUM('attendance','teaching','classes','catalog') NOT NULL,
 counts_json TEXT NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_bulk_reset_time(occurred_at),
 CONSTRAINT fk_bulk_reset_admin FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_assessment_plans (
 assessment_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 starts_at TIME NULL,
 duration_minutes SMALLINT UNSIGNED NULL,
 venue VARCHAR(160) NOT NULL DEFAULT '',
 instructions VARCHAR(500) NOT NULL DEFAULT '',
 status ENUM('draft','published','cancelled') NOT NULL DEFAULT 'draft',
 published_at DATETIME NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_course_assessment_plan FOREIGN KEY(assessment_id) REFERENCES course_assessments(id) ON DELETE RESTRICT,
 INDEX idx_assessment_plan_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ATT-001: confirmed historical attendance.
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

-- ATT-R3.1: schema only, no historical permissions issued.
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
