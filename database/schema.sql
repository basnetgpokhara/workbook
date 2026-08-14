-- ============================================================
-- Teacher Workbook & Worksheet Management System
-- Database Schema + Seed Data
-- MySQL / InnoDB / utf8mb4
-- ============================================================

CREATE DATABASE IF NOT EXISTS `workbook_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `workbook_db`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `password_resets`;
DROP TABLE IF EXISTS `login_logs`;
DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `worksheet_files`;
DROP TABLE IF EXISTS `worksheets`;
DROP TABLE IF EXISTS `workbooks`;
DROP TABLE IF EXISTS `teacher_timetable`;
DROP TABLE IF EXISTS `teacher_assignments`;
DROP TABLE IF EXISTS `subjects`;
DROP TABLE IF EXISTS `sections`;
DROP TABLE IF EXISTS `classes`;
DROP TABLE IF EXISTS `academic_years`;
DROP TABLE IF EXISTS `teachers`;
DROP TABLE IF EXISTS `departments`;
DROP TABLE IF EXISTS `admins`;
DROP TABLE IF EXISTS `permissions`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `roles`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Roles -----------------------------------------------------
CREATE TABLE `roles` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL,
    `slug` VARCHAR(50) NOT NULL UNIQUE,
    `description` VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Permissions (role -> permission slug) --------------------
CREATE TABLE `permissions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `role_id` INT NOT NULL,
    `permission` VARCHAR(100) NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_role_permission` (`role_id`, `permission`),
    FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Users (authentication + role) ----------------------------
CREATE TABLE `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `phone` VARCHAR(30) DEFAULT NULL,
    `password` VARCHAR(255) NOT NULL,
    `role_id` INT NOT NULL,
    `photo` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Departments ----------------------------------------------
CREATE TABLE `departments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Teachers (profile linked to users) -----------------------
CREATE TABLE `teachers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL UNIQUE,
    `department_id` INT DEFAULT NULL,
    `qualification` VARCHAR(150) DEFAULT NULL,
    `designation` VARCHAR(100) DEFAULT NULL,
    `join_date` DATE DEFAULT NULL,
    `signature` VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Admins ----------------------------------------------------
CREATE TABLE `admins` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL UNIQUE,
    `designation` VARCHAR(100) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Academic Years -------------------------------------------
CREATE TABLE `academic_years` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(30) NOT NULL UNIQUE,
    `start_date` DATE DEFAULT NULL,
    `end_date` DATE DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 0,
    `status` ENUM('active','archived') NOT NULL DEFAULT 'active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Classes --------------------------------------------------
CREATE TABLE `classes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL UNIQUE,
    `order_no` INT NOT NULL DEFAULT 0,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. Sections --------------------------------------------------
CREATE TABLE `sections` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL UNIQUE,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. Subjects -------------------------------------------------
CREATE TABLE `subjects` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `code` VARCHAR(20) DEFAULT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11. Teacher Assignments (teacher -> class/section/subject) --
CREATE TABLE `teacher_assignments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `teacher_id` INT NOT NULL,
    `academic_year_id` INT NOT NULL,
    `class_id` INT NOT NULL,
    `section_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_assignment` (`teacher_id`,`academic_year_id`,`class_id`,`section_id`,`subject_id`),
    FOREIGN KEY (`teacher_id`) REFERENCES `teachers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11b. Teacher Timetable (fixed weekly schedule, Mon-Fri x periods) --
CREATE TABLE `teacher_timetable` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `teacher_id` INT NOT NULL,
    `academic_year_id` INT NOT NULL,
    `day` TINYINT NOT NULL,               -- 1 = Monday .. 5 = Friday
    `period_no` INT NOT NULL,             -- 1 .. periods_per_day
    `class_id` INT NULL,
    `section_id` INT NULL,
    `subject_id` INT NULL,
    `activity` VARCHAR(40) NULL DEFAULT NULL,  -- NULL = class slot; e.g. 'dept_meeting' = non-class slot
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

-- 12. Workbooks (daily lesson plans) --------------------------
CREATE TABLE `workbooks` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `teacher_id` INT NOT NULL,
    `academic_year_id` INT NOT NULL,
    `class_id` INT NOT NULL,
    `section_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `period` VARCHAR(20) DEFAULT NULL,
    `lesson_date` DATE NOT NULL,
    `chapter` VARCHAR(150) DEFAULT NULL,
    `topic` VARCHAR(200) DEFAULT NULL,
    `lesson_title` VARCHAR(200) NOT NULL,
    `study_material` TEXT,
    `learning_objectives` TEXT,
    `teaching_method` TEXT,
    `teaching_activity` TEXT,
    `student_activity` TEXT,
    `assessment` TEXT,
    `homework` TEXT,
    `remarks` TEXT,
    `next_lesson_plan` TEXT,
    `status` ENUM('draft','submitted','approved','rejected') NOT NULL DEFAULT 'draft',
    `admin_remark` TEXT,
    `reviewed_by` INT DEFAULT NULL,
    `reviewed_at` DATETIME DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_workbook_date` (`lesson_date`),
    KEY `idx_workbook_teacher` (`teacher_id`),
    KEY `idx_workbook_status` (`status`),
    FOREIGN KEY (`teacher_id`) REFERENCES `teachers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`),
    FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`),
    FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`),
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`),
    FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 13. Worksheets ----------------------------------------------
CREATE TABLE `worksheets` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `teacher_id` INT NOT NULL,
    `academic_year_id` INT NOT NULL,
    `class_id` INT NOT NULL,
    `section_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `worksheet_title` VARCHAR(200) NOT NULL,
    `category` ENUM('practice','homework','revision','class_test','unit_test','project','assignment','activity_sheet') DEFAULT 'practice',
    `chapter` VARCHAR(150) DEFAULT NULL,
    `topic` VARCHAR(200) DEFAULT NULL,
    `description` TEXT,
    `instructions` TEXT,
    `difficulty` ENUM('easy','medium','hard') DEFAULT 'medium',
    `marks` INT DEFAULT NULL,
    `duration` VARCHAR(30) DEFAULT NULL,
    `file_path` VARCHAR(255) DEFAULT NULL,
    `answer_key` VARCHAR(255) DEFAULT NULL,
    `publish_date` DATE DEFAULT NULL,
    `period_no` INT DEFAULT NULL,
    `expiry_date` DATE DEFAULT NULL,
    `status` ENUM('draft','submitted','published','rejected','archived') NOT NULL DEFAULT 'draft',
    `admin_remark` TEXT,
    `reviewed_by` INT DEFAULT NULL,
    `reviewed_at` DATETIME DEFAULT NULL,
    `downloads_count` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_ws_teacher` (`teacher_id`),
    KEY `idx_ws_status` (`status`),
    UNIQUE KEY `uk_ws_day_period` (`teacher_id`,`publish_date`,`period_no`),
    FOREIGN KEY (`teacher_id`) REFERENCES `teachers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`),
    FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`),
    FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`),
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`),
    FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 14. Worksheet Files (multiple attachments) ------------------
CREATE TABLE `worksheet_files` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `worksheet_id` INT NOT NULL,
    `file_name` VARCHAR(255) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `file_size` VARCHAR(50) DEFAULT NULL,
    `mime_type` VARCHAR(100) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`worksheet_id`) REFERENCES `worksheets`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 15. Notifications -------------------------------------------
CREATE TABLE `notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `type` VARCHAR(50) DEFAULT 'general',
    `title` VARCHAR(200) NOT NULL,
    `message` TEXT,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_notif_user` (`user_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 16. Activity Logs -------------------------------------------
CREATE TABLE `activity_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT DEFAULT NULL,
    `role` VARCHAR(50) DEFAULT NULL,
    `action` VARCHAR(100) NOT NULL,
    `module` VARCHAR(100) DEFAULT NULL,
    `description` TEXT,
    `ip_address` VARCHAR(50) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_log_user` (`user_id`),
    KEY `idx_log_module` (`module`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 17. Login Logs ----------------------------------------------
CREATE TABLE `login_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT DEFAULT NULL,
    `email` VARCHAR(150) DEFAULT NULL,
    `ip_address` VARCHAR(50) DEFAULT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('success','failed') NOT NULL,
    `login_time` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 18. Password Resets -----------------------------------------
CREATE TABLE `password_resets` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(150) NOT NULL,
    `token` VARCHAR(64) NOT NULL UNIQUE,
    `expires_at` DATETIME NOT NULL,
    `used` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_reset_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 19. Settings (key/value) ------------------------------------
CREATE TABLE `settings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `setting_key` VARCHAR(100) NOT NULL UNIQUE,
    `setting_value` TEXT,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- SEED DATA
-- ============================================================

-- Roles
INSERT INTO `roles` (`id`,`name`,`slug`,`description`) VALUES
(1,'Super Admin','super_admin','Full system control'),
(2,'Admin','admin','School administration'),
(3,'Teacher','teacher','Teaching staff');

-- Permissions
INSERT INTO `permissions` (`role_id`,`permission`) VALUES
(1,'dashboard'),(1,'manage_teachers'),(1,'manage_admins'),(1,'manage_users'),
(1,'manage_classes'),(1,'manage_sections'),(1,'manage_subjects'),(1,'manage_departments'),
(1,'manage_academic_years'),(1,'manage_assignments'),(1,'manage_workbooks'),(1,'manage_worksheets'),
(1,'manage_settings'),(1,'manage_backup'),(1,'view_reports'),(1,'view_logs'),(1,'manage_roles'),
(2,'dashboard'),(2,'manage_teachers'),(2,'manage_classes'),(2,'manage_sections'),
(2,'manage_subjects'),(2,'manage_departments'),(2,'manage_academic_years'),
(2,'manage_assignments'),(2,'manage_workbooks'),(2,'manage_worksheets'),
(2,'view_reports'),(2,'view_logs'),
(3,'dashboard'),(3,'create_workbook'),(3,'edit_own_workbook'),(3,'create_worksheet'),
(3,'edit_own_worksheet'),(3,'view_own_reports');

-- Users (passwords hashed with PHP password_hash)
-- superadmin@school.edu / Admin@123
-- admin@school.edu      / Admin@123
-- teacher@school.edu    / Teacher@123
INSERT INTO `users` (`id`,`name`,`email`,`phone`,`password`,`role_id`,`status`) VALUES
(1,'Super Administrator','superadmin@school.edu','9800000001','$2y$10$J2g3FxwahYCRohpVh/Ge7OQWNuUq8pESspw8KExvXNoT3YdxDGpm6',1,'active'),
(2,'School Admin','admin@school.edu','9800000002','$2y$10$J2g3FxwahYCRohpVh/Ge7OQWNuUq8pESspw8KExvXNoT3YdxDGpm6',2,'active'),
(3,'Ramesh Shrestha','teacher@school.edu','9800000003','$2y$10$uBBiqPmYG25tuIR3V1fS5OGHSERYMNALT7pVN4eZEl6kr13mT/zuW',3,'active');

-- Departments
INSERT INTO `departments` (`id`,`name`) VALUES
(1,'Academic'),
(2,'Science'),
(3,'Mathematics');

-- Teachers
INSERT INTO `teachers` (`id`,`user_id`,`department_id`,`qualification`,`designation`,`join_date`) VALUES
(1,3,1,'B.Ed. (Mathematics)','Class Teacher','2023-04-10');

-- Admins
INSERT INTO `admins` (`id`,`user_id`,`designation`) VALUES
(1,2,'Vice Principal');

-- Academic Years
INSERT INTO `academic_years` (`id`,`name`,`start_date`,`end_date`,`is_active`,`status`) VALUES
(1,'2025-2026','2025-04-14','2026-04-13',0,'archived'),
(2,'2026-2027','2026-04-14','2027-04-13',1,'active');

-- Classes (Nursery -> Grade 12)
INSERT INTO `classes` (`id`,`name`,`order_no`) VALUES
(1,'Nursery',1),(2,'LKG',2),(3,'UKG',3),(4,'Grade 1',4),(5,'Grade 2',5),
(6,'Grade 3',6),(7,'Grade 4',7),(8,'Grade 5',8),(9,'Grade 6',9),
(10,'Grade 7',10),(11,'Grade 8',11),(12,'Grade 9',12),(13,'Grade 10',13),
(14,'Grade 11',14),(15,'Grade 12',15);

-- Sections
INSERT INTO `sections` (`id`,`name`) VALUES (1,'A'),(2,'B'),(3,'C');

-- Subjects
INSERT INTO `subjects` (`id`,`name`,`code`) VALUES
(1,'English','ENG'),(2,'Mathematics','MATH'),(3,'Science','SCI'),
(4,'Social Studies','SOC'),(5,'Computer Science','CMP'),(6,'Nepali','NEP'),
(7,'General Knowledge','GK'),(8,'Moral Education','MOR');

-- Teacher Assignments (Ramesh Shrestha teaches Grade 5, 6 and 7)
INSERT INTO `teacher_assignments`
(`id`,`teacher_id`,`academic_year_id`,`class_id`,`section_id`,`subject_id`,`status`) VALUES
(1,1,2,8,1,2,'active'),   -- Grade 5 A - Mathematics
(2,1,2,8,1,1,'active'),   -- Grade 5 A - English
(3,1,2,9,2,2,'active'),   -- Grade 6 B - Mathematics
(4,1,2,10,1,5,'active');  -- Grade 7 A - Computer Science

-- Teacher Timetable seed (Ramesh Shrestha, active year 2026-2027)
INSERT INTO `teacher_timetable`
(`id`,`teacher_id`,`academic_year_id`,`day`,`period_no`,`class_id`,`section_id`,`subject_id`,`status`) VALUES
(1,1,2,1,3,8,1,2,'active'),   -- Mon  P3 : Grade 5 A - Mathematics
(2,1,2,2,2,9,2,2,'active'),   -- Tue  P2 : Grade 6 B - Mathematics
(3,1,2,5,1,10,1,5,'active');  -- Fri  P1 : Grade 7 A - Computer Science

-- Sample Workbook (approved, submitted by teacher)
INSERT INTO `workbooks`
(`id`,`teacher_id`,`academic_year_id`,`class_id`,`section_id`,`subject_id`,`period`,
 `lesson_date`,`chapter`,`topic`,`lesson_title`,`study_material`,`learning_objectives`,
 `teaching_method`,`teaching_activity`,`student_activity`,`assessment`,`homework`,`remarks`,
 `status`,`admin_remark`,`reviewed_by`,`reviewed_at`) VALUES
(1,1,2,8,1,2,'Period 3','2026-08-03','Chapter 1: Integers','Addition and Subtraction of Integers',
 'Adding Integers','Whiteboard, number line, textbook page 1-5',
 'Students will be able to add two integers using the number line.',
 'Demonstration and guided practice','Teacher demonstrates integer addition on the number line.',
 'Students solve 10 problems individually.',
 'Oral quiz + worksheet submission','Exercise 1.1 Q1-Q5','Keep practicing with number line.',
 'approved','Excellent lesson plan. Keep it up.',2,'2026-08-02 10:00:00');

-- Sample Worksheet (published)
INSERT INTO `worksheets`
(`id`,`teacher_id`,`academic_year_id`,`class_id`,`section_id`,`subject_id`,`worksheet_title`,
 `category`,`chapter`,`topic`,`description`,`instructions`,`difficulty`,`marks`,`duration`,
 `publish_date`,`expiry_date`,`status`,`admin_remark`,`reviewed_by`,`reviewed_at`,`downloads_count`) VALUES
(1,1,2,8,1,2,'Integer Addition Practice','practice','Chapter 1: Integers',
 'Adding Integers','Practice sheet for integer addition.',
 'Solve all 20 questions. Show your working.', 'easy', 20, '30 minutes',
 '2026-08-03','2026-09-03','published','Good practice sheet.',2,'2026-08-02 11:00:00',3);

-- Settings
INSERT INTO `settings` (`setting_key`,`setting_value`) VALUES
('school_name','Green Valley School'),
('school_address','Kathmandu, Nepal'),
('school_phone','01-4455667'),
('school_email','info@greenvalley.edu'),
('school_logo',''),
('school_favicon',''),
('session_timeout','3600'),
('max_upload_size','10'),
('periods_per_day','8'),
('principal_name',''),
('principal_signature','');

-- Notifications sample
INSERT INTO `notifications` (`user_id`,`type`,`title`,`message`) VALUES
(3,'workbook_approved','Workbook Approved','Your lesson plan for Adding Integers has been approved.'),
(3,'worksheet_published','Worksheet Published','Your worksheet "Integer Addition Practice" has been published.');
