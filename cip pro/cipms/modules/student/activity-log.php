<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('student');

$student_id = $_SESSION['user_id'];

// Fetch application history and status changes for this student's applications
$sql = "SELECT a.id as application_id, o.title, o.company_name, ash.status, ash.notes, ash.created_at
        FROM application_status_history ash
        JOIN applications a ON ash.application_id = a.id
        JOIN opportunities o ON a.opportunity_id = o.id
        WHERE a.student_id = ?
        ORDER BY ash.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $student_id);
$stmt->execute();
$result = $stmt->get_result();
$activities = $result->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Activity Log';
include '../../includes/header.php';
?>

<div class="container py-4">
    <div class="row">
        <div class="col-lg-10 mx-auto">
            <h3 class="mb-4">Activity Log</h3>
            <div class="card shadow">
                <div class="card-body">
                    <?php if (empty($activities)): ?>
                        <p class="text-muted">No recent activity found.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($activities as $act): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="fw-bold"><?php echo htmlspecialchars($act['title']) . ' — ' . htmlspecialchars($act['company_name']); ?></div>
                                        <div class="small text-muted"><?php echo htmlspecialchars($act['notes']); ?></div>
                                    </div>
                                    <div class="text-end small text-muted">
                                        <?php echo date('M j, Y H:i', strtotime($act['created_at'])); ?><br>
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars($act['status']); ?></span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
