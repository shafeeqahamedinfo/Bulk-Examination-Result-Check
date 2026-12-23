-- AU ResultHub Database Schema
-- Database: au_resulthub_db
-- Engine: MySQL / MariaDB (InnoDB, utf8mb4)

CREATE DATABASE IF NOT EXISTS `au_resulthub_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `au_resulthub_db`;

SET FOREIGN_KEY_CHECKS = 0;

-- --------------------------------------------------------
-- 1. users
-- --------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'operator', 'viewer') NOT NULL DEFAULT 'admin',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 2. batches
-- --------------------------------------------------------
DROP TABLE IF EXISTS `batches`;
CREATE TABLE `batches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_name` VARCHAR(200) NOT NULL,
  `faculty` VARCHAR(60) NOT NULL,
  `department` VARCHAR(150) NULL DEFAULT NULL,
  `semester` VARCHAR(50) NULL DEFAULT NULL,
  `exam_session` VARCHAR(100) NULL DEFAULT NULL,
  `created_by` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_batches_name` (`batch_name`),
  KEY `idx_batches_faculty` (`faculty`),
  KEY `idx_batches_created_at` (`created_at`),
  CONSTRAINT `fk_batches_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 3. students
-- --------------------------------------------------------
DROP TABLE IF EXISTS `students`;
CREATE TABLE `students` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `register_number` VARCHAR(40) NOT NULL,
  `student_name` VARCHAR(180) NULL DEFAULT NULL,
  `faculty` VARCHAR(60) NOT NULL,
  `degree_programme` VARCHAR(150) NULL DEFAULT NULL,
  `department` VARCHAR(150) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_students_reg_faculty` (`register_number`, `faculty`),
  KEY `idx_students_reg` (`register_number`),
  KEY `idx_students_faculty` (`faculty`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 4. results
-- --------------------------------------------------------
DROP TABLE IF EXISTS `results`;
CREATE TABLE `results` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `batch_id` INT UNSIGNED NOT NULL,
  `total_marks` DECIMAL(8,2) NULL DEFAULT NULL,
  `maximum_marks` DECIMAL(8,2) NULL DEFAULT NULL,
  `result_status` ENUM(
    'RESULT AVAILABLE',
    'FEE BLOCKED',
    'RESULT WITHHELD',
    'RESULT NOT PUBLISHED',
    'INVALID REGISTER NUMBER',
    'TECHNICAL ERROR',
    'MANUAL VERIFICATION REQUIRED'
  ) NOT NULL DEFAULT 'TECHNICAL ERROR',
  `overall_outcome` ENUM('PASS', 'FAIL', 'ARREAR', 'NA') NOT NULL DEFAULT 'NA',
  `overall_grade` VARCHAR(20) NULL DEFAULT NULL,
  `cgpa` DECIMAL(5,3) NULL DEFAULT NULL,
  `gpa` DECIMAL(5,3) NULL DEFAULT NULL,
  `arrear_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `fee_status` ENUM(
    'No Fee Due',
    'Fee Due',
    'Fee Partially Paid',
    'Fee Payment Pending',
    'Fee Information Unavailable'
  ) NULL DEFAULT 'Fee Information Unavailable',
  `examination_fee` DECIMAL(10,2) NULL DEFAULT NULL,
  `tuition_fee` DECIMAL(10,2) NULL DEFAULT NULL,
  `hostel_fee` DECIMAL(10,2) NULL DEFAULT NULL,
  `other_fee` DECIMAL(10,2) NULL DEFAULT NULL,
  `total_fee_due` DECIMAL(10,2) NULL DEFAULT NULL,
  `fee_last_checked_at` DATETIME NULL DEFAULT NULL,
  `semester` VARCHAR(50) NULL DEFAULT NULL,
  `exam_session` VARCHAR(100) NULL DEFAULT NULL,
  `previous_semester_details` TEXT NULL DEFAULT NULL,
  `status_message` VARCHAR(255) NULL DEFAULT NULL,
  `source_reference` VARCHAR(255) NULL DEFAULT NULL,
  `retrieved_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_results_student_batch` (`student_id`, `batch_id`),
  KEY `idx_results_batch` (`batch_id`),
  KEY `idx_results_status` (`result_status`),
  KEY `idx_results_fee_status` (`fee_status`),
  KEY `idx_results_outcome` (`overall_outcome`),
  KEY `idx_results_retrieved_at` (`retrieved_at`),
  CONSTRAINT `fk_results_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_results_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 5. subjects
-- --------------------------------------------------------
DROP TABLE IF EXISTS `subjects`;
CREATE TABLE `subjects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `result_id` INT UNSIGNED NOT NULL,
  `semester` VARCHAR(30) NULL DEFAULT NULL,
  `subject_code` VARCHAR(40) NOT NULL,
  `subject_name` VARCHAR(220) NULL DEFAULT NULL,
  `credit_hours` VARCHAR(20) NULL DEFAULT NULL,
  `grade_point` VARCHAR(20) NULL DEFAULT NULL,
  `credits` VARCHAR(20) NULL DEFAULT NULL,
  `internal_marks` DECIMAL(6,2) NULL DEFAULT NULL,
  `external_marks` DECIMAL(6,2) NULL DEFAULT NULL,
  `total_marks` DECIMAL(6,2) NULL DEFAULT NULL,
  `grade` VARCHAR(30) NULL DEFAULT NULL,
  `subject_status` VARCHAR(40) NOT NULL DEFAULT 'Unknown',
  `exam_year` VARCHAR(30) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_subjects_result` (`result_id`),
  KEY `idx_subjects_semester` (`semester`),
  KEY `idx_subjects_code` (`subject_code`),
  KEY `idx_subjects_status` (`subject_status`),
  KEY `idx_subjects_year` (`exam_year`),
  CONSTRAINT `fk_subjects_result` FOREIGN KEY (`result_id`) REFERENCES `results` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 6. fetch_jobs
-- --------------------------------------------------------
DROP TABLE IF EXISTS `fetch_jobs`;
CREATE TABLE `fetch_jobs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` INT UNSIGNED NOT NULL,
  `total_requests` INT UNSIGNED NOT NULL DEFAULT 0,
  `completed_requests` INT UNSIGNED NOT NULL DEFAULT 0,
  `successful_requests` INT UNSIGNED NOT NULL DEFAULT 0,
  `restricted_requests` INT UNSIGNED NOT NULL DEFAULT 0,
  `failed_requests` INT UNSIGNED NOT NULL DEFAULT 0,
  `job_status` ENUM('queued', 'running', 'paused', 'completed', 'cancelled', 'failed') NOT NULL DEFAULT 'queued',
  `rate_limit_ms` INT UNSIGNED NOT NULL DEFAULT 1000,
  `register_queue_json` LONGTEXT NULL DEFAULT NULL,
  `started_at` DATETIME NULL DEFAULT NULL,
  `completed_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fetch_jobs_batch` (`batch_id`),
  KEY `idx_fetch_jobs_status` (`job_status`),
  CONSTRAINT `fk_fetch_jobs_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 7. fetch_logs
-- --------------------------------------------------------
DROP TABLE IF EXISTS `fetch_logs`;
CREATE TABLE `fetch_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` INT UNSIGNED NOT NULL,
  `register_number` VARCHAR(40) NOT NULL,
  `response_status` VARCHAR(60) NOT NULL,
  `error_message` TEXT NULL DEFAULT NULL,
  `http_code` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fetch_logs_batch` (`batch_id`),
  KEY `idx_fetch_logs_reg` (`register_number`),
  KEY `idx_fetch_logs_status` (`response_status`),
  CONSTRAINT `fk_fetch_logs_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 8. audit_logs (Security & Privacy Compliance)
-- --------------------------------------------------------
DROP TABLE IF EXISTS `audit_logs`;
CREATE TABLE `audit_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(50) NULL DEFAULT NULL,
  `entity_id` INT UNSIGNED NULL DEFAULT NULL,
  `details` TEXT NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 9. app_settings
-- --------------------------------------------------------
DROP TABLE IF EXISTS `app_settings`;
CREATE TABLE `app_settings` (
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- Default settings
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES
('official_portal_url', 'https://annamalaiuniversity.ac.in/aucoe/rs_view.php'),
('integration_mode', 'official_portal'),
('rate_limit_ms', '200'),
('request_timeout_sec', '20'),
('max_retries', '2'),
('batch_chunk_size', '10'),
('retention_days', '365');

-- Default admin user (password: Admin@12345 - change immediately after first login)
INSERT INTO `users` (`name`, `email`, `password`, `role`) VALUES
('System Administrator', 'admin@auresulthub.local', '$2y$10$GM7gSWaPr.dhVXCt/DJd0OnNvB5r/.Muprnyh7eQ1n7tx7fv2Ba8.', 'admin');
