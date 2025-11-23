-- Add application status history table
CREATE TABLE IF NOT EXISTS `application_status_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `application_id` int(11) NOT NULL,
  `status` enum('applied','shortlisted','interview','selected','rejected','withdrawn') NOT NULL,
  `notes` text DEFAULT NULL,
  `changed_by` int(11) DEFAULT NULL COMMENT 'User ID who made the change (null for system)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `application_id` (`application_id`),
  KEY `status` (`status`),
  KEY `changed_by` (`changed_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add notes column to applications table
ALTER TABLE `applications` 
ADD COLUMN `notes` TEXT NULL AFTER `cover_letter`,
MODIFY COLUMN `status` ENUM('applied', 'shortlisted', 'interview', 'selected', 'rejected', 'withdrawn') NOT NULL DEFAULT 'applied';

-- Create trigger to log initial application status
DELIMITER //
CREATE TRIGGER after_application_insert
AFTER INSERT ON applications
FOR EACH ROW
BEGIN
    INSERT INTO application_status_history (application_id, status, changed_by, notes)
    VALUES (NEW.id, NEW.status, NEW.student_id, 'Application submitted');
END //
DELIMITER ;

-- Create trigger to log status changes
DELIMITER //
CREATE TRIGGER after_application_update
AFTER UPDATE ON applications
FOR EACH ROW
BEGIN
    IF OLD.status != NEW.status THEN
        INSERT INTO application_status_history (application_id, status, changed_by, notes)
        VALUES (NEW.id, NEW.status, 
               CASE 
                   WHEN @current_user_id IS NOT NULL THEN @current_user_id 
                   WHEN NEW.updated_by IS NOT NULL THEN NEW.updated_by 
                   ELSE NULL 
               END,
               CONCAT('Status changed from ', OLD.status, ' to ', NEW.status));
    END IF;
    
    -- If notes were updated but status didn't change, log it
    IF OLD.notes != NEW.notes AND (OLD.status = NEW.status) THEN
        INSERT INTO application_status_history (application_id, status, changed_by, notes)
        VALUES (NEW.id, NEW.status, 
               CASE 
                   WHEN @current_user_id IS NOT NULL THEN @current_user_id 
                   WHEN NEW.updated_by IS NOT NULL THEN NEW.updated_by 
                   ELSE NULL 
               END,
               'Notes updated');
    END IF;
END //
DELIMITER ;

-- Add updated_by column to applications table
ALTER TABLE `applications` 
ADD COLUMN `updated_by` INT NULL AFTER `updated_at`,
ADD CONSTRAINT `fk_applications_updated_by` 
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

-- Migrate existing application statuses to history
INSERT INTO application_status_history (application_id, status, changed_by, notes, created_at)
SELECT id, status, student_id, 'Initial application status', applied_at
FROM applications;
