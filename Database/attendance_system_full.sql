-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jul 23, 2026 at 11:18 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `attendance_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `academic_calendar`
--

CREATE TABLE `academic_calendar` (
  `event_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `event_type` enum('Holiday','Exam','Semester Start','Semester End','Event','Deadline') DEFAULT 'Event',
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `active_sessions`
--

CREATE TABLE `active_sessions` (
  `session_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `device_id` int(11) NOT NULL,
  `session_token` varchar(255) NOT NULL,
  `login_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_activity` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `admin_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`admin_id`, `username`, `email`, `password`, `full_name`, `created_at`) VALUES
(3, 'admin', 'admin2@university.edu', 'admin123', 'Second Administrator', '2026-07-23 21:15:53');

-- --------------------------------------------------------

--
-- Table structure for table `ai_chat_logs`
--

CREATE TABLE `ai_chat_logs` (
  `log_id` int(11) NOT NULL,
  `user_type` enum('student','teacher','admin','hod','dean','vc') NOT NULL,
  `user_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `intent` varchar(100) DEFAULT NULL,
  `response` text DEFAULT NULL,
  `source` varchar(50) DEFAULT 'rule_based',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ai_forecasts`
--

CREATE TABLE `ai_forecasts` (
  `forecast_id` int(11) NOT NULL,
  `scope_type` enum('university','department','section','subject') NOT NULL,
  `scope_id` int(11) DEFAULT NULL,
  `horizon` enum('weekly','monthly','semester','yearly') NOT NULL,
  `forecast_data` longtext NOT NULL,
  `method` varchar(50) DEFAULT 'moving_average_regression',
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ai_fraud_flags`
--

CREATE TABLE `ai_fraud_flags` (
  `flag_id` int(11) NOT NULL,
  `attendance_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `flag_type` enum('duplicate_qr','impossible_time_gap','proxy_suspected','device_anomaly','gps_anomaly') NOT NULL,
  `fraud_score` decimal(5,2) NOT NULL,
  `details` longtext DEFAULT NULL,
  `status` enum('Open','Reviewed','Confirmed','Dismissed') DEFAULT 'Open',
  `reviewed_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ai_recommendations`
--

CREATE TABLE `ai_recommendations` (
  `recommendation_id` int(11) NOT NULL,
  `target_type` enum('student','teacher','section','department') NOT NULL,
  `target_id` int(11) NOT NULL,
  `recommendation_type` enum('notify_student','extra_class','makeup_lecture','counselling','timetable_change') NOT NULL,
  `recommendation_text` text NOT NULL,
  `priority` enum('Low','Medium','High') DEFAULT 'Medium',
  `status` enum('Pending','Actioned','Dismissed') DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ai_risk_scores`
--

CREATE TABLE `ai_risk_scores` (
  `score_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `risk_score` decimal(5,2) NOT NULL,
  `risk_level` enum('Low','Medium','High','Critical') NOT NULL,
  `confidence_score` decimal(5,2) NOT NULL,
  `dropout_risk` decimal(5,2) DEFAULT NULL,
  `shortage_risk` decimal(5,2) DEFAULT NULL,
  `feature_vector` longtext DEFAULT NULL,
  `model_source` varchar(50) DEFAULT 'rule_based',
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ai_smart_reports`
--

CREATE TABLE `ai_smart_reports` (
  `report_id` int(11) NOT NULL,
  `scope_type` enum('university','department','faculty','student') NOT NULL,
  `scope_id` int(11) DEFAULT NULL,
  `period_start` date DEFAULT NULL,
  `period_end` date DEFAULT NULL,
  `summary_text` longtext NOT NULL,
  `insights_json` longtext DEFAULT NULL,
  `source` varchar(50) DEFAULT 'template',
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `api_clients`
--

CREATE TABLE `api_clients` (
  `client_id` int(11) NOT NULL,
  `client_name` varchar(150) NOT NULL,
  `api_key_hash` varchar(255) NOT NULL COMMENT 'password_hash() of the issued key - the raw key is shown once at creation and never stored',
  `scopes` varchar(500) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL COMMENT 'admin_id who issued the key',
  `last_used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `attendance_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `attendance_time` time NOT NULL,
  `status` enum('Present','Absent','Late') DEFAULT 'Present',
  `device_id` int(11) DEFAULT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `marked_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance_corrections`
--

CREATE TABLE `attendance_corrections` (
  `correction_id` int(11) NOT NULL,
  `attendance_id` int(11) DEFAULT NULL,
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
  `reviewed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance_correction_requests`
--

CREATE TABLE `attendance_correction_requests` (
  `correction_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `current_status` enum('Present','Absent','Late') NOT NULL,
  `requested_status` enum('Present','Absent','Late') NOT NULL,
  `reason` text NOT NULL,
  `status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `teacher_id` int(11) DEFAULT NULL,
  `teacher_remarks` text DEFAULT NULL,
  `decided_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance_rules`
--

CREATE TABLE `attendance_rules` (
  `rule_id` int(11) NOT NULL,
  `rule_name` varchar(100) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `min_attendance_percent` decimal(5,2) NOT NULL DEFAULT 75.00,
  `max_consecutive_absences` int(11) NOT NULL DEFAULT 3,
  `late_grace_minutes` int(11) NOT NULL DEFAULT 10,
  `late_counts_as_absent_after` int(11) NOT NULL DEFAULT 3,
  `auto_flag_shortage` tinyint(1) DEFAULT 1,
  `is_active` tinyint(1) DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `attendance_rules`
--

INSERT INTO `attendance_rules` (`rule_id`, `rule_name`, `department_id`, `min_attendance_percent`, `max_consecutive_absences`, `late_grace_minutes`, `late_counts_as_absent_after`, `auto_flag_shortage`, `is_active`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Default University Policy', NULL, 75.00, 3, 10, 3, 1, 1, NULL, '2026-07-23 20:36:16', '2026-07-23 20:36:16');

-- --------------------------------------------------------

--
-- Table structure for table `attendance_sessions`
--

CREATE TABLE `attendance_sessions` (
  `session_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `program_id` int(11) DEFAULT NULL,
  `semester_id` int(11) DEFAULT NULL,
  `section_id` int(11) DEFAULT NULL,
  `batch_id` int(11) DEFAULT NULL,
  `shift` enum('Morning','Evening') DEFAULT 'Morning',
  `session_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `duration_minutes` int(11) DEFAULT 5,
  `qr_code` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `batches`
--

CREATE TABLE `batches` (
  `batch_id` int(11) NOT NULL,
  `batch_year` varchar(10) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `batches`
--

INSERT INTO `batches` (`batch_id`, `batch_year`, `created_at`) VALUES
(1, '2023', '2026-07-19 09:09:59'),
(2, '2024', '2026-07-19 09:09:59'),
(3, '2025', '2026-07-19 09:09:59'),
(4, '2026', '2026-07-19 09:09:59');

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `department_id` int(11) NOT NULL,
  `department_name` varchar(100) NOT NULL,
  `faculty_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`department_id`, `department_name`, `faculty_id`, `created_at`) VALUES
(1, 'Software Engineering', NULL, '2026-07-19 09:09:59'),
(2, 'Computer Science', NULL, '2026-07-19 09:09:59'),
(3, 'Information Technology', NULL, '2026-07-19 09:09:59'),
(4, 'Telecommunication Engineering', NULL, '2026-07-22 10:41:22'),
(5, 'Electronics', NULL, '2026-07-22 10:41:22'),
(6, 'Physics', NULL, '2026-07-22 10:41:22'),
(7, 'Chemistry', NULL, '2026-07-22 10:41:22'),
(8, 'Mathematics', NULL, '2026-07-22 10:41:22'),
(9, 'Statistics', NULL, '2026-07-22 10:41:22'),
(10, 'Botany', NULL, '2026-07-22 10:41:22'),
(11, 'Zoology', NULL, '2026-07-22 10:41:22'),
(12, 'Microbiology', NULL, '2026-07-22 10:41:22'),
(13, 'Biotechnology', NULL, '2026-07-22 10:41:22'),
(14, 'Biochemistry', NULL, '2026-07-22 10:41:22'),
(15, 'Environmental Science', NULL, '2026-07-22 10:41:22'),
(16, 'Geography', NULL, '2026-07-22 10:41:22'),
(17, 'Geology', NULL, '2026-07-22 10:41:22'),
(18, 'Economics', NULL, '2026-07-22 10:41:22'),
(19, 'Commerce', NULL, '2026-07-22 10:41:22'),
(20, 'Business Administration', NULL, '2026-07-22 10:41:22'),
(21, 'Public Administration', NULL, '2026-07-22 10:41:22'),
(22, 'Mass Communication', NULL, '2026-07-22 10:41:22'),
(23, 'International Relations', NULL, '2026-07-22 10:41:22'),
(24, 'Political Science', NULL, '2026-07-22 10:41:22'),
(25, 'Sociology', NULL, '2026-07-22 10:41:22'),
(26, 'Social Work', NULL, '2026-07-22 10:41:22'),
(27, 'Psychology', NULL, '2026-07-22 10:41:22'),
(28, 'Criminology', NULL, '2026-07-22 10:41:22'),
(29, 'English', NULL, '2026-07-22 10:41:22'),
(30, 'Urdu', NULL, '2026-07-22 10:41:22'),
(31, 'Sindhi', NULL, '2026-07-22 10:41:22'),
(32, 'Arabic', NULL, '2026-07-22 10:41:22'),
(33, 'Persian', NULL, '2026-07-22 10:41:22'),
(34, 'Islamic Studies', NULL, '2026-07-22 10:41:22'),
(35, 'Education', NULL, '2026-07-22 10:41:22'),
(36, 'Library & Information Science', NULL, '2026-07-22 10:41:22'),
(37, 'Law', NULL, '2026-07-22 10:41:22'),
(38, 'Pharmacy', NULL, '2026-07-22 10:41:22'),
(39, 'History', NULL, '2026-07-22 10:41:22'),
(40, 'Philosophy', NULL, '2026-07-22 10:41:22'),
(41, 'Fine Arts', NULL, '2026-07-22 10:41:22'),
(42, 'Music', NULL, '2026-07-22 10:41:22');

-- --------------------------------------------------------

--
-- Table structure for table `faculties`
--

CREATE TABLE `faculties` (
  `faculty_id` int(11) NOT NULL,
  `faculty_name` varchar(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `faculties`
--

INSERT INTO `faculties` (`faculty_id`, `faculty_name`) VALUES
(1, 'Faculty of Natural Sciences'),
(2, 'Faculty of Social Sciences'),
(3, 'Faculty of Arts & Humanities'),
(4, 'Faculty of Commerce & Business Administration'),
(5, 'Faculty of Engineering & Technology'),
(6, 'Faculty of Law'),
(7, 'Faculty of Education'),
(8, 'Faculty of Pharmacy'),
(9, 'Faculty of Natural Sciences'),
(10, 'Faculty of Social Sciences'),
(11, 'Faculty of Arts & Humanities'),
(12, 'Faculty of Commerce & Business Administration'),
(13, 'Faculty of Engineering & Technology'),
(14, 'Faculty of Law'),
(15, 'Faculty of Education'),
(16, 'Faculty of Pharmacy'),
(17, 'Faculty of Natural Sciences'),
(18, 'Faculty of Social Sciences'),
(19, 'Faculty of Arts & Humanities'),
(20, 'Faculty of Commerce & Business Administration'),
(21, 'Faculty of Engineering & Technology'),
(22, 'Faculty of Law'),
(23, 'Faculty of Education'),
(24, 'Faculty of Pharmacy'),
(25, 'Faculty of Natural Sciences'),
(26, 'Faculty of Social Sciences'),
(27, 'Faculty of Arts & Humanities'),
(28, 'Faculty of Commerce & Business Administration'),
(29, 'Faculty of Engineering & Technology'),
(30, 'Faculty of Law'),
(31, 'Faculty of Education'),
(32, 'Faculty of Pharmacy'),
(33, 'Faculty of Natural Sciences'),
(34, 'Faculty of Social Sciences'),
(35, 'Faculty of Arts & Humanities'),
(36, 'Faculty of Commerce & Business Administration'),
(37, 'Faculty of Engineering & Technology'),
(38, 'Faculty of Law'),
(39, 'Faculty of Education'),
(40, 'Faculty of Pharmacy'),
(41, 'Faculty of Natural Sciences'),
(42, 'Faculty of Social Sciences'),
(43, 'Faculty of Arts & Humanities'),
(44, 'Faculty of Commerce & Business Administration'),
(45, 'Faculty of Engineering & Technology'),
(46, 'Faculty of Law'),
(47, 'Faculty of Education'),
(48, 'Faculty of Pharmacy');

-- --------------------------------------------------------

--
-- Table structure for table `leave_requests`
--

CREATE TABLE `leave_requests` (
  `leave_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) DEFAULT NULL COMMENT 'NULL = applies to all subjects in the date range',
  `from_date` date NOT NULL,
  `to_date` date NOT NULL,
  `reason` text NOT NULL,
  `attachment_path` varchar(255) DEFAULT NULL,
  `teacher_status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `teacher_id` int(11) DEFAULT NULL,
  `teacher_decided_at` timestamp NULL DEFAULT NULL,
  `hod_status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `hod_viewer_id` int(11) DEFAULT NULL,
  `hod_decided_at` timestamp NULL DEFAULT NULL,
  `dean_status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `dean_viewer_id` int(11) DEFAULT NULL,
  `dean_decided_at` timestamp NULL DEFAULT NULL,
  `attendance_updated` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login_logs`
--

CREATE TABLE `login_logs` (
  `log_id` int(11) NOT NULL,
  `user_type` enum('student','teacher','admin') NOT NULL,
  `user_id` int(11) NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `login_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `device_id` varchar(255) DEFAULT NULL,
  `device_type` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `notification_id` int(11) NOT NULL,
  `user_type` enum('student','teacher','admin','hod') NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `programs`
--

CREATE TABLE `programs` (
  `program_id` int(11) NOT NULL,
  `department_id` int(11) NOT NULL,
  `program_name` varchar(150) NOT NULL,
  `program_code` varchar(20) NOT NULL,
  `degree_level` enum('BS','BSc','MS','MPhil','PhD','Diploma') NOT NULL DEFAULT 'BS',
  `duration_years` tinyint(2) NOT NULL DEFAULT 4,
  `total_semesters` tinyint(2) NOT NULL DEFAULT 8,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `report_approvals`
--

CREATE TABLE `report_approvals` (
  `approval_id` int(11) NOT NULL,
  `report_type` enum('Attendance','Performance','TeacherActivity','Custom') NOT NULL DEFAULT 'Attendance',
  `scope_type` enum('Department','Faculty','University') NOT NULL,
  `scope_id` int(11) DEFAULT NULL COMMENT 'department_id or faculty_id depending on scope_type; NULL for University',
  `period_start` date NOT NULL,
  `period_end` date NOT NULL,
  `generated_by` int(11) NOT NULL COMMENT 'viewer_id who generated the report',
  `status` enum('Pending','Approved','Rejected','Forwarded') NOT NULL DEFAULT 'Pending',
  `dean_reviewed_by` int(11) DEFAULT NULL,
  `dean_reviewed_at` timestamp NULL DEFAULT NULL,
  `dean_remarks` text DEFAULT NULL,
  `vc_reviewed_by` int(11) DEFAULT NULL,
  `vc_reviewed_at` timestamp NULL DEFAULT NULL,
  `vc_remarks` text DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL COMMENT 'generated PDF/Excel report, if exported',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sections`
--

CREATE TABLE `sections` (
  `section_id` int(11) NOT NULL,
  `section_name` varchar(10) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `sections`
--

INSERT INTO `sections` (`section_id`, `section_name`, `created_at`) VALUES
(1, 'A', '2026-07-19 09:09:59'),
(2, 'B', '2026-07-19 09:09:59'),
(3, 'C', '2026-07-19 09:09:59');

-- --------------------------------------------------------

--
-- Table structure for table `semesters`
--

CREATE TABLE `semesters` (
  `semester_id` int(11) NOT NULL,
  `semester_name` varchar(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `semesters`
--

INSERT INTO `semesters` (`semester_id`, `semester_name`, `created_at`) VALUES
(1, '1', '2026-07-19 09:09:59'),
(2, '2', '2026-07-19 09:09:59'),
(3, '3', '2026-07-19 09:09:59'),
(4, '4', '2026-07-19 09:09:59'),
(5, '5', '2026-07-19 09:09:59'),
(6, '6', '2026-07-19 09:09:59'),
(7, '7', '2026-07-19 09:09:59'),
(8, '8', '2026-07-19 09:09:59');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `student_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `roll_number` varchar(20) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `father_name` varchar(100) DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `program_id` int(11) DEFAULT NULL,
  `batch_id` int(11) DEFAULT NULL,
  `shift` enum('Morning','Evening') DEFAULT 'Morning',
  `semester_id` int(11) DEFAULT NULL,
  `section_id` int(11) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `proof_document` varchar(255) DEFAULT NULL,
  `profile_pic` varchar(255) DEFAULT NULL,
  `is_approved` tinyint(1) DEFAULT 0,
  `approved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`student_id`, `username`, `roll_number`, `full_name`, `father_name`, `email`, `password`, `department_id`, `program_id`, `batch_id`, `shift`, `semester_id`, `section_id`, `phone`, `proof_document`, `profile_pic`, `is_approved`, `approved_at`, `created_at`) VALUES
(42, 'akash', '1', 'akash', 'Mevo', 'khokher.akumar@gmail.com', '123456', 1, NULL, 1, 'Morning', 6, 1, '03440371108', 'uploads/proofs/proof_6a627bdf13426_1784839135.jpeg', 'uploads/profile_pics/photo_6a627bdf1381e_1784839135.jpg', 0, NULL, '2026-07-23 20:38:55');

--
-- Triggers `students`
--
DELIMITER $$
CREATE TRIGGER `trg_students_program_sync_insert` BEFORE INSERT ON `students` FOR EACH ROW BEGIN
  IF NEW.program_id IS NOT NULL THEN
    SET NEW.department_id = (SELECT department_id FROM programs WHERE program_id = NEW.program_id);
  END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_students_program_sync_update` BEFORE UPDATE ON `students` FOR EACH ROW BEGIN
  IF NEW.program_id IS NOT NULL AND (NEW.program_id <> OLD.program_id OR OLD.program_id IS NULL) THEN
    SET NEW.department_id = (SELECT department_id FROM programs WHERE program_id = NEW.program_id);
  END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `student_devices`
--

CREATE TABLE `student_devices` (
  `device_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `device_identifier` varchar(255) NOT NULL,
  `device_name` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `registered_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_used` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_locked` tinyint(1) DEFAULT 0,
  `locked_at` timestamp NULL DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `device_type` varchar(50) DEFAULT NULL,
  `cookie_exists` tinyint(1) DEFAULT 0,
  `last_login` timestamp NULL DEFAULT NULL,
  `device_code` varchar(4) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_devices`
--

INSERT INTO `student_devices` (`device_id`, `student_id`, `device_identifier`, `device_name`, `is_active`, `registered_at`, `last_used`, `is_locked`, `locked_at`, `ip_address`, `device_type`, `cookie_exists`, `last_login`, `device_code`) VALUES
(40, 42, 'TW96aWxsYS81LjAgKFdpbmRvd3MgTlQg', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Sa', 1, '2026-07-23 20:38:55', '2026-07-23 20:38:55', 0, NULL, NULL, 'Unknown', 1, NULL, '1376');

-- --------------------------------------------------------

--
-- Table structure for table `subjects`
--

CREATE TABLE `subjects` (
  `subject_id` int(11) NOT NULL,
  `subject_name` varchar(100) NOT NULL,
  `subject_code` varchar(20) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `program_id` int(11) DEFAULT NULL,
  `semester_id` int(11) DEFAULT NULL,
  `book_title` varchar(150) DEFAULT NULL,
  `book_author` varchar(150) DEFAULT NULL,
  `book_link` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subjects`
--

INSERT INTO `subjects` (`subject_id`, `subject_name`, `subject_code`, `department_id`, `program_id`, `semester_id`, `book_title`, `book_author`, `book_link`, `created_at`) VALUES
(1, 'Database Systems', 'CS-301', 1, NULL, 3, NULL, NULL, NULL, '2026-07-19 09:09:59'),
(2, 'Web Development', 'CS-302', 1, NULL, 5, NULL, NULL, NULL, '2026-07-19 09:09:59'),
(3, 'Software Engineering', 'CS-303', 1, NULL, 3, NULL, NULL, NULL, '2026-07-19 09:09:59');

--
-- Triggers `subjects`
--
DELIMITER $$
CREATE TRIGGER `trg_subjects_program_sync_insert` BEFORE INSERT ON `subjects` FOR EACH ROW BEGIN
  IF NEW.program_id IS NOT NULL THEN
    SET NEW.department_id = (SELECT department_id FROM programs WHERE program_id = NEW.program_id);
  END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_subjects_program_sync_update` BEFORE UPDATE ON `subjects` FOR EACH ROW BEGIN
  IF NEW.program_id IS NOT NULL AND (NEW.program_id <> OLD.program_id OR OLD.program_id IS NULL) THEN
    SET NEW.department_id = (SELECT department_id FROM programs WHERE program_id = NEW.program_id);
  END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `teachers`
--

CREATE TABLE `teachers` (
  `teacher_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `profile_pic` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `timetable`
--

CREATE TABLE `timetable` (
  `timetable_id` int(11) NOT NULL,
  `department_id` int(11) NOT NULL,
  `program_id` int(11) DEFAULT NULL,
  `semester_id` int(11) NOT NULL,
  `section_id` int(11) DEFAULT NULL,
  `subject_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday') NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `room` varchar(50) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL COMMENT 'viewer_id of the HOD who created/last edited this slot',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `viewer_accounts`
--

CREATE TABLE `viewer_accounts` (
  `viewer_id` int(11) NOT NULL,
  `role` enum('VC','Registrar','Dean','HOD') NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `faculty_id` int(11) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `academic_calendar`
--
ALTER TABLE `academic_calendar`
  ADD PRIMARY KEY (`event_id`),
  ADD KEY `idx_cal_dates` (`start_date`,`end_date`);

--
-- Indexes for table `active_sessions`
--
ALTER TABLE `active_sessions`
  ADD PRIMARY KEY (`session_id`),
  ADD UNIQUE KEY `unique_active_session` (`student_id`,`device_id`),
  ADD KEY `idx_active_sessions_student` (`student_id`),
  ADD KEY `idx_active_sessions_device` (`device_id`);

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `ai_chat_logs`
--
ALTER TABLE `ai_chat_logs`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `idx_chat_user` (`user_type`,`user_id`);

--
-- Indexes for table `ai_forecasts`
--
ALTER TABLE `ai_forecasts`
  ADD PRIMARY KEY (`forecast_id`),
  ADD KEY `idx_forecast_scope` (`scope_type`,`scope_id`,`horizon`);

--
-- Indexes for table `ai_fraud_flags`
--
ALTER TABLE `ai_fraud_flags`
  ADD PRIMARY KEY (`flag_id`),
  ADD KEY `idx_fraud_student` (`student_id`),
  ADD KEY `idx_fraud_status` (`status`);

--
-- Indexes for table `ai_recommendations`
--
ALTER TABLE `ai_recommendations`
  ADD PRIMARY KEY (`recommendation_id`);

--
-- Indexes for table `ai_risk_scores`
--
ALTER TABLE `ai_risk_scores`
  ADD PRIMARY KEY (`score_id`),
  ADD KEY `idx_risk_student` (`student_id`),
  ADD KEY `idx_risk_generated` (`generated_at`);

--
-- Indexes for table `ai_smart_reports`
--
ALTER TABLE `ai_smart_reports`
  ADD PRIMARY KEY (`report_id`);

--
-- Indexes for table `api_clients`
--
ALTER TABLE `api_clients`
  ADD PRIMARY KEY (`client_id`),
  ADD UNIQUE KEY `client_name` (`client_name`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`attendance_id`),
  ADD KEY `session_id` (`session_id`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `idx_att_student_date` (`student_id`,`attendance_date`),
  ADD KEY `idx_att_device` (`device_id`);

--
-- Indexes for table `attendance_corrections`
--
ALTER TABLE `attendance_corrections`
  ADD PRIMARY KEY (`correction_id`),
  ADD KEY `idx_corr_student` (`student_id`),
  ADD KEY `idx_corr_status` (`status`);

--
-- Indexes for table `attendance_correction_requests`
--
ALTER TABLE `attendance_correction_requests`
  ADD PRIMARY KEY (`correction_id`),
  ADD KEY `idx_correction_student` (`student_id`),
  ADD KEY `idx_correction_session` (`session_id`),
  ADD KEY `idx_correction_status` (`status`),
  ADD KEY `correction_teacher_fk` (`teacher_id`);

--
-- Indexes for table `attendance_rules`
--
ALTER TABLE `attendance_rules`
  ADD PRIMARY KEY (`rule_id`);

--
-- Indexes for table `attendance_sessions`
--
ALTER TABLE `attendance_sessions`
  ADD PRIMARY KEY (`session_id`),
  ADD UNIQUE KEY `qr_code` (`qr_code`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `semester_id` (`semester_id`),
  ADD KEY `section_id` (`section_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `idx_sessions_program` (`program_id`);

--
-- Indexes for table `batches`
--
ALTER TABLE `batches`
  ADD PRIMARY KEY (`batch_id`),
  ADD UNIQUE KEY `batch_year` (`batch_year`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`department_id`),
  ADD UNIQUE KEY `department_name` (`department_name`);

--
-- Indexes for table `faculties`
--
ALTER TABLE `faculties`
  ADD PRIMARY KEY (`faculty_id`);

--
-- Indexes for table `leave_requests`
--
ALTER TABLE `leave_requests`
  ADD PRIMARY KEY (`leave_id`),
  ADD KEY `idx_leave_student` (`student_id`),
  ADD KEY `idx_leave_subject` (`subject_id`),
  ADD KEY `idx_leave_statuses` (`teacher_status`,`hod_status`,`dean_status`),
  ADD KEY `leave_teacher_fk` (`teacher_id`),
  ADD KEY `leave_hod_fk` (`hod_viewer_id`),
  ADD KEY `leave_dean_fk` (`dean_viewer_id`);

--
-- Indexes for table `login_logs`
--
ALTER TABLE `login_logs`
  ADD PRIMARY KEY (`log_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`notification_id`),
  ADD KEY `idx_notifications_lookup` (`user_type`,`user_id`,`is_read`);

--
-- Indexes for table `programs`
--
ALTER TABLE `programs`
  ADD PRIMARY KEY (`program_id`),
  ADD UNIQUE KEY `program_code` (`program_code`),
  ADD KEY `idx_program_department` (`department_id`);

--
-- Indexes for table `report_approvals`
--
ALTER TABLE `report_approvals`
  ADD PRIMARY KEY (`approval_id`),
  ADD KEY `idx_approvals_scope` (`scope_type`,`scope_id`),
  ADD KEY `idx_approvals_status` (`status`),
  ADD KEY `idx_approvals_generated_by` (`generated_by`);

--
-- Indexes for table `sections`
--
ALTER TABLE `sections`
  ADD PRIMARY KEY (`section_id`),
  ADD UNIQUE KEY `section_name` (`section_name`);

--
-- Indexes for table `semesters`
--
ALTER TABLE `semesters`
  ADD PRIMARY KEY (`semester_id`),
  ADD UNIQUE KEY `semester_name` (`semester_name`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`student_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `roll_number` (`roll_number`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `semester_id` (`semester_id`),
  ADD KEY `section_id` (`section_id`),
  ADD KEY `idx_students_program` (`program_id`);

--
-- Indexes for table `student_devices`
--
ALTER TABLE `student_devices`
  ADD PRIMARY KEY (`device_id`),
  ADD UNIQUE KEY `unique_student_device` (`student_id`,`device_identifier`),
  ADD KEY `idx_device_code` (`device_code`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`subject_id`),
  ADD UNIQUE KEY `subject_code` (`subject_code`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `semester_id` (`semester_id`),
  ADD KEY `idx_subjects_program` (`program_id`);

--
-- Indexes for table `teachers`
--
ALTER TABLE `teachers`
  ADD PRIMARY KEY (`teacher_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `department_id` (`department_id`);

--
-- Indexes for table `timetable`
--
ALTER TABLE `timetable`
  ADD PRIMARY KEY (`timetable_id`),
  ADD KEY `idx_tt_dept_sem_sec` (`department_id`,`semester_id`,`section_id`),
  ADD KEY `idx_tt_teacher` (`teacher_id`),
  ADD KEY `idx_tt_subject` (`subject_id`),
  ADD KEY `idx_timetable_program` (`program_id`);

--
-- Indexes for table `viewer_accounts`
--
ALTER TABLE `viewer_accounts`
  ADD PRIMARY KEY (`viewer_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `academic_calendar`
--
ALTER TABLE `academic_calendar`
  MODIFY `event_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `active_sessions`
--
ALTER TABLE `active_sessions`
  MODIFY `session_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `ai_chat_logs`
--
ALTER TABLE `ai_chat_logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ai_forecasts`
--
ALTER TABLE `ai_forecasts`
  MODIFY `forecast_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ai_fraud_flags`
--
ALTER TABLE `ai_fraud_flags`
  MODIFY `flag_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ai_recommendations`
--
ALTER TABLE `ai_recommendations`
  MODIFY `recommendation_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ai_risk_scores`
--
ALTER TABLE `ai_risk_scores`
  MODIFY `score_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ai_smart_reports`
--
ALTER TABLE `ai_smart_reports`
  MODIFY `report_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `api_clients`
--
ALTER TABLE `api_clients`
  MODIFY `client_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `attendance_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `attendance_corrections`
--
ALTER TABLE `attendance_corrections`
  MODIFY `correction_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attendance_correction_requests`
--
ALTER TABLE `attendance_correction_requests`
  MODIFY `correction_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attendance_rules`
--
ALTER TABLE `attendance_rules`
  MODIFY `rule_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `attendance_sessions`
--
ALTER TABLE `attendance_sessions`
  MODIFY `session_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `batches`
--
ALTER TABLE `batches`
  MODIFY `batch_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `department_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=175;

--
-- AUTO_INCREMENT for table `faculties`
--
ALTER TABLE `faculties`
  MODIFY `faculty_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=49;

--
-- AUTO_INCREMENT for table `leave_requests`
--
ALTER TABLE `leave_requests`
  MODIFY `leave_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `login_logs`
--
ALTER TABLE `login_logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=124;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `notification_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `programs`
--
ALTER TABLE `programs`
  MODIFY `program_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `report_approvals`
--
ALTER TABLE `report_approvals`
  MODIFY `approval_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sections`
--
ALTER TABLE `sections`
  MODIFY `section_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `semesters`
--
ALTER TABLE `semesters`
  MODIFY `semester_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `student_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

--
-- AUTO_INCREMENT for table `student_devices`
--
ALTER TABLE `student_devices`
  MODIFY `device_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=41;

--
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `subject_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `teachers`
--
ALTER TABLE `teachers`
  MODIFY `teacher_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `timetable`
--
ALTER TABLE `timetable`
  MODIFY `timetable_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `viewer_accounts`
--
ALTER TABLE `viewer_accounts`
  MODIFY `viewer_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `active_sessions`
--
ALTER TABLE `active_sessions`
  ADD CONSTRAINT `active_sessions_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `active_sessions_ibfk_2` FOREIGN KEY (`device_id`) REFERENCES `student_devices` (`device_id`) ON DELETE CASCADE;

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_ibfk_2` FOREIGN KEY (`session_id`) REFERENCES `attendance_sessions` (`session_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_ibfk_3` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`teacher_id`) ON DELETE CASCADE;

--
-- Constraints for table `attendance_correction_requests`
--
ALTER TABLE `attendance_correction_requests`
  ADD CONSTRAINT `correction_session_fk` FOREIGN KEY (`session_id`) REFERENCES `attendance_sessions` (`session_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `correction_student_fk` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `correction_teacher_fk` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`teacher_id`) ON DELETE SET NULL;

--
-- Constraints for table `attendance_sessions`
--
ALTER TABLE `attendance_sessions`
  ADD CONSTRAINT `attendance_sessions_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`teacher_id`),
  ADD CONSTRAINT `attendance_sessions_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`),
  ADD CONSTRAINT `attendance_sessions_ibfk_3` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`semester_id`),
  ADD CONSTRAINT `attendance_sessions_ibfk_4` FOREIGN KEY (`section_id`) REFERENCES `sections` (`section_id`),
  ADD CONSTRAINT `attendance_sessions_ibfk_5` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`batch_id`),
  ADD CONSTRAINT `sessions_program_fk` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`) ON DELETE SET NULL;

--
-- Constraints for table `leave_requests`
--
ALTER TABLE `leave_requests`
  ADD CONSTRAINT `leave_dean_fk` FOREIGN KEY (`dean_viewer_id`) REFERENCES `viewer_accounts` (`viewer_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `leave_hod_fk` FOREIGN KEY (`hod_viewer_id`) REFERENCES `viewer_accounts` (`viewer_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `leave_student_fk` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `leave_subject_fk` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `leave_teacher_fk` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`teacher_id`) ON DELETE SET NULL;

--
-- Constraints for table `programs`
--
ALTER TABLE `programs`
  ADD CONSTRAINT `programs_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`) ON DELETE CASCADE;

--
-- Constraints for table `report_approvals`
--
ALTER TABLE `report_approvals`
  ADD CONSTRAINT `approvals_generated_by_fk` FOREIGN KEY (`generated_by`) REFERENCES `viewer_accounts` (`viewer_id`) ON DELETE CASCADE;

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `students_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`),
  ADD CONSTRAINT `students_ibfk_2` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`batch_id`),
  ADD CONSTRAINT `students_ibfk_3` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`semester_id`),
  ADD CONSTRAINT `students_ibfk_4` FOREIGN KEY (`section_id`) REFERENCES `sections` (`section_id`),
  ADD CONSTRAINT `students_program_fk` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`) ON DELETE SET NULL;

--
-- Constraints for table `student_devices`
--
ALTER TABLE `student_devices`
  ADD CONSTRAINT `student_devices_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE;

--
-- Constraints for table `subjects`
--
ALTER TABLE `subjects`
  ADD CONSTRAINT `subjects_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`),
  ADD CONSTRAINT `subjects_ibfk_2` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`semester_id`),
  ADD CONSTRAINT `subjects_program_fk` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`) ON DELETE SET NULL;

--
-- Constraints for table `teachers`
--
ALTER TABLE `teachers`
  ADD CONSTRAINT `teachers_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`);

--
-- Constraints for table `timetable`
--
ALTER TABLE `timetable`
  ADD CONSTRAINT `timetable_program_fk` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
