<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('teacher');

// Get teacher ID
$teacher_id = $_SESSION['user_id'];

// Get teacher details
$teacher = [];
$sql = "SELECT t.*, u.email, u.username 
        FROM teachers t 
        JOIN users u ON t.user_id = u.id 
        WHERE t.user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $teacher = $result->fetch_assoc();
}

// Get teacher's posted opportunities
$opportunities = [];
$sql = "SELECT o.*, 
               (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id) as application_count,
               (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id AND a.status = 'selected') as selected_count
        FROM opportunities o 
        WHERE o.posted_by = ? 
        ORDER BY o.created_at DESC 
        LIMIT 5";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result) {
    $opportunities = $result->fetch_all(MYSQLI_ASSOC);
}

// Get recent applications for teacher's opportunities
$recentApplications = [];
$sql = "SELECT a.*, o.title as opportunity_title, o.company_name,
               s.first_name, s.last_name, s.enrollment_no, s.department, s.semester
        FROM applications a
        JOIN opportunities o ON a.opportunity_id = o.id
        JOIN students s ON a.student_id = s.user_id
        WHERE o.posted_by = ?
        ORDER BY a.applied_at DESC
        LIMIT 5";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result) {
    $recentApplications = $result->fetch_all(MYSQLI_ASSOC);
}

// Get statistics
$stats = [
    'total_opportunities' => 0,
    'total_applications' => 0,
    'selected_students' => 0,
    'pending_verifications' => 0
];

// Total opportunities posted
$sql = "SELECT COUNT(*) as count FROM opportunities WHERE posted_by = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$stats['total_opportunities'] = $result['count'];

// Total applications received
$sql = "SELECT COUNT(*) as count 
        FROM applications a
        JOIN opportunities o ON a.opportunity_id = o.id
        WHERE o.posted_by = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$stats['total_applications'] = $result['count'];

// Total selected students
$sql = "SELECT COUNT(*) as count 
        FROM applications a
        JOIN opportunities o ON a.opportunity_id = o.id
        WHERE o.posted_by = ? AND a.status = 'selected'";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$stats['selected_students'] = $result['count'];

// Pending internship verifications
$sql = "SELECT COUNT(*) as count 
        FROM internships i
        JOIN students s ON i.student_id = s.user_id
        WHERE s.department = ? AND i.status = 'pending'";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $teacher['department']);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$stats['pending_verifications'] = $result['count'];

// Get statistics
$total_students = $conn->query("SELECT COUNT(*) as count FROM students")->fetch_assoc()['count'];
$students_with_internships = $conn->query("SELECT COUNT(DISTINCT student_id) as count FROM internships")->fetch_assoc()['count'];
$total_companies = $conn->query("SELECT COUNT(DISTINCT company_name) as count FROM internships")->fetch_assoc()['count'];

$pageTitle = "Teacher Dashboard";
include '../../includes/header.php';
?>

<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Teacher Dashboard</h1>
        <div>
            <a href="<?php echo $base_url; ?>/modules/teacher/announcements.php" class="d-none d-sm-inline-block btn btn-sm btn-warning shadow-sm me-2">
                <i class="fas fa-bullhorn fa-sm text-white-50"></i> Announcements
            </a>
            <a href="<?php echo $base_url; ?>/modules/teacher/students.php" class="d-none d-sm-inline-block btn btn-sm btn-info shadow-sm me-2">
                <i class="fas fa-users fa-sm text-white-50"></i> View All Students
            </a>
            <a href="opportunity_add.php" class="d-none d-sm-inline-block btn btn-sm btn-primary shadow-sm">
                <i class="fas fa-plus fa-sm text-white-50"></i> Post New Opportunity
            </a>
        </div>
    </div>

    <!-- Welcome Card -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="h5 font-weight-bold text-primary mb-1">
                                Welcome back, <?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?>!
                            </div>
                            <div class="text-muted">
                                <i class="fas fa-university me-1"></i> <?php echo htmlspecialchars($teacher['department']); ?> Department
                                <span class="mx-2">•</span>
                                <i class="fas fa-envelope me-1"></i> <?php echo htmlspecialchars($teacher['email']); ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-chalkboard-teacher fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="row">
        <!-- Total Opportunities Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Posted Opportunities</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_opportunities']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clipboard-list fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Total Applications Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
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

        <!-- Selected Students Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                Selected Students</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['selected_students']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-user-check fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pending Verifications Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                Pending Verifications</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['pending_verifications']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clock fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Total Students Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                Total Students</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $total_students; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-users fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Students with Internships Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                With Internships</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $students_with_internships; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-briefcase fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Total Companies Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-secondary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">
                                Companies</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $total_companies; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-building fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Content Row -->
    <div class="row">
        <!-- Recent Opportunities -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Recent Opportunities</h6>
                    <a href="opportunities.php" class="btn btn-sm btn-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php if (count($opportunities) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-bordered" width="100%" cellspacing="0">
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Company</th>
                                        <th>Applications</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($opportunities as $opp): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($opp['title']); ?></td>
                                            <td><?php echo htmlspecialchars($opp['company_name']); ?></td>
                                            <td>
                                                <span class="badge bg-primary"><?php echo $opp['application_count']; ?> Total</span>
                                                <?php if ($opp['selected_count'] > 0): ?>
                                                    <span class="badge bg-success"><?php echo $opp['selected_count']; ?> Selected</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="opportunity_view.php?id=<?php echo $opp['id']; ?>" class="btn btn-sm btn-info">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
                            <p class="mb-0">You haven't posted any opportunities yet.</p>
                            <a href="opportunity_add.php" class="btn btn-primary mt-2">Post Your First Opportunity</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Applications -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Recent Applications</h6>
                    <a href="applications.php" class="btn btn-sm btn-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php if (count($recentApplications) > 0): ?>
                        <div class="list-group">
                            <?php foreach ($recentApplications as $app): 
                                $statusBadgeClass = [
                                    'applied' => 'bg-primary',
                                    'shortlisted' => 'bg-info',
                                    'selected' => 'bg-success',
                                    'rejected' => 'bg-danger'
                                ][$app['status']] ?? 'bg-secondary';
                            ?>
                                <a href="application_view.php?id=<?php echo $app['id']; ?>" 
                                   class="list-group-item list-group-item-action flex-column align-items-start">
                                    <div class="d-flex w-100 justify-content-between">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($app['first_name'] . ' ' . $app['last_name']); ?></h6>
                                        <span class="badge <?php echo $statusBadgeClass; ?>">
                                            <?php echo ucfirst($app['status']); ?>
                                        </span>
                                    </div>
                                    <p class="mb-1">
                                        <?php echo htmlspecialchars($app['opportunity_title']); ?>
                                        <small class="text-muted">at <?php echo htmlspecialchars($app['company_name']); ?></small>
                                    </p>
                                    <small class="text-muted">
                                        <i class="fas fa-calendar-alt"></i> 
                                        Applied on <?php echo formatDate($app['applied_at'], 'M d, Y h:i A'); ?>
                                    </small>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-file-alt fa-3x text-muted mb-3"></i>
                            <p class="mb-0">No applications found for your opportunities.</p>
                            <p class="small">When students apply to your opportunities, they'll appear here.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Pending Verifications -->
    <?php if ($stats['pending_verifications'] > 0): ?>
        <div class="row">
            <div class="col-12">
                <div class="card shadow mb-4">
                    <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                        <h6 class="m-0 font-weight-bold text-warning">
                            <i class="fas fa-clock me-1"></i> Pending Internship Verifications
                        </h6>
                        <a href="verifications.php" class="btn btn-sm btn-warning">View All</a>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            You have <strong><?php echo $stats['pending_verifications']; ?> internship(s)</strong> waiting for your verification.
                            Please review and verify them at your earliest convenience.
                        </div>
                        <div class="text-center mt-2">
                            <a href="verifications.php" class="btn btn-warning">
                                <i class="fas fa-check-circle me-1"></i> Review Verifications
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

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
                            <a href="opportunity_add.php" class="btn btn-primary btn-icon-split">
                                <span class="icon text-white-50">
                                    <i class="fas fa-plus"></i>
                                </span>
                                <span class="text">Post Opportunity</span>
                            </a>
                        </div>
                        <div class="col-md-3 mb-3">
                            <a href="students.php" class="btn btn-success btn-icon-split">
                                <span class="icon text-white-50">
                                    <i class="fas fa-user-graduate"></i>
                                </span>
                                <span class="text">View Students</span>
                            </a>
                        </div>
                        <div class="col-md-3 mb-3">
                            <a href="reports.php" class="btn btn-info btn-icon-split">
                                <span class="icon text-white-50">
                                    <i class="fas fa-chart-bar"></i>
                                </span>
                                <span class="text">View Reports</span>
                            </a>
                        </div>
                        <div class="col-md-3 mb-3">
                            <a href="<?php echo $base_url; ?>/profile.php" class="btn btn-secondary btn-icon-split">
                                <span class="icon text-white-50">
                                    <i class="fas fa-user"></i>
                                </span>
                                <span class="text">Edit Profile</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
