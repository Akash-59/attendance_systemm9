-- workflow_patch.sql
-- Run this AFTER hierarchy_roles_patch.sql and profile_pics_patch.sql. Safe to re-run.
--
-- PHASE 3: Leave Management UI, Attendance Correction Requests, Notification Center.
-- `leave_requests` already exists (added in hierarchy_roles_patch.sql) - this patch
-- does not touch it. It adds the correction-request table and widens `notifications`
-- so HOD accounts can also receive them (leave requests need to notify a department's
-- HOD, not just students/teachers/admin).

-- ============================================
-- 1. Attendance correction requests
--    Student disputes a specific session's marked status; teacher approves/rejects.
--    Status values mirror attendance.status exactly (Present/Absent/Late - that
--    table has no 'Excused' value, so we don't invent one here either).
--    `current_status` = 'Absent' also covers "no attendance row exists yet"
--    (this system only inserts a row when a student is Present/Late, so a
--    missing row and an explicit Absent both mean the same thing to the student).
--    On approval the app layer updates the matching `attendance` row - or
--    inserts one if none exists - and sets resolved = 1. This is an app-layer
--    step, not a trigger, so the teacher's remark and the write happen in the
--    same request and stay easy to audit.
-- ============================================
CREATE TABLE IF NOT EXISTS `attendance_correction_requests` (
  `correction_id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NOT NULL,
  `session_id` INT(11) NOT NULL,
  `current_status` ENUM('Present','Absent','Late') NOT NULL,
  `requested_status` ENUM('Present','Absent','Late') NOT NULL,
  `reason` TEXT NOT NULL,
  `status` ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `teacher_id` INT(11) DEFAULT NULL,
  `teacher_remarks` TEXT DEFAULT NULL,
  `decided_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`correction_id`),
  KEY `idx_correction_student` (`student_id`),
  KEY `idx_correction_session` (`session_id`),
  KEY `idx_correction_status` (`status`),
  CONSTRAINT `correction_student_fk` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `correction_session_fk` FOREIGN KEY (`session_id`) REFERENCES `attendance_sessions` (`session_id`) ON DELETE CASCADE,
  CONSTRAINT `correction_teacher_fk` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`teacher_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ============================================
-- 2. Widen notifications so HOD accounts can receive them too
--    (leave requests notify the department's HOD once the teacher approves).
--    user_id for 'hod' rows is viewer_accounts.viewer_id, same as teacher/student
--    rows use teacher_id/student_id - the app layer knows which table to join on
--    based on user_type, exactly like the existing student/teacher/admin rows.
-- ============================================
ALTER TABLE `notifications`
  MODIFY COLUMN `user_type` ENUM('student','teacher','admin','hod') NOT NULL;

-- Helpful index for the "unread count" queries every dashboard now runs
ALTER TABLE `notifications`
  ADD KEY IF NOT EXISTS `idx_notifications_lookup` (`user_type`, `user_id`, `is_read`);
