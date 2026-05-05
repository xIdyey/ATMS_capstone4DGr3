-- ============================================================================
-- Migration: Add section column to valid_student_ids table
-- Date: 2026-03-24
-- Description: Adds section column to store student section information
-- ============================================================================

-- Add section column after course
ALTER TABLE `valid_student_ids` 
ADD COLUMN `section` VARCHAR(50) NULL DEFAULT NULL COMMENT 'Student section' AFTER `course`;

-- Add index for searching
ALTER TABLE `valid_student_ids` 
ADD INDEX `idx_section` (`section`);

-- Display success message
SELECT 'Section column added successfully to valid_student_ids table!' AS message;
