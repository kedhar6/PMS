<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('student');

// $student_id refers to the logged-in user's id (users.id)
$user_id = $_SESSION['user_id'];

// Resolve the student's internal id from `students` table (students.id)
$student_internal_id = null;
$sql = "SELECT id FROM students WHERE user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $student_internal_id = $row['id'];
}
// Keep a variable named $student_id for compatibility in functions that expect users.id
$student_id = $user_id;

// Get student details
$student = [];
$sql = "SELECT s.*, u.email, u.username 
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        WHERE s.user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $student = $result->fetch_assoc();
}

// Get student's applications
$applications = getStudentApplications($student_id);
$recentApplications = array_slice($applications, 0, 3);

// Get recommended opportunities based on student's department and skills
$recommendedOpportunities = [];
$department = $student['department'] ?? '';
$skills = !empty($student['skills']) ? explode(',', $student['skills']) : [];

if (!empty($department)) {
    $sql = "SELECT o.*, 
                   (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id) as application_count,
                   (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id AND a.student_id = ?) as has_applied
            FROM opportunities o 
            WHERE (o.department = ? OR o.department IS NULL OR o.department = '')
            AND o.status = 'approved' 
            AND o.application_deadline >= CURDATE()
            ORDER BY o.created_at DESC 
            LIMIT 3";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $student_id, $department);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result) {
        $recommendedOpportunities = $result->fetch_all(MYSQLI_ASSOC);
    }
}

// Get recent announcements
$announcements = [];
$sql = "SELECT a.*, u.username as posted_by_name 
        FROM announcements a 
        JOIN users u ON a.posted_by = u.id 
        ORDER BY a.created_at DESC 
        LIMIT 5";
$result = $conn->query($sql);
if ($result) {
    $announcements = $result->fetch_all(MYSQLI_ASSOC);
}

// Get upcoming deadlines (opportunities with approaching deadlines)
$upcomingDeadlines = [];
$sql = "SELECT o.*, 
               (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id) as application_count,
               (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id AND a.student_id = ?) as has_applied
        FROM opportunities o 
        WHERE o.status = 'approved' 
        AND o.application_deadline BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
        ORDER BY o.application_deadline ASC 
        LIMIT 3";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result) {
    $upcomingDeadlines = $result->fetch_all(MYSQLI_ASSOC);
}

// Get student's internships (internships.student_id stores `students.id`)
$internships = [];
if ($student_internal_id !== null) {
    $internships = getStudentInternships($student_internal_id);
}
$recentInternships = array_slice($internships, 0, 2);

// Calculate statistics
$stats = [
    'total_applications' => count($applications),
    'pending_applications' => 0,
    'selected_applications' => 0,
    'rejected_applications' => 0,
    'completed_internships' => 0,
    'ongoing_internships' => 0
];

foreach ($applications as $app) {
    if ($app['status'] === 'applied') $stats['pending_applications']++;
    if ($app['status'] === 'selected') $stats['selected_applications']++;
    if ($app['status'] === 'rejected') $stats['rejected_applications']++;
}

foreach ($internships as $internship) {
    if ($internship['status'] === 'completed') $stats['completed_internships']++;
    if ($internship['status'] === 'ongoing') $stats['ongoing_internships']++;
}

$pageTitle = "Student Dashboard";
include '../../includes/header.php';
?>

<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Student Dashboard</h1>
        <a href="opportunities.php" class="d-none d-sm-inline-block btn btn-sm btn-primary shadow-sm">
            <i class="fas fa-search fa-sm text-white-50"></i> Browse Opportunities
        </a>
    </div>

    <!-- Welcome Card -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col-auto me-3">
                            <img src="<?php echo !empty($student['profile_pic']) ? htmlspecialchars($student['profile_pic']) : $base_url . '/assets/images/default-avatar.png'; ?>" 
                                 class="rounded-circle" width="80" height="80" alt="Profile Picture">
                        </div>
                        <div class="col mr-2">
                            <div class="h5 font-weight-bold text-primary mb-1">
                                Welcome back, <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>!
                            </div>
                            <div class="text-muted mb-2">
                                <i class="fas fa-id-card me-1"></i> <?php echo htmlspecialchars($student['enrollment_no']); ?>
                                <span class="mx-2">•</span>
                                <i class="fas fa-university me-1"></i> <?php echo htmlspecialchars($student['department']); ?>, Semester <?php echo $student['semester']; ?>
                            </div>
                            <div class="text-muted">
                                <i class="fas fa-envelope me-1"></i> <?php echo htmlspecialchars($student['email']); ?>
                                <span class="mx-2">•</span>
                                <i class="fas fa-calendar me-1"></i> Member since: 
                                <?php 
                                if (!empty($student['created_at'])) {
                                    echo formatDate($student['created_at'], 'M d, Y'); 
                                } else {
                                    echo 'Recently';
                                }
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <a href="<?php echo $base_url; ?>/profile.php" class="btn btn-primary">
                                <i class="fas fa-user-edit me-1"></i> Edit Profile
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="row">
        <!-- Total Applications Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Total Applications</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_applications']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-file-alt fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Selected Applications Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Selected Applications</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['selected_applications']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-check-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pending Applications Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                Pending Applications</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['pending_applications']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clock fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Ongoing Internships Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                Ongoing Internships</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['ongoing_internships']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-briefcase fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Content Row -->
    <div class="row">
        <!-- Recent Applications -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Recent Applications</h6>
                    <a href="applications.php" class="btn btn-sm btn-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php if (count($recentApplications) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-bordered" width="100%" cellspacing="0">
                                <thead>
                                    <tr>
                                        <th>Opportunity</th>
                                        <th>Company</th>
                                        <th>Status</th>
                                        <th>Applied On</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentApplications as $app): 
                                        $statusClass = [
                                            'applied' => 'bg-primary',
                                            'shortlisted' => 'bg-info',
                                            'selected' => 'bg-success',
                                            'rejected' => 'bg-danger'
                                        ][$app['status']] ?? 'bg-secondary';
                                    ?>
                                        <tr>
                                            <td>
                                                <a href="application_view.php?id=<?php echo $app['id']; ?>">
                                                    <?php echo htmlspecialchars($app['title']); ?>
                                                </a>
                                            </td>
                                            <td><?php echo htmlspecialchars($app['company_name']); ?></td>
                                            <td>
                                                <span class="badge <?php echo $statusClass; ?>">
                                                    <?php echo ucfirst($app['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo formatDate($app['applied_at'], 'M d, Y'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-file-alt fa-3x text-muted mb-3"></i>
                            <p class="mb-0">You haven't applied to any opportunities yet.</p>
                            <a href="opportunities.php" class="btn btn-primary mt-2">Browse Opportunities</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recommended Opportunities -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-star me-1"></i> Recommended for You
                    </h6>
                    <a href="opportunities.php" class="btn btn-sm btn-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php if (count($recommendedOpportunities) > 0): ?>
                        <div class="list-group">
                            <?php foreach ($recommendedOpportunities as $opp): ?>
                                <a href="opportunity_view.php?id=<?php echo $opp['id']; ?>" 
                                   class="list-group-item list-group-item-action flex-column align-items-start">
                                    <div class="d-flex w-100 justify-content-between">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($opp['title']); ?></h6>
                                        <small class="text-<?php echo $opp['type'] === 'internship' ? 'info' : 'success'; ?>">
                                            <?php echo ucfirst($opp['type']); ?>
                                        </small>
                                    </div>
                                    <p class="mb-1"><?php echo htmlspecialchars($opp['company_name']); ?></p>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-muted">
                                            <i class="fas fa-users me-1"></i> 
                                            <?php echo $opp['application_count']; ?> applications
                                        </small>
                                        <small class="text-muted">
                                            <i class="fas fa-calendar-alt me-1"></i> 
                                            Apply by <?php echo formatDate($opp['application_deadline'], 'M d, Y'); ?>
                                        </small>
                                    </div>
                                    <?php if ($opp['has_applied'] > 0): ?>
                                        <span class="position-absolute top-0 end-0 mt-2 me-2 badge bg-success">
                                            <i class="fas fa-check me-1"></i> Applied
                                        </span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-star fa-3x text-muted mb-3"></i>
                            <p class="mb-0">No recommended opportunities found.</p>
                            <p class="small">Complete your profile to get better recommendations.</p>
                            <a href="profile.php" class="btn btn-primary mt-2">Complete Profile</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Second Content Row -->
    <div class="row">
        <!-- Announcements -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-bullhorn me-1"></i> Announcements
                    </h6>
                </div>
                <div class="card-body">
                    <?php if (empty($announcements)): ?>
                        <p class="text-muted mb-0">No announcements at the moment.</p>
                    <?php else: ?>
                        <div class="list-group">
                            <?php foreach (array_slice($announcements, 0, 3) as $announcement): ?>
                                <div class="list-group-item">
                                    <h6 class="mb-1"><?php echo htmlspecialchars($announcement['title']); ?></h6>
                                    <p class="mb-1 small"><?php echo htmlspecialchars(substr($announcement['message'], 0, 100)); ?>...</p>
                                    <small class="text-muted">
                                        <?php echo date('M d, Y', strtotime($announcement['created_at'])); ?>
                                    </small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Upcoming Deadlines -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-warning">
                        <i class="fas fa-exclamation-circle me-1"></i> Upcoming Deadlines
                    </h6>
                    <a href="opportunities.php?sort=deadline" class="btn btn-sm btn-warning">View All</a>
                </div>
                <div class="card-body">
                    <?php if (count($upcomingDeadlines) > 0): ?>
                        <div class="list-group">
                            <?php foreach ($upcomingDeadlines as $opp): 
                                $daysLeft = floor((strtotime($opp['application_deadline']) - time()) / (60 * 60 * 24));
                                $deadlineClass = $daysLeft <= 3 ? 'text-danger' : 'text-warning';
                            ?>
                                <a href="opportunity_view.php?id=<?php echo $opp['id']; ?>" 
                                   class="list-group-item list-group-item-action">
                                    <div class="d-flex w-100 justify-content-between">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($opp['title']); ?></h6>
                                        <small class="<?php echo $deadlineClass; ?>">
                                            <i class="fas fa-hourglass-half me-1"></i>
                                            <?php echo $daysLeft > 0 ? "$daysLeft days left" : 'Today'; ?>
                                        </small>
                                    </div>
                                    <p class="mb-1"><?php echo htmlspecialchars($opp['company_name']); ?></p>
                                    <small class="text-muted">
                                        <i class="fas fa-calendar-day me-1"></i> 
                                        Deadline: <?php echo formatDate($opp['application_deadline'], 'F d, Y'); ?>
                                    </small>
                                    <?php if ($opp['has_applied'] > 0): ?>
                                        <span class="position-absolute top-0 end-0 mt-2 me-2 badge bg-success">
                                            <i class="fas fa-check me-1"></i> Applied
                                        </span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                            <p class="mb-0">No upcoming deadlines in the next 7 days.</p>
                            <a href="opportunities.php" class="btn btn-primary mt-2">Browse All Opportunities</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- My Internships -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-briefcase me-1"></i> My Internships
                    </h6>
                    <a href="internships.php" class="btn btn-sm btn-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php if (count($recentInternships) > 0): ?>
                        <div class="list-group">
                            <?php foreach ($recentInternships as $internship): 
                                $statusClass = [
                                    'ongoing' => 'bg-primary',
                                    'completed' => 'bg-success',
                                    'verified' => 'bg-success',
                                    'pending' => 'bg-warning'
                                ][$internship['status']] ?? 'bg-secondary';
                                
                                $currentStatus = $internship['status'] === 'verified' ? 'Completed & Verified' : ucfirst($internship['status']);
                            ?>
                                <div class="list-group-item">
                                    <div class="d-flex w-100 justify-content-between">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($internship['position']); ?></h6>
                                        <span class="badge <?php echo $statusClass; ?>">
                                            <?php echo $currentStatus; ?>
                                        </span>
                                    </div>
                                    <p class="mb-1">
                                        <?php echo htmlspecialchars($internship['company_name']); ?>
                                        <span class="text-muted">•</span>
                                        <?php echo ucfirst($internship['internship_type'] ?? 'Onsite'); ?>
                                        <span class="text-muted">•</span>
                                        <?php echo formatDate($internship['start_date'], 'M Y'); ?> - 
                                        <?php 
                                        if ($internship['status'] === 'ongoing') {
                                            echo 'Present';
                                        } else {
                                            echo formatDate($internship['end_date'], 'M Y');
                                        }
                                        ?>
                                    </p>
                                    <div class="mt-2">
                                        <a href="<?php echo $base_url; ?>/modules/student/internship_edit.php?id=<?php echo $internship['id']; ?>" 
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-edit me-1"></i>Edit
                                        </a>
                                    </div>
                                    <div class="mt-2 d-flex gap-2">
                                        <?php if (!empty($internship['certificate_path'])): ?>
                                            <a href="<?php echo $base_url . '/' . htmlspecialchars($internship['certificate_path']); ?>" 
                                               target="_blank" class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-file-pdf me-1"></i> View Certificate
                                            </a>
                                        <?php endif; ?>
                                        <a href="<?php echo $base_url; ?>/modules/student/internship_edit.php?id=<?php echo $internship['id']; ?>" 
                                           class="btn btn-sm btn-outline-warning">
                                            <i class="fas fa-edit me-1"></i> Edit
                                        </a>
                                        <a href="<?php echo $base_url; ?>/modules/student/internship_delete.php?id=<?php echo $internship['id']; ?>" 
                                           class="btn btn-sm btn-outline-danger"
                                           onclick="return confirm('Are you sure you want to delete this internship?');">
                                            <i class="fas fa-trash me-1"></i> Delete
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if (count($internships) > count($recentInternships)): ?>
                            <div class="text-center mt-3">
                                <a href="internships.php" class="btn btn-sm btn-outline-primary">
                                    View All <?php echo count($internships); ?> Internships
                                </a>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-briefcase fa-3x text-muted mb-3"></i>
                            <p class="mb-0">You haven't added any internships yet.</p>
                            <p class="small">Add your internships to build your profile.</p>
                            <a href="<?php echo $base_url; ?>/modules/student/internship_add.php" class="btn btn-primary mt-2">
                                <i class="fas fa-plus me-1"></i> Add Internship
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Quick Actions</h6>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-md-3 mb-3">
                            <a href="opportunities.php" class="btn btn-primary btn-icon-split">
                                <span class="icon text-white-50">
                                    <i class="fas fa-search"></i>
                                </span>
                                <span class="text">Browse Opportunities</span>
                            </a>
                        </div>
                        <div class="col-md-3 mb-3">
                            <a href="<?php echo $base_url; ?>/profile.php#resume" class="btn btn-success btn-icon-split">
                                <span class="icon text-white-50">
                                    <i class="fas fa-file-alt"></i>
                                </span>
                                <span class="text">Build Resume</span>
                            </a>
                        </div>
                        <div class="col-md-3 mb-3">
                            <a href="<?php echo $base_url; ?>/modules/student/internship_add.php" class="btn btn-info btn-icon-split">
                                <span class="icon text-white-50">
                                    <i class="fas fa-plus"></i>
                                </span>
                                <span class="text">Add Internship</span>
                            </a>
                        </div>
                        <div class="col-md-3 mb-3">
                            <a href="<?php echo $base_url; ?>/profile.php" class="btn btn-secondary btn-icon-split">
                                <span class="icon text-white-50">
                                    <i class="fas fa-user"></i>
                                </span>
                                <span class="text">Update Profile</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
