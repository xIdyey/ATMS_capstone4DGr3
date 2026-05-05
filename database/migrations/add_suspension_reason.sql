-- ============================================================================
-- Migration: Add suspension reason fields to users table
-- Date: 2026-03-17
-- Description: Adds columns to track suspension details including reason, 
--              admin who suspended, and timestamp
-- ============================================================================

-- Check if columns already exist, if not add them
SET @dbname = DATABASE();
SET @tablename = 'users';
SET @columnexists = 0;

-- Check if suspension_reason column exists
SELECT COUNT(*) INTO @columnexists 
FROM information_schema.COLUMNS 
WHERE TABLE_SCHEMA = @dbname 
AND TABLE_NAME = @tablename 
AND COLUMN_NAME = 'suspension_reason';

-- Add suspension_reason if it doesn't exist
SET @query = IF(@columnexists = 0, 
    'ALTER TABLE `users` ADD COLUMN `suspension_reason` TEXT NULL DEFAULT NULL COMMENT "Reason for account suspension" AFTER `status`',
    'SELECT "Column suspension_reason already exists" AS message');
PREPARE stmt FROM @query;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Check if suspended_by column exists
SELECT COUNT(*) INTO @columnexists 
FROM information_schema.COLUMNS 
WHERE TABLE_SCHEMA = @dbname 
AND TABLE_NAME = @tablename 
AND COLUMN_NAME = 'suspended_by';

-- Add suspended_by if it doesn't exist
SET @query = IF(@columnexists = 0, 
    'ALTER TABLE `users` ADD COLUMN `suspended_by` INT NULL DEFAULT NULL COMMENT "Admin user ID who suspended this account" AFTER `suspension_reason`',
    'SELECT "Column suspended_by already exists" AS message');
PREPARE stmt FROM @query;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Check if suspended_at column exists
SELECT COUNT(*) INTO @columnexists 
FROM information_schema.COLUMNS 
WHERE TABLE_SCHEMA = @dbname 
AND TABLE_NAME = @tablename 
AND COLUMN_NAME = 'suspended_at';

-- Add suspended_at if it doesn't exist
SET @query = IF(@columnexists = 0, 
    'ALTER TABLE `users` ADD COLUMN `suspended_at` DATETIME NULL DEFAULT NULL COMMENT "Timestamp when account was suspended" AFTER `suspended_by`',
    'SELECT "Column suspended_at already exists" AS message');
PREPARE stmt FROM @query;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Check if index exists
SET @indexexists = 0;
SELECT COUNT(*) INTO @indexexists 
FROM information_schema.STATISTICS 
WHERE TABLE_SCHEMA = @dbname 
AND TABLE_NAME = @tablename 
AND INDEX_NAME = 'idx_suspended_by';

-- Add index if it doesn't exist
SET @query = IF(@indexexists = 0, 
    'ALTER TABLE `users` ADD INDEX `idx_suspended_by` (`suspended_by`)',
    'SELECT "Index idx_suspended_by already exists" AS message');
PREPARE stmt FROM @query;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Check if foreign key constraint exists
SET @fkexists = 0;
SELECT COUNT(*) INTO @fkexists 
FROM information_schema.TABLE_CONSTRAINTS 
WHERE TABLE_SCHEMA = @dbname 
AND TABLE_NAME = @tablename 
AND CONSTRAINT_NAME = 'fk_suspended_by_user';

-- Add foreign key constraint if it doesn't exist
SET @query = IF(@fkexists = 0, 
    'ALTER TABLE `users` ADD CONSTRAINT `fk_suspended_by_user` FOREIGN KEY (`suspended_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT "Foreign key fk_suspended_by_user already exists" AS message');
PREPARE stmt FROM @query;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Display success message
SELECT 'Suspension reason migration completed successfully!' AS message;
