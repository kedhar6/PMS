<?php
/**
 * Application Management Functions
 * 
 * This file contains functions for managing applications and their status history.
 */

/**
 * Create an internship record when an application is selected
 * 
 * @param mysqli $conn Database connection
 * @param int $application_id The ID of the application
 * @param int $student_id The ID of the student
 * @return bool True on success, false on failure
 */
function createInternshipFromApplication($conn, $application_id, $student_id) {
    // Get application details
    $sql = "SELECT o.*, a.student_id, a.id as application_id
            FROM applications a
            JOIN opportunities o ON a.opportunity_id = o.id
            WHERE a.id = ? AND a.student_id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $application_id, $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        error_log("Application not found for internship creation: $application_id");
        return false;
    }
    
    $app = $result->fetch_assoc();
    
    // Check if internship already exists for this application
    $check_sql = "SELECT id FROM internships WHERE application_id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("i", $application_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        // Internship already exists for this application
        return true;
    }
    
    // Create internship record
    $sql = "INSERT INTO internships (
                student_id, 
                application_id,
                company_name, 
                position, 
                start_date, 
                end_date, 
                status, 
                created_at, 
                updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, 'ongoing', NOW(), NOW())";
    
    $stmt = $conn->prepare($sql);
    
    // Set default end date if not provided (3 months from now)
    $end_date = !empty($app['end_date']) ? $app['end_date'] : date('Y-m-d', strtotime('+3 months'));
    
    $stmt->bind_param(
        "iisssss",
        $student_id,
        $application_id,
        $app['company_name'],
        $app['position'],
        $app['start_date'],
        $end_date
    );
    
    if (!$stmt->execute()) {
        error_log("Failed to create internship record: " . $stmt->error);
        return false;
    }
    
    return true;
}

/**
 * Update application status with history tracking
 * 
 * @param int $application_id The ID of the application
 * @param string $new_status The new status to set
 * @param int|null $user_id The ID of the user making the change (null for system)
 * @param string|null $notes Additional notes about the status change
 * @return bool True on success, false on failure
 */
function updateApplicationStatus($conn, $application_id, $new_status, $user_id = null, $notes = null) {
    // Validate status
    $valid_statuses = ['applied', 'shortlisted', 'interview', 'selected', 'rejected', 'withdrawn'];
    if (!in_array($new_status, $valid_statuses)) {
        error_log("Invalid application status: $new_status");
        return false;
    }
    
    // Get current application status
    $stmt = $conn->prepare("SELECT status, student_id FROM applications WHERE id = ?");
    $stmt->bind_param("i", $application_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        error_log("Application not found: $application_id");
        return false;
    }
    
    $app = $result->fetch_assoc();
    $current_status = $app['status'];
    $student_id = $app['student_id'];
    
    // If status hasn't changed, just update notes if provided
    if ($current_status === $new_status) {
        if ($notes !== null) {
            $stmt = $conn->prepare("UPDATE applications SET notes = ?, updated_at = NOW(), updated_by = ? WHERE id = ?");
            $stmt->bind_param("sii", $notes, $user_id, $application_id);
            return $stmt->execute();
        }
        return true; // No changes needed
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Set the user ID for the trigger
        if ($user_id !== null) {
            $conn->query("SET @current_user_id = $user_id");
        } else {
            $conn->query("SET @current_user_id = NULL");
        }
        
        // Update application status
        $stmt = $conn->prepare("UPDATE applications SET status = ?, updated_at = NOW(), updated_by = ? WHERE id = ?");
        $stmt->bind_param("sii", $new_status, $user_id, $application_id);
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to update application status: " . $stmt->error);
        }
        
        // Add to status history with the provided notes or default message
        $default_notes = "Status changed from $current_status to $new_status";
        $log_notes = $notes ?? $default_notes;
        
        $stmt = $conn->prepare("INSERT INTO application_status_history (application_id, status, changed_by, notes) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isis", $application_id, $new_status, $user_id, $log_notes);
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to log status change: " . $stmt->error);
        }
        
        // Create notification for the student
        $notification_title = "Application Status Updated";
        $notification_message = "Your application #$application_id status has been updated to: " . ucfirst($new_status);
        
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, 'info')");
        $stmt->bind_param("iss", $student_id, $notification_title, $notification_message);
        
        if (!$stmt->execute()) {
            error_log("Failed to create notification: " . $stmt->error);
            // Don't fail the whole operation if notification fails
        }
        
        // If the application was just selected, create an internship record
        if ($new_status === 'selected') {
            if (!createInternshipFromApplication($conn, $application_id, $student_id)) {
                error_log("Failed to create internship record for application #$application_id");
                // Don't fail the whole operation if internship creation fails
            }
        }
        
        $conn->commit();
        return true;
        
    } catch (Exception $e) {
        $conn->rollback();
        error_log($e->getMessage());
        return false;
    }
}

/**
 * Get application status history
 * 
 * @param int $application_id The ID of the application
 * @return array Array of status history records
 */
function getApplicationStatusHistory($conn, $application_id) {
    $stmt = $conn->prepare(
        "SELECT h.*, u.username as changed_by_name, u.role as changed_by_role
         FROM application_status_history h
         LEFT JOIN users u ON h.changed_by = u.id
         WHERE h.application_id = ?
         ORDER BY h.created_at DESC"
    );
    
    $stmt->bind_param("i", $application_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $history = [];
    while ($row = $result->fetch_assoc()) {
        $history[] = $row;
    }
    
    return $history;
}

/**
 * Check if a user has permission to update an application
 * 
 * @param array $user The user data array (from session)
 * @param array $application The application data array
 * @return bool True if user has permission, false otherwise
 */
function canUpdateApplication($user, $application) {
    // Admins can update any application
    if ($user['role'] === 'admin') {
        return true;
    }
    
    // Teachers can update applications for opportunities they posted
    if ($user['role'] === 'teacher' && isset($application['posted_by']) && $user['id'] == $application['posted_by']) {
        return true;
    }
    
    // Students can update their own applications (e.g., withdraw)
    if ($user['role'] === 'student' && $user['id'] == $application['student_id']) {
        return true;
    }
    
    return false;
}

/**
 * Format status badge HTML
 * 
 * @param string $status The status to format
 * @return string HTML for the status badge
 */
function formatStatusBadge($status) {
    $status_classes = [
        'applied' => 'bg-primary',
        'shortlisted' => 'bg-info',
        'interview' => 'bg-warning',
        'selected' => 'bg-success',
        'rejected' => 'bg-danger',
        'withdrawn' => 'bg-secondary'
    ];
    
    $class = $status_classes[strtolower($status)] ?? 'bg-secondary';
    $display_text = ucfirst($status);
    
    return "<span class=\"badge $class\">$display_text</span>";
}
