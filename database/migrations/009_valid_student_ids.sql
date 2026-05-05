-- ==========================================
-- Migration 009: Valid Student IDs
-- Purpose: Pre-approved student IDs for secure registration
-- Created: December 11, 2025
-- ==========================================

USE atms_db;

-- ==========================================
-- TABLE: valid_student_ids
-- Purpose: Control which student IDs can register in the system
-- ==========================================
CREATE TABLE IF NOT EXISTS valid_student_ids (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id VARCHAR(50) NOT NULL UNIQUE COMMENT 'Valid BPC Student ID',
    is_used BOOLEAN DEFAULT FALSE COMMENT 'Has this ID been used for registration?',
    used_by_user_id BIGINT UNSIGNED NULL COMMENT 'Which user registered with this ID',
    used_at TIMESTAMP NULL COMMENT 'When was it used for registration',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'When admin added this ID',
    FOREIGN KEY (used_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_student_id (student_id),
    INDEX idx_is_used (is_used),
    INDEX idx_used_by_user_id (used_by_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- Insert sample valid student IDs for testing
-- ==========================================
INSERT INTO valid_student_ids (student_id) VALUES
('MA22014473'),
('MA22014358'),
('MA22014357'),
('MA22014575'),
('MA00000001'),
('MA00000002'),
('MA00000003'),
('MA00000004'),
('MA00000005'),
('MA00000006');

-- ==========================================
-- Update settings table
-- ==========================================
INSERT INTO settings (`key`, `value`, type, description) VALUES
('registration_require_valid_student_id', '1', 'boolean', 'Require student ID validation during registration'),
('migration_009_valid_student_ids', 'completed', 'string', 'Valid student IDs security feature migration')
ON DUPLICATE KEY UPDATE `value` = 'completed', updated_at = CURRENT_TIMESTAMP;

-- ==========================================
-- END OF MIGRATION 009
-- ==========================================
