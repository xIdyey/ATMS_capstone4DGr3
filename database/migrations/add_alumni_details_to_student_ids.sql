-- ============================================================================
-- Migration: Add alumni details to valid_student_ids table
-- Date: 2026-03-17
-- Description: Adds columns to store alumni information for pre-filling
--              registration forms (first_name, last_name, course, 
--              year_graduated, birthdate)
-- ============================================================================

-- Add first_name column
ALTER TABLE `valid_student_ids` 
ADD COLUMN `first_name` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Student first name' AFTER `student_id`;

-- Add last_name column
ALTER TABLE `valid_student_ids` 
ADD COLUMN `last_name` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Student last name' AFTER `first_name`;

-- Add course column
ALTER TABLE `valid_student_ids` 
ADD COLUMN `course` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Course/Program name' AFTER `last_name`;

-- Add year_graduated column
ALTER TABLE `valid_student_ids` 
ADD COLUMN `year_graduated` YEAR NULL DEFAULT NULL COMMENT 'Year of graduation' AFTER `course`;

-- Add birthdate column
ALTER TABLE `valid_student_ids` 
ADD COLUMN `birthdate` DATE NULL DEFAULT NULL COMMENT 'Date of birth' AFTER `year_graduated`;

-- Add index for searching
ALTER TABLE `valid_student_ids` 
ADD INDEX `idx_last_name` (`last_name`),
ADD INDEX `idx_year_graduated` (`year_graduated`);

-- Display success message
SELECT 'Alumni details columns added successfully to valid_student_ids table!' AS message;
