<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('student');

$student_id = $_SESSION['user_id'];

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$type = $_GET['type'] ?? '';
$department = $_GET['department'] ?? '';
$sort = $_GET['sort'] ?? 'newest';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Build base query
$query = "SELECT o.*, u.username as posted_by_name, u.role as poster_role, 
          (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id) as application_count,
          (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id AND a.student_id = ?) as has_applied
          FROM opportunities o 
          JOIN users u ON o.posted_by = u.id 
          WHERE o.status = 'approved' 
          AND o.application_deadline >= CURDATE()
          AND u.role IN ('teacher','company')";

$params = [];
$types = 'i'; // For student_id parameter
$params[] = &$student_id;

// Add search condition
if (!empty($search)) {
    $query .= " AND (o.title LIKE ? OR o.company_name LIKE ? OR o.description LIKE ?)";
    $search_term = "%$search%";
    $params[] = &$search_term;
    $params[] = &$search_term;
    $params[] = &$search_term;
    $types .= 'sss';
}

// Add type filter
if (!empty($type) && in_array($type, ['internship', 'job'])) {
    $query .= " AND o.type = ?";
    $params[] = &$type;
    $types .= 's';
}

// Add department filter
if (!empty($department)) {
    $query .= " AND o.department = ?";
    $params[] = &$department;
    $types .= 's';
}

// Add sorting
switch ($sort) {
    case 'deadline':
        $query .= " ORDER BY o.application_deadline ASC";
        break;
    case 'popular':
        $query .= " ORDER BY application_count DESC";
        break;
    case 'newest':
    default:
        $query .= " ORDER BY o.created_at DESC";
        break;
}

// Add pagination
$query .= " LIMIT ? OFFSET ?";
$params[] = &$per_page;
$params[] = &$offset;
$types .= 'ii';

// Prepare and execute the query
$stmt = $conn->prepare($query);

// Bind parameters dynamically
$bind_names[] = $types;
for ($i = 0; $i < count($params); $i++) {
    $bind_name = 'bind' . $i;
    $$bind_name = $params[$i];
    $bind_names[] = &$$bind_name;
}

call_user_func_array(array($stmt, 'bind_param'), $bind_names);
$stmt->execute();
$result = $stmt->get_result();
$opportunities = $result->fetch_all(MYSQLI_ASSOC);

// Debug logging for student opportunities
if (function_exists('error_log')) {
    error_log('[modules/student/opportunities.php] Fetched opportunities for student id ' . $student_id . ': ' . count($opportunities));
}

// Get total count for pagination
$count_query = "SELECT COUNT(*) as total FROM opportunities o 
                WHERE o.status = 'approved' AND o.application_deadline >= CURDATE()";
                
if (!empty($search)) {
    $count_query .= " AND (o.title LIKE '%$search%' OR o.company_name LIKE '%$search%' OR o.description LIKE '%$search%')";
}

$total_result = $conn->query($count_query);
$total_row = $total_result->fetch_assoc();
$total_opportunities = $total_row['total'];
$total_pages = ceil($total_opportunities / $per_page);

// Get unique departments for filter
$departments = [];
$dept_result = $conn->query("SELECT DISTINCT department FROM opportunities WHERE department IS NOT NULL AND department != ''");
while ($row = $dept_result->fetch_assoc()) {
    $departments[] = $row['department'];
}

$pageTitle = "Browse Opportunities";
include '../../includes/header.php';
?>

<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Browse Opportunities</h1>
        <a href="my-applications.php" class="d-none d-sm-inline-block btn btn-sm btn-primary shadow-sm">
            <i class="fas fa-list-alt fa-sm text-white-50"></i> My Applications
        </a>
    </div>

    <!-- Search and Filter Bar -->
    <div class="card shadow mb-4">
        <div class="card-body">
            <form action="" method="get" class="row g-3">
                <div class="col-md-4">
                    <div class="input-group">
                        <input type="text" class="form-control" name="search" placeholder="Search opportunities..." 
                               value="<?php echo htmlspecialchars($search); ?>">
                        <button class="btn btn-primary" type="submit">
                            <i class="fas fa-search"></i>
                        </button>
                    </div>
                </div>
                <div class="col-md-2">
                    <select name="type" class="form-select">
                        <option value="">All Types</option>
                        <option value="internship" <?php echo $type === 'internship' ? 'selected' : ''; ?>>Internships</option>
                        <option value="job" <?php echo $type === 'job' ? 'selected' : ''; ?>>Jobs</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="department" class="form-select">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo htmlspecialchars($dept); ?>" 
                                    <?php echo $department === $dept ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($dept); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="sort" class="form-select" onchange="this.form.submit()">
                        <option value="newest" <?php echo $sort === 'newest' ? 'selected' : ''; ?>>Newest First</option>
                        <option value="deadline" <?php echo $sort === 'deadline' ? 'selected' : ''; ?>>Deadline</option>
                        <option value="popular" <?php echo $sort === 'popular' ? 'selected' : ''; ?>>Most Popular</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <a href="opportunities.php" class="btn btn-outline-secondary w-100">
                        <i class="fas fa-sync-alt"></i> Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Opportunities List -->
    <div class="row">
        <?php if (count($opportunities) > 0): ?>
            <?php foreach ($opportunities as $opportunity): ?>
                <div class="col-lg-6 mb-4">
                    <div class="card h-100 shadow-sm">
                        <div class="card-header bg-white">
                            <div class="d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">
                                    <a href="view-opportunity.php?id=<?php echo $opportunity['id']; ?>" class="text-primary text-decoration-none">
                                        <?php echo htmlspecialchars($opportunity['title']); ?>
                                    </a>
                                </h5>
                                <span class="badge bg-<?php echo $opportunity['type'] === 'internship' ? 'info' : 'success'; ?>">
                                    <?php echo ucfirst($opportunity['type']); ?>
                                </span>
                            </div>
                            <div class="text-muted small mt-1">
                                <i class="fas fa-building me-1"></i> <?php echo htmlspecialchars($opportunity['company_name']); ?>
                                <?php if (!empty($opportunity['department'])): ?>
                                    <span class="mx-2">•</span>
                                    <i class="fas fa-university me-1"></i> <?php echo htmlspecialchars($opportunity['department']); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="card-body">
                            <p class="card-text text-muted">
                                <?php echo substr(strip_tags($opportunity['description']), 0, 200); ?>
                                <?php echo strlen(strip_tags($opportunity['description'])) > 200 ? '...' : ''; ?>
                            </p>
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="text-primary fw-bold">
                                        <i class="fas fa-coins me-1"></i> <?php echo htmlspecialchars($opportunity['stipend_salary']); ?>
                                    </span>
                                    <span class="ms-3">
                                        <i class="fas fa-map-marker-alt me-1"></i> <?php echo htmlspecialchars($opportunity['location']); ?>
                                    </span>
                                </div>
                                <div class="text-end">
                                    <span class="badge bg-<?php echo strtotime($opportunity['application_deadline']) < strtotime('+1 week') ? 'danger' : 'secondary'; ?> me-2">
                                        <i class="far fa-clock me-1"></i> 
                                        Apply by <?php echo date('M d, Y', strtotime($opportunity['application_deadline'])); ?>
                                    </span>
                                    <?php if ($opportunity['has_applied'] > 0): ?>
                                        <button class="btn btn-sm btn-success" disabled>
                                            <i class="fas fa-check me-1"></i> Applied
                                        </button>
                                    <?php else: ?>
                                        <a href="apply.php?opportunity_id=<?php echo $opportunity['id']; ?>" class="btn btn-sm btn-primary">
                                            <i class="fas fa-paper-plane me-1"></i> Apply Now
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12">
                <div class="card shadow">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                        <h4 class="text-muted">No opportunities found</h4>
                        <p class="text-muted">There are currently no opportunities matching your criteria.</p>
                        <a href="opportunities.php" class="btn btn-primary mt-3">
                            <i class="fas fa-sync-alt me-1"></i> Reset Filters
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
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
</div>

<?php include '../../includes/footer.php'; ?>
