-- سامانه حضور و غیاب هنرستان
-- ابتدا یک دیتابیس با نام school_attendance بسازید و سپس این فایل را داخل آن اجرا کنید.

CREATE TABLE IF NOT EXISTS users (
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

-- V7.3: retrofit verified guardian contact to existing (V7/V7.2) student accounts.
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
-- Run ONCE after a verified backup, against the attendance database (not information_schema).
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


-- V7.5 additive, preserving existing student, teacher, attendance and discipline records.
-- Run ONCE on a backed-up clone of the V7.4 database, then verify.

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
-- سامانه حضور و غیاب هنرستان
-- ابتدا یک دیتابیس با نام school_attendance بسازید و سپس این فایل را داخل آن اجرا کنید.

CREATE TABLE IF NOT EXISTS users (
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

-- V7.3: retrofit verified guardian contact to existing (V7/V7.2) student accounts.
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
-- Run ONCE after a verified backup, against the attendance database (not information_schema).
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


-- V7.5 additive, preserving existing student, teacher, attendance and discipline records.
-- Run ONCE on a backed-up clone of the V7.4 database, then verify.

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
