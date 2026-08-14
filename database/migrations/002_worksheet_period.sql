-- ============================================================
-- Migration 002: Worksheet period
-- Adds period_no to worksheets so a lesson (workbook) / worksheet
-- can be tied to a specific period of a day, enabling the
-- "only one worksheet per day + period" rule.
-- ============================================================

USE `workbook_db`;

ALTER TABLE `worksheets`
    ADD COLUMN `period_no` INT NULL AFTER `publish_date`,
    ADD UNIQUE KEY `uk_ws_day_period` (`teacher_id`,`publish_date`,`period_no`);