<?php
require_once '../../includes/config.php';
require_once '../../includes/functions/application_functions.php';
requireLogin();
requireRole('student');

$student_id = $_SESSION['user_id'];

// Check if application ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['error'] = 'Invalid application ID.';
    header('Location: my-applications.php');
    exit();
}

$application_id = (int)$_GET['id'];

// Get application details
$sql = "SELECT a.*, o.title, o.company_name, o.type as opportunity_type, 
               o.description as opportunity_description, o.requirements, 
               o.location, o.stipend_salary, o.application_deadline,
               o.posted_by, o.status as opportunity_status,
               (SELECT username FROM users WHERE id = o.posted_by) as posted_by_name,
               (SELECT email FROM users WHERE id = o.posted_by) as posted_by_email,
               s.first_name, s.last_name, s.enrollment_no, s.department,
               s.semester, s.contact_no, s.skills, s.resume_path
        FROM applications a
        JOIN opportunities o ON a.opportunity_id = o.id
        JOIN students s ON a.student_id = s.user_id
        WHERE a.id = ? AND a.student_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $application_id, $student_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error'] = 'Application not found or you do not have permission to view it.';
    header('Location: my-applications.php');
    exit();
}

$application = $result->fetch_assoc();
$applied_date = new DateTime($application['applied_at']);
$deadline = new DateTime($application['application_deadline']);
$today = new DateTime();
$is_expired = $today > $deadline;

// Get application status history using our new function
$status_history = getApplicationStatusHistory($conn, $application_id);

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $new_status = $_POST['status'];
    $notes = trim($_POST['status_notes'] ?? '');
    
    if (updateApplicationStatus($conn, $application_id, $new_status, $student_id, $notes)) {
        $_SESSION['success'] = 'Application status updated successfully.';
        // Refresh the application data
        $sql = "SELECT a.*, o.title, o.company_name, o.type as opportunity_type, 
                       o.description as opportunity_description, o.requirements, 
                       o.location, o.stipend_salary, o.application_deadline,
                       o.posted_by, o.status as opportunity_status,
                       (SELECT username FROM users WHERE id = o.posted_by) as posted_by_name,
                       (SELECT email FROM users WHERE id = o.posted_by) as posted_by_email,
                       s.first_name, s.last_name, s.enrollment_no, s.department,
                       s.semester, s.contact_no, s.skills, s.resume_path
                FROM applications a
                JOIN opportunities o ON a.opportunity_id = o.id
                JOIN students s ON a.student_id = s.user_id
                WHERE a.id = ? AND a.student_id = ?";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $application_id, $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $application = $result->fetch_assoc();
        
        // Refresh status history
        $status_history = getApplicationStatusHistory($conn, $application_id);
    } else {
        $_SESSION['error'] = 'Failed to update application status. Please try again.';
    }
    
    // Redirect to avoid form resubmission
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit();
}

// Get similar opportunities
$similar_opportunities = [];
$sql = "SELECT o.*, 
               (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id) as application_count,
               (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id AND a.student_id = ?) as has_applied
        FROM opportunities o 
        WHERE o.id != ? 
        AND o.type = ? 
        AND o.status = 'approved'
        AND o.application_deadline >= CURDATE()
        ORDER BY o.created_at DESC 
        LIMIT 3";

$stmt = $conn->prepare($sql);
$stmt->bind_param("iis", $student_id, $application['opportunity_id'], $application['opportunity_type']);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $similar_opportunities[] = $row;
}

// Get any messages related to this application
$messages = [];
$sql = "SELECT m.*, 
               u.username as sender_name, 
               u.role as sender_role,
               (CASE WHEN u.id = ? THEN 'outgoing' ELSE 'incoming' END) as message_direction
        FROM messages m
        JOIN users u ON m.sender_id = u.id
        WHERE (m.recipient_id = ? AND m.sender_id = ?) 
           OR (m.sender_id = ? AND m.recipient_id = ?)
        ORDER BY m.sent_at ASC";

$posted_by_id = $application['posted_by'];
$stmt = $conn->prepare($sql);
$stmt->bind_param("iiiii", $student_id, $student_id, $posted_by_id, $student_id, $posted_by_id);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $messages[] = $row;
}

// Handle message submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $message = trim($_POST['message']);
    $error = '';
    
    if (empty($message)) {
        $error = 'Message cannot be empty.';
    } else {
        $sql = "INSERT INTO messages (sender_id, recipient_id, application_id, message, sent_at) 
                VALUES (?, ?, ?, ?, NOW())";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iiis", $student_id, $posted_by_id, $application_id, $message);
        
        if ($stmt->execute()) {
            $_SESSION['success'] = 'Message sent successfully.';
            
            // Send email notification to the recipient (in a real application)
            $to = $application['posted_by_email'];
            $subject = "New message about your application for " . htmlspecialchars($application['title']);
            $message_content = "You have received a new message regarding your application for " . 
                             htmlspecialchars($application['title']) . " at " . 
                             htmlspecialchars($application['company_name']) . ".\n\n" . 
                             "Message: " . $message . "\n\n" .
                             "Login to your account to view and respond to this message.\n\n" .
                             "This is an automated message. Please do not reply to this email.";
            
            // In a real application, you would use a proper email sending function
            // mail($to, $subject, $message_content);
            
            // Redirect to prevent form resubmission
            header("Location: view-application.php?id=" . $application_id);
            exit();
        } else {
            $error = 'Failed to send message. Please try again.';
        }
    }
}

// Handle application withdrawal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw_application'])) {
    $reason = trim($_POST['withdraw_reason']);
    $other_reason = isset($_POST['other_reason']) ? trim($_POST['other_reason']) : '';
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Update application status
        $sql = "UPDATE applications SET status = 'withdrawn', updated_at = NOW() WHERE id = ? AND student_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $application_id, $student_id);
        $stmt->execute();
        
        // Add to status history
        $status_note = "Application withdrawn by student.";
        if (!empty($reason)) {
            $status_note .= " Reason: " . $reason;
            if ($reason === 'other' && !empty($other_reason)) {
                $status_note .= " - " . $other_reason;
            }
        }
        
        $sql = "INSERT INTO application_status_history (application_id, status, changed_by, changed_at, notes) 
                VALUES (?, 'withdrawn', ?, NOW(), ?)";
        $stmt = $conn->prepare($sql);
        $user_role = 'student';
        $stmt->bind_param("iis", $application_id, $student_id, $status_note);
        $stmt->execute();
        
        // Commit transaction
        $conn->commit();
        
        // Send notification to the opportunity poster
        $notification_title = "Application Withdrawn";
        $notification_message = "A student has withdrawn their application for " . $application['title'] . " at " . $application['company_name'] . ".";
        
        $sql = "INSERT INTO notifications (user_id, title, message, type, is_read, created_at) 
                VALUES (?, ?, ?, 'application', 0, NOW())";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iss", $posted_by_id, $notification_title, $notification_message);
        $stmt->execute();
        
        // Send email notification (in a real application)
        $to = $application['posted_by_email'];
        $subject = "Application Withdrawn: " . $application['title'] . " at " . $application['company_name'];
        $message = "A student has withdrawn their application for the position: " . $application['title'] . "\n\n" .
                  "Student: " . $application['first_name'] . " " . $application['last_name'] . "\n" .
                  "Enrollment No: " . $application['enrollment_no'] . "\n" .
                  "Department: " . $application['department'] . "\n" .
                  "Semester: " . $application['semester'] . "\n" .
                  "Contact: " . $application['contact_no'] . "\n\n" .
                  "Reason for withdrawal: " . $reason . 
                  ($reason === 'other' && !empty($other_reason) ? " - " . $other_reason : "") . "\n\n" .
                  "This is an automated notification. Please log in to the system for more details.";
        
        // In a real application, you would use a proper email sending function
        // mail($to, $subject, $message);
        
        $_SESSION['success'] = 'Your application has been withdrawn successfully.';
        header("Location: my-applications.php");
        exit();
        
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        $_SESSION['error'] = 'An error occurred while processing your request. Please try again.';
    }
}

$pageTitle = "Application Details: " . $application['title'];
include '../../includes/header.php';
?>

<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Application Details</h1>
        <div>
            <a href="my-applications.php" class="d-none d-sm-inline-block btn btn-sm btn-secondary shadow-sm me-2">
                <i class="fas fa-arrow-left me-1"></i> Back to Applications
            </a>
            <?php if (!in_array($application['status'], ['withdrawn', 'rejected', 'selected'])): ?>
                <button type="button" class="d-none d-sm-inline-block btn btn-sm btn-danger shadow-sm" 
                        data-bs-toggle="modal" data-bs-target="#withdrawModal">
                    <i class="fas fa-times-circle me-1"></i> Withdraw Application
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Status Alert -->
    <div class="alert alert-<?php 
        echo $application['status'] === 'selected' ? 'success' : 
             ($application['status'] === 'rejected' ? 'danger' : 
             ($application['status'] === 'withdrawn' ? 'warning' : 'info')); 
    ?>" role="alert">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <strong>Status: </strong> 
                <span class="text-uppercase"><?php echo $application['status']; ?></span>
                <?php if ($application['status'] === 'applied'): ?>
                    - Your application has been submitted and is under review.
                <?php elseif ($application['status'] === 'shortlisted'): ?>
                    - Congratulations! Your application has been shortlisted.
                <?php elseif ($application['status'] === 'interview'): ?>
                    - You've been selected for an interview. Please check your email for details.
                <?php elseif ($application['status'] === 'selected'): ?>
                    - Congratulations! You've been selected for this position.
                <?php elseif ($application['status'] === 'rejected'): ?>
                    - Thank you for your application. Unfortunately, you have not been selected for this position.
                <?php elseif ($application['status'] === 'withdrawn'): ?>
                    - You have withdrawn this application.
                <?php endif; ?>
            </div>
            <div class="text-end">
                <small class="text-muted">
                    Applied on <?php echo $applied_date->format('F j, Y'); ?>
                </small>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Left Column -->
        <div class="col-lg-8">
            <!-- Opportunity Details Card -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-briefcase me-2"></i>Opportunity Details
                    </h6>
                    <div>
                        <?php if ($application['opportunity_status'] === 'approved' && !$is_expired && !in_array($application['status'], ['withdrawn', 'rejected', 'selected'])): ?>
                            <a href="view-opportunity.php?id=<?php echo $application['opportunity_id']; ?>" 
                               class="btn btn-sm btn-primary">
                                <i class="fas fa-external-link-alt me-1"></i> View Opportunity
                            </a>
                        <?php else: ?>
                            <span class="badge bg-<?php echo $is_expired ? 'danger' : 'secondary'; ?> me-2">
                                <?php echo $is_expired ? 'Expired' : 'Closed'; ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-body">
                    <h4 class="text-primary mb-3"><?php echo htmlspecialchars($application['title']); ?></h4>
                    <h5 class="mb-4">
                        <?php echo htmlspecialchars($application['company_name']); ?>
                        <span class="badge bg-<?php echo $application['opportunity_type'] === 'internship' ? 'info' : 'success'; ?> ms-2">
                            <?php echo ucfirst($application['opportunity_type']); ?>
                        </span>
                    </h5>
                    
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <p class="mb-1">
                                <i class="fas fa-map-marker-alt text-gray-700 me-2"></i>
                                <strong>Location:</strong> 
                                <?php echo $application['location'] ? htmlspecialchars($application['location']) : 'Not specified'; ?>
                            </p>
                            <p class="mb-1">
                                <i class="fas fa-money-bill-wave text-gray-700 me-2"></i>
                                <strong>Stipend/Salary:</strong> 
                                <?php echo $application['stipend_salary'] ? htmlspecialchars($application['stipend_salary']) : 'Not specified'; ?>
                            </p>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-1">
                                <i class="far fa-calendar-alt text-gray-700 me-2"></i>
                                <strong>Application Deadline:</strong> 
                                <span class="<?php echo $is_expired ? 'text-danger' : ''; ?>">
                                    <?php echo $deadline->format('F j, Y'); ?>
                                    <?php if ($is_expired): ?>
                                        <span class="badge bg-danger">Expired</span>
                                    <?php endif; ?>
                                </span>
                            </p>
                            <p class="mb-1">
                                <i class="fas fa-user-tie text-gray-700 me-2"></i>
                                <strong>Posted by:</strong> 
                                <?php echo htmlspecialchars($application['posted_by_name']); ?>
                            </p>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <h5 class="text-gray-800">Job Description</h5>
                        <div class="bg-light p-3 rounded">
                            <?php echo nl2br(htmlspecialchars($application['opportunity_description'])); ?>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <h5 class="text-gray-800">Requirements</h5>
                        <div class="bg-light p-3 rounded">
                            <?php echo nl2br(htmlspecialchars($application['requirements'])); ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Application Details Card -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-file-alt me-2"></i>Your Application
                    </h6>
                </div>
                <div class="card-body">
                    <h5 class="text-gray-800 mb-3">Cover Letter</h5>
                    <div class="bg-light p-3 rounded mb-4">
                        <?php echo nl2br(htmlspecialchars($application['cover_letter'] ?: 'No cover letter submitted.')); ?>
                    </div>
                    
                    <h5 class="text-gray-800 mb-3">Your Resume</h5>
                    <div class="mb-4">
                        <?php if ($application['resume_path'] && file_exists('../../' . $application['resume_path'])): ?>
                            <a href="../../<?php echo $application['resume_path']; ?>" 
                               class="btn btn-outline-primary btn-sm" target="_blank">
                                <i class="fas fa-download me-1"></i> Download Resume
                            </a>
                            <small class="text-muted ms-2">
                                Last updated: <?php echo date('F j, Y', filemtime('../../' . $application['resume_path'])); ?>
                            </small>
                        <?php else: ?>
                            <div class="alert alert-warning mb-0">
                                <i class="fas fa-exclamation-triangle me-1"></i>
                                No resume found. Please update your profile to add a resume.
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="alert alert-info">
                        <div class="d-flex">
                            <div class="me-3">
                                <i class="fas fa-info-circle fa-2x mt-1"></i>
                            </div>
                            <div>
                                <h6 class="alert-heading">Need to update your application?</h6>
                                <p class="mb-0">
                                    If you need to update your resume or cover letter, please withdraw this application 
                                    and submit a new one with your updated documents.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Status History -->
            <!-- Status Update Form (for students to withdraw or update their application) -->
            <?php if ($application['status'] !== 'withdrawn' && $application['status'] !== 'rejected' && $application['status'] !== 'selected'): ?>
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-sync-alt me-2"></i>Update Status
                    </h6>
                </div>
                <div class="card-body">
                    <form method="post" class="mb-4">
                        <div class="mb-3">
                            <label for="status" class="form-label">Update Status</label>
                            <select class="form-select" id="status" name="status" required>
                                <option value="withdrawn">Withdraw Application</option>
                                <?php if ($application['status'] === 'applied'): ?>
                                <option value="applied" selected>Reaffirm Interest</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="status_notes" class="form-label">Notes (Optional)</label>
                            <textarea class="form-control" id="status_notes" name="status_notes" rows="3" 
                                     placeholder="Add any additional notes about this status update"></textarea>
                        </div>
                        <button type="submit" name="update_status" class="btn btn-primary">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-history me-2"></i>Status History
                    </h6>
                    <?php echo formatStatusBadge($application['status']); ?>
                </div>
                <div class="card-body">
                    <div class="timeline">
                        <?php if (empty($status_history)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-info-circle fa-2x text-gray-400 mb-2"></i>
                                <p class="text-muted mb-0">No status history available.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($status_history as $index => $history): 
                                $status_date = new DateTime($history['created_at']);
                                $is_current = ($index === 0);
                            ?>
                                <div class="timeline-item<?php echo $is_current ? ' current' : ''; ?>">
                                    <div class="timeline-marker">
                                        <?php if ($history['status'] === 'applied'): ?>
                                            <i class="fas fa-paper-plane bg-primary"></i>
                                        <?php elseif ($history['status'] === 'shortlisted'): ?>
                                            <i class="fas fa-list-ol bg-info"></i>
                                        <?php elseif ($history['status'] === 'interview'): ?>
                                            <i class="fas fa-video bg-warning"></i>
                                        <?php elseif ($history['status'] === 'selected'): ?>
                                            <i class="fas fa-check-circle bg-success"></i>
                                        <?php elseif ($history['status'] === 'rejected'): ?>
                                            <i class="fas fa-times-circle bg-danger"></i>
                                        <?php elseif ($history['status'] === 'withdrawn'): ?>
                                            <i class="fas fa-user-times bg-secondary"></i>
                                        <?php else: ?>
                                            <i class="fas fa-circle bg-primary"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="timeline-content">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <h6 class="mb-1">
                                                    <?php echo ucfirst($history['status']); ?>
                                                    <?php if ($is_current): ?>
                                                        <span class="badge bg-primary">Current</span>
                                                    <?php endif; ?>
                                                </h6>
                                                <?php if (!empty($history['notes'])): ?>
                                                    <p class="mb-1"><?php echo htmlspecialchars($history['notes']); ?></p>
                                                <?php endif; ?>
                                                <small class="text-muted">
                                                    <i class="far fa-clock me-1"></i>
                                                    <?php echo $status_date->format('M j, Y \a\t g:i A'); ?>
                                                    <?php 
                                                    $time_ago = time() - $status_date->getTimestamp();
                                                    $days_ago = floor($time_ago / (60 * 60 * 24));
                                                    if ($days_ago == 0) {
                                                        echo '(Today)';
                                                    } elseif ($days_ago == 1) {
                                                        echo '(Yesterday)';
                                                    } elseif ($days_ago < 7) {
                                                        echo '(' . $days_ago . ' days ago)';
                                                    } elseif ($days_ago < 30) {
                                                        $weeks_ago = floor($days_ago / 7);
                                                        echo '(' . $weeks_ago . ' week' . ($weeks_ago > 1 ? 's' : '') . ' ago)';
                                                    } else {
                                                        $months_ago = floor($days_ago / 30);
                                                        echo '(' . $months_ago . ' month' . ($months_ago > 1 ? 's' : '') . ' ago)';
                                                    }
                                                    ?>
                                                </small>
                                            </div>
                                            <?php if (!empty($history['changed_by'])): 
                                                // Get the user who made the change
                                                $changed_by_id = $history['changed_by'];
                                                $user_sql = "SELECT username, role FROM users WHERE id = ?";
                                                $user_stmt = $conn->prepare($user_sql);
                                                $user_stmt->bind_param("i", $changed_by_id);
                                                $user_stmt->execute();
                                                $user_result = $user_stmt->get_result();
                                                $changed_by = $user_result->fetch_assoc();
                                                $user_stmt->close();
                                                
                                                if ($changed_by) {
                                                    $badge_class = $changed_by['role'] === 'admin' ? 'bg-primary' : 
                                                                 ($changed_by['role'] === 'teacher' ? 'bg-success' : 'bg-secondary');
                                            ?>
                                                <span class="badge <?php echo $badge_class; ?> ms-2">
                                                    <?php echo htmlspecialchars($changed_by['username']); ?>
                                                </span>
                                            <?php 
                                                }
                                            endif; 
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Status Update Form (only show for active applications) -->
                    <?php if (in_array($application['status'], ['applied', 'shortlisted', 'interview'])): ?>
                        <hr class="my-4">
                        <h6 class="mb-3">Update Application Status</h6>
                        <form method="post" action="" class="needs-validation" novalidate>
                            <input type="hidden" name="update_status" value="1">
                            
                            <div class="mb-3">
                                <label for="status" class="form-label">Change Status To</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="">Select status...</option>
                                    <option value="withdrawn" data-notes-required="true">Withdraw Application</option>
                                    <?php if ($application['status'] !== 'applied'): ?>
                                        <option value="applied">Reaffirm Interest</option>
                                    <?php endif; ?>
                                </select>
                                <div class="invalid-feedback">
                                    Please select a status.
                                </div>
                            </div>
                            
                            <div class="mb-3" id="statusNotesContainer" style="display: none;">
                                <label for="status_notes" class="form-label">Reason for Withdrawal</label>
                                <textarea class="form-control" id="status_notes" name="status_notes" rows="3" placeholder="Please provide a reason for withdrawing your application..."></textarea>
                                <div class="invalid-feedback">
                                    Please provide a reason for withdrawing your application.
                                </div>
                            </div>
                            
                            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-1"></i> Update Status
                                </button>
                            </div>
                        </form>
                        
                        <script>
                        // Show/hide notes field based on status selection
                        document.getElementById('status').addEventListener('change', function() {
                            const notesRequired = this.options[this.selectedIndex].dataset.notesRequired === 'true';
                            const notesContainer = document.getElementById('statusNotesContainer');
                            const notesField = document.getElementById('status_notes');
                            
                            if (notesRequired) {
                                notesContainer.style.display = 'block';
                                notesField.required = true;
                            } else {
                                notesContainer.style.display = 'none';
                                notesField.required = false;
                            }
                        });
                        
                        // Form validation
                        (function() {
                            'use strict';
                            var forms = document.querySelectorAll('.needs-validation');
                            Array.prototype.slice.call(forms).forEach(function(form) {
                                form.addEventListener('submit', function(event) {
                                    if (!form.checkValidity()) {
                                        event.preventDefault();
                                        event.stopPropagation();
                                    }
                                    form.classList.add('was-validated');
                                }, false);
                            });
                        })();
                        </script>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Application Status -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-info-circle me-2"></i>Current Status
                    </h6>
                </div>
                <div class="card-body text-center">
                    <div class="mb-3">
                        <?php echo formatStatusBadge($application['status']); ?>
                        <p class="mt-2 mb-0 text-muted">Last updated: <?php echo (new DateTime($application['updated_at']))->format('M j, Y \a\t g:i A'); ?></p>
                    </div>
                    
                    <?php if (!empty($application['notes'])): ?>
                        <div class="alert alert-light border">
                            <small class="text-muted">
                                <i class="fas fa-sticky-note me-1"></i>
                                <?php echo htmlspecialchars($application['notes']); ?>
                            </small>
                        </div>
                    <?php endif; ?>
                    
                    <div class="progress mb-3" style="height: 10px;">
                        <?php 
                        $progress = 0;
                        $status = $application['status'];
                        
                        if ($status === 'applied') $progress = 25;
                        elseif ($status === 'shortlisted') $progress = 50;
                        elseif ($status === 'interview') $progress = 75;
                        elseif ($status === 'selected') $progress = 100;
                        elseif ($status === 'rejected' || $status === 'withdrawn') $progress = 100;
                        
                        $progress_class = 'bg-success';
                        if ($status === 'rejected' || $status === 'withdrawn') {
                            $progress_class = 'bg-danger';
                        } elseif ($status === 'applied' || $status === 'shortlisted') {
                            $progress_class = 'bg-primary';
                        } elseif ($status === 'interview') {
                            $progress_class = 'bg-warning';
                        }
                        ?>
                        <div class="progress-bar progress-bar-striped progress-bar-animated <?php echo $progress_class; ?>" 
                             role="progressbar" 
                             style="width: <?php echo $progress; ?>%" 
                             aria-valuenow="<?php echo $progress; ?>" 
                             aria-valuemin="0" 
                             aria-valuemax="100">
                        </div>
                    </div>
                    
                    <div class="text-start small">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-nowrap">
                                <i class="fas fa-circle text-primary me-1"></i> Applied
                            </span>
                            <span class="text-nowrap">
                                <i class="fas fa-circle text-info me-1"></i> Shortlisted
                            </span>
                            <span class="text-nowrap">
                                <i class="fas fa-circle text-warning me-1"></i> Interview
                            </span>
                            <span class="text-nowrap">
                                <i class="fas fa-circle text-success me-1"></i> Selected
                            </span>
                        </div>
                    </div>
                    
                    <!-- Status Update Form (only show for active applications) -->
                    <?php if (in_array($application['status'], ['applied', 'shortlisted', 'interview'])): ?>
                        <hr class="my-4">
                        <h6 class="mb-3">Update Application Status</h6>
                        <form method="post" action="" class="needs-validation" novalidate>
                            <input type="hidden" name="update_status" value="1">
                            
                            <div class="mb-3">
                                <label for="status" class="form-label">Change Status To</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="">Select status...</option>
                                    <option value="withdrawn" data-notes-required="true">Withdraw Application</option>
                                    <?php if ($application['status'] !== 'applied'): ?>
                                        <option value="applied">Reaffirm Interest</option>
                                    <?php endif; ?>
                                </select>
                                <div class="invalid-feedback">
                                    Please select a status.
                                </div>
                            </div>
                            
                            <div class="mb-3" id="statusNotesContainer" style="display: none;">
                                <label for="status_notes" class="form-label">Reason for Withdrawal</label>
                                <textarea class="form-control" id="status_notes" name="status_notes" rows="3" placeholder="Please provide a reason for withdrawing your application..."></textarea>
                                <div class="invalid-feedback">
                                    Please provide a reason for withdrawing your application.
                                </div>
                            </div>
                            
                            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-1"></i> Update Status
                                </button>
                            </div>
                        </form>
                        
                        <script>
                        // Show/hide notes field based on status selection
                        document.getElementById('status').addEventListener('change', function() {
                            const notesRequired = this.options[this.selectedIndex].dataset.notesRequired === 'true';
                            const notesContainer = document.getElementById('statusNotesContainer');
                            const notesField = document.getElementById('status_notes');
                            
                            if (notesRequired) {
                                notesContainer.style.display = 'block';
                                notesField.required = true;
                            } else {
                                notesContainer.style.display = 'none';
                                notesField.required = false;
                            }
                        });
                        
                        // Form validation
                        (function() {
                            'use strict';
                            var forms = document.querySelectorAll('.needs-validation');
                            Array.prototype.slice.call(forms).forEach(function(form) {
                                form.addEventListener('submit', function(event) {
                                    if (!form.checkValidity()) {
                                        event.preventDefault();
                                        event.stopPropagation();
                                    }
                                    form.classList.add('was-validated');
                                }, false);
                            });
                        })();
                        </script>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-bolt me-2"></i>Quick Actions
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($application['status'] !== 'withdrawn' && $application['status'] !== 'rejected'): ?>
                        <button class="btn btn-outline-danger w-100 mb-3" data-bs-toggle="modal" data-bs-target="#withdrawModal">
                            <i class="fas fa-user-times me-1"></i> Withdraw Application
                        </button>
                    <?php endif; ?>
                    
                    <button class="btn btn-outline-primary w-100 mb-3" data-bs-toggle="modal" data-bs-target="#printApplicationModal">
                        <i class="fas fa-print me-1"></i> Print Application
                    </button>
                    
                    <button class="btn btn-outline-secondary w-100" data-bs-toggle="modal" data-bs-target="#shareApplicationModal">
                        <i class="fas fa-share-alt me-1"></i> Share Application
                    </button>
                </div>
            </div>
            
            <!-- Messages -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-comments me-2"></i>Messages
                    </h6>
                    <?php if (!in_array($application['status'], ['withdrawn', 'rejected'])): ?>
                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#newMessageModal">
                            <i class="fas fa-plus me-1"></i> New Message
                        </button>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (!empty($messages)): ?>
                        <div class="chat-container">
                            <?php foreach ($messages as $message): 
                                $sent_date = new DateTime($message['sent_at']);
                                $is_outgoing = $message['message_direction'] === 'outgoing';
                            ?>
                                <div class="message <?php echo $is_outgoing ? 'outgoing' : 'incoming'; ?>">
                                    <div class="message-header">
                                        <strong><?php echo htmlspecialchars($message['sender_name']); ?></strong>
                                        <small class="text-muted ms-2">
                                            <?php echo $sent_date->format('M j, Y g:i A'); ?>
                                        </small>
                                    </div>
                                    <div class="message-content">
                                        <?php echo nl2br(htmlspecialchars($message['message'])); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-comments fa-3x text-muted mb-3"></i>
                            <h5 class="text-muted">No messages yet</h5>
                            <p class="text-muted">
                                <?php if (!in_array($application['status'], ['withdrawn', 'rejected'])): ?>
                                    Send a message to the employer if you have any questions about your application.
                                <?php else: ?>
                                    Messaging is not available for this application.
                                <?php endif; ?>
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Right Column -->
        <div class="col-lg-4">
            <!-- Application Actions -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-cog me-2"></i>Actions
                    </h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <?php if (!in_array($application['status'], ['withdrawn', 'rejected', 'selected'])): ?>
                            <button type="button" class="btn btn-danger mb-2" data-bs-toggle="modal" data-bs-target="#withdrawModal">
                                <i class="fas fa-times-circle me-1"></i> Withdraw Application
                            </button>
                            
                            <a href="view-opportunity.php?id=<?php echo $application['opportunity_id']; ?>" 
                               class="btn btn-outline-primary mb-2">
                                <i class="fas fa-external-link-alt me-1"></i> View Opportunity
                            </a>
                            
                            <button type="button" class="btn btn-outline-secondary mb-2" data-bs-toggle="modal" data-bs-target="#printApplicationModal">
                                <i class="fas fa-print me-1"></i> Print Application
                            </button>
                            
                            <button type="button" class="btn btn-outline-info mb-2" data-bs-toggle="modal" data-bs-target="#shareApplicationModal">
                                <i class="fas fa-share-alt me-1"></i> Share Application
                            </button>
                            
                            <div class="dropdown-divider my-2"></div>
                        <?php endif; ?>
                        
                        <a href="my-applications.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left me-1"></i> Back to Applications
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Application Timeline -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-calendar-alt me-2"></i>Timeline
                    </h6>
                </div>
                <div class="card-body">
                    <ul class="list-unstyled">
                        <li class="mb-3">
                            <div class="d-flex">
                                <div class="flex-shrink-0">
                                    <i class="fas fa-paper-plane text-primary"></i>
                                </div>
                                <div class="ms-3">
                                    <h6 class="mb-0">Application Submitted</h6>
                                    <small class="text-muted"><?php echo $applied_date->format('F j, Y \a\t g:i A'); ?></small>
                                </div>
                            </div>
                        </li>
                        
                        <?php if ($application['status'] === 'withdrawn'): ?>
                            <li class="mb-3">
                                <div class="d-flex">
                                    <div class="flex-shrink-0">
                                        <i class="fas fa-undo text-secondary"></i>
                                    </div>
                                    <div class="ms-3">
                                        <h6 class="mb-0">Application Withdrawn</h6>
                                        <small class="text-muted">
                                            <?php 
                                            $withdrawn_date = new DateTime($status_history[0]['changed_at']);
                                            echo $withdrawn_date->format('F j, Y \a\t g:i A');
                                            ?>
                                        </small>
                                    </div>
                                </div>
                            </li>
                        <?php else: ?>
                            <li class="mb-3">
                                <div class="d-flex">
                                    <div class="flex-shrink-0">
                                        <i class="far fa-clock text-gray-400"></i>
                                    </div>
                                    <div class="ms-3">
                                        <h6 class="mb-0">Application Under Review</h6>
                                        <small class="text-muted">
                                            <?php 
                                            $review_start_date = $applied_date->format('F j, Y');
                                            $review_end_date = $deadline->format('F j, Y');
                                            echo "$review_start_date - $review_end_date";
                                            ?>
                                        </small>
                                    </div>
                                </div>
                            </li>
                            
                            <?php if (in_array($application['status'], ['shortlisted', 'interview', 'selected'])): ?>
                                <li class="mb-3">
                                    <div class="d-flex">
                                        <div class="flex-shrink-0">
                                            <i class="fas fa-list text-info"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h6 class="mb-0">Application Shortlisted</h6>
                                            <small class="text-muted">
                                                <?php 
                                                $shortlisted = array_filter($status_history, function($h) { 
                                                    return $h['status'] === 'shortlisted'; 
                                                });
                                                $shortlisted = reset($shortlisted);
                                                $shortlisted_date = new DateTime($shortlisted['changed_at']);
                                                echo $shortlisted_date->format('F j, Y \a\t g:i A');
                                                ?>
                                            </small>
                                        </div>
                                    </div>
                                </li>
                            <?php endif; ?>
                            
                            <?php if (in_array($application['status'], ['interview', 'selected'])): ?>
                                <li class="mb-3">
                                    <div class="d-flex">
                                        <div class="flex-shrink-0">
                                            <i class="fas fa-comments text-warning"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h6 class="mb-0">Interview</h6>
                                            <small class="text-muted">
                                                <?php 
                                                $interview = array_filter($status_history, function($h) { 
                                                    return $h['status'] === 'interview'; 
                                                });
                                                $interview = reset($interview);
                                                $interview_date = new DateTime($interview['changed_at']);
                                                echo $interview_date->format('F j, Y \a\t g:i A');
                                                ?>
                                            </small>
                                            <?php if (!empty($interview['notes'])): ?>
                                                <div class="mt-1 small">
                                                    <strong>Details:</strong> <?php echo htmlspecialchars($interview['notes']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </li>
                            <?php endif; ?>
                            
                            <?php if ($application['status'] === 'selected'): ?>
                                <li class="mb-3">
                                    <div class="d-flex">
                                        <div class="flex-shrink-0">
                                            <i class="fas fa-check-circle text-success"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h6 class="mb-0">Selected</h6>
                                            <small class="text-muted">
                                                <?php 
                                                $selected = array_filter($status_history, function($h) { 
                                                    return $h['status'] === 'selected'; 
                                                });
                                                $selected = reset($selected);
                                                $selected_date = new DateTime($selected['changed_at']);
                                                echo $selected_date->format('F j, Y \a\t g:i A');
                                                ?>
                                            </small>
                                            <?php if (!empty($selected['notes'])): ?>
                                                <div class="mt-1 small">
                                                    <strong>Next Steps:</strong> <?php echo htmlspecialchars($selected['notes']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </li>
                            <?php endif; ?>
                            
                            <?php if ($application['status'] === 'rejected'): ?>
                                <li class="mb-3">
                                    <div class="d-flex">
                                        <div class="flex-shrink-0">
                                            <i class="fas fa-times-circle text-danger"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h6 class="mb-0">Application Rejected</h6>
                                            <small class="text-muted">
                                                <?php 
                                                $rejected = array_filter($status_history, function($h) { 
                                                    return $h['status'] === 'rejected'; 
                                                });
                                                $rejected = reset($rejected);
                                                $rejected_date = new DateTime($rejected['changed_at']);
                                                echo $rejected_date->format('F j, Y \a\t g:i A');
                                                ?>
                                            </small>
                                            <?php if (!empty($rejected['notes'])): ?>
                                                <div class="mt-1 small">
                                                    <strong>Feedback:</strong> <?php echo htmlspecialchars($rejected['notes']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </li>
                            <?php endif; ?>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
            
            <!-- Similar Opportunities -->
            <?php if (!empty($similar_opportunities)): ?>
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-lightbulb me-2"></i>Similar Opportunities
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="list-group">
                            <?php foreach ($similar_opportunities as $opportunity): 
                                $opp_deadline = new DateTime($opportunity['application_deadline']);
                                $is_opp_expired = $today > $opp_deadline;
                            ?>
                                <a href="view-opportunity.php?id=<?php echo $opportunity['id']; ?>" 
                                   class="list-group-item list-group-item-action flex-column align-items-start">
                                    <div class="d-flex w-100 justify-content-between">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($opportunity['title']); ?></h6>
                                        <small class="text-<?php echo $is_opp_expired ? 'danger' : 'success'; ?>">
                                            <?php echo $opp_deadline->format('M j'); ?>
                                        </small>
                                    </div>
                                    <p class="mb-1 small">
                                        <?php echo htmlspecialchars($opportunity['company_name']); ?>
                                        <span class="badge bg-<?php echo $opportunity['type'] === 'internship' ? 'info' : 'success'; ?> ms-1">
                                            <?php echo ucfirst($opportunity['type']); ?>
                                        </span>
                                    </p>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-muted">
                                            <?php echo $opportunity['location'] ? htmlspecialchars($opportunity['location']) : 'Remote'; ?>
                                        </small>
                                        <?php if ($opportunity['has_applied']): ?>
                                            <span class="badge bg-secondary">Applied</span>
                                        <?php endif; ?>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <div class="text-center mt-3">
                            <a href="opportunities.php?type=<?php echo $application['opportunity_type']; ?>" 
                               class="btn btn-sm btn-outline-primary">
                                View All <?php echo ucfirst($application['opportunity_type']); ?> Opportunities
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Need Help? -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-question-circle me-2"></i>Need Help?
                    </h6>
                </div>
                <div class="card-body">
                    <p class="small">
                        If you have any questions about your application or need assistance, please contact our support team.
                    </p>
                    <div class="d-grid gap-2">
                        <a href="contact.php" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-headset me-1"></i> Contact Support
                        </a>
                        <a href="faq.php" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-question-circle me-1"></i> View FAQs
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Withdraw Application Modal -->
<div class="modal fade" id="withdrawModal" tabindex="-1" aria-labelledby="withdrawModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="" method="post">
                <div class="modal-header">
                    <h5 class="modal-title" id="withdrawModalLabel">Withdraw Application</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to withdraw your application for <strong><?php echo htmlspecialchars($application['title']); ?></strong> at <strong><?php echo htmlspecialchars($application['company_name']); ?></strong>?</p>
                    <p class="text-muted small">This action cannot be undone. The employer will be notified of your withdrawal.</p>
                    
                    <div class="mb-3">
                        <label for="withdraw_reason" class="form-label">Reason for withdrawal (optional)</label>
                        <select class="form-select" id="withdraw_reason" name="withdraw_reason">
                            <option value="">Select a reason...</option>
                            <option value="accepted_another_offer">I've accepted another offer</option>
                            <option value="no_longer_interested">I'm no longer interested in this position</option>
                            <option value="personal_reasons">Personal reasons</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    
                    <div class="mb-3" id="other_reason_container" style="display: none;">
                        <label for="other_reason" class="form-label">Please specify</label>
                        <textarea class="form-control" id="other_reason" name="other_reason" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="withdraw_application" class="btn btn-danger">
                        <i class="fas fa-times-circle me-1"></i> Withdraw Application
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- New Message Modal -->
<div class="modal fade" id="newMessageModal" tabindex="-1" aria-labelledby="newMessageModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="" method="post">
                <div class="modal-header">
                    <h5 class="modal-title" id="newMessageModalLabel">New Message</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="recipient" class="form-label">To</label>
                        <input type="text" class="form-control" id="recipient" 
                               value="<?php echo htmlspecialchars($application['posted_by_name']); ?> (<?php echo $application['posted_by_email']; ?>)" 
                               readonly>
                    </div>
                    <div class="mb-3">
                        <label for="subject" class="form-label">Subject</label>
                        <input type="text" class="form-control" id="subject" 
                               value="Regarding my application for <?php echo htmlspecialchars($application['title']); ?>" 
                               readonly>
                    </div>
                    <div class="mb-3">
                        <label for="message" class="form-label">Message</label>
                        <textarea class="form-control" id="message" name="message" rows="6" required 
                                  placeholder="Type your message here..."></textarea>
                    </div>
                    <div class="form-text">
                        Your message will be sent to the employer and a copy will be saved in your message history.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="send_message" class="btn btn-primary">
                        <i class="fas fa-paper-plane me-1"></i> Send Message
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Print Application Modal -->
<div class="modal fade" id="printApplicationModal" tabindex="-1" aria-labelledby="printApplicationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="printApplicationModalLabel">Print Application</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-4">
                    <h4>Application for <?php echo htmlspecialchars($application['title']); ?></h4>
                    <h5 class="text-muted"><?php echo htmlspecialchars($application['company_name']); ?></h5>
                    <p class="text-muted">
                        Applied on <?php echo $applied_date->format('F j, Y'); ?> 
                        | Status: <span class="text-uppercase"><?php echo $application['status']; ?></span>
                    </p>
                </div>
                
                <div class="row mb-4">
                    <div class="col-md-6">
                        <h6 class="border-bottom pb-2">Applicant Information</h6>
                        <p class="mb-1">
                            <strong>Name:</strong> 
                            <?php echo htmlspecialchars($application['first_name'] . ' ' . $application['last_name']); ?>
                        </p>
                        <p class="mb-1">
                            <strong>Enrollment No:</strong> 
                            <?php echo htmlspecialchars($application['enrollment_no']); ?>
                        </p>
                        <p class="mb-1">
                            <strong>Department:</strong> 
                            <?php echo htmlspecialchars($application['department']); ?>
                        </p>
                        <p class="mb-1">
                            <strong>Semester:</strong> 
                            <?php echo htmlspecialchars($application['semester']); ?>
                        </p>
                        <p class="mb-1">
                            <strong>Contact:</strong> 
                            <?php echo htmlspecialchars($application['contact_no']); ?>
                        </p>
                    </div>
                    <div class="col-md-6">
                        <h6 class="border-bottom pb-2">Opportunity Details</h6>
                        <p class="mb-1">
                            <strong>Position:</strong> 
                            <?php echo htmlspecialchars($application['title']); ?>
                        </p>
                        <p class="mb-1">
                            <strong>Company:</strong> 
                            <?php echo htmlspecialchars($application['company_name']); ?>
                        </p>
                        <p class="mb-1">
                            <strong>Type:</strong> 
                            <?php echo ucfirst($application['opportunity_type']); ?>
                        </p>
                        <p class="mb-1">
                            <strong>Location:</strong> 
                            <?php echo $application['location'] ? htmlspecialchars($application['location']) : 'Not specified'; ?>
                        </p>
                        <p class="mb-1">
                            <strong>Application Deadline:</strong> 
                            <?php echo $deadline->format('F j, Y'); ?>
                        </p>
                    </div>
                </div>
                
                <div class="mb-4">
                    <h6 class="border-bottom pb-2">Cover Letter</h6>
                    <div class="p-3 bg-light rounded">
                        <?php echo nl2br(htmlspecialchars($application['cover_letter'] ?: 'No cover letter submitted.')); ?>
                    </div>
                </div>
                
                <div class="mb-4">
                    <h6 class="border-bottom pb-2">Application Status History</h6>
                    <ul class="list-unstyled">
                        <?php foreach ($status_history as $history): 
                            $history_date = new DateTime($history['changed_at']);
                        ?>
                            <li class="mb-2">
                                <strong><?php echo ucfirst($history['status']); ?>:</strong> 
                                <span class="text-muted">
                                    <?php echo $history_date->format('F j, Y \a\t g:i A'); ?>
                                </span>
                                <?php if (!empty($history['notes'])): ?>
                                    <div class="ms-3 small text-muted">
                                        <?php echo htmlspecialchars($history['notes']); ?>
                                    </div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
                <div class="text-muted small mt-4">
                    <p>This is a system-generated document. For official records, please refer to the online portal.</p>
                    <p>Printed on: <?php echo date('F j, Y \a\t g:i A'); ?></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="window.print()">
                    <i class="fas fa-print me-1"></i> Print
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Share Application Modal -->
<div class="modal fade" id="shareApplicationModal" tabindex="-1" aria-labelledby="shareApplicationModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="shareApplicationModalLabel">Share Application</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="shareLink" class="form-label">Shareable Link</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="shareLink" 
                               value="<?php echo $base_url; ?>/modules/student/view-application.php?id=<?php echo $application_id; ?>" 
                               readonly>
                        <button class="btn btn-outline-secondary" type="button" id="copyLinkBtn">
                            <i class="fas fa-copy"></i>
                        </button>
                    </div>
                    <div class="form-text">
                        Share this link with others to give them view-only access to this application.
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Or share via</label>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-primary flex-grow-1" onclick="shareViaEmail()">
                            <i class="fas fa-envelope me-1"></i> Email
                        </button>
                        <button type="button" class="btn btn-outline-info flex-grow-1" onclick="shareViaWhatsApp()">
                            <i class="fab fa-whatsapp me-1"></i> WhatsApp
                        </button>
                        <button type="button" class="btn btn-outline-secondary flex-grow-1" onclick="shareViaSMS()">
                            <i class="fas fa-sms"></i> SMS
                        </button>
                    </div>
                </div>
                
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    Shared links will only be accessible to users with the appropriate permissions.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// Toggle other reason field in withdraw modal
document.getElementById('withdraw_reason').addEventListener('change', function() {
    const otherReasonContainer = document.getElementById('other_reason_container');
    if (this.value === 'other') {
        otherReasonContainer.style.display = 'block';
    } else {
        otherReasonContainer.style.display = 'none';
    }
});

// Copy share link to clipboard
document.getElementById('copyLinkBtn').addEventListener('click', function() {
    const shareLink = document.getElementById('shareLink');
    shareLink.select();
    document.execCommand('copy');
    
    // Show tooltip or feedback
    const tooltip = new bootstrap.Tooltip(this, {
        title: 'Link copied!',
        trigger: 'manual'
    });
    
    tooltip.show();
    
    setTimeout(() => {
        tooltip.hide();
    }, 2000);
});

// Share functions
function shareViaEmail() {
    const subject = 'Application for <?php echo addslashes($application['title']); ?> at <?php echo addslashes($application['company_name']); ?>';
    const body = 'Hello,%0D%0A%0D%0AI wanted to share my application details with you.%0D%0A%0D%0A' +
                 'Position: <?php echo addslashes($application['title']); ?>%0D%0A' +
                 'Company: <?php echo addslashes($application['company_name']); ?>%0D%0A' +
                 'Status: <?php echo ucfirst($application['status']); ?>%0D%0A%0D%0A' +
                 'View my application: <?php echo $base_url; ?>/modules/student/view-application.php?id=<?php echo $application_id; ?>';
    
    window.location.href = 'mailto:?subject=' + encodeURIComponent(subject) + '&body=' + body;
}

function shareViaWhatsApp() {
    const text = 'Check out my application for *<?php echo addslashes($application['title']); ?>* at *<?php echo addslashes($application['company_name']); ?>* (Status: <?php echo ucfirst($application['status']); ?>). ' +
                 'View details: <?php echo $base_url; ?>/modules/student/view-application.php?id=<?php echo $application_id; ?>';
    
    window.open('https://wa.me/?text=' + encodeURIComponent(text), '_blank');
}

function shareViaSMS() {
    const text = 'My application for <?php echo addslashes($application['title']); ?> at <?php echo addslashes($application['company_name']); ?> (Status: <?php echo $application['status']; ?>). ' +
                 'Details: <?php echo $base_url; ?>/modules/student/view-application.php?id=<?php echo $application_id; ?>';
    
    window.location.href = 'sms:?body=' + encodeURIComponent(text);
}

// Initialize tooltips
var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
    return new bootstrap.Tooltip(tooltipTriggerEl);
});
</script>

<style>
/* Timeline styles */
.timeline {
    position: relative;
    padding-left: 1.5rem;
    margin: 0 0 0 1.5rem;
    border-left: 2px solid #e9ecef;
}

.timeline-item {
    position: relative;
    padding-bottom: 1.5rem;
    padding-left: 2rem;
    transition: all 0.3s ease;
}

.timeline-item:last-child {
    padding-bottom: 0;
}

.timeline-item.current {
    padding-bottom: 1.5rem;
}

.timeline-item.current .timeline-content {
    border-left: 3px solid #4e73df;
    background-color: #f8f9fa;
    box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
}

.timeline-marker {
    position: absolute;
    left: -1.5rem;
    width: 2rem;
    height: 2rem;
    border-radius: 50%;
    text-align: center;
    line-height: 2rem;
    color: white;
    background: #6c757d;
    box-shadow: 0 0 0 3px #fff, 0 0 0 5px #6c757d;
    z-index: 1;
}

.timeline-item.current .timeline-marker {
    transform: scale(1.1);
    box-shadow: 0 0 0 3px #fff, 0 0 0 6px #4e73df;
}

.timeline-content {
    padding: 1rem;
    background: #fff;
    border-radius: 0.5rem;
    border: 1px solid #e3e6f0;
    transition: all 0.3s ease;
}

.timeline-item:not(:last-child) .timeline-content {
    margin-bottom: 1.5rem;
}

/* Status-specific colors */
.bg-primary { background-color: #4e73df !important; }
.bg-success { background-color: #1cc88a !important; }
.bg-info { background-color: #36b9cc !important; }
.bg-warning { background-color: #f6c23e !important; }
.bg-danger { background-color: #e74a3b !important; }
.bg-secondary { background-color: #858796 !important; }

/* Hover effect */
.timeline-item:hover .timeline-content {
    transform: translateX(5px);
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.1);
}

.timeline-item:hover .timeline-marker {
    transform: scale(1.1);
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .timeline {
        padding-left: 1rem;
        margin-left: 1rem;
    }
    
    .timeline-item {
        padding-left: 1.5rem;
    }
    
    .timeline-marker {
        left: -1rem;
        width: 1.5rem;
        height: 1.5rem;
        line-height: 1.5rem;
        font-size: 0.75rem;
        box-shadow: 0 0 0 2px #fff, 0 0 0 3px #6c757d;
    }
    
    .timeline-item.current .timeline-marker {
        box-shadow: 0 0 0 2px #fff, 0 0 0 4px #4e73df;
    }
    
    .timeline-content {
        padding: 0.75rem;
    }
}

/* Animation for new status updates */
@keyframes highlightStatus {
    from { background-color: rgba(78, 115, 223, 0.1); }
    to { background-color: transparent; }
}

.status-updated {
    animation: highlightStatus 2s ease-out;
}

/* Status badges */
.badge {
    font-weight: 600;
    padding: 0.35em 0.65em;
    font-size: 0.75em;
    letter-spacing: 0.5px;
}

/* Tooltip styles */
[data-bs-toggle="tooltip"] {
    cursor: help;
    border-bottom: 1px dotted #6c757d;
}

/* Print styles */
@media print {
    .timeline {
        border-left: 2px solid #dee2e6;
    }
    
    .timeline-marker {
        box-shadow: none !important;
        border: 2px solid #fff;
    }
    
    .timeline-content {
        border: 1px solid #dee2e6 !important;
        box-shadow: none !important;
    }
    
    .btn, .no-print {
        display: none !important;
    }
}

/* Chat styles */
.chat-container {
    max-height: 400px;
    overflow-y: auto;
    padding: 1rem;
}

.message {
    margin-bottom: 1.5rem;
    max-width: 80%;
}

.message.outgoing {
    margin-left: auto;
}

.message.incoming {
    margin-right: auto;
}

.message-header {
    font-size: 0.875rem;
    margin-bottom: 0.25rem;
}

.message-content {
    padding: 0.75rem 1rem;
    border-radius: 1rem;
    position: relative;
    word-wrap: break-word;
}

.message.outgoing .message-content {
    background-color: #e3f2fd;
    border-top-right-radius: 0.25rem;
    color: #1a237e;
}

.message.incoming .message-content {
    background-color: #f1f1f1;
    border-top-left-radius: 0.25rem;
    color: #212121;
}

.message-time {
    font-size: 0.75rem;
    color: #757575;
    margin-top: 0.25rem;
    text-align: right;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .message {
        max-width: 90%;
    }
}
</style>

<?php include '../../includes/footer.php'; ?>
