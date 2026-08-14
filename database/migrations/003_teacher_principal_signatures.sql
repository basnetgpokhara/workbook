-- ============================================================
-- Migration 003: Teacher & Principal signatures
-- Additive — safe to run on an existing database (does not drop data).
-- Adds a signature image column to teachers and school-level
-- principal settings so signatures print on each lesson plan.
-- ============================================================

USE `workbook_db`;

ALTER TABLE `teachers`
    ADD COLUMN `signature` VARCHAR(255) DEFAULT NULL AFTER `join_date`;

INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('principal_name', ''),
('principal_signature', '')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);
