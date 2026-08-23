-- hierarchy_roles_patch.sql
-- Run this AFTER importing attendance_system.sql, update_patch.sql and hod_dean_patch.sql.
-- Safe to re-run (uses IF NOT EXISTS / INSERT IGNORE everywhere).
--
-- PHASE 1 of the Smart University upgrade: hierarchy + roles.
-- This patch adds:
--   1. `programs` table -> completes University > Faculty > Department > Program
--      > Batch > Semester > Section > Subject. "Class" (a single scheduled
--      lecture) is NOT a new table - it already exists as `attendance_sessions`,
--      one row per class occurrence. Adding a separate `classes` table would
--      duplicate that data and violate 3NF, so we reuse it everywhere below.
--   2. Registrar role (added to the existing VC/Dean/HOD viewer_accounts table)
--   3. Dean -> VC report approval workflow
--   4. Digital leave management (Student -> Teacher -> HOD -> Dean)
--   5. A generic api_clients table so external systems (SIS/ERP/HR/Payroll/
--      Library/Hostel/Transport/LMS) can be issued a scoped API key later,
--      without any university-specific logic hardcoded into it.
--
-- Normalization note: `department_id` is kept on `students`/`subjects` for
-- backward compatibility with all existing queries (dean/hod/viewer
-- dashboards, reports, etc. all filter on it directly). Once `program_id` is
-- set, `department_id` becomes derivable from `programs.department_id`, so a
-- trigger below keeps the two in sync automatically on insert/update -
-- this is a standard, deliberate denormalization-for-read-performance
-- pattern (not a normalization bug), documented here so it's never a
-- surprise during a future audit.

-- ============================================
-- 1. Programs (e.g. "BS Computer Science", "MS Software Engineering")
--    Sits between Department and Batch in the hierarchy.
-- ============================================
CREATE TABLE IF NOT EXISTS `programs` (
  `program_id` INT(11) NOT NULL AUTO_INCREMENT,
  `department_id` INT(11) NOT NULL,
  `program_name` VARCHAR(150) NOT NULL,
  `program_code` VARCHAR(20) NOT NULL,
  `degree_level` ENUM('BS','BSc','MS','MPhil','PhD','Diploma') NOT NULL DEFAULT 'BS',
  `duration_years` TINYINT(2) NOT NULL DEFAULT 4,
  `total_semesters` TINYINT(2) NOT NULL DEFAULT 8,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`program_id`),
  UNIQUE KEY `program_code` (`program_code`),
  KEY `idx_program_department` (`department_id`),
  CONSTRAINT `programs_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- program_id on students (nullable so existing students keep working
-- unchanged until Admin/HOD assigns them a program)
ALTER TABLE `students`
  ADD COLUMN IF NOT EXISTS `program_id` INT(11) DEFAULT NULL AFTER `department_id`;

ALTER TABLE `students`
  ADD KEY IF NOT EXISTS `idx_students_program` (`program_id`);

-- program_id on subjects (a course can be attached to a specific program;
-- NULL keeps it department-wide, matching current behaviour exactly)
ALTER TABLE `subjects`
  ADD COLUMN IF NOT EXISTS `program_id` INT(11) DEFAULT NULL AFTER `department_id`;

ALTER TABLE `subjects`
  ADD KEY IF NOT EXISTS `idx_subjects_program` (`program_id`);

-- program_id on attendance_sessions and timetable, so a single class/session
-- can be queried at the Program level, not just Department level
ALTER TABLE `attendance_sessions`
  ADD COLUMN IF NOT EXISTS `program_id` INT(11) DEFAULT NULL AFTER `subject_id`;

ALTER TABLE `attendance_sessions`
  ADD KEY IF NOT EXISTS `idx_sessions_program` (`program_id`);

ALTER TABLE `timetable`
  ADD COLUMN IF NOT EXISTS `program_id` INT(11) DEFAULT NULL AFTER `department_id`;

ALTER TABLE `timetable`
  ADD KEY IF NOT EXISTS `idx_timetable_program` (`program_id`);

-- Foreign keys for the new program_id columns (added separately so the
-- statements above stay re-runnable even on older MySQL/MariaDB that
-- doesn't support "ADD CONSTRAINT IF NOT EXISTS")
SET @fk_students := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND CONSTRAINT_NAME = 'students_program_fk');
SET @sql := IF(@fk_students = 0,
  'ALTER TABLE `students` ADD CONSTRAINT `students_program_fk` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk_subjects := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'subjects' AND CONSTRAINT_NAME = 'subjects_program_fk');
SET @sql := IF(@fk_subjects = 0,
  'ALTER TABLE `subjects` ADD CONSTRAINT `subjects_program_fk` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk_sessions := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_sessions' AND CONSTRAINT_NAME = 'sessions_program_fk');
SET @sql := IF(@fk_sessions = 0,
  'ALTER TABLE `attendance_sessions` ADD CONSTRAINT `sessions_program_fk` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk_timetable := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'timetable' AND CONSTRAINT_NAME = 'timetable_program_fk');
SET @sql := IF(@fk_timetable = 0,
  'ALTER TABLE `timetable` ADD CONSTRAINT `timetable_program_fk` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Keep students.department_id / subjects.department_id in sync with
-- whatever program is assigned, so every existing department-scoped query
-- (Dean, HOD, VC dashboards, reports) keeps working without modification.
DROP TRIGGER IF EXISTS `trg_students_program_sync_insert`;
DELIMITER //
CREATE TRIGGER `trg_students_program_sync_insert` BEFORE INSERT ON `students`
FOR EACH ROW
BEGIN
  IF NEW.program_id IS NOT NULL THEN
    SET NEW.department_id = (SELECT department_id FROM programs WHERE program_id = NEW.program_id);
  END IF;
END//
DELIMITER ;

DROP TRIGGER IF EXISTS `trg_students_program_sync_update`;
DELIMITER //
CREATE TRIGGER `trg_students_program_sync_update` BEFORE UPDATE ON `students`
FOR EACH ROW
BEGIN
  IF NEW.program_id IS NOT NULL AND (NEW.program_id <> OLD.program_id OR OLD.program_id IS NULL) THEN
    SET NEW.department_id = (SELECT department_id FROM programs WHERE program_id = NEW.program_id);
  END IF;
END//
DELIMITER ;

DROP TRIGGER IF EXISTS `trg_subjects_program_sync_insert`;
DELIMITER //
CREATE TRIGGER `trg_subjects_program_sync_insert` BEFORE INSERT ON `subjects`
FOR EACH ROW
BEGIN
  IF NEW.program_id IS NOT NULL THEN
    SET NEW.department_id = (SELECT department_id FROM programs WHERE program_id = NEW.program_id);
  END IF;
END//
DELIMITER ;

DROP TRIGGER IF EXISTS `trg_subjects_program_sync_update`;
DELIMITER //
CREATE TRIGGER `trg_subjects_program_sync_update` BEFORE UPDATE ON `subjects`
FOR EACH ROW
BEGIN
  IF NEW.program_id IS NOT NULL AND (NEW.program_id <> OLD.program_id OR OLD.program_id IS NULL) THEN
    SET NEW.department_id = (SELECT department_id FROM programs WHERE program_id = NEW.program_id);
  END IF;
END//
DELIMITER ;

-- ============================================
-- 2. Registrar role (VC / Dean / HOD already exist from hod_dean_patch.sql)
--    Registrar is university-wide like VC, but focused on records/approvals
--    rather than performance analytics.
-- ============================================
ALTER TABLE `viewer_accounts`
  MODIFY COLUMN `role` ENUM('VC','Registrar','Dean','HOD') NOT NULL;

-- ============================================
-- 3. Dean -> VC report approval workflow
--    A Dean-generated report must be approved here before a VC can see it
--    as "forwarded". VC-generated / university-wide reports skip straight
--    to 'Approved' since there is no one above the VC in this system.
-- ============================================
CREATE TABLE IF NOT EXISTS `report_approvals` (
  `approval_id` INT(11) NOT NULL AUTO_INCREMENT,
  `report_type` ENUM('Attendance','Performance','TeacherActivity','Custom') NOT NULL DEFAULT 'Attendance',
  `scope_type` ENUM('Department','Faculty','University') NOT NULL,
  `scope_id` INT(11) DEFAULT NULL COMMENT 'department_id or faculty_id depending on scope_type; NULL for University',
  `period_start` DATE NOT NULL,
  `period_end` DATE NOT NULL,
  `generated_by` INT(11) NOT NULL COMMENT 'viewer_id who generated the report',
  `status` ENUM('Pending','Approved','Rejected','Forwarded') NOT NULL DEFAULT 'Pending',
  `dean_reviewed_by` INT(11) DEFAULT NULL,
  `dean_reviewed_at` TIMESTAMP NULL DEFAULT NULL,
  `dean_remarks` TEXT DEFAULT NULL,
  `vc_reviewed_by` INT(11) DEFAULT NULL,
  `vc_reviewed_at` TIMESTAMP NULL DEFAULT NULL,
  `vc_remarks` TEXT DEFAULT NULL,
  `file_path` VARCHAR(255) DEFAULT NULL COMMENT 'generated PDF/Excel report, if exported',
  `created_at` TIMESTAMP NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`approval_id`),
  KEY `idx_approvals_scope` (`scope_type`,`scope_id`),
  KEY `idx_approvals_status` (`status`),
  KEY `idx_approvals_generated_by` (`generated_by`),
  CONSTRAINT `approvals_generated_by_fk` FOREIGN KEY (`generated_by`) REFERENCES `viewer_accounts` (`viewer_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ============================================
-- 4. Digital leave management: Student -> Teacher -> HOD -> Dean
--    Each stage is its own status so the UI can show exactly where a
--    request is stuck. Attendance is updated (by the app layer, not a
--    trigger, since it needs to touch existing attendance rows across
--    possibly several sessions) once dean_status = 'Approved'.
-- ============================================
CREATE TABLE IF NOT EXISTS `leave_requests` (
  `leave_id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NOT NULL,
  `subject_id` INT(11) DEFAULT NULL COMMENT 'NULL = applies to all subjects in the date range',
  `from_date` DATE NOT NULL,
  `to_date` DATE NOT NULL,
  `reason` TEXT NOT NULL,
  `attachment_path` VARCHAR(255) DEFAULT NULL,
  `teacher_status` ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `teacher_id` INT(11) DEFAULT NULL,
  `teacher_decided_at` TIMESTAMP NULL DEFAULT NULL,
  `hod_status` ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `hod_viewer_id` INT(11) DEFAULT NULL,
  `hod_decided_at` TIMESTAMP NULL DEFAULT NULL,
  `dean_status` ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `dean_viewer_id` INT(11) DEFAULT NULL,
  `dean_decided_at` TIMESTAMP NULL DEFAULT NULL,
  `attendance_updated` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`leave_id`),
  KEY `idx_leave_student` (`student_id`),
  KEY `idx_leave_subject` (`subject_id`),
  KEY `idx_leave_statuses` (`teacher_status`,`hod_status`,`dean_status`),
  CONSTRAINT `leave_student_fk` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `leave_subject_fk` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE SET NULL,
  CONSTRAINT `leave_teacher_fk` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`teacher_id`) ON DELETE SET NULL,
  CONSTRAINT `leave_hod_fk` FOREIGN KEY (`hod_viewer_id`) REFERENCES `viewer_accounts` (`viewer_id`) ON DELETE SET NULL,
  CONSTRAINT `leave_dean_fk` FOREIGN KEY (`dean_viewer_id`) REFERENCES `viewer_accounts` (`viewer_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ============================================
-- 5. Generic API clients table - groundwork for future REST API
--    integration with the official University ERP/SIS/HR/Payroll/Library/
--    Hostel/Transport/LMS. No university-specific fields on purpose:
--    `scopes` is a free-text comma list (e.g. "attendance:read,students:read")
--    interpreted entirely by the application layer, so this table never
--    needs to change when a new integration is added.
-- ============================================
CREATE TABLE IF NOT EXISTS `api_clients` (
  `client_id` INT(11) NOT NULL AUTO_INCREMENT,
  `client_name` VARCHAR(150) NOT NULL,
  `api_key_hash` VARCHAR(255) NOT NULL COMMENT 'password_hash() of the issued key - the raw key is shown once at creation and never stored',
  `scopes` VARCHAR(500) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT(11) DEFAULT NULL COMMENT 'admin_id who issued the key',
  `last_used_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`client_id`),
  UNIQUE KEY `client_name` (`client_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
