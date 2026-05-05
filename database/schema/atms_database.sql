-- ==========================================
-- Alumni Tracking Management System (ATMS)
-- Database Schema - COMPLETE
-- Version: 2.8.0
-- Created: November 2025
-- Last Updated: March 24, 2026
-- 
-- This schema includes all consolidated migrations:
-- - Initial database structure
-- - Valid student IDs for secure registration
-- - Graduation proof field for alumni profiles
-- - Section and monthly income fields
-- - Online status tracking (user_sessions)
-- - Employment history management
-- - Message attachments support (Migration 006)
-- - Alumni blogs feature (Migration 007)
-- - Event cancellation reason tracking (Migration 008)
-- - Email verification tokens (Migration 009)
-- - Extended employment fields (Migration 010)
-- - Course job match tracking (Migration 011)
-- - Password reset tokens with expiration (Migration 012)
-- - Permanent last activity tracking (Migration 013)
-- - Privacy update: IP addresses removed from tracking (February 2026)
-- - Suspension reason tracking (Migration 014 - March 2026)
-- - Alumni email invitations (Migration 015 - March 2026)
-- - Section column for valid_student_ids (Migration 016 - March 24, 2026)
-- ==========================================

-- Create Database
CREATE DATABASE IF NOT EXISTS atms_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE atms_db;


-- ==========================================
-- TABLE: users
-- Purpose: Authentication and user roles
-- ==========================================
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'alumni', 'student', 'visitor') NOT NULL DEFAULT 'visitor',
    status ENUM('active', 'inactive', 'pending', 'suspended') NOT NULL DEFAULT 'pending',
    suspension_reason TEXT NULL DEFAULT NULL COMMENT 'Reason for account suspension',
    suspended_by BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Admin user ID who suspended this account',
    suspended_at DATETIME NULL DEFAULT NULL COMMENT 'Timestamp when account was suspended',
    email_verified_at TIMESTAMP NULL,
    last_login TIMESTAMP NULL,
    last_activity TIMESTAMP NULL COMMENT 'Permanent last activity timestamp for online status',
    remember_token VARCHAR(100) NULL,
    verification_token VARCHAR(100) NULL COMMENT 'Email verification token',
    verification_token_expires TIMESTAMP NULL COMMENT 'Token expiration time',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_status (status),
    INDEX idx_suspended_by (suspended_by),
    INDEX idx_last_login (last_login),
    INDEX idx_last_activity (last_activity),
    INDEX idx_verification_token (verification_token),
    CONSTRAINT fk_suspended_by_user FOREIGN KEY (suspended_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: valid_student_ids
-- Purpose: Pre-approved student IDs for secure registration
-- ==========================================
CREATE TABLE valid_student_ids (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id VARCHAR(50) NOT NULL UNIQUE COMMENT 'Valid BPC Student ID',
    first_name VARCHAR(100) NULL DEFAULT NULL COMMENT 'Student first name',
    last_name VARCHAR(100) NULL DEFAULT NULL COMMENT 'Student last name',
    course VARCHAR(255) NULL DEFAULT NULL COMMENT 'Course/Program name',
    section VARCHAR(50) NULL DEFAULT NULL COMMENT 'Student section',
    year_graduated YEAR NULL DEFAULT NULL COMMENT 'Year of graduation',
    birthdate DATE NULL DEFAULT NULL COMMENT 'Date of birth',
    is_used BOOLEAN DEFAULT FALSE COMMENT 'Has this ID been used for registration?',
    used_by_user_id BIGINT UNSIGNED NULL COMMENT 'Which user registered with this ID',
    used_at TIMESTAMP NULL COMMENT 'When was it used for registration',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'When admin added this ID',
    FOREIGN KEY (used_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_student_id (student_id),
    INDEX idx_is_used (is_used),
    INDEX idx_used_by_user_id (used_by_user_id),
    INDEX idx_last_name (last_name),
    INDEX idx_section (section),
    INDEX idx_year_graduated (year_graduated)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ==========================================
-- TABLE: courses
-- Purpose: Academic programs/courses
-- ==========================================
CREATE TABLE courses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    code VARCHAR(50) NOT NULL UNIQUE,
    department VARCHAR(255) NOT NULL,
    degree_level ENUM('Associate', 'Bachelor', 'Master', 'Doctorate', 'Certificate') NOT NULL,
    description TEXT NULL,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_code (code),
    INDEX idx_department (department)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: alumni_profiles
-- Purpose: Alumni personal and educational information
-- ==========================================
CREATE TABLE alumni_profiles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    student_id VARCHAR(50) NOT NULL UNIQUE,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) NULL,
    gender ENUM('Male', 'Female', 'Other', 'Prefer not to say') NULL,
    date_of_birth DATE NULL,
    batch_year YEAR NOT NULL,
    section VARCHAR(50) NULL,
    graduation_date DATE NULL,
    course_id BIGINT UNSIGNED NOT NULL,
    current_position VARCHAR(255) NULL,
    monthly_income DECIMAL(10,2) NULL,
    current_company VARCHAR(255) NULL,
    phone VARCHAR(20) NULL,
    alternate_phone VARCHAR(20) NULL,
    address TEXT NULL,
    city VARCHAR(100) NULL,
    state VARCHAR(100) NULL,
    country VARCHAR(100) NULL DEFAULT 'Philippines',
    postal_code VARCHAR(20) NULL,
    photo VARCHAR(255) NULL,
    graduation_proof VARCHAR(255) NULL,
    bio TEXT NULL,
    linkedin_url VARCHAR(255) NULL,
    facebook_url VARCHAR(255) NULL,
    twitter_url VARCHAR(255) NULL,
    website_url VARCHAR(255) NULL,
    achievements TEXT NULL,
    skills TEXT NULL,
    is_employed BOOLEAN DEFAULT FALSE,
    date_employed DATE NULL COMMENT 'Date when employment started',
    employer_name VARCHAR(255) NULL COMMENT 'Name of the employer/supervisor',
    company_address TEXT NULL COMMENT 'Complete address of the company',
    work_classification VARCHAR(255) NULL COMMENT 'Type of employment classification',
    work_classification_other VARCHAR(255) NULL COMMENT 'Other classification if not in predefined list',
    course_job_match TINYINT(1) NULL DEFAULT NULL COMMENT 'Does job match course? 1=Yes, 0=No, NULL=N/A',
    is_verified BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id),
    INDEX idx_batch_year (batch_year),
    INDEX idx_section (section),
    INDEX idx_course_id (course_id),
    INDEX idx_user_id (user_id),
    INDEX idx_student_id (student_id),
    INDEX idx_city (city),
    INDEX idx_country (country),
    FULLTEXT idx_fulltext_name (first_name, last_name),
    FULLTEXT idx_fulltext_company (current_company)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: employment_history
-- Purpose: Alumni career tracking
-- ==========================================
CREATE TABLE employment_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alumni_id BIGINT UNSIGNED NOT NULL,
    company_name VARCHAR(255) NOT NULL,
    company_address TEXT NULL,
    position VARCHAR(255) NOT NULL,
    employer_name VARCHAR(255) NULL,
    employment_type ENUM('Full-time', 'Part-time', 'Contract', 'Freelance', 'Internship') NOT NULL,
    location VARCHAR(255) NULL,
    work_classification VARCHAR(255) NULL,
    work_classification_other VARCHAR(255) NULL,
    monthly_income DECIMAL(10,2) NULL,
    course_job_match TINYINT(1) NULL,
    start_date DATE NOT NULL,
    end_date DATE NULL,
    is_current BOOLEAN DEFAULT FALSE,
    description TEXT NULL,
    achievements TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (alumni_id) REFERENCES alumni_profiles(id) ON DELETE CASCADE,
    INDEX idx_alumni_id (alumni_id),
    INDEX idx_company_name (company_name),
    INDEX idx_is_current (is_current)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: events
-- Purpose: Event management
-- ==========================================
CREATE TABLE events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    event_date DATE NOT NULL,
    event_time TIME NULL,
    end_date DATE NULL,
    end_time TIME NULL,
    location VARCHAR(255) NULL,
    venue VARCHAR(255) NULL,
    event_type ENUM('Conference', 'Workshop', 'Seminar', 'Reunion', 'Networking', 'Social', 'Other') NOT NULL,
    capacity INT NULL,
    registration_deadline DATE NULL,
    image VARCHAR(255) NULL,
    is_public BOOLEAN DEFAULT TRUE,
    is_featured BOOLEAN DEFAULT FALSE,
    created_by BIGINT UNSIGNED NOT NULL,
    status ENUM('upcoming', 'ongoing', 'completed', 'cancelled') DEFAULT 'upcoming',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_event_date (event_date),
    INDEX idx_status (status),
    INDEX idx_is_public (is_public),
    INDEX idx_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: event_registrations
-- Purpose: Event RSVP tracking
-- ==========================================
CREATE TABLE event_registrations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    status ENUM('registered', 'attended', 'cancelled', 'no-show') DEFAULT 'registered',
    registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    attended_at TIMESTAMP NULL,
    cancellation_reason TEXT NULL COMMENT 'Reason for cancellation if status is cancelled',
    cancelled_at TIMESTAMP NULL COMMENT 'Timestamp when registration was cancelled',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_registration (event_id, user_id),
    INDEX idx_event_id (event_id),
    INDEX idx_user_id (user_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: announcements
-- Purpose: System announcements
-- ==========================================
CREATE TABLE announcements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    content TEXT NOT NULL,
    category ENUM('General', 'Academic', 'Event', 'Maintenance') DEFAULT 'General',
    priority ENUM('low', 'normal', 'high', 'urgent') DEFAULT 'normal',
    target_audience ENUM('all', 'alumni', 'students', 'specific') DEFAULT 'all',
    is_pinned BOOLEAN DEFAULT FALSE,
    created_by BIGINT UNSIGNED NOT NULL,
    published_at TIMESTAMP NULL,
    expires_at TIMESTAMP NULL,
    status ENUM('draft', 'published', 'expired') DEFAULT 'draft',
    views INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_category (category),
    INDEX idx_status (status),
    INDEX idx_published_at (published_at),
    INDEX idx_is_pinned (is_pinned)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: messages
-- Purpose: Internal messaging system
-- ==========================================
CREATE TABLE messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sender_id BIGINT UNSIGNED NOT NULL,
    receiver_id BIGINT UNSIGNED NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    attachment_path VARCHAR(500) NULL,
    is_read BOOLEAN DEFAULT FALSE,
    read_at TIMESTAMP NULL,
    deleted_by_sender BOOLEAN DEFAULT FALSE,
    deleted_by_receiver BOOLEAN DEFAULT FALSE,
    parent_message_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (parent_message_id) REFERENCES messages(id) ON DELETE SET NULL,
    INDEX idx_sender_id (sender_id),
    INDEX idx_receiver_id (receiver_id),
    INDEX idx_is_read (is_read),
    INDEX idx_deleted_sender (deleted_by_sender),
    INDEX idx_deleted_receiver (deleted_by_receiver),
    INDEX idx_created_at (created_at),
    INDEX idx_subject (subject(100)),
    INDEX idx_created_sender (sender_id, created_at),
    INDEX idx_created_receiver (receiver_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: message_attachments
-- Purpose: Multiple file attachments per message
-- ==========================================
CREATE TABLE message_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_id BIGINT UNSIGNED NOT NULL,
    filename VARCHAR(255) NOT NULL COMMENT 'Stored filename with unique hash',
    original_filename VARCHAR(255) NOT NULL COMMENT 'Original user filename',
    file_path VARCHAR(500) NOT NULL COMMENT 'Relative path from project root',
    file_size INT UNSIGNED NOT NULL COMMENT 'Size in bytes',
    mime_type VARCHAR(100) NOT NULL,
    file_type ENUM('image', 'document', 'other') NOT NULL DEFAULT 'other',
    uploaded_by BIGINT UNSIGNED NOT NULL COMMENT 'User who uploaded this attachment',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_message_id (message_id),
    INDEX idx_file_type (file_type),
    INDEX idx_uploaded_by (uploaded_by),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: activity_logs
-- Purpose: System activity tracking
-- Note: IP addresses are not stored for privacy compliance
-- ==========================================
CREATE TABLE activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    description TEXT NULL,
    model_type VARCHAR(100) NULL,
    model_id BIGINT UNSIGNED NULL,
    ip_address VARCHAR(45) NULL DEFAULT '' COMMENT 'Not tracked for privacy',
    user_agent TEXT NULL DEFAULT '' COMMENT 'Not tracked for privacy',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_action (action),
    INDEX idx_created_at (created_at),
    INDEX idx_model (model_type, model_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: documents
-- Purpose: File uploads (resumes, certificates, etc.)
-- ==========================================
CREATE TABLE documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    type ENUM('resume', 'certificate', 'transcript', 'id', 'photo', 'other') NOT NULL,
    title VARCHAR(255) NOT NULL,
    filename VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_size INT NOT NULL COMMENT 'Size in bytes',
    mime_type VARCHAR(100) NOT NULL,
    is_public BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: settings
-- Purpose: System configuration
-- ==========================================
CREATE TABLE settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `key` VARCHAR(100) NOT NULL UNIQUE,
    `value` TEXT NULL,
    type ENUM('string', 'integer', 'boolean', 'json') DEFAULT 'string',
    description TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_key (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: password_resets
-- Purpose: Password reset tokens with expiration
-- ==========================================
CREATE TABLE password_resets (
    id INT(11) NOT NULL AUTO_INCREMENT,
    email VARCHAR(255) NOT NULL,
    token VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL COMMENT 'Token expiration time',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_email (email),
    INDEX idx_token (token),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: galleries
-- Purpose: Photo galleries for events
-- ==========================================
CREATE TABLE galleries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id BIGINT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    image_path VARCHAR(500) NOT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_event_id (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: user_sessions
-- Purpose: Online status tracking (temporary sessions)
-- Note: IP addresses are not stored for privacy compliance
-- ==========================================
CREATE TABLE user_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    session_id VARCHAR(128) NOT NULL,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ip_address VARCHAR(45) NULL DEFAULT '' COMMENT 'Not tracked for privacy',
    user_agent TEXT NULL DEFAULT '' COMMENT 'Not tracked for privacy',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_session (user_id, session_id),
    INDEX idx_user_id (user_id),
    INDEX idx_last_activity (last_activity),
    INDEX idx_session_id (session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: alumni_blogs
-- Purpose: Main blog posts table for alumni experiences and stories
-- ==========================================
CREATE TABLE alumni_blogs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    author_id BIGINT UNSIGNED NOT NULL COMMENT 'References alumni_profiles.id',
    user_id BIGINT UNSIGNED NOT NULL COMMENT 'References users.id for quick access',
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL UNIQUE COMMENT 'URL-friendly version of title',
    content TEXT NOT NULL,
    excerpt VARCHAR(500) NULL COMMENT 'Short summary for listing pages',
    featured_image VARCHAR(500) NULL COMMENT 'Main image for the blog post',
    category ENUM('Experience', 'Motivation', 'Career Tips', 'Life Updates', 'Achievement', 'Other') NOT NULL DEFAULT 'Experience',
    status ENUM('draft', 'published', 'archived') NOT NULL DEFAULT 'draft',
    is_public BOOLEAN DEFAULT TRUE COMMENT 'If false, only alumni can view',
    is_featured BOOLEAN DEFAULT FALSE COMMENT 'Featured on homepage',
    view_count INT UNSIGNED DEFAULT 0,
    like_count INT UNSIGNED DEFAULT 0,
    comment_count INT UNSIGNED DEFAULT 0,
    published_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (author_id) REFERENCES alumni_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_author_id (author_id),
    INDEX idx_user_id (user_id),
    INDEX idx_slug (slug),
    INDEX idx_status (status),
    INDEX idx_category (category),
    INDEX idx_is_public (is_public),
    INDEX idx_is_featured (is_featured),
    INDEX idx_published_at (published_at),
    INDEX idx_created_at (created_at),
    FULLTEXT idx_fulltext_search (title, content, excerpt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: blog_media
-- Purpose: Multiple media attachments (images/videos) for blog posts
-- ==========================================
CREATE TABLE blog_media (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    blog_id BIGINT UNSIGNED NOT NULL,
    media_type ENUM('image', 'video') NOT NULL,
    filename VARCHAR(255) NOT NULL COMMENT 'Stored filename with unique hash',
    original_filename VARCHAR(255) NOT NULL COMMENT 'Original user filename',
    file_path VARCHAR(500) NOT NULL COMMENT 'Relative path from uploads',
    file_size INT UNSIGNED NOT NULL COMMENT 'Size in bytes',
    mime_type VARCHAR(100) NOT NULL,
    display_order INT UNSIGNED DEFAULT 0 COMMENT 'Order to display media',
    caption TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (blog_id) REFERENCES alumni_blogs(id) ON DELETE CASCADE,
    INDEX idx_blog_id (blog_id),
    INDEX idx_media_type (media_type),
    INDEX idx_display_order (display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: blog_comments
-- Purpose: User comments and engagement on blog posts
-- ==========================================
CREATE TABLE blog_comments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    blog_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    parent_comment_id BIGINT UNSIGNED NULL COMMENT 'For nested replies',
    comment TEXT NOT NULL,
    status ENUM('pending', 'approved', 'rejected', 'deleted') NOT NULL DEFAULT 'approved',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (blog_id) REFERENCES alumni_blogs(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (parent_comment_id) REFERENCES blog_comments(id) ON DELETE CASCADE,
    INDEX idx_blog_id (blog_id),
    INDEX idx_user_id (user_id),
    INDEX idx_parent_comment_id (parent_comment_id),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: blog_likes
-- Purpose: Track which users liked which blog posts
-- ==========================================
CREATE TABLE blog_likes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    blog_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (blog_id) REFERENCES alumni_blogs(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_like (blog_id, user_id),
    INDEX idx_blog_id (blog_id),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- TABLE: alumni_email_invitations
-- Purpose: Track bulk email invitations sent to alumni
-- Migration 015 - March 22, 2026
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
-- INSERT SAMPLE DATA
-- ==========================================

-- Insert default system settings
INSERT INTO settings (`key`, `value`, type, description) VALUES
('site_name', 'Alumni Tracking Management System', 'string', 'Name of the institution'),
('site_email', 'admin@atms.edu', 'string', 'Contact email'),
('site_phone', '+1234567890', 'string', 'Contact phone'),
('max_upload_size', '5242880', 'integer', 'Max file upload size in bytes (5MB)'),
('items_per_page', '20', 'integer', 'Number of items per page in listings'),
('enable_registration', '1', 'boolean', 'Allow new user registration'),
('require_email_verification', '1', 'boolean', 'Require email verification'),
('session_timeout', '7200', 'integer', 'Session timeout in seconds (2 hours)'),
('online_timeout_minutes', '5', 'integer', 'Minutes before user is considered offline'),
('enable_online_status', '1', 'boolean', 'Enable online/offline status tracking'),
('message_poll_interval', '30', 'integer', 'Seconds between message notification checks'),
('blog_enabled', '1', 'boolean', 'Enable alumni blog feature'),
('blog_max_image_size', '5242880', 'integer', 'Max image upload size in bytes (5MB)'),
('blog_max_video_size', '20971520', 'integer', 'Max video upload size in bytes (20MB)'),
('blog_require_approval', '0', 'boolean', 'Require admin approval for new blog posts'),
('blog_posts_per_page', '12', 'integer', 'Number of blog posts per page'),
('invitation_expiry_days', '14', 'integer', 'Number of days before email invitation expires'),
('migration_006_message_attachments', 'completed', 'string', 'Message attachments table migration'),
('migration_007_alumni_blogs', 'completed', 'string', 'Alumni blogs feature migration'),
('migration_008_event_cancellation_reason', 'completed', 'string', 'Event cancellation reason tracking migration'),
('migration_015_email_invitations', 'completed', 'string', 'Alumni email invitation feature migration');

-- Insert sample courses
INSERT INTO courses (name, code, department, degree_level, description) VALUES
('Bachelor of Science in Office Management', 'BSOM', 'Business & Management', 'Bachelor', 'Office administration, records management, and professional business support'),
('Bachelor of Science in Accounting Information System', 'BSAIS', 'Accountancy & Information Systems', 'Bachelor', 'Accounting combined with information technology and financial systems'),
('Bachelor of Technical-Vocational Teacher Education', 'BTVTEd', 'Education', 'Bachelor', 'Training for teaching technical-vocational and skills-based subjects'),
('Bachelor of Science in Information System', 'BSIS', 'Information System', 'Bachelor', 'System development, database management, and business IT solutions'),
('Associate in Computer Technology', 'ACT', 'Information System', 'Bachelor', 'System development, database management, and business IT solutions'),
('Bachelor of Science in Customs Administration', 'BSCA', 'Public Administration', 'Bachelor', 'Customs laws, import-export regulations, and border control operations');

-- Insert admin user (password: admin123)
INSERT INTO users (email, password, role, status, email_verified_at) VALUES
('bpcatmsadmin@gmail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'active', NOW());

-- ==========================================
-- VIEWS FOR REPORTING
-- ==========================================

-- View: Alumni Statistics by Batch
CREATE OR REPLACE VIEW v_alumni_by_batch AS
SELECT 
    batch_year,
    COUNT(*) as total_alumni,
    SUM(CASE WHEN is_employed = TRUE THEN 1 ELSE 0 END) as employed_count,
    ROUND(SUM(CASE WHEN is_employed = TRUE THEN 1 ELSE 0 END) * 100.0 / COUNT(*), 2) as employment_rate
FROM alumni_profiles
GROUP BY batch_year
ORDER BY batch_year DESC;

-- View: Alumni Statistics by Course
CREATE OR REPLACE VIEW v_alumni_by_course AS
SELECT 
    c.name as course_name,
    c.department,
    COUNT(ap.id) as total_alumni,
    SUM(CASE WHEN ap.is_employed = TRUE THEN 1 ELSE 0 END) as employed_count
FROM courses c
LEFT JOIN alumni_profiles ap ON c.id = ap.course_id
GROUP BY c.id, c.name, c.department
ORDER BY total_alumni DESC;

-- View: Employment Statistics
CREATE OR REPLACE VIEW v_employment_statistics AS
SELECT 
    COALESCE(eh.company_name, ap.current_company) as company,
    COUNT(DISTINCT ap.id) as alumni_count
FROM alumni_profiles ap
LEFT JOIN employment_history eh ON ap.id = eh.alumni_id AND eh.is_current = TRUE
WHERE ap.is_employed = TRUE
GROUP BY company
ORDER BY alumni_count DESC
LIMIT 20;

-- View: Recent Activity Summary
CREATE OR REPLACE VIEW v_recent_activity AS
SELECT 
    al.id,
    al.action,
    al.description,
    al.created_at,
    u.email as user_email,
    CONCAT(ap.first_name, ' ', ap.last_name) as user_name
FROM activity_logs al
LEFT JOIN users u ON al.user_id = u.id
LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
ORDER BY al.created_at DESC
LIMIT 100;

-- View: Online Users (with fallback to permanent last_activity)
CREATE OR REPLACE VIEW v_online_users AS
SELECT 
    u.id,
    u.email,
    u.role,
    ap.first_name,
    ap.last_name,
    ap.photo,
    COALESCE(us.last_activity, u.last_activity) as last_activity
FROM users u
INNER JOIN user_sessions us ON u.id = us.user_id
LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
WHERE us.last_activity >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
AND u.status = 'active'
GROUP BY u.id
ORDER BY COALESCE(us.last_activity, u.last_activity) DESC;

-- ==========================================
-- END OF SCHEMA
-- ==========================================
