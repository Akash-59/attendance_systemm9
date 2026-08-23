-- hod_dean_patch.sql
-- Run this AFTER importing attendance_system.sql and update_patch.sql.
-- Safe to re-run (uses IF NOT EXISTS everywhere).
--
-- This patch upgrades the existing `viewer_accounts` (VC / Dean / HOD) from
-- read-only accounts into fully working management accounts for Dean & HOD:
--   - HOD can now add / edit / delete teachers of their own department
--   - HOD can add / edit / delete subjects of their own department (with an
--     optional recommended book per subject)
--   - HOD can build & edit a weekly timetable for their department
--     (Saturday & Sunday are automatically off)
--   - HOD can view attendance for every subject/student in their department,
--     with the teacher's name shown
--   - Dean can add / edit / delete HOD accounts for departments inside
--     their own faculty
--   - VC keeps the original read-only, university-wide view
--
-- No changes are needed to the `viewer_accounts` table itself - role,
-- faculty_id and department_id already exist and are reused as-is.

-- ============================================
-- 1. Subjects: optional recommended book/reference per subject
-- ============================================
ALTER TABLE `subjects`
  ADD COLUMN IF NOT EXISTS `book_title` VARCHAR(150) DEFAULT NULL AFTER `semester_id`,
  ADD COLUMN IF NOT EXISTS `book_author` VARCHAR(150) DEFAULT NULL AFTER `book_title`,
  ADD COLUMN IF NOT EXISTS `book_link` VARCHAR(255) DEFAULT NULL AFTER `book_author`;

-- ============================================
-- 2. Weekly timetable, built by the HOD of each department
--    Only Monday-Friday are allowed - Saturday & Sunday are always off,
--    enforced by the app and by the enum below.
-- ============================================
CREATE TABLE IF NOT EXISTS `timetable` (
  `timetable_id` INT(11) NOT NULL AUTO_INCREMENT,
  `department_id` INT(11) NOT NULL,
  `semester_id` INT(11) NOT NULL,
  `section_id` INT(11) DEFAULT NULL,
  `subject_id` INT(11) NOT NULL,
  `teacher_id` INT(11) NOT NULL,
  `day_of_week` ENUM('Monday','Tuesday','Wednesday','Thursday','Friday') NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `room` VARCHAR(50) DEFAULT NULL,
  `created_by` INT(11) DEFAULT NULL COMMENT 'viewer_id of the HOD who created/last edited this slot',
  `created_at` TIMESTAMP NOT NULL DEFAULT current_timestamp(),
  `updated_at` TIMESTAMP NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`timetable_id`),
  KEY `idx_tt_dept_sem_sec` (`department_id`,`semester_id`,`section_id`),
  KEY `idx_tt_teacher` (`teacher_id`),
  KEY `idx_tt_subject` (`subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
