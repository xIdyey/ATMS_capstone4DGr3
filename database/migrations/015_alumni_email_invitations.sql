-- ==========================================
-- Migration 015: Alumni Email Invitations
-- Purpose: Track bulk email invitations sent to alumni
-- Created: March 22, 2026
-- ==========================================

USE atms_db;

-- ==========================================
-- TABLE: alumni_email_invitations
-- Purpose: Track email invitations sent to prospective alumni
-- ==========================================
CREATE TABLE IF NOT EXISTS alumni_email_invitations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL COMMENT 'Email address of the invitee',
    invitation_token VARCHAR(64) NOT NULL UNIQUE COMMENT 'Unique invitation token for registration link',
    status ENUM('pending', 'registered', 'expired') DEFAULT 'pending' COMMENT 'Status of the invitation',
    sent_at TIMESTAMP NULL COMMENT 'When the invitation email was sent',
    expires_at TIMESTAMP NULL COMMENT 'When the invitation expires',
    registered_at TIMESTAMP NULL COMMENT 'When the invitee registered',
    registered_user_id BIGINT UNSIGNED NULL COMMENT 'User ID after successful registration',
    created_by BIGINT UNSIGNED NOT NULL COMMENT 'Admin who created the invitation',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'When the invitation was created',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (registered_user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_email (email),
    INDEX idx_token (invitation_token),
    INDEX idx_status (status),
    INDEX idx_expires_at (expires_at),
    INDEX idx_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- Update settings table
-- ==========================================
INSERT INTO settings (`key`, `value`, type, description) VALUES
('invitation_expiry_days', '14', 'integer', 'Number of days before email invitation expires'),
('migration_015_email_invitations', 'completed', 'string', 'Alumni email invitation feature migration')
ON DUPLICATE KEY UPDATE `value` = 'completed', updated_at = CURRENT_TIMESTAMP;

-- ==========================================
-- END OF MIGRATION 015
-- ==========================================
