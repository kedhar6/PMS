<?php
/**
 * Redirect to a specific URL
 */
function redirect($url) {
    header("Location: $url");
    exit();
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Check if user has a specific role
 */
function hasRole($role) {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

/**
 * Require user to be logged in
 */
function requireLogin() {
    if (!isLoggedIn()) {
        global $base_url;
        $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
        redirect($base_url . '/login.php');
    }
}

/**
 * Require specific role
 */
function requireRole($role) {
    requireLogin();
    if (!hasRole($role)) {
        $_SESSION['error'] = 'You do not have permission to access this page.';
        redirect('index.php');
    }
}

/**
 * Sanitize input data
 */
function sanitize($data) {
    global $conn;
    return htmlspecialchars(strip_tags(trim($data)));
}

/**
 * Add a notification
 */
function addNotification($user_id, $title, $message, $type = 'info') {
    global $conn;
    
    $sql = "INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("isss", $user_id, $title, $message, $type);
    return $stmt->execute();
}

/**
 * Get user's notifications
 */
function getUserNotifications($user_id, $limit = 5) {
    global $conn;
    
    $sql = "SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $user_id, $limit);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Mark notification as read
 */
function markNotificationAsRead($notification_id, $user_id) {
    global $conn;
    
    $sql = "UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $notification_id, $user_id);
    return $stmt->execute();
}

/**
 * Get unread notification count
 */
function getUnreadNotificationCount($user_id) {
    global $conn;
    
    $sql = "SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    return $result['count'];
}

/**
 * Upload file with validation
 */
function uploadFile($file, $target_dir, $allowed_types = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx']) {
    $target_file = $target_dir . basename($file["name"]);
    $uploadOk = 1;
    $fileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
    $message = '';
    
    // Check if file already exists
    if (file_exists($target_file)) {
        $file_name = pathinfo($file["name"], PATHINFO_FILENAME);
        $target_file = $target_dir . $file_name . '_' . time() . '.' . $fileType;
    }
    
    // Check file size (5MB max)
    if ($file["size"] > 5000000) {
        $message = "Sorry, your file is too large. Maximum size is 5MB.";
        $uploadOk = 0;
    }
    
    // Allow certain file formats
    if (!in_array($fileType, $allowed_types)) {
        $message = "Sorry, only " . implode(', ', $allowed_types) . " files are allowed.";
        $uploadOk = 0;
    }
    
    // Check if $uploadOk is set to 0 by an error
    if ($uploadOk == 0) {
        return ['success' => false, 'message' => $message];
    } else {
        if (move_uploaded_file($file["tmp_name"], $target_file)) {
            return ['success' => true, 'file_path' => $target_file];
        } else {
            return ['success' => false, 'message' => 'Sorry, there was an error uploading your file.'];
        }
    }
}

/**
 * Ensure companies table exists and users.role enum contains 'company'.
 * This is a safe check executed before inserting company records.
 */
function ensureCompanySchema() {
    global $conn;

    // 1) Create companies table if it doesn't exist
    $createCompanies = "CREATE TABLE IF NOT EXISTS `companies` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `user_id` int(11) NOT NULL,
      `company_name` varchar(255) NOT NULL,
      `industry_type` varchar(255) DEFAULT NULL,
      `logo` varchar(255) DEFAULT NULL,
      `logo_path` varchar(255) DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `user_id` (`user_id`),
      CONSTRAINT `companies_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

    if (!$conn->query($createCompanies)) {
        error_log('[ensureCompanySchema] Failed to create companies table: ' . $conn->error);
    } else {
        error_log('[ensureCompanySchema] companies table exists or created successfully');
    }

    // 2) Ensure 'company' is present in users.role enum without removing existing values
    $schemaQuery = "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role' LIMIT 1";
    $res = $conn->query($schemaQuery);
    if ($res && $row = $res->fetch_assoc()) {
        $colType = $row['COLUMN_TYPE'];
        preg_match_all("/'([^']+)'/", $colType, $matches);
        $existing = $matches[1] ?? [];

        if (!in_array('company', $existing)) {
            $existing[] = 'company';
            // Keep the order stable but ensure uniqueness
            $existing = array_values(array_unique($existing));
            $enumList = "'" . implode("','", $existing) . "'";
            $alterSql = "ALTER TABLE `users` MODIFY `role` ENUM($enumList) NOT NULL";
            if (!$conn->query($alterSql)) {
                error_log('[ensureCompanySchema] Failed to ALTER users.role to include company: ' . $conn->error);
            } else {
                error_log('[ensureCompanySchema] users.role enum updated to include company');
            }
        } else {
            error_log('[ensureCompanySchema] users.role already contains company');
        }
    } else {
        error_log('[ensureCompanySchema] Could not read users.role column metadata: ' . $conn->error);
    }

    return true;
}

/**
 * Ensure applications table exists and has a comprehensive status ENUM.
 * This is a safe check executed before inserting application records.
 */
function ensureApplicationsSchema() {
    global $conn;

        // Create applications table if not exists with a wide enum for statuses
        $createApplications = "CREATE TABLE IF NOT EXISTS `applications` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `opportunity_id` int(11) NOT NULL,
      `student_id` int(11) NOT NULL,
      `cover_letter` text DEFAULT NULL,
      `notes` text DEFAULT NULL,
      `status` enum('applied','pending','recommended','shortlisted','interview','accepted','selected','rejected','withdrawn') NOT NULL DEFAULT 'applied',
      `applied_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      `updated_by` int(11) DEFAULT NULL,
      PRIMARY KEY (`id`),
      KEY `student_id` (`student_id`),
      KEY `opportunity_id` (`opportunity_id`),
      KEY `status` (`status`),
      KEY `updated_by` (`updated_by`),
            CONSTRAINT `applications_fk_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
            CONSTRAINT `applications_fk_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE,
      CONSTRAINT `applications_ibfk_3` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

    if (!$conn->query($createApplications)) {
        error_log('[ensureApplicationsSchema] Failed to create applications table: ' . $conn->error);
    } else {
        error_log('[ensureApplicationsSchema] applications table exists or created successfully');
    }

    // Ensure status enum contains common values (in case table existed with limited enum)
    $desired = ['applied','pending','recommended','shortlisted','interview','accepted','selected','rejected','withdrawn'];
    $schemaQuery = "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications' AND COLUMN_NAME = 'status' LIMIT 1";
    $res = $conn->query($schemaQuery);
    if ($res && $row = $res->fetch_assoc()) {
        $colType = $row['COLUMN_TYPE'];
        preg_match_all("/'([^']+)'/", $colType, $matches);
        $existing = $matches[1] ?? [];

        $missing = array_diff($desired, $existing);
        if (!empty($missing)) {
            $new = array_unique(array_merge($existing, $desired));
            $enumList = "'" . implode("','", $new) . "'";
            $alterSql = "ALTER TABLE `applications` MODIFY `status` ENUM($enumList) NOT NULL DEFAULT 'applied'";
            if (!$conn->query($alterSql)) {
                error_log('[ensureApplicationsSchema] Failed to ALTER applications.status: ' . $conn->error);
            } else {
                error_log('[ensureApplicationsSchema] applications.status enum updated successfully');
            }
        } else {
            error_log('[ensureApplicationsSchema] applications.status already contains desired values');
        }
    } else {
        error_log('[ensureApplicationsSchema] Could not read applications.status metadata: ' . $conn->error);
    }

    return true;
}

/**
 * Format date to human readable format
 */
function formatDate($date, $format = 'd M Y') {
    $date = new DateTime($date);
    return $date->format($format);
}

/**
 * Get user data by ID
 */
function getUserById($user_id) {
    global $conn;
    
    $sql = "SELECT * FROM users WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        
        // Get role-specific data
        if ($user['role'] === 'student') {
            $sql = "SELECT * FROM students WHERE user_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $student_data = $stmt->get_result()->fetch_assoc();
            return array_merge($user, $student_data);
        } elseif ($user['role'] === 'teacher') {
            $sql = "SELECT * FROM teachers WHERE user_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $teacher_data = $stmt->get_result()->fetch_assoc();
            return array_merge($user, $teacher_data);
        } elseif ($user['role'] === 'company') {
            $sql = "SELECT * FROM companies WHERE user_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $company_data = $stmt->get_result()->fetch_assoc();
            return array_merge($user, $company_data);
        }
        
        return $user;
    }
    
    return null;
}

/**
 * Check if user has applied to an opportunity
 */
function hasApplied($student_id, $opportunity_id) {
    global $conn;
    
    $sql = "SELECT id FROM applications WHERE student_id = ? AND opportunity_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $student_id, $opportunity_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->num_rows > 0;
}

/**
 * Get opportunity details by ID
 */
function getOpportunityById($id) {
    global $conn;
    
    $sql = "SELECT o.*, u.username as posted_by_name 
            FROM opportunities o 
            LEFT JOIN users u ON o.posted_by = u.id 
            WHERE o.id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_assoc();
}

/**
 * Get all opportunities with optional filters
 */
function getOpportunities($filters = []) {
    global $conn;
    
    $where = [];
    $params = [];
    $types = '';
    
    // Add filters
    if (!empty($filters['type'])) {
        $where[] = "o.type = ?";
        $params[] = $filters['type'];
        $types .= 's';
    }

    // Only include opportunities posted by teachers or companies (verified sources)
    $where[] = "u.role IN ('teacher','company')";

    // By default only show approved opportunities unless caller explicitly requests otherwise
    if (empty($filters['status']) && empty($filters['include_unapproved'])) {
        $where[] = "o.status = 'approved'";
    }
    
    if (!empty($filters['department'])) {
        $where[] = "o.department = ?";
        $params[] = $filters['department'];
        $types .= 's';
    }
    
    if (!empty($filters['status'])) {
        $where[] = "o.status = ?";
        $params[] = $filters['status'];
        $types .= 's';
    }
    
    if (!empty($filters['search'])) {
        $search = "%{$filters['search']}%";
        $where[] = "(o.title LIKE ? OR o.company_name LIKE ? OR o.description LIKE ?)";
        $params[] = $search;
        $params[] = $search;
        $params[] = $search;
        $types .= 'sss';
    }
    
    // Build query
    $sql = "SELECT o.*, u.username as posted_by_name 
            FROM opportunities o 
            LEFT JOIN users u ON o.posted_by = u.id";
    
    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    
    $sql .= " ORDER BY o.created_at DESC";
    
    // Add limit if specified
    if (!empty($filters['limit'])) {
        $sql .= " LIMIT ?";
        $params[] = (int)$filters['limit'];
        $types .= 'i';
    }
    
    // Prepare and execute query
    $stmt = $conn->prepare($sql);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = $result->fetch_all(MYSQLI_ASSOC);

    // Debug logging to help trace issues in production/dev
    if (function_exists('error_log')) {
        error_log("[getOpportunities] SQL: " . $sql);
        error_log("[getOpportunities] Filters: " . json_encode($filters));
        error_log("[getOpportunities] Returned rows: " . count($rows));
    }

    return $rows;
}

/**
 * Get applications for an opportunity
 */
function getApplications($opportunity_id, $status = null) {
    global $conn;
    
    $sql = "SELECT a.*, s.first_name, s.last_name, s.enrollment_no, s.department, s.semester, 
                   u.email, u.username, s.resume_path
            FROM applications a
            JOIN students s ON a.student_id = s.user_id
            JOIN users u ON s.user_id = u.id
            WHERE a.opportunity_id = ?";
    
    $params = [$opportunity_id];
    $types = 'i';
    
    if ($status !== null) {
        $sql .= " AND a.status = ?";
        $params[] = $status;
        $types .= 's';
    }
    
    $sql .= " ORDER BY a.applied_at DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Get student's applications
 */
function getStudentApplications($student_id, $status = null) {
    global $conn;
    
    $sql = "SELECT a.*, o.title, o.company_name, o.type, o.status as opportunity_status,
                   o.application_deadline, o.location, o.stipend_salary
            FROM applications a
            JOIN opportunities o ON a.opportunity_id = o.id
            WHERE a.student_id = ?";
    
    $params = [$student_id];
    $types = 'i';
    
    if ($status !== null) {
        $sql .= " AND a.status = ?";
        $params[] = $status;
        $types .= 's';
    }
    
    $sql .= " ORDER BY a.applied_at DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Get student's internships
 */
function getStudentInternships($student_id, $status = null) {
    global $conn;
    
    $sql = "SELECT * FROM internships WHERE student_id = ?";
    $params = [$student_id];
    $types = 'i';
    
    if ($status !== null) {
        $sql .= " AND status = ?";
        $params[] = $status;
        $types .= 's';
    }
    
    $sql .= " ORDER BY start_date DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Get placement statistics
 */
function getPlacementStats() {
    global $conn;
    
    $stats = [];
    
    // Total students
    $result = $conn->query("SELECT COUNT(*) as count FROM students");
    $stats['total_students'] = $result->fetch_assoc()['count'];
    
    // Total placed students
    $result = $conn->query("SELECT COUNT(DISTINCT student_id) as count FROM applications WHERE status = 'selected'");
    $stats['placed_students'] = $result->fetch_assoc()['count'];
    
    // Total opportunities
    $result = $conn->query("SELECT COUNT(*) as count FROM opportunities WHERE status = 'approved'");
    $stats['total_opportunities'] = $result->fetch_assoc()['count'];
    
    // Active opportunities
    $result = $conn->query("SELECT COUNT(*) as count FROM opportunities 
                            WHERE status = 'approved' AND application_deadline >= CURDATE()");
    $stats['active_opportunities'] = $result->fetch_assoc()['count'];
    
    // Placement percentage
    $stats['placement_percentage'] = $stats['total_students'] > 0 
        ? round(($stats['placed_students'] / $stats['total_students']) * 100, 2) 
        : 0;
    
    // Department-wise stats
    $result = $conn->query("
        SELECT s.department, 
               COUNT(DISTINCT s.user_id) as total_students,
               COUNT(DISTINCT CASE WHEN a.status = 'selected' THEN s.user_id END) as placed_students
        FROM students s
        LEFT JOIN applications a ON s.user_id = a.student_id
        GROUP BY s.department
    ");
    $stats['department_stats'] = $result->fetch_all(MYSQLI_ASSOC);
    
    return $stats;
}

/**
 * Get recent activities
 */
function getRecentActivities($limit = 10) {
    global $conn;
    
    $activities = [];
    
    // Recent opportunities
    $sql = "SELECT 'opportunity' as type, id, title, created_at, 'New opportunity posted' as description
            FROM opportunities 
            WHERE status = 'approved'
            ORDER BY created_at DESC 
            LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    $activities = array_merge($activities, $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
    
    // Recent applications
    $sql = "SELECT 'application' as type, a.id, o.title, a.applied_at as created_at, 
                   CONCAT('New application for ', o.title) as description
            FROM applications a
            JOIN opportunities o ON a.opportunity_id = o.id
            ORDER BY a.applied_at DESC 
            LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    $activities = array_merge($activities, $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
    
    // Sort all activities by created_at
    usort($activities, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });
    
    // Return only the requested number of activities
    return array_slice($activities, 0, $limit);
}

/**
 * Log activity
 */
function logActivity($user_id, $action, $details = null) {
    global $conn;
    
    $sql = "INSERT INTO activity_log (user_id, action, details) VALUES (?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $details_json = $details ? json_encode($details) : null;
    $stmt->bind_param("iss", $user_id, $action, $details_json);
    return $stmt->execute();
}
