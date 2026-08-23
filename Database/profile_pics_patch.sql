-- profile_pics_patch.sql
-- Run this AFTER hierarchy_roles_patch.sql. Safe to re-run.
--
-- Students already have `profile_pic` (added in update_patch.sql). This adds
-- the same column to teachers so both accounts can show a photo.

ALTER TABLE `teachers`
  ADD COLUMN IF NOT EXISTS `profile_pic` VARCHAR(255) DEFAULT NULL AFTER `phone`;
