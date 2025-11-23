-- Migration: Add company role to users and ensure companies table exists
-- Run this on your database (backup before running)

-- 1) Add 'company' value to users.role enum safely
-- Note: Modifying ENUM in MySQL may fail if table contains values not in new enum. Adjust as needed.
ALTER TABLE `users` MODIFY `role` ENUM('student','teacher','company') NOT NULL;

-- 2) Create companies table if it does not exist
CREATE TABLE IF NOT EXISTS `companies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `company_name` varchar(255) NOT NULL,
  `industry_type` varchar(255) DEFAULT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `companies_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3) Ensure companies.logo column exists (some schemas use logo_path)
ALTER TABLE `companies` ADD COLUMN IF NOT EXISTS `logo_path` VARCHAR(255) DEFAULT NULL;

-- End of migration
