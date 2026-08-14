-- ============================================================
-- Migration 004: Allow non-class timetable slots (activities)
-- Additive — safe to run on an existing database (does not drop data).
-- Adds teacher_timetable.activity and makes class/section/subject
-- nullable so a slot can be a Department Meeting (no class/subject).
-- Existing class rows keep their class/section/subject values.
-- ============================================================

USE `workbook_db`;

ALTER TABLE `teacher_timetable`
  ADD COLUMN `activity` VARCHAR(40) NULL DEFAULT NULL AFTER `subject_id`,
  MODIFY `class_id` INT NULL,
  MODIFY `section_id` INT NULL,
  MODIFY `subject_id` INT NULL;