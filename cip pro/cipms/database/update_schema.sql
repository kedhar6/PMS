-- Add activity_log table
CREATE TABLE IF NOT EXISTS `activity_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `action` varchar(255) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `activity_log_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add department column to opportunities table if it doesn't exist
SET @dbname = DATABASE();
SET @tablename = "opportunities";
SET @columnname = "department";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (TABLE_SCHEMA = @dbname)
      AND (TABLE_NAME = @tablename)
      AND (COLUMN_NAME = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD ", @columnname, " VARCHAR(100) DEFAULT NULL AFTER `company_name`;")
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Add status column to opportunities table if it doesn't exist
SET @columnname = "status";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (TABLE_SCHEMA = @dbname)
      AND (TABLE_NAME = @tablename)
      AND (COLUMN_NAME = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD ", @columnname, " ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' AFTER `application_deadline`;")
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Add profile_pic column to users table if it doesn't exist
SET @tablename = "users";
SET @columnname = "profile_pic";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (TABLE_SCHEMA = @dbname)
      AND (TABLE_NAME = @tablename)
      AND (COLUMN_NAME = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD ", @columnname, " VARCHAR(255) DEFAULT 'uploads/profiles/default.jpg' AFTER `role`;")
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Add is_active column to users table if it doesn't exist
SET @columnname = "is_active";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (TABLE_SCHEMA = @dbname)
      AND (TABLE_NAME = @tablename)
      AND (COLUMN_NAME = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD ", @columnname, " TINYINT(1) NOT NULL DEFAULT 1 AFTER `profile_pic`;")
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Add last_login column to users table if it doesn't exist
SET @columnname = "last_login";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (TABLE_SCHEMA = @dbname)
      AND (TABLE_NAME = @tablename)
      AND (COLUMN_NAME = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD ", @columnname, " TIMESTAMP NULL DEFAULT NULL AFTER `is_active`;")
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Add reset_token and reset_expires columns to users table if they don't exist
SET @columnname = "reset_token";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (TABLE_SCHEMA = @dbname)
      AND (TABLE_NAME = @tablename)
      AND (COLUMN_NAME = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD ", @columnname, " VARCHAR(100) DEFAULT NULL AFTER `last_login`;")
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

SET @columnname = "reset_expires";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (TABLE_SCHEMA = @dbname)
      AND (TABLE_NAME = @tablename)
      AND (COLUMN_NAME = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD ", @columnname, " DATETIME DEFAULT NULL AFTER `reset_token`;")
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Create directories if they don't exist
-- Note: This is a comment since we can't create directories via SQL
-- Make sure these directories exist with proper permissions:
-- /uploads/profiles/
-- /uploads/resumes/
-- /uploads/certificates/
-- /uploads/opportunities/

-- Insert default admin user if not exists
INSERT IGNORE INTO `users` (`id`, `username`, `email`, `password`, `role`, `is_active`) VALUES
(1, 'admin', 'admin@cipms.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 1);

-- Insert default teacher user if not exists
INSERT IGNORE INTO `users` (`id`, `username`, `email`, `password`, `role`, `is_active`) VALUES
(2, 'teacher1', 'teacher1@cipms.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'teacher', 1);

-- Insert default student user if not exists
INSERT IGNORE INTO `users` (`id`, `username`, `email`, `password`, `role`, `is_active`) VALUES
(3, 'student1', 'student1@cipms.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 1);

-- Insert default teacher profile if not exists
INSERT IGNORE INTO `teachers` (`id`, `user_id`, `first_name`, `last_name`, `department`, `designation`) VALUES
(1, 2, 'Jane', 'Smith', 'Computer Science', 'Professor');

-- Insert default student profile if not exists
INSERT IGNORE INTO `students` (`id`, `user_id`, `first_name`, `last_name`, `enrollment_no`, `department`, `semester`) VALUES
(1, 3, 'John', 'Doe', 'ENR2023001', 'Computer Science', 6);

-- Insert sample opportunities if none exist
INSERT IGNORE INTO `opportunities` (`id`, `title`, `company_name`, `department`, `description`, `requirements`, `location`, `type`, `stipend_salary`, `application_deadline`, `posted_by`, `status`) VALUES
(1, 'Web Development Intern', 'Tech Solutions Inc.', 'Computer Science', 'We are looking for a web development intern to join our team.', 'Knowledge of HTML, CSS, JavaScript, PHP, MySQL', 'Remote', 'internship', '10000', '2025-12-31', 2, 'approved'),
(2, 'Software Engineer', 'Tech Giant Corp', 'Information Technology', 'Looking for a software engineer with 1-2 years of experience.', 'B.Tech in CSE, Good programming skills', 'Bangalore', 'job', '800000', '2025-12-15', 2, 'approved');

-- Insert sample application if none exist
INSERT IGNORE INTO `applications` (`id`, `opportunity_id`, `student_id`, `cover_letter`, `status`, `applied_at`) VALUES
(1, 1, 1, 'I am very interested in this internship opportunity.', 'applied', '2025-11-03 05:39:19');
