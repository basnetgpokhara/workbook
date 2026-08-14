-- ============================================================
-- Migration 001: Teacher Timetable
-- Additive — safe to run on an existing database (does not drop data).
-- Adds the teacher_timetable table and the periods_per_day setting.
-- ============================================================

USE `workbook_db`;

CREATE TABLE IF NOT EXISTS `teacher_timetable` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `teacher_id` INT NOT NULL,
    `academic_year_id` INT NOT NULL,
    `day` TINYINT NOT NULL,               -- 1 = Monday .. 5 = Friday
    `period_no` INT NOT NULL,             -- 1 .. periods_per_day
    `class_id` INT NOT NULL,
    `section_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_timetable_slot` (`teacher_id`,`academic_year_id`,`day`,`period_no`),
    KEY `idx_tt_teacher` (`teacher_id`),
    FOREIGN KEY (`teacher_id`) REFERENCES `teachers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Number of periods per day (drives the timetable grid width and workbook period options).
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('periods_per_day', '8')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);