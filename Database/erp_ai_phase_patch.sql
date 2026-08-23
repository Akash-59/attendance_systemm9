-- =====================================================================
-- erp_ai_phase_patch.sql
-- Adds: Timetable, Attendance Rules, Attendance Correction, Leave
-- Management, Academic Calendar, and all AI-module storage tables.
-- Safe to re-run: every statement checks for existence first.
-- Run this AFTER attendance_system (2).sql and the other existing
-- patch files.
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1. TIMETABLE
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `timetable` (
  `timetable_id` int(11) NOT NULL AUTO_INCREMENT,
  `subject_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `semester_id` int(11) DEFAULT NULL,
  `section_id` int(11) DEFAULT NULL,
  `day_of_week` enum('Mon','Tue','Wed','Thu','Fri','Sat','Sun') NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `room` varchar(50) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`timetable_id`),
  KEY `idx_tt_teacher` (`teacher_id`),
  KEY `idx_tt_section` (`section_id`),
  KEY `idx_tt_day` (`day_of_week`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- 2. ATTENDANCE RULES (configurable policy engine)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `attendance_rules` (
  `rule_id` int(11) NOT NULL AUTO_INCREMENT,
  `rule_name` varchar(100) NOT NULL,
  `department_id` int(11) DEFAULT NULL, -- NULL = applies university-wide
  `min_attendance_percent` decimal(5,2) NOT NULL DEFAULT 75.00,
  `max_consecutive_absences` int(11) NOT NULL DEFAULT 3,
  `late_grace_minutes` int(11) NOT NULL DEFAULT 10,
  `late_counts_as_absent_after` int(11) NOT NULL DEFAULT 3, -- 3 lates = 1 absent
  `auto_flag_shortage` tinyint(1) DEFAULT 1,
  `is_active` tinyint(1) DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`rule_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `attendance_rules` (`rule_name`, `department_id`, `min_attendance_percent`, `max_consecutive_absences`, `late_grace_minutes`, `late_counts_as_absent_after`)
SELECT * FROM (SELECT 'Default University Policy' AS a, NULL AS b, 75.00 AS c, 3 AS d, 10 AS e, 3 AS f) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM `attendance_rules` WHERE `rule_name` = 'Default University Policy');

-- ---------------------------------------------------------------------
-- 3. ATTENDANCE CORRECTION REQUESTS
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `attendance_corrections` (
  `correction_id` int(11) NOT NULL AUTO_INCREMENT,
  `attendance_id` int(11) DEFAULT NULL, -- existing record being corrected, if any
  `student_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `requested_by_type` enum('student','teacher') NOT NULL,
  `requested_by_id` int(11) NOT NULL,
  `current_status` enum('Present','Absent','Late') DEFAULT NULL,
  `requested_status` enum('Present','Absent','Late') NOT NULL,
  `reason` text NOT NULL,
  `evidence_path` varchar(255) DEFAULT NULL,
  `status` enum('Pending','Approved','Rejected') DEFAULT 'Pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`correction_id`),
  KEY `idx_corr_student` (`student_id`),
  KEY `idx_corr_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- 4. LEAVE MANAGEMENT
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `leave_requests` (
  `leave_id` int(11) NOT NULL AUTO_INCREMENT,
  `applicant_type` enum('student','teacher') NOT NULL,
  `applicant_id` int(11) NOT NULL,
  `leave_type` enum('Sick','Casual','Emergency','Academic','Other') DEFAULT 'Casual',
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `reason` text NOT NULL,
  `attachment_path` varchar(255) DEFAULT NULL,
  `status` enum('Pending','Approved','Rejected') DEFAULT 'Pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`leave_id`),
  KEY `idx_leave_applicant` (`applicant_type`,`applicant_id`),
  KEY `idx_leave_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- 5. ACADEMIC CALENDAR
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `academic_calendar` (
  `event_id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `event_type` enum('Holiday','Exam','Semester Start','Semester End','Event','Deadline') DEFAULT 'Event',
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL, -- NULL = university-wide
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`event_id`),
  KEY `idx_cal_dates` (`start_date`,`end_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- 6. AI: RISK SCORES (cached predictions, ML-ready feature snapshot)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_risk_scores` (
  `score_id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `risk_score` decimal(5,2) NOT NULL,        -- 0-100, higher = higher risk
  `risk_level` enum('Low','Medium','High','Critical') NOT NULL,
  `confidence_score` decimal(5,2) NOT NULL,  -- 0-100
  `dropout_risk` decimal(5,2) DEFAULT NULL,
  `shortage_risk` decimal(5,2) DEFAULT NULL,
  `feature_vector` longtext DEFAULT NULL,    -- JSON: raw ML-ready features used
  `model_source` varchar(50) DEFAULT 'rule_based', -- rule_based | llm | external_ml
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`score_id`),
  KEY `idx_risk_student` (`student_id`),
  KEY `idx_risk_generated` (`generated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- 7. AI: FRAUD FLAGS
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_fraud_flags` (
  `flag_id` int(11) NOT NULL AUTO_INCREMENT,
  `attendance_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `flag_type` enum('duplicate_qr','impossible_time_gap','proxy_suspected','device_anomaly','gps_anomaly') NOT NULL,
  `fraud_score` decimal(5,2) NOT NULL, -- 0-100
  `details` longtext DEFAULT NULL, -- JSON explanation of why it was flagged
  `status` enum('Open','Reviewed','Confirmed','Dismissed') DEFAULT 'Open',
  `reviewed_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`flag_id`),
  KEY `idx_fraud_student` (`student_id`),
  KEY `idx_fraud_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- 8. AI: CHATBOT LOGS
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_chat_logs` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_type` enum('student','teacher','admin','hod','dean','vc') NOT NULL,
  `user_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `intent` varchar(100) DEFAULT NULL,
  `response` text DEFAULT NULL,
  `source` varchar(50) DEFAULT 'rule_based', -- rule_based | llm
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `idx_chat_user` (`user_type`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- 9. AI: FORECAST CACHE
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_forecasts` (
  `forecast_id` int(11) NOT NULL AUTO_INCREMENT,
  `scope_type` enum('university','department','section','subject') NOT NULL,
  `scope_id` int(11) DEFAULT NULL, -- NULL for university-wide
  `horizon` enum('weekly','monthly','semester','yearly') NOT NULL,
  `forecast_data` longtext NOT NULL, -- JSON: [{period, predicted_rate}, ...]
  `method` varchar(50) DEFAULT 'moving_average_regression',
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`forecast_id`),
  KEY `idx_forecast_scope` (`scope_type`,`scope_id`,`horizon`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- 10. AI: SMART REPORT CACHE
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_smart_reports` (
  `report_id` int(11) NOT NULL AUTO_INCREMENT,
  `scope_type` enum('university','department','faculty','student') NOT NULL,
  `scope_id` int(11) DEFAULT NULL,
  `period_start` date DEFAULT NULL,
  `period_end` date DEFAULT NULL,
  `summary_text` longtext NOT NULL,
  `insights_json` longtext DEFAULT NULL,
  `source` varchar(50) DEFAULT 'template', -- template | llm
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`report_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- 11. AI: RECOMMENDATION LOG
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_recommendations` (
  `recommendation_id` int(11) NOT NULL AUTO_INCREMENT,
  `target_type` enum('student','teacher','section','department') NOT NULL,
  `target_id` int(11) NOT NULL,
  `recommendation_type` enum('notify_student','extra_class','makeup_lecture','counselling','timetable_change') NOT NULL,
  `recommendation_text` text NOT NULL,
  `priority` enum('Low','Medium','High') DEFAULT 'Medium',
  `status` enum('Pending','Actioned','Dismissed') DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`recommendation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Helpful indexes on existing tables (id-safe: check via information_schema
-- would be verbose in plain SQL, so these use IF NOT EXISTS where MySQL
-- version supports it; on older MySQL, ignore a duplicate-key error if any)
-- ---------------------------------------------------------------------
ALTER TABLE `attendance` ADD INDEX IF NOT EXISTS `idx_att_student_date` (`student_id`, `attendance_date`);
ALTER TABLE `attendance` ADD INDEX IF NOT EXISTS `idx_att_device` (`device_id`);
