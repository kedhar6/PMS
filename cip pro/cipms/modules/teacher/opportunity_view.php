<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('teacher');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    $pageTitle = "Opportunity Not Found";
    include '../../includes/header.php';
    echo '<div class="container py-4"><div class="alert alert-danger">Invalid opportunity ID.</div></div>';
    include '../../includes/footer.php';
    exit;
}

// Fetch opportunity
$sql = "SELECT o.*, u.username as posted_by_name FROM opportunities o LEFT JOIN users u ON o.posted_by = u.id WHERE o.id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();
$opportunity = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$opportunity) {
    $pageTitle = "Opportunity Not Found";
    include '../../includes/header.php';
    echo '<div class="container py-4"><div class="alert alert-warning">Opportunity not found.</div></div>';
    include '../../includes/footer.php';
    exit;
}

// Get applications for this opportunity (teacher owner should see applications)
$applications = [];
$sql = "SELECT a.*, s.first_name, s.last_name, s.enrollment_no, s.department, u.email
        FROM applications a
        JOIN students s ON a.student_id = s.user_id
        JOIN users u ON s.user_id = u.id
        WHERE a.opportunity_id = ?
        ORDER BY a.applied_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    $applications = $result->fetch_all(MYSQLI_ASSOC);
}
$stmt->close();

$pageTitle = "View Opportunity";
include '../../includes/header.php';
?>

<div class="container py-4">
    <div class="card shadow mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><?php echo htmlspecialchars($opportunity['title']); ?></h5>
            <div>
                <a href="opportunity_edit.php?id=<?php echo $opportunity['id']; ?>" class="btn btn-sm btn-secondary">Edit</a>
                <a href="<?php echo $base_url; ?>/modules/teacher/dashboard.php" class="btn btn-sm btn-secondary">Back</a>
            </div>
        </div>
        <div class="card-body">
            <p><strong>Company:</strong> <?php echo htmlspecialchars($opportunity['company_name']); ?></p>
            <p><strong>Type:</strong> <?php echo htmlspecialchars($opportunity['type']); ?></p>
            <p><strong>Location:</strong> <?php echo htmlspecialchars($opportunity['location']); ?></p>
            <p><strong>Stipend/Salary:</strong> <?php echo htmlspecialchars($opportunity['stipend_salary']); ?></p>
            <p><strong>Deadline:</strong> <?php echo htmlspecialchars($opportunity['application_deadline']); ?></p>
            <hr />
            <h6>Requirements</h6>
            <p><?php echo nl2br(htmlspecialchars($opportunity['requirements'])); ?></p>
            <h6>Description</h6>
            <p><?php echo nl2br(htmlspecialchars($opportunity['description'])); ?></p>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-header">
            <h6 class="mb-0">Applications (<?php echo count($applications); ?>)</h6>
        </div>
        <div class="card-body">
            <?php if (count($applications) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Enrollment</th>
                                <th>Department</th>
                                <th>Status</th>
                                <th>Applied At</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $app): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($app['first_name'] . ' ' . $app['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($app['enrollment_no']); ?></td>
                                    <td><?php echo htmlspecialchars($app['department']); ?></td>
                                    <td><?php echo htmlspecialchars(ucfirst($app['status'])); ?></td>
                                    <td><?php echo htmlspecialchars($app['applied_at']); ?></td>
                                    <td>
                                        <a href="../student/view-application.php?id=<?php echo $app['id']; ?>" class="btn btn-sm btn-info">View</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-4">
                    <p class="mb-0">No applications yet for this opportunity.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
