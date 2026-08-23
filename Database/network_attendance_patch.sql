-- ============================================================
-- network_attendance_patch.sql
-- Adds local-network verification for attendance marking.
-- Safe to re-run: every statement checks whether the column /
-- table already exists before creating it, and NO existing data
-- is deleted or altered destructively.
--
-- Apply with:
--   mysql -u root attendance_system < Database/network_attendance_patch.sql
-- (or import through phpMyAdmin)
-- ============================================================

-- ------------------------------------------------------------
-- 1. attendance_sessions: store the teacher's network fingerprint
--    and a short-lived rotating QR token for this session.
-- ------------------------------------------------------------
SET @col_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_sessions' AND COLUMN_NAME = 'teacher_ip');
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE attendance_sessions ADD COLUMN teacher_ip VARCHAR(45) DEFAULT NULL AFTER qr_code',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_sessions' AND COLUMN_NAME = 'teacher_network_prefix');
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE attendance_sessions ADD COLUMN teacher_network_prefix VARCHAR(64) DEFAULT NULL AFTER teacher_ip',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_sessions' AND COLUMN_NAME = 'qr_token');
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE attendance_sessions ADD COLUMN qr_token VARCHAR(64) DEFAULT NULL AFTER teacher_network_prefix',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_sessions' AND COLUMN_NAME = 'qr_token_expires_at');
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE attendance_sessions ADD COLUMN qr_token_expires_at DATETIME DEFAULT NULL AFTER qr_token',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_sessions' AND COLUMN_NAME = 'session_status');
SET @sql := IF(@col_exists = 0,
    "ALTER TABLE attendance_sessions ADD COLUMN session_status ENUM('active','ended','expired') NOT NULL DEFAULT 'active' AFTER is_active",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 2. attendance: remember the student's IP / network prefix and
--    whether the network check passed, for auditing.
-- ------------------------------------------------------------
SET @col_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'student_ip');
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE attendance ADD COLUMN student_ip VARCHAR(45) DEFAULT NULL AFTER device_id',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'network_verified');
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE attendance ADD COLUMN network_verified TINYINT(1) DEFAULT 0 AFTER student_ip',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 3. attendance_audit_log: every attempt (allowed or blocked) to
--    mark attendance, for security review / fraud investigation.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `attendance_audit_log` (
  `audit_id` INT(11) NOT NULL AUTO_INCREMENT,
  `session_id` INT(11) DEFAULT NULL,
  `student_id` INT(11) DEFAULT NULL,
  `result` ENUM('allowed','blocked') NOT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `student_ip` VARCHAR(45) DEFAULT NULL,
  `student_network_prefix` VARCHAR(64) DEFAULT NULL,
  `teacher_network_prefix` VARCHAR(64) DEFAULT NULL,
  `device_identifier` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`audit_id`),
  KEY `idx_audit_session` (`session_id`),
  KEY `idx_audit_student` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- NOTE: the `ai_chat_logs` table already supports user_type
-- 'student' and 'teacher' (see erp_ai_phase_patch.sql), so the new
-- student/teacher AI chatbot endpoints reuse it as-is — no change
-- needed there.
