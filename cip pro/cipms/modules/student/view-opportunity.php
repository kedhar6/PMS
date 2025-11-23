<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('student');

$student_id = $_SESSION['user_id'];
$opportunity_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Get opportunity details
$opportunity = [];
$sql = "SELECT o.*, u.username as posted_by_name,
          (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id) as application_count,
          (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id AND a.student_id = ?) as has_applied
          FROM opportunities o 
          JOIN users u ON o.posted_by = u.id 
          WHERE o.id = ? AND o.status = 'approved'";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $student_id, $opportunity_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "Opportunity not found or no longer available.";
    header("Location: opportunities.php");
    exit();
}

$opportunity = $result->fetch_assoc();
$has_applied = $opportunity['has_applied'] > 0;

// Get similar opportunities (same department or type)
$similar_opportunities = [];
$sql = "SELECT o.id, o.title, o.company_name, o.type, o.location, o.application_deadline,
               (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id) as application_count
        FROM opportunities o 
        WHERE o.id != ? 
        AND o.status = 'approved' 
        AND o.application_deadline >= CURDATE()
        AND (o.department = ? OR o.type = ?)
        ORDER BY o.created_at DESC 
        LIMIT 3";

$stmt = $conn->prepare($sql);
$stmt->bind_param("iss", $opportunity_id, $opportunity['department'], $opportunity['type']);
$stmt->execute();
$similar_result = $stmt->get_result();
$similar_opportunities = $similar_result->fetch_all(MYSQLI_ASSOC);

// Format dates
$post_date = new DateTime($opportunity['created_at']);
$deadline = new DateTime($opportunity['application_deadline']);
$today = new DateTime();
$days_remaining = $today->diff($deadline)->days;
$is_expired = $today > $deadline;

$pageTitle = $opportunity['title'] . ' - ' . $opportunity['company_name'];
include '../../includes/header.php';
?>

<div class="container-fluid">
    <!-- Back to Opportunities -->
    <div class="mb-4">
        <a href="opportunities.php" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to Opportunities
        </a>
    </div>

    <!-- Opportunity Header -->
    <div class="card shadow mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <h1 class="h3 mb-2"><?php echo htmlspecialchars($opportunity['title']); ?></h1>
                    <h2 class="h5 text-primary mb-3"><?php echo htmlspecialchars($opportunity['company_name']); ?></h2>
                    
                    <div class="d-flex flex-wrap gap-3 mb-3">
                        <div class="d-flex align-items-center text-muted">
                            <i class="fas fa-map-marker-alt me-1"></i>
                            <span><?php echo htmlspecialchars($opportunity['location']); ?></span>
                        </div>
                        <div class="d-flex align-items-center text-muted">
                            <i class="fas fa-briefcase me-1"></i>
                            <span><?php echo ucfirst($opportunity['type']); ?></span>
                        </div>
                        <?php if (!empty($opportunity['department'])): ?>
                        <div class="d-flex align-items-center text-muted">
                            <i class="fas fa-university me-1"></i>
                            <span><?php echo htmlspecialchars($opportunity['department']); ?> Department</span>
                        </div>
                        <?php endif; ?>
                        <div class="d-flex align-items-center text-muted">
                            <i class="far fa-calendar-alt me-1"></i>
                            <span>Posted <?php echo $post_date->format('M j, Y'); ?></span>
                        </div>
                    </div>
                </div>
                
                <div class="text-end">
                    <div class="d-flex flex-column">
                        <?php if ($has_applied): ?>
                            <span class="badge bg-success mb-2">
                                <i class="fas fa-check-circle me-1"></i> Applied
                            </span>
                        <?php elseif (!$is_expired): ?>
                            <a href="apply.php?opportunity_id=<?php echo $opportunity_id; ?>" class="btn btn-primary mb-2">
                                <i class="fas fa-paper-plane me-1"></i> Apply Now
                            </a>
                        <?php endif; ?>
                        
                        <?php if ($is_expired): ?>
                            <span class="badge bg-danger">
                                <i class="fas fa-clock me-1"></i> Closed
                            </span>
                        <?php else: ?>
                            <span class="badge bg-<?php echo $days_remaining <= 7 ? 'warning' : 'secondary'; ?>">
                                <i class="far fa-clock me-1"></i>
                                <?php echo $days_remaining > 0 ? "Apply in $days_remaining days" : 'Last day to apply'; ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Main Content -->
        <div class="col-lg-8">
            <!-- Job Details -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Opportunity Details</h6>
                </div>
                <div class="card-body">
                    <h5 class="mb-3">About the Opportunity</h5>
                    <div class="mb-4">
                        <?php echo nl2br(htmlspecialchars($opportunity['description'])); ?>
                    </div>
                    
                    <?php if (!empty($opportunity['requirements'])): ?>
                    <h5 class="mb-3">Requirements</h5>
                    <div class="mb-4">
                        <?php echo nl2br(htmlspecialchars($opportunity['requirements'])); ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <h5 class="mb-3">Job Details</h5>
                            <ul class="list-unstyled">
                                <li class="mb-2">
                                    <strong>Job Type:</strong> 
                                    <span class="text-capitalize"><?php echo $opportunity['type']; ?></span>
                                </li>
                                <li class="mb-2">
                                    <strong>Location:</strong> 
                                    <?php echo htmlspecialchars($opportunity['location']); ?>
                                </li>
                                <?php if (!empty($opportunity['department'])): ?>
                                <li class="mb-2">
                                    <strong>Department:</strong> 
                                    <?php echo htmlspecialchars($opportunity['department']); ?>
                                </li>
                                <?php endif; ?>
                                <li class="mb-2">
                                    <strong>Application Deadline:</strong> 
                                    <span class="text-<?php echo $is_expired ? 'danger' : 'success'; ?>">
                                        <?php echo $deadline->format('F j, Y'); ?>
                                        <?php if ($is_expired): ?>
                                            (Expired)
                                        <?php else: ?>
                                            (<?php echo $days_remaining > 1 ? "$days_remaining days left" : 'Last day'; ?>)
                                        <?php endif; ?>
                                    </span>
                                </li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <h5 class="mb-3">Compensation</h5>
                            <ul class="list-unstyled">
                                <li class="mb-2">
                                    <strong>Stipend/Salary:</strong> 
                                    <?php echo !empty($opportunity['stipend_salary']) ? 
                                        htmlspecialchars($opportunity['stipend_salary']) : 'Not specified'; ?>
                                </li>
                                <?php if (!empty($opportunity['benefits'])): ?>
                                <li class="mb-2">
                                    <strong>Benefits:</strong> 
                                    <?php echo nl2br(htmlspecialchars($opportunity['benefits'])); ?>
                                </li>
                                <?php endif; ?>
                            </ul>
                            
                            <div class="mt-4">
                                <?php if ($has_applied): ?>
                                    <a href="my-applications.php" class="btn btn-outline-primary">
                                        <i class="fas fa-list-alt me-1"></i> View My Applications
                                    </a>
                                <?php elseif (!$is_expired): ?>
                                    <a href="apply.php?opportunity_id=<?php echo $opportunity_id; ?>" class="btn btn-primary">
                                        <i class="fas fa-paper-plane me-1"></i> Apply Now
                                    </a>
                                <?php else: ?>
                                    <button class="btn btn-secondary" disabled>
                                        <i class="fas fa-ban me-1"></i> Applications Closed
                                    </button>
                                <?php endif; ?>
                                
                                <button type="button" class="btn btn-outline-secondary ms-2" data-bs-toggle="modal" data-bs-target="#shareModal">
                                    <i class="fas fa-share-alt me-1"></i> Share
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- About the Company -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">About the Company</h6>
                </div>
                <div class="card-body">
                    <div class="d-flex align-items-start">
                        <div class="flex-shrink-0 me-3">
                            <div class="company-logo bg-light p-3 rounded" style="width: 100px; height: 100px; display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-building text-muted" style="font-size: 2.5rem;"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1">
                            <h5 class="mb-1"><?php echo htmlspecialchars($opportunity['company_name']); ?></h5>
                            <p class="text-muted mb-2">
                                <i class="fas fa-map-marker-alt me-1"></i>
                                <?php echo htmlspecialchars($opportunity['location']); ?>
                            </p>
                            <?php if (!empty($opportunity['company_description'])): ?>
                                <p class="mb-0"><?php echo nl2br(htmlspecialchars($opportunity['company_description'])); ?></p>
                            <?php else: ?>
                                <p class="text-muted mb-0">No company description available.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Sidebar -->
        <div class="col-lg-4">
            <!-- Posted By -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Posted By</h6>
                </div>
                <div class="card-body text-center">
                    <div class="mb-3">
                        <img src="<?php echo $base_url . '/assets/images/default-avatar.png'; ?>" 
                            alt="<?php echo htmlspecialchars($opportunity['posted_by_name']); ?>" 
                            class="rounded-circle" 
                            style="width: 80px; height: 80px; object-fit: cover;">
                    </div>
                    <h5 class="mb-1"><?php echo htmlspecialchars($opportunity['posted_by_name']); ?></h5>
                    <p class="text-muted mb-2">
                        <?php echo $opportunity['posted_by'] === $student_id ? 'You' : 'Recruiter'; ?>
                    </p>
                    <div class="small text-muted mb-3">
                        <i class="far fa-clock me-1"></i>
                        Posted <?php echo $post_date->format('M j, Y'); ?>
                    </div>
                    
                    <?php if ($opportunity['posted_by'] !== $student_id): ?>
                        <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#contactModal">
                            <i class="fas fa-envelope me-1"></i> Contact
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Application Status -->
            <?php if ($has_applied): ?>
            <div class="card shadow mb-4 border-left-success">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-success">Your Application</h6>
                </div>
                <div class="card-body">
                    <div class="text-center mb-3">
                        <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                        <h5 class="mb-1">Application Submitted</h5>
                        <p class="text-muted small mb-3">
                            Your application has been received and is under review.
                        </p>
                        <a href="my-applications.php" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-list-alt me-1"></i> View All Applications
                        </a>
                    </div>
                    
                    <hr>
                    
                    <div class="small">
                        <p class="mb-1"><strong>Application Status:</strong> Under Review</p>
                        <p class="mb-1"><strong>Applied On:</strong> 
                            <?php 
                            // This would come from the applications table in a real implementation
                            echo date('M j, Y'); 
                            ?>
                        </p>
                        <p class="mb-0"><strong>Application ID:</strong> #<?php echo str_pad($opportunity_id, 6, '0', STR_PAD_LEFT); ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Similar Opportunities -->
            <?php if (!empty($similar_opportunities)): ?>
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Similar Opportunities</h6>
                </div>
                <div class="card-body">
                    <div class="list-group list-group-flush">
                        <?php foreach ($similar_opportunities as $similar): 
                            $similar_deadline = new DateTime($similar['application_deadline']);
                            $similar_days_left = $today->diff($similar_deadline)->days;
                            $is_similar_expired = $today > $similar_deadline;
                        ?>
                            <a href="view-opportunity.php?id=<?php echo $similar['id']; ?>" class="list-group-item list-group-item-action border-0 px-0 py-3">
                                <div class="d-flex w-100 justify-content-between">
                                    <h6 class="mb-1"><?php echo htmlspecialchars($similar['title']); ?></h6>
                                    <small class="text-<?php echo $is_similar_expired ? 'danger' : ($similar_days_left <= 7 ? 'warning' : 'muted'); ?>">
                                        <?php echo $is_similar_expired ? 'Closed' : "$similar_days_left days left"; ?>
                                    </small>
                                </div>
                                <p class="mb-1 text-muted small">
                                    <?php echo htmlspecialchars($similar['company_name']); ?>
                                    <span class="mx-1">•</span>
                                    <?php echo htmlspecialchars($similar['location']); ?>
                                </p>
                                <div class="d-flex align-items-center">
                                    <span class="badge bg-<?php echo $similar['type'] === 'internship' ? 'info' : 'success'; ?> me-2">
                                        <?php echo ucfirst($similar['type']); ?>
                                    </span>
                                    <small class="text-muted">
                                        <i class="fas fa-users me-1"></i> 
                                        <?php echo $similar['application_count']; ?> 
                                        <?php echo $similar['application_count'] === 1 ? 'application' : 'applications'; ?>
                                    </small>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <a href="opportunities.php" class="btn btn-sm btn-outline-primary w-100 mt-3">
                        View All Opportunities <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Quick Actions -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Quick Actions</h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <?php if ($has_applied): ?>
                            <a href="my-applications.php" class="btn btn-outline-primary text-start">
                                <i class="fas fa-list-alt me-2"></i> View My Applications
                            </a>
                        <?php else: ?>
                            <a href="apply.php?opportunity_id=<?php echo $opportunity_id; ?>" 
                               class="btn btn-<?php echo $is_expired ? 'secondary' : 'primary'; ?> text-start"
                               <?php echo $is_expired ? 'disabled' : ''; ?>>
                                <i class="fas fa-paper-plane me-2"></i> 
                                <?php echo $is_expired ? 'Application Closed' : 'Apply Now'; ?>
                            </a>
                        <?php endif; ?>
                        
                        <button type="button" class="btn btn-outline-secondary text-start" data-bs-toggle="modal" data-bs-target="#saveModal">
                            <i class="far fa-bookmark me-2"></i> Save for Later
                        </button>
                        
                        <button type="button" class="btn btn-outline-secondary text-start" data-bs-toggle="modal" data-bs-target="#shareModal">
                            <i class="fas fa-share-alt me-2"></i> Share Opportunity
                        </button>
                        
                        <button type="button" class="btn btn-outline-danger text-start" data-bs-toggle="modal" data-bs-target="#reportModal">
                            <i class="fas fa-flag me-2"></i> Report Issue
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Share Modal -->
<div class="modal fade" id="shareModal" tabindex="-1" aria-labelledby="shareModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="shareModalLabel">Share This Opportunity</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Share this opportunity with your friends and colleagues:</p>
                
                <div class="input-group mb-3">
                    <input type="text" class="form-control" id="shareLink" 
                           value="<?php echo (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]"; ?>" 
                           readonly>
                    <button class="btn btn-outline-secondary" type="button" id="copyLinkBtn">
                        <i class="far fa-copy"></i>
                    </button>
                </div>
                
                <div class="d-flex justify-content-center gap-3 mt-4">
                    <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]"); ?>" 
                       target="_blank" class="btn btn-primary btn-circle btn-lg" title="Share on Facebook">
                        <i class="fab fa-facebook-f"></i>
                    </a>
                    <a href="https://twitter.com/intent/tweet?url=<?php echo urlencode((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]"); ?>&text=Check%20out%20this%20opportunity%3A%20<?php echo urlencode($opportunity['title'] . ' at ' . $opportunity['company_name']); ?>" 
                       target="_blank" class="btn btn-info btn-circle btn-lg" title="Share on Twitter">
                        <i class="fab fa-twitter"></i>
                    </a>
                    <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?php echo urlencode((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]"); ?>" 
                       target="_blank" class="btn btn-primary btn-circle btn-lg" style="background-color: #0077b5; border-color: #0077b5;" title="Share on LinkedIn">
                        <i class="fab fa-linkedin-in"></i>
                    </a>
                    <a href="mailto:?subject=Check%20out%20this%20opportunity&body=<?php echo urlencode("I found this opportunity that might interest you:\n\n" . $opportunity['title'] . ' at ' . $opportunity['company_name'] . "\n\n" . (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]"); ?>" 
                       class="btn btn-danger btn-circle btn-lg" title="Share via Email">
                        <i class="fas fa-envelope"></i>
                    </a>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Save for Later Modal -->
<div class="modal fade" id="saveModal" tabindex="-1" aria-labelledby="saveModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="saveModalLabel">Save Opportunity</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Save this opportunity to your profile for later reference.</p>
                <div class="mb-3">
                    <label for="saveFolder" class="form-label">Select Folder</label>
                    <select class="form-select" id="saveFolder">
                        <option value="saved">Saved Opportunities</option>
                        <option value="favorites">Favorites</option>
                        <option value="applied">Applied</option>
                        <option value="new">+ Create New Folder</option>
                    </select>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="saveNotification">
                    <label class="form-check-label" for="saveNotification">
                        Remind me before the application deadline
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveOpportunityBtn">Save</button>
            </div>
        </div>
    </div>
</div>

<!-- Report Modal -->
<div class="modal fade" id="reportModal" tabindex="-1" aria-labelledby="reportModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="reportModalLabel">Report This Opportunity</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="reportForm">
                <div class="modal-body">
                    <p>Please let us know what's wrong with this opportunity:</p>
                    
                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="reportReason" id="reasonSpam" value="spam" checked>
                            <label class="form-check-label" for="reasonSpam">
                                Spam or misleading information
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="reportReason" id="reasonScam" value="scam">
                            <label class="form-check-label" for="reasonScam">
                                Scam or fraud
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="reportReason" id="reasonInappropriate" value="inappropriate">
                            <label class="form-check-label" for="reasonInappropriate">
                                Inappropriate content
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="reportReason" id="reasonOther" value="other">
                            <label class="form-check-label" for="reasonOther">
                                Other (please specify)
                            </label>
                        </div>
                    </div>
                    
                    <div class="mb-3" id="otherReasonContainer" style="display: none;">
                        <label for="otherReason" class="form-label">Please provide details</label>
                        <textarea class="form-control" id="otherReason" rows="3"></textarea>
                    </div>
                    
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="anonymousReport">
                        <label class="form-check-label" for="anonymousReport">
                            Submit anonymously
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Submit Report</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Contact Modal -->
<div class="modal fade" id="contactModal" tabindex="-1" aria-labelledby="contactModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="contactModalLabel">Contact Recruiter</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="contactForm">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="contactSubject" class="form-label">Subject</label>
                        <input type="text" class="form-control" id="contactSubject" 
                               value="Regarding: <?php echo htmlspecialchars($opportunity['title']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="contactMessage" class="form-label">Message</label>
                        <textarea class="form-control" id="contactMessage" rows="5" required>Hello <?php echo htmlspecialchars($opportunity['posted_by_name']); ?>,

I came across the <?php echo htmlspecialchars($opportunity['title']); ?> position at <?php echo htmlspecialchars($opportunity['company_name']); ?> and I'm interested in learning more about it.

[Your message here]

Best regards,
[Your Name]</textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="copyToSelf" checked>
                        <label class="form-check-label" for="copyToSelf">
                            Send a copy to myself
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Send Message</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Copy link to clipboard
document.getElementById('copyLinkBtn').addEventListener('click', function() {
    const shareLink = document.getElementById('shareLink');
    shareLink.select();
    document.execCommand('copy');
    
    // Change button text temporarily
    const originalText = this.innerHTML;
    this.innerHTML = '<i class="fas fa-check me-1"></i> Copied!';
    
    // Reset button text after 2 seconds
    setTimeout(() => {
        this.innerHTML = originalText;
    }, 2000);
});

// Toggle "Other" reason textarea
const reportReasons = document.querySelectorAll('input[name="reportReason"]');
const otherReasonContainer = document.getElementById('otherReasonContainer');

reportReasons.forEach(radio => {
    radio.addEventListener('change', function() {
        if (this.value === 'other') {
            otherReasonContainer.style.display = 'block';
        } else {
            otherReasonContainer.style.display = 'none';
        }
    });
});

// Handle save opportunity
document.getElementById('saveOpportunityBtn').addEventListener('click', function() {
    const folder = document.getElementById('saveFolder').value;
    const sendNotification = document.getElementById('saveNotification').checked;
    
    // In a real implementation, you would send this data to the server
    console.log('Saving to folder:', folder, 'with notification:', sendNotification);
    
    // Show success message
    const saveModal = bootstrap.Modal.getInstance(document.getElementById('saveModal'));
    saveModal.hide();
    
    // Show toast notification
    const toast = new bootstrap.Toast(document.getElementById('saveToast'));
    toast.show();
});

// Handle form submissions
document.getElementById('reportForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    // In a real implementation, you would send the report to the server
    console.log('Report submitted');
    
    const reportModal = bootstrap.Modal.getInstance(document.getElementById('reportModal'));
    reportModal.hide();
    
    // Show success message
    const toast = new bootstrap.Toast(document.getElementById('reportToast'));
    toast.show();
});

document.getElementById('contactForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    // In a real implementation, you would send the message to the recruiter
    console.log('Message sent');
    
    const contactModal = bootstrap.Modal.getInstance(document.getElementById('contactModal'));
    contactModal.hide();
    
    // Show success message
    const toast = new bootstrap.Toast(document.getElementById('contactToast'));
    toast.show();
});

// Initialize tooltips
var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
    return new bootstrap.Tooltip(tooltipTriggerEl);
});
</script>

<!-- Toast Notifications -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index: 11">
    <!-- Save Success Toast -->
    <div id="saveToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="toast-header bg-success text-white">
            <strong class="me-auto">Success</strong>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
        <div class="toast-body">
            <i class="fas fa-check-circle me-2"></i>
            Opportunity saved successfully!
        </div>
    </div>
    
    <!-- Report Success Toast -->
    <div id="reportToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="toast-header bg-success text-white">
            <strong class="me-auto">Thank You</strong>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
        <div class="toast-body">
            <i class="fas fa-check-circle me-2"></i>
            Your report has been submitted. We'll review it shortly.
        </div>
    </div>
    
    <!-- Contact Success Toast -->
    <div id="contactToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="toast-header bg-success text-white">
            <strong class="me-auto">Message Sent</strong>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
        <div class="toast-body">
            <i class="fas fa-check-circle me-2"></i>
            Your message has been sent to the recruiter.
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
