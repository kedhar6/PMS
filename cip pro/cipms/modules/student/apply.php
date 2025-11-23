<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('student');

$student_id = $_SESSION['user_id'];
$opportunity_id = isset($_GET['opportunity_id']) ? (int)$_GET['opportunity_id'] : 0;

// Safety: ensure applications table exists before any operations
if (function_exists('ensureApplicationsSchema')) {
    try {
        ensureApplicationsSchema();
    } catch (Exception $e) {
        error_log('[apply.php] ensureApplicationsSchema error: ' . $e->getMessage());
    }
}

// Get opportunity details
$opportunity = [];
$sql = "SELECT * FROM opportunities WHERE id = ? AND status = 'approved' AND application_deadline >= CURDATE()";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $opportunity_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "Invalid opportunity or the application deadline has passed.";
    header("Location: opportunities.php");
    exit();
}

$opportunity = $result->fetch_assoc();

// Check if already applied
$sql = "SELECT id FROM applications WHERE student_id = ? AND opportunity_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $student_id, $opportunity_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $_SESSION['error_message'] = "You have already applied for this opportunity.";
    header("Location: view-opportunity.php?id=" . $opportunity_id);
    exit();
}

// Get student details
$student = [];
$sql = "SELECT s.*, u.email FROM students s 
        JOIN users u ON s.user_id = u.id 
        WHERE s.user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
$student = $result->fetch_assoc();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cover_letter = trim($_POST['cover_letter'] ?? '');
    $errors = [];
    
    // Validate cover letter
    if (empty($cover_letter)) {
        $errors[] = "Cover letter is required.";
    } elseif (strlen($cover_letter) < 50) {
        $errors[] = "Cover letter should be at least 50 characters long.";
    }
    
    // If no errors, process the application
    if (empty($errors)) {
        $conn->begin_transaction();

        try {
            // Insert application
            $sql = "INSERT INTO applications (opportunity_id, student_id, cover_letter, status) 
                    VALUES (?, ?, ?, 'applied')";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception('Prepare failed: ' . $conn->error);
            }
            $stmt->bind_param("iis", $opportunity_id, $student_id, $cover_letter);
            if (!$stmt->execute()) {
                throw new Exception('Execute failed: ' . $stmt->error);
            }

            // Add notification for student
            $message = "You have successfully applied for '{$opportunity['title']}' at {$opportunity['company_name']}.";
            $sql = "INSERT INTO notifications (user_id, title, message, type) VALUES (?, 'Application Submitted', ?, 'success')";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception('Prepare notifications (student) failed: ' . $conn->error);
            }
            $stmt->bind_param("is", $student_id, $message);
            if (!$stmt->execute()) {
                throw new Exception('Execute notifications (student) failed: ' . $stmt->error);
            }

            // Notify the opportunity poster (teacher/company)
            $poster_message = "A new application has been submitted for '{$opportunity['title']}' by {$student['first_name']} {$student['last_name']}.";
            $sql = "INSERT INTO notifications (user_id, title, message, type) 
                    VALUES (?, 'New Application', ?, 'info')";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception('Prepare notifications (poster) failed: ' . $conn->error);
            }
            $stmt->bind_param("is", $opportunity['posted_by'], $poster_message);
            if (!$stmt->execute()) {
                throw new Exception('Execute notifications (poster) failed: ' . $stmt->error);
            }

            $conn->commit();

            $_SESSION['success_message'] = "Your application has been submitted successfully!";
            header("Location: my-applications.php");
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = "An error occurred while processing your application. Please try again.";
            // Log and expose developer error message for debugging (remove in production)
            error_log("Application Error: " . $e->getMessage());
            $_SESSION['developer_error'] = 'Application Error: ' . $e->getMessage();
        }
    }
}

$pageTitle = "Apply for {$opportunity['title']}";
include '../../includes/header.php';
?>

<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Apply for Opportunity</h1>
        <a href="view-opportunity.php?id=<?php echo $opportunity_id; ?>" class="d-none d-sm-inline-block btn btn-sm btn-secondary shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i> Back to Opportunity
        </a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?php echo htmlspecialchars($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!empty($_SESSION['developer_error'])): ?>
        <div class="alert alert-warning">
            <strong>Debug:</strong> <?php echo htmlspecialchars($_SESSION['developer_error']); ?>
        </div>
        <?php unset($_SESSION['developer_error']); ?>
    <?php endif; ?>

    <div class="row">
        <div class="col-lg-8">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Application Form</h6>
                </div>
                <div class="card-body">
                    <form method="post" id="applicationForm">
                        <input type="hidden" name="opportunity_id" value="<?php echo htmlspecialchars($opportunity_id); ?>">
                        <div class="mb-4">
                            <h5 class="mb-3">Position: <?php echo htmlspecialchars($opportunity['title']); ?></h5>
                            <p class="mb-1">
                                <i class="fas fa-building me-2"></i>
                                <?php echo htmlspecialchars($opportunity['company_name']); ?>
                                <?php if (!empty($opportunity['department'])): ?>
                                    <span class="text-muted ms-2">
                                        (<?php echo htmlspecialchars($opportunity['department']); ?> Department)
                                    </span>
                                <?php endif; ?>
                            </p>
                            <p class="mb-1">
                                <i class="fas fa-map-marker-alt me-2"></i>
                                <?php echo htmlspecialchars($opportunity['location']); ?>
                            </p>
                            <p class="mb-0">
                                <i class="fas fa-calendar-alt me-2"></i>
                                Apply by: <?php echo date('F j, Y', strtotime($opportunity['application_deadline'])); ?>
                            </p>
                        </div>

                        <div class="mb-4">
                            <h5 class="mb-3">Your Information</h5>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Full Name</label>
                                    <input type="text" class="form-control" 
                                           value="<?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>" 
                                           disabled>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Email</label>
                                    <input type="email" class="form-control" value="<?php echo htmlspecialchars($student['email']); ?>" disabled>
                                </div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Enrollment No.</label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['enrollment_no']); ?>" disabled>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Department</label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['department']); ?>" disabled>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Skills</label>
                                <input type="text" class="form-control" 
                                       value="<?php echo htmlspecialchars($student['skills'] ?? 'Not specified'); ?>" 
                                       disabled>
                            </div>
                            <?php if (!empty($student['resume_path']) && file_exists('../../' . $student['resume_path'])): ?>
                                <div class="alert alert-info">
                                    <i class="fas fa-file-pdf me-2"></i>
                                    Your resume is ready to be submitted with this application.
                                    <a href="<?php echo '../../' . htmlspecialchars($student['resume_path']); ?>" 
                                       target="_blank" class="btn btn-sm btn-outline-primary ms-2">
                                        View Resume
                                    </a>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    You haven't uploaded a resume yet. 
                                    <a href="<?php echo $base_url; ?>/profile.php#resume" class="alert-link">Upload your resume</a> 
                                    to increase your chances of getting selected.
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <h5 class="mb-3">Cover Letter</h5>
                            <div class="form-group mb-3">
                                <label for="cover_letter" class="form-label">
                                    Why are you interested in this position? (Minimum 50 characters)
                                </label>
                                <textarea class="form-control" id="cover_letter" name="cover_letter" rows="8" 
                                          required minlength="50" maxlength="2000"
                                          placeholder="Explain why you're a good fit for this opportunity..."><?php echo isset($_POST['cover_letter']) ? htmlspecialchars($_POST['cover_letter']) : ''; ?></textarea>
                                <div class="form-text">
                                    <span id="charCount">0</span>/2000 characters
                                </div>
                            </div>
                            
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" id="terms" required>
                                <label class="form-check-label" for="terms">
                                    I certify that the information provided is accurate to the best of my knowledge.
                                </label>
                            </div>
                        </div>

                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <a href="view-opportunity.php?id=<?php echo $opportunity_id; ?>" class="btn btn-secondary me-md-2">
                                <i class="fas fa-times me-1"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane me-1"></i> Submit Application
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-lg-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Application Tips</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <h6 class="fw-bold"><i class="fas fa-lightbulb text-warning me-2"></i>Writing a Great Cover Letter</h6>
                        <ul class="small">
                            <li>Introduce yourself and mention the position you're applying for</li>
                            <li>Highlight relevant skills and experiences</li>
                            <li>Explain why you're interested in this specific opportunity</li>
                            <li>Keep it concise and professional</li>
                            <li>Proofread for spelling and grammar errors</li>
                        </ul>
                    </div>
                    <hr>
                    <div class="mb-3">
                        <h6 class="fw-bold"><i class="fas fa-check-circle text-success me-2"></i>Before You Apply</h6>
                        <ul class="small">
                            <li>Make sure your profile is complete and up-to-date</li>
                            <li>Upload a professional resume</li>
                            <li>Check the application deadline</li>
                            <li>Research the company and position</li>
                        </ul>
                    </div>
                    <hr>
                    <div class="alert alert-info small mb-0">
                        <i class="fas fa-info-circle me-2"></i>
                        You can track the status of your application in the "My Applications" section of your dashboard.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Character counter for cover letter
document.getElementById('cover_letter').addEventListener('input', function() {
    const charCount = this.value.length;
    document.getElementById('charCount').textContent = charCount;
    
    // Update character count color based on length
    const charCountElement = document.getElementById('charCount');
    if (charCount < 50) {
        charCountElement.className = 'text-danger';
    } else if (charCount > 2000) {
        charCountElement.className = 'text-danger';
    } else {
        charCountElement.className = 'text-success';
    }
});

// Form validation
document.getElementById('applicationForm').addEventListener('submit', function(e) {
    const coverLetter = document.getElementById('cover_letter');
    const termsCheckbox = document.getElementById('terms');
    
    if (coverLetter.value.length < 50) {
        e.preventDefault();
        alert('Please write a cover letter with at least 50 characters.');
        coverLetter.focus();
        return false;
    }
    
    if (!termsCheckbox.checked) {
        e.preventDefault();
        alert('Please certify that the information provided is accurate.');
        termsCheckbox.focus();
        return false;
    }
    
    return true;
});

// Initialize character count on page load
document.addEventListener('DOMContentLoaded', function() {
    const coverLetter = document.getElementById('cover_letter');
    document.getElementById('charCount').textContent = coverLetter.value.length;
});
</script>

<?php include '../../includes/footer.php'; ?>
