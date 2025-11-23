<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('student');

$student_id = $_SESSION['user_id'];

// Get filter and search parameters
$status = $_GET['status'] ?? 'all';
$type = $_GET['type'] ?? 'all';
$search = $_GET['search'] ?? '';
$sort = $_GET['sort'] ?? 'recent';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Build base query
$query = "SELECT a.*, o.title, o.company_name, o.type as opportunity_type, o.application_deadline,
                 o.location, o.status as opportunity_status, o.posted_by,
                 (SELECT username FROM users WHERE id = o.posted_by) as posted_by_name
          FROM applications a
          JOIN opportunities o ON a.opportunity_id = o.id
          WHERE a.student_id = ?";

$count_query = "SELECT COUNT(*) as total 
                FROM applications a 
                JOIN opportunities o ON a.opportunity_id = o.id 
                WHERE a.student_id = ?";

$params = [$student_id];
$count_params = [$student_id];
$types = 'i';

// Add status filter
if ($status !== 'all') {
    $query .= " AND a.status = ?";
    $count_query .= " AND a.status = ?";
    $params[] = $status;
    $count_params[] = $status;
    $types .= 's';
}

// Add type filter
if ($type !== 'all') {
    $query .= " AND o.type = ?";
    $count_query .= " AND o.type = ?";
    $params[] = $type;
    $count_params[] = $type;
    $types .= 's';
}

// Add search
if (!empty($search)) {
    $search_term = "%$search%";
    $query .= " AND (o.title LIKE ? OR o.company_name LIKE ?)";
    $count_query .= " AND (o.title LIKE ? OR o.company_name LIKE ?)";
    $params[] = $search_term;
    $params[] = $search_term;
    $count_params[] = $search_term;
    $count_params[] = $search_term;
    $types .= 'ss';
}

// Add sorting
switch ($sort) {
    case 'oldest':
        $query .= " ORDER BY a.applied_at ASC";
        break;
    case 'deadline':
        $query .= " ORDER BY o.application_deadline ASC";
        break;
    case 'recent':
    default:
        $query .= " ORDER BY a.applied_at DESC";
        break;
}

// Add pagination
$query .= " LIMIT ? OFFSET ?";
$params[] = $per_page;
$params[] = $offset;
$types .= 'ii';

// Prepare and execute the query
$stmt = $conn->prepare($query);
$count_stmt = $conn->prepare($count_query);

// Bind parameters dynamically
$bind_names = [$types];
for ($i = 0; $i < count($params); $i++) {
    $bind_name = 'bind' . $i;
    $$bind_name = $params[$i];
    $bind_names[] = &$$bind_name;
}

call_user_func_array(array($stmt, 'bind_param'), $bind_names);

// Bind count parameters
$count_bind_names = [substr($types, 0, -2)]; // Remove the 'ii' for LIMIT and OFFSET
for ($i = 0; $i < count($count_params); $i++) {
    $bind_name = 'count_bind' . $i;
    $$bind_name = $count_params[$i];
    $count_bind_names[] = &$$bind_name;
}

if (!empty($count_bind_names)) {
    call_user_func_array(array($count_stmt, 'bind_param'), $count_bind_names);
}

$stmt->execute();
$result = $stmt->get_result();
$applications = $result->fetch_all(MYSQLI_ASSOC);

// Get total count for pagination
$count_stmt->execute();
$total_result = $count_stmt->get_result();
$total_row = $total_result->fetch_assoc();
$total_applications = $total_row['total'];
$total_pages = ceil($total_applications / $per_page);

// Get application status counts for filters
$status_counts = [
    'all' => 0,
    'applied' => 0,
    'shortlisted' => 0,
    'interview' => 0,
    'selected' => 0,
    'rejected' => 0
];

$status_query = "SELECT status, COUNT(*) as count 
                 FROM applications 
                 WHERE student_id = ? 
                 GROUP BY status";
$stmt = $conn->prepare($status_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$status_result = $stmt->get_result();

while ($row = $status_result->fetch_assoc()) {
    $status_counts[$row['status']] = (int)$row['count'];
    $status_counts['all'] += (int)$row['count'];
}

// Get opportunity type counts for filters
$type_counts = [
    'all' => $status_counts['all'],
    'internship' => 0,
    'job' => 0
];

$type_query = "SELECT o.type, COUNT(*) as count 
               FROM applications a
               JOIN opportunities o ON a.opportunity_id = o.id
               WHERE a.student_id = ? 
               GROUP BY o.type";
$stmt = $conn->prepare($type_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$type_result = $stmt->get_result();

while ($row = $type_result->fetch_assoc()) {
    $type_counts[$row['type']] = (int)$row['count'];
}

$pageTitle = "My Applications";
include '../../includes/header.php';
?>

<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">My Applications</h1>
        <a href="opportunities.php" class="d-none d-sm-inline-block btn btn-sm btn-primary shadow-sm">
            <i class="fas fa-search me-1"></i> Find Opportunities
        </a>
    </div>

    <!-- Stats Cards -->
    <div class="row mb-4">
        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Total Applications</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $status_counts['all']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clipboard-list fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Selected</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $status_counts['selected']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-check-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                In Process</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo $status_counts['applied'] + $status_counts['shortlisted'] + $status_counts['interview']; ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-sync fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                Interview</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $status_counts['interview']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-comments fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-danger shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                                Rejected</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $status_counts['rejected']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-times-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-secondary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">
                                Response Rate</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php 
                                $total_responses = $status_counts['selected'] + $status_counts['rejected'] + $status_counts['interview'] + $status_counts['shortlisted'];
                                $response_rate = $status_counts['all'] > 0 ? round(($total_responses / $status_counts['all']) * 100) : 0;
                                echo $response_rate . '%';
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-percent fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters and Search -->
    <div class="card shadow mb-4">
        <div class="card-body">
            <form action="" method="get" class="row g-3">
                <div class="col-md-4">
                    <label for="search" class="form-label">Search</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="search" name="search" 
                               placeholder="Search by company or position..." 
                               value="<?php echo htmlspecialchars($search); ?>">
                        <button class="btn btn-outline-secondary" type="submit">
                            <i class="fas fa-search"></i>
                        </button>
                    </div>
                </div>
                
                <div class="col-md-2">
                    <label for="status" class="form-label">Status</label>
                    <select name="status" id="status" class="form-select" onchange="this.form.submit()">
                        <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>
                            All Statuses (<?php echo $status_counts['all']; ?>)
                        </option>
                        <option value="applied" <?php echo $status === 'applied' ? 'selected' : ''; ?>>
                            Applied (<?php echo $status_counts['applied']; ?>)
                        </option>
                        <option value="shortlisted" <?php echo $status === 'shortlisted' ? 'selected' : ''; ?>>
                            Shortlisted (<?php echo $status_counts['shortlisted']; ?>)
                        </option>
                        <option value="interview" <?php echo $status === 'interview' ? 'selected' : ''; ?>>
                            Interview (<?php echo $status_counts['interview']; ?>)
                        </option>
                        <option value="selected" <?php echo $status === 'selected' ? 'selected' : ''; ?>>
                            Selected (<?php echo $status_counts['selected']; ?>)
                        </option>
                        <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>
                            Rejected (<?php echo $status_counts['rejected']; ?>)
                        </option>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label for="type" class="form-label">Type</label>
                    <select name="type" id="type" class="form-select" onchange="this.form.submit()">
                        <option value="all" <?php echo $type === 'all' ? 'selected' : ''; ?>>
                            All Types (<?php echo $type_counts['all']; ?>)
                        </option>
                        <option value="internship" <?php echo $type === 'internship' ? 'selected' : ''; ?>>
                            Internships (<?php echo $type_counts['internship']; ?>)
                        </option>
                        <option value="job" <?php echo $type === 'job' ? 'selected' : ''; ?>>
                            Jobs (<?php echo $type_counts['job']; ?>)
                        </option>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label for="sort" class="form-label">Sort By</label>
                    <select name="sort" id="sort" class="form-select" onchange="this.form.submit()">
                        <option value="recent" <?php echo $sort === 'recent' ? 'selected' : ''; ?>>Most Recent</option>
                        <option value="oldest" <?php echo $sort === 'oldest' ? 'selected' : ''; ?>>Oldest First</option>
                        <option value="deadline" <?php echo $sort === 'deadline' ? 'selected' : ''; ?>>Application Deadline</option>
                    </select>
                </div>
                
                <div class="col-md-2 d-flex align-items-end">
                    <a href="my-applications.php" class="btn btn-outline-secondary w-100">
                        <i class="fas fa-sync-alt me-1"></i> Reset
                    </a>
                </div>
                
                <!-- Hidden fields to maintain other parameters when submitting the form -->
                <input type="hidden" name="page" value="1">
            </form>
        </div>
    </div>

    <!-- Applications List -->
    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php 
                $result_text = "$total_applications " . ($total_applications === 1 ? 'application' : 'applications');
                if ($status !== 'all') {
                    $status_text = ucfirst($status);
                    echo "$status_text Applications ($result_text)";
                } else {
                    echo "All Applications ($result_text)";
                }
                ?>
            </h6>
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="exportDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-download me-1"></i> Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="exportDropdown">
                    <li><a class="dropdown-item" href="#" onclick="exportToCSV()"><i class="fas fa-file-csv me-2"></i>Export to CSV</a></li>
                    <li><a class="dropdown-item" href="#" onclick="printApplications()"><i class="fas fa-print me-2"></i>Print List</a></li>
                </ul>
            </div>
        </div>
        <div class="card-body">
            <?php if (count($applications) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover" id="applicationsTable">
                        <thead>
                            <tr>
                                <th>Position</th>
                                <th>Company</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Applied On</th>
                                <th>Deadline</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $application): 
                                $applied_date = new DateTime($application['applied_at']);
                                $deadline = new DateTime($application['application_deadline']);
                                $today = new DateTime();
                                $is_expired = $today > $deadline;
                                
                                // Status badge class
                                $status_class = '';
                                switch ($application['status']) {
                                    case 'applied':
                                        $status_class = 'bg-primary';
                                        break;
                                    case 'shortlisted':
                                        $status_class = 'bg-info';
                                        break;
                                    case 'interview':
                                        $status_class = 'bg-warning';
                                        break;
                                    case 'selected':
                                        $status_class = 'bg-success';
                                        break;
                                    case 'rejected':
                                        $status_class = 'bg-danger';
                                        break;
                                    default:
                                        $status_class = 'bg-secondary';
                                }
                                
                                // Type badge class
                                $type_class = $application['opportunity_type'] === 'internship' ? 'bg-info' : 'bg-success';
                            ?>
                                <tr>
                                    <td>
                                        <a href="view-opportunity.php?id=<?php echo $application['opportunity_id']; ?>" class="text-decoration-none">
                                            <?php echo htmlspecialchars($application['title']); ?>
                                        </a>
                                    </td>
                                    <td><?php echo htmlspecialchars($application['company_name']); ?></td>
                                    <td>
                                        <span class="badge <?php echo $type_class; ?>">
                                            <?php echo ucfirst($application['opportunity_type']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo $status_class; ?>">
                                            <?php echo ucfirst($application['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo $applied_date->format('M j, Y'); ?></td>
                                    <td class="<?php echo $is_expired ? 'text-danger' : ''; ?>">
                                        <?php echo $deadline->format('M j, Y'); ?>
                                        <?php if ($is_expired): ?>
                                            <span class="badge bg-secondary">Expired</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="dropdown">
                                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" 
                                                    id="dropdownMenuButton-<?php echo $application['id']; ?>" 
                                                    data-bs-toggle="dropdown" aria-expanded="false">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton-<?php echo $application['id']; ?>">
                                                <li>
                                                    <a class="dropdown-item" href="view-application.php?id=<?php echo $application['id']; ?>">
                                                        <i class="fas fa-eye me-2"></i>View Details
                                                    </a>
                                                </li>
                                                <?php if ($application['status'] === 'applied' || $application['status'] === 'shortlisted'): ?>
                                                <li>
                                                    <a class="dropdown-item" href="#" data-bs-toggle="modal" 
                                                       data-bs-target="#withdrawModal" 
                                                       data-application-id="<?php echo $application['id']; ?>"
                                                       data-application-title="<?php echo htmlspecialchars($application['title']); ?>">
                                                        <i class="fas fa-times-circle me-2"></i>Withdraw
                                                    </a>
                                                </li>
                                                <?php endif; ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <a class="dropdown-item text-danger" href="#" data-bs-toggle="modal" 
                                                       data-bs-target="#deleteModal" 
                                                       data-application-id="<?php echo $application['id']; ?>"
                                                       data-application-title="<?php echo htmlspecialchars($application['title']); ?>">
                                                        <i class="fas fa-trash-alt me-2"></i>Delete
                                                    </a>
                                                </li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <nav aria-label="Page navigation" class="mt-4">
                        <ul class="pagination justify-content-center">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => 1])); ?>" aria-label="First">
                                        <span aria-hidden="true">&laquo;&laquo;</span>
                                    </a>
                                </li>
                                <li class="page-item">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" aria-label="Previous">
                                        <span aria-hidden="true">&laquo;</span>
                                    </a>
                                </li>
                            <?php endif; ?>

                            <?php
                            $start = max(1, $page - 2);
                            $end = min($start + 4, $total_pages);
                            $start = max(1, $end - 4);
                            
                            for ($i = $start; $i <= $end; $i++): ?>
                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                                        <?php echo $i; ?>
                                    </a>
                                </li>
                            <?php endfor; ?>

                            <?php if ($page < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" aria-label="Next">
                                        <span aria-hidden="true">&raquo;</span>
                                    </a>
                                </li>
                                <li class="page-item">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $total_pages])); ?>" aria-label="Last">
                                        <span aria-hidden="true">&raquo;&raquo;</span>
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
                
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                    <h4 class="text-muted">No applications found</h4>
                    <p class="text-muted">
                        <?php if ($status !== 'all' || $type !== 'all' || !empty($search)): ?>
                            No applications match your current filters. 
                            <a href="my-applications.php" class="text-primary">Clear filters</a> to see all applications.
                        <?php else: ?>
                            You haven't applied to any opportunities yet. 
                            <a href="opportunities.php" class="text-primary">Browse opportunities</a> to get started.
                        <?php endif; ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Application Statistics -->
    <div class="row">
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Application Status</h6>
                </div>
                <div class="card-body">
                    <div class="chart-pie pt-4 pb-2">
                        <canvas id="statusPieChart"></canvas>
                    </div>
                    <div class="mt-4 text-center small">
                        <?php
                        $status_labels = [
                            'applied' => 'Applied',
                            'shortlisted' => 'Shortlisted',
                            'interview' => 'Interview',
                            'selected' => 'Selected',
                            'rejected' => 'Rejected'
                        ];
                        $status_colors = [
                            'applied' => '#4e73df',
                            'shortlisted' => '#36b9cc',
                            'interview' => '#f6c23e',
                            'selected' => '#1cc88a',
                            'rejected' => '#e74a3b'
                        ];
                        ?>
                        <?php foreach ($status_counts as $key => $count): 
                            if ($key === 'all') continue;
                            if ($count === 0) continue;
                        ?>
                            <span class="me-3">
                                <i class="fas fa-circle" style="color: <?php echo $status_colors[$key]; ?>"></i> 
                                <?php echo $status_labels[$key]; ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-6 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Recent Activity</h6>
                    <a href="activity-log.php" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
                <div class="card-body">
                    <div class="activity-feed">
                        <?php
                        // Get recent activity (in a real app, this would come from a dedicated activity log table)
                        $recent_activity = [
                            [
                                'type' => 'application',
                                'title' => 'Application submitted',
                                'description' => 'You applied for Web Developer at Tech Solutions Inc.',
                                'time' => '2 hours ago',
                                'icon' => 'fa-paper-plane',
                                'color' => 'primary'
                            ],
                            [
                                'type' => 'status_update',
                                'title' => 'Application viewed',
                                'description' => 'Your application for Data Analyst at DataCorp has been viewed.',
                                'time' => '1 day ago',
                                'icon' => 'fa-eye',
                                'color' => 'info'
                            ],
                            [
                                'type' => 'status_update',
                                'title' => 'Application shortlisted',
                                'description' => 'Congratulations! Your application for UX Designer at DesignHub has been shortlisted.',
                                'time' => '3 days ago',
                                'icon' => 'fa-list',
                                'color' => 'success'
                            ],
                            [
                                'type' => 'deadline',
                                'title' => 'Upcoming deadline',
                                'description' => 'Application deadline for Software Engineer at TechGiant is tomorrow.',
                                'time' => '5 days from now',
                                'icon' => 'fa-clock',
                                'color' => 'warning'
                            ]
                        ];
                        
                        if (count($recent_activity) > 0): 
                            foreach ($recent_activity as $activity):
                        ?>
                            <div class="d-flex mb-4">
                                <div class="flex-shrink-0">
                                    <div class="bg-<?php echo $activity['color']; ?>-light text-<?php echo $activity['color']; ?> rounded-circle p-2 me-3" style="width: 40px; height: 40px; display: flex; align-items: center; justify-content: center;">
                                        <i class="fas <?php echo $activity['icon']; ?> fa-fw"></i>
                                    </div>
                                </div>
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h6 class="mb-0"><?php echo $activity['title']; ?></h6>
                                        <small class="text-muted"><?php echo $activity['time']; ?></small>
                                    </div>
                                    <p class="small mb-0"><?php echo $activity['description']; ?></p>
                                </div>
                            </div>
                        <?php 
                            endforeach; 
                        else: 
                        ?>
                            <div class="text-center py-4">
                                <i class="fas fa-inbox fa-3x text-muted mb-2"></i>
                                <p class="text-muted mb-0">No recent activity</p>
                            </div>
                        <?php endif; ?>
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
            <div class="modal-header">
                <h5 class="modal-title" id="withdrawModalLabel">Withdraw Application</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to withdraw your application for <strong id="withdrawApplicationTitle"></strong>?</p>
                <p class="text-muted small">This action cannot be undone. The employer will be notified of your withdrawal.</p>
                <div class="mb-3">
                    <label for="withdrawReason" class="form-label">Reason for withdrawal (optional)</label>
                    <select class="form-select" id="withdrawReason">
                        <option value="">Select a reason...</option>
                        <option value="accepted_another_offer">I've accepted another offer</option>
                        <option value="no_longer_interested">I'm no longer interested in this position</option>
                        <option value="personal_reasons">Personal reasons</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="mb-3" id="otherReasonContainer" style="display: none;">
                    <label for="otherReason" class="form-label">Please specify</label>
                    <textarea class="form-control" id="otherReason" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmWithdraw">Withdraw Application</button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Application Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteModalLabel">Delete Application</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete your application for <strong id="deleteApplicationTitle"></strong>?</p>
                <p class="text-danger"><i class="fas fa-exclamation-triangle me-1"></i> This action cannot be undone. All data related to this application will be permanently removed.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDelete">Delete Application</button>
            </div>
        </div>
    </div>
</div>

<!-- Export Modal -->
<div class="modal fade" id="exportModal" tabindex="-1" aria-labelledby="exportModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exportModalLabel">Export Applications</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="exportFormat" class="form-label">Format</label>
                    <select class="form-select" id="exportFormat">
                        <option value="csv">CSV (Comma Separated Values)</option>
                        <option value="pdf">PDF Document</option>
                        <option value="excel">Excel Spreadsheet</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Data to Include</label>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="" id="includePersonalInfo" checked>
                        <label class="form-check-label" for="includePersonalInfo">
                            Personal Information
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="" id="includeApplicationDetails" checked>
                        <label class="form-check-label" for="includeApplicationDetails">
                            Application Details
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="" id="includeStatusHistory" checked>
                        <label class="form-check-label" for="includeStatusHistory">
                            Status History
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="" id="includeNotes">
                        <label class="form-check-label" for="includeNotes">
                            Notes & Comments
                        </label>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="dateRange" class="form-label">Date Range</label>
                    <select class="form-select" id="dateRange">
                        <option value="all">All Applications</option>
                        <option value="this_month">This Month</option>
                        <option value="last_30_days">Last 30 Days</option>
                        <option value="last_6_months">Last 6 Months</option>
                        <option value="this_year">This Year</option>
                        <option value="custom">Custom Range</option>
                    </select>
                </div>
                <div class="row mb-3" id="customDateRange" style="display: none;">
                    <div class="col-md-6">
                        <label for="startDate" class="form-label">From</label>
                        <input type="date" class="form-control" id="startDate">
                    </div>
                    <div class="col-md-6">
                        <label for="endDate" class="form-label">To</label>
                        <input type="date" class="form-control" id="endDate">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="exportButton">
                    <i class="fas fa-download me-1"></i> Export
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Withdraw Application Modal
var withdrawModal = document.getElementById('withdrawModal');
if (withdrawModal) {
    withdrawModal.addEventListener('show.bs.modal', function (event) {
        var button = event.relatedTarget;
        var applicationId = button.getAttribute('data-application-id');
        var applicationTitle = button.getAttribute('data-application-title');
        
        var modalTitle = withdrawModal.querySelector('.modal-title');
        var applicationTitleSpan = withdrawModal.querySelector('#withdrawApplicationTitle');
        
        applicationTitleSpan.textContent = applicationTitle;
        
        // Set up the confirm button
        var confirmButton = withdrawModal.querySelector('#confirmWithdraw');
        confirmButton.onclick = function() {
            var reason = document.getElementById('withdrawReason').value;
            var otherReason = document.getElementById('otherReason').value;
            
            // In a real application, you would send this data to the server
            console.log('Withdrawing application', applicationId, 'Reason:', reason, 'Other:', otherReason);
            
            // Show success message
            var toast = new bootstrap.Toast(document.getElementById('withdrawToast'));
            toast.show();
            
            // Close the modal
            var modal = bootstrap.Modal.getInstance(withdrawModal);
            modal.hide();
            
            // Reload the page or update the UI
            setTimeout(function() {
                location.reload();
            }, 1500);
        };
    });
    
    // Toggle other reason textarea
    var withdrawReason = document.getElementById('withdrawReason');
    var otherReasonContainer = document.getElementById('otherReasonContainer');
    
    if (withdrawReason && otherReasonContainer) {
        withdrawReason.addEventListener('change', function() {
            if (this.value === 'other') {
                otherReasonContainer.style.display = 'block';
            } else {
                otherReasonContainer.style.display = 'none';
            }
        });
    }
}

// Delete Application Modal
var deleteModal = document.getElementById('deleteModal');
if (deleteModal) {
    deleteModal.addEventListener('show.bs.modal', function (event) {
        var button = event.relatedTarget;
        var applicationId = button.getAttribute('data-application-id');
        var applicationTitle = button.getAttribute('data-application-title');
        
        var modalTitle = deleteModal.querySelector('.modal-title');
        var applicationTitleSpan = deleteModal.querySelector('#deleteApplicationTitle');
        
        applicationTitleSpan.textContent = applicationTitle;
        
        // Set up the confirm button
        var confirmButton = deleteModal.querySelector('#confirmDelete');
        confirmButton.onclick = function() {
            // In a real application, you would send a delete request to the server
            console.log('Deleting application', applicationId);
            
            // Show success message
            var toast = new bootstrap.Toast(document.getElementById('deleteToast'));
            toast.show();
            
            // Close the modal
            var modal = bootstrap.Modal.getInstance(deleteModal);
            modal.hide();
            
            // Reload the page or update the UI
            setTimeout(function() {
                location.reload();
            }, 1500);
        };
    });
}

// Export functionality
function exportToCSV() {
    // In a real application, this would generate and download a CSV file
    console.log('Exporting to CSV');
    
    // Show export modal
    var exportModal = new bootstrap.Modal(document.getElementById('exportModal'));
    exportModal.show();
}

function printApplications() {
    // In a real application, this would open a print-friendly version of the page
    console.log('Printing applications');
    window.print();
}

// Toggle custom date range
var dateRange = document.getElementById('dateRange');
var customDateRange = document.getElementById('customDateRange');

if (dateRange && customDateRange) {
    dateRange.addEventListener('change', function() {
        if (this.value === 'custom') {
            customDateRange.style.display = 'flex';
        } else {
            customDateRange.style.display = 'none';
        }
    });
}

// Handle export button click
document.getElementById('exportButton')?.addEventListener('click', function() {
    const format = document.getElementById('exportFormat').value;
    const dateRange = document.getElementById('dateRange').value;
    let startDate = '';
    let endDate = '';
    
    if (dateRange === 'custom') {
        startDate = document.getElementById('startDate').value;
        endDate = document.getElementById('endDate').value;
        
        if (!startDate || !endDate) {
            alert('Please select both start and end dates.');
            return;
        }
    }
    
    // In a real application, this would generate and download the file
    console.log('Exporting as', format, 'Date range:', dateRange, 'From:', startDate, 'To:', endDate);
    
    // Show success message
    const toast = new bootstrap.Toast(document.getElementById('exportToast'));
    toast.show();
    
    // Close the modal
    const modal = bootstrap.Modal.getInstance(document.getElementById('exportModal'));
    modal.hide();
});

// Initialize tooltips
var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
    return new bootstrap.Tooltip(tooltipTriggerEl);
});
</script>

<!-- Toast Notifications -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index: 11">
    <!-- Withdraw Success Toast -->
    <div id="withdrawToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="toast-header bg-success text-white">
            <strong class="me-auto">Application Withdrawn</strong>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
        <div class="toast-body">
            <i class="fas fa-check-circle me-2"></i>
            Your application has been successfully withdrawn.
        </div>
    </div>
    
    <!-- Delete Success Toast -->
    <div id="deleteToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="toast-header bg-success text-white">
            <strong class="me-auto">Application Deleted</strong>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
        <div class="toast-body">
            <i class="fas fa-check-circle me-2"></i>
            The application has been permanently deleted.
        </div>
    </div>
    
    <!-- Export Success Toast -->
    <div id="exportToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="toast-header bg-success text-white">
            <strong class="me-auto">Export Successful</strong>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
        <div class="toast-body">
            <i class="fas fa-check-circle me-2"></i>
            Your data has been exported successfully.
        </div>
    </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Status Pie Chart
var ctx = document.getElementById('statusPieChart');
if (ctx) {
    var statusPieChart = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: [
                'Applied', 
                'Shortlisted', 
                'Interview', 
                'Selected', 
                'Rejected'
            ],
            datasets: [{
                data: [
                    <?php echo $status_counts['applied']; ?>, 
                    <?php echo $status_counts['shortlisted']; ?>, 
                    <?php echo $status_counts['interview']; ?>, 
                    <?php echo $status_counts['selected']; ?>, 
                    <?php echo $status_counts['rejected']; ?>
                ],
                backgroundColor: [
                    '#4e73df',
                    '#36b9cc',
                    '#f6c23e',
                    '#1cc88a',
                    '#e74a3b'
                ],
                hoverBackgroundColor: [
                    '#2e59d9',
                    '#2c9faf',
                    '#dda20a',
                    '#17a673',
                    '#be2617'
                ],
                hoverBorderColor: "rgba(234, 236, 244, 1)",
            }],
        },
        options: {
            maintainAspectRatio: false,
            plugins: {
                tooltip: {
                    backgroundColor: "rgb(255,255,255)",
                    bodyFontColor: "#858796",
                    borderColor: '#dddfeb',
                    borderWidth: 1,
                    xPadding: 15,
                    yPadding: 15,
                    displayColors: false,
                    caretPadding: 10,
                    callbacks: {
                        label: function(context) {
                            var label = context.label || '';
                            var value = context.raw || 0;
                            var total = context.dataset.data.reduce((a, b) => a + b, 0);
                            var percentage = Math.round((value / total) * 100);
                            return label + ': ' + value + ' (' + percentage + '%)';
                        }
                    }
                },
                legend: {
                    display: false
                },
            },
            cutout: '70%',
        },
    });
}
</script>

<?php include '../../includes/footer.php'; ?>
