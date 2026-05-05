-- ==========================================
-- Migration 015b: Remove name columns from alumni_email_invitations
-- Purpose: Remove first_name and last_name columns as they are not needed
-- Created: March 22, 2026
-- ==========================================

USE atms_db;

-- ==========================================
-- Drop name columns if they exist
-- ==========================================
SET @dbname = 'atms_db';
SET @tablename = 'alumni_email_invitations';
SET @columnname1 = 'first_name';
SET @columnname2 = 'last_name';

-- Drop first_name column if exists
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname1)
  ) > 0,
  CONCAT('ALTER TABLE ', @tablename, ' DROP COLUMN ', @columnname1, ';'),
  'SELECT 1;'
));

PREPARE alterIfExists FROM @preparedStatement;
EXECUTE alterIfExists;
DEALLOCATE PREPARE alterIfExists;

-- Drop last_name column if exists
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname2)
  ) > 0,
  CONCAT('ALTER TABLE ', @tablename, ' DROP COLUMN ', @columnname2, ';'),
  'SELECT 1;'
));

PREPARE alterIfExists FROM @preparedStatement;
EXECUTE alterIfExists;
DEALLOCATE PREPARE alterIfExists;

-- ==========================================
-- Update settings table
-- ==========================================
INSERT INTO settings (`key`, `value`, type, description) VALUES
('migration_015b_remove_invitation_names', 'completed', 'string', 'Removed first_name and last_name from email invitations')
ON DUPLICATE KEY UPDATE `value` = 'completed', updated_at = CURRENT_TIMESTAMP;

-- ==========================================
-- END OF MIGRATION 015b
-- ==========================================
