<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('admin');

// Get statistics
$stats = getPlacementStats();
$recentActivities = getRecentActivities(5);
$recentOpportunities = getOpportunities(['limit' => 5]);

// Get pending approvals
$pendingOpportunities = [];
$sql = "SELECT o.*, u.username as posted_by_name 
        FROM opportunities o 
        JOIN users u ON o.posted_by = u.id 
        WHERE o.status = 'pending'
        ORDER BY o.created_at DESC";
$result = $conn->query($sql);
if ($result) {
    $pendingOpportunities = $result->fetch_all(MYSQLI_ASSOC);
}

// Get recent users
$recentUsers = [];
$sql = "SELECT u.*, 
               COALESCE(s.first_name, t.first_name) as first_name,
               COALESCE(s.last_name, t.last_name) as last_name,
               COALESCE(s.department, t.department, 'N/A') as department
        FROM users u
        LEFT JOIN students s ON u.id = s.user_id AND u.role = 'student'
        LEFT JOIN teachers t ON u.id = t.user_id AND u.role = 'teacher'
        ORDER BY u.created_at DESC
        LIMIT 5";
$result = $conn->query($sql);
if ($result) {
    $recentUsers = $result->fetch_all(MYSQLI_ASSOC);
}

$pageTitle = "Admin Dashboard";
include '../../includes/header.php';
?>

<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Dashboard</h1>
        <a href="reports.php" class="d-none d-sm-inline-block btn btn-sm btn-primary shadow-sm">
            <i class="fas fa-download fa-sm text-white-50"></i> Generate Report
        </a>
    </div>

    <!-- Content Row -->
    <div class="row">
        <!-- Total Students Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Total Students</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_students']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-user-graduate fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Placed Students Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Placed Students</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['placed_students']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-briefcase fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Placement Percentage Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                Placement Percentage</div>
                            <div class="row no-gutters align-items-center">
                                <div class="col-auto">
                                    <div class="h5 mb-0 mr-3 font-weight-bold text-gray-800"><?php echo $stats['placement_percentage']; ?>%</div>
                                </div>
                                <div class="col">
                                    <div class="progress progress-sm mr-2">
                                        <div class="progress-bar bg-info" role="progressbar" 
                                             style="width: <?php echo $stats['placement_percentage']; ?>%" 
                                             aria-valuenow="<?php echo $stats['placement_percentage']; ?>" 
                                             aria-valuemin="0" 
                                             aria-valuemax="100"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-percent fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Active Opportunities Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                Active Opportunities</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['active_opportunities']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clipboard-list fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Content Row -->
    <div class="row">
        <!-- Pending Approvals -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Pending Approvals</h6>
                    <div class="dropdown no-arrow">
                        <a class="dropdown-toggle" href="#" role="button" id="dropdownMenuLink" 
                           data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <i class="fas fa-ellipsis-v fa-sm fa-fw text-gray-400"></i>
                        </a>
                        <div class="dropdown-menu dropdown-menu-right shadow animated--fade-in" aria-labelledby="dropdownMenuLink">
                            <a class="dropdown-item" href="opportunities.php?status=pending">View All</a>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (count($pendingOpportunities) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-bordered" width="100%" cellspacing="0">
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Company</th>
                                        <th>Posted By</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pendingOpportunities as $opportunity): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($opportunity['title']); ?></td>
                                            <td><?php echo htmlspecialchars($opportunity['company_name']); ?></td>
                                            <td><?php echo htmlspecialchars($opportunity['posted_by_name']); ?></td>
                                            <td>
                                                <a href="opportunity_view.php?id=<?php echo $opportunity['id']; ?>" class="btn btn-sm btn-info">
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
                            <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                            <p class="mb-0">No pending approvals</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Activities -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Recent Activities</h6>
                </div>
                <div class="card-body">
                    <div class="activity-feed">
                        <?php if (count($recentActivities) > 0): ?>
                            <?php foreach ($recentActivities as $activity): ?>
                                <div class="mb-3 pb-3 border-bottom">
                                    <div class="d-flex justify-content-between">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($activity['title']); ?></h6>
                                        <small class="text-muted"><?php echo formatDate($activity['created_at'], 'M d, Y h:i A'); ?></small>
                                    </div>
                                    <p class="mb-1"><?php echo htmlspecialchars($activity['description']); ?></p>
                                    <?php if ($activity['type'] === 'opportunity'): ?>
                                        <a href="opportunity_view.php?id=<?php echo $activity['id']; ?>" class="btn btn-sm btn-outline-primary">View Details</a>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            <div class="text-center mt-3">
                                <a href="activity_logs.php" class="btn btn-sm btn-primary">View All Activities</a>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fas fa-info-circle fa-3x text-muted mb-3"></i>
                                <p class="mb-0">No recent activities</p>
                            </div>
                        <?php endif; ?>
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
                    <?php if (count($recentOpportunities) > 0): ?>
                        <div class="list-group">
                            <?php foreach ($recentOpportunities as $opportunity): ?>
                                <a href="opportunity_view.php?id=<?php echo $opportunity['id']; ?>" 
                                   class="list-group-item list-group-item-action flex-column align-items-start">
                                    <div class="d-flex w-100 justify-content-between">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($opportunity['title']); ?></h6>
                                        <small class="text-<?php echo $opportunity['type'] === 'internship' ? 'info' : 'success'; ?>">
                                            <?php echo ucfirst($opportunity['type']); ?>
                                        </small>
                                    </div>
                                    <p class="mb-1"><?php echo htmlspecialchars($opportunity['company_name']); ?></p>
                                    <small class="text-muted">
                                        <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($opportunity['location']); ?> • 
                                        <i class="fas fa-calendar-alt"></i> Apply by <?php echo formatDate($opportunity['application_deadline'], 'M d, Y'); ?>
                                    </small>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
                            <p class="mb-0">No opportunities found</p>
                            <a href="opportunity_add.php" class="btn btn-primary mt-2">Add New Opportunity</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Users -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Recent Users</h6>
                    <a href="users.php" class="btn btn-sm btn-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php if (count($recentUsers) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-bordered" width="100%" cellspacing="0">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th>Department</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentUsers as $user): 
                                        $roleBadgeClass = [
                                            'admin' => 'danger',
                                            'teacher' => 'success',
                                            'student' => 'primary'
                                        ][$user['role']] ?? 'secondary';
                                    ?>
                                        <tr>
                                            <td>
                                                <a href="user_view.php?id=<?php echo $user['id']; ?>">
                                                    <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>
                                                </a>
                                            </td>
                                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $roleBadgeClass; ?>">
                                                    <?php echo ucfirst($user['role']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($user['department']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-users fa-3x text-muted mb-3"></i>
                            <p class="mb-0">No users found</p>
                            <a href="user_add.php" class="btn btn-primary mt-2">Add New User</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Department-wise Stats -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Department-wise Placement Statistics</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered" width="100%" cellspacing="0">
                            <thead>
                                <tr>
                                    <th>Department</th>
                                    <th>Total Students</th>
                                    <th>Placed Students</th>
                                    <th>Placement %</th>
                                    <th>Progress</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($stats['department_stats'] as $dept): 
                                    $placementPercentage = $dept['total_students'] > 0 
                                        ? round(($dept['placed_students'] / $dept['total_students']) * 100, 2) 
                                        : 0;
                                    $progressColor = '';
                                    
                                    if ($placementPercentage >= 80) {
                                        $progressColor = 'bg-success';
                                    } elseif ($placementPercentage >= 50) {
                                        $progressColor = 'bg-info';
                                    } elseif ($placementPercentage > 0) {
                                        $progressColor = 'bg-warning';
                                    } else {
                                        $progressColor = 'bg-danger';
                                    }
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($dept['department']); ?></td>
                                        <td><?php echo $dept['total_students']; ?></td>
                                        <td><?php echo $dept['placed_students']; ?></td>
                                        <td><?php echo $placementPercentage; ?>%</td>
                                        <td>
                                            <div class="progress">
                                                <div class="progress-bar <?php echo $progressColor; ?>" 
                                                     role="progressbar" 
                                                     style="width: <?php echo $placementPercentage; ?>%" 
                                                     aria-valuenow="<?php echo $placementPercentage; ?>" 
                                                     aria-valuemin="0" 
                                                     aria-valuemax="100">
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
