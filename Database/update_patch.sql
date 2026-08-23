-- update_patch.sql
-- Run this AFTER importing the original attendance_system.sql
-- Adds the new fields/columns needed for the updated feature set.
-- Safe to re-run (uses IF NOT EXISTS / INSERT IGNORE where possible).

-- 1. Students: father name, proof document, shift (morning/evening), passport-size profile photo
ALTER TABLE `students`
  ADD COLUMN IF NOT EXISTS `father_name` VARCHAR(100) DEFAULT NULL AFTER `full_name`,
  ADD COLUMN IF NOT EXISTS `shift` ENUM('Morning','Evening') DEFAULT 'Morning' AFTER `batch_id`,
  ADD COLUMN IF NOT EXISTS `proof_document` VARCHAR(255) DEFAULT NULL AFTER `phone`,
  ADD COLUMN IF NOT EXISTS `profile_pic` VARCHAR(255) DEFAULT NULL AFTER `proof_document`;

-- 2. Attendance sessions: shift, so a session is tied to Morning/Evening like the student batch
ALTER TABLE `attendance_sessions`
  ADD COLUMN IF NOT EXISTS `shift` ENUM('Morning','Evening') DEFAULT 'Morning' AFTER `batch_id`;

-- 3. Full department list for University of Sindh (starter list - Admin > Manage Academics
--    can add/edit/remove any department later, no code change needed for future depts).
INSERT IGNORE INTO `departments` (`department_name`) VALUES
('Computer Science'),
('Software Engineering'),
('Information Technology'),
('Telecommunication Engineering'),
('Electronics'),
('Physics'),
('Chemistry'),
('Mathematics'),
('Statistics'),
('Botany'),
('Zoology'),
('Microbiology'),
('Biotechnology'),
('Biochemistry'),
('Environmental Science'),
('Geography'),
('Geology'),
('Economics'),
('Commerce'),
('Business Administration'),
('Public Administration'),
('Mass Communication'),
('International Relations'),
('Political Science'),
('Sociology'),
('Social Work'),
('Psychology'),
('Criminology'),
('English'),
('Urdu'),
('Sindhi'),
('Arabic'),
('Persian'),
('Islamic Studies'),
('Education'),
('Library & Information Science'),
('Law'),
('Pharmacy'),
('History'),
('Philosophy'),
('Fine Arts'),
('Music');

-- Note: this is a starter list, not a scraped/verified copy of usindh.edu.pk.
-- Use Admin > Manage Academics to add, rename, or remove departments so the
-- list always matches what your admin actually needs.

-- ============================================
-- 4. Faculties (groups of departments) - for Dean-level scoped reports
-- ============================================
CREATE TABLE IF NOT EXISTS `faculties` (
  `faculty_id` int(11) NOT NULL AUTO_INCREMENT,
  `faculty_name` varchar(150) NOT NULL,
  PRIMARY KEY (`faculty_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `faculties` (`faculty_name`) VALUES
('Faculty of Natural Sciences'),
('Faculty of Social Sciences'),
('Faculty of Arts & Humanities'),
('Faculty of Commerce & Business Administration'),
('Faculty of Engineering & Technology'),
('Faculty of Law'),
('Faculty of Education'),
('Faculty of Pharmacy');

ALTER TABLE `departments`
  ADD COLUMN IF NOT EXISTS `faculty_id` INT(11) DEFAULT NULL AFTER `department_name`;

-- Not every existing department is auto-mapped to a faculty (it depends on
-- which departments already exist in YOUR database) - use Admin > Manage
-- Academics to assign each department to its faculty; Dean reports only
-- work correctly for departments that have a faculty assigned.

-- ============================================
-- 5. Viewer accounts: read-only login for VC / Dean / HOD
--    - VC:  faculty_id = NULL, department_id = NULL -> sees whole university
--    - Dean: faculty_id = <their faculty>            -> sees that faculty
--    - HOD:  department_id = <their department>      -> sees that department
-- ============================================
CREATE TABLE IF NOT EXISTS `viewer_accounts` (
  `viewer_id` int(11) NOT NULL AUTO_INCREMENT,
  `role` enum('VC','Dean','HOD') NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `username` varchar(50) NOT NULL UNIQUE,
  `password` varchar(255) NOT NULL,
  `faculty_id` int(11) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`viewer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

